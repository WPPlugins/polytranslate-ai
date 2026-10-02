<?php
if (!defined('ABSPATH')) exit;

/**
 * Polylang access helpers for the menu sync.
 *
 * Everything that depends on how Polylang stores data lives here, so it can be checked in
 * one place: menu locations are read from the `polylang` option as
 * [ 'nav_menus' ][ $theme ][ $location ][ $language ], with $theme = the stylesheet slug.
 */

/**
 * Snapshots the theme's nav menu locations.
 *
 * Polylang replaces the registered locations global on admin_init with one entry per
 * location *and* per language (primary, primary___fr, ...), so the pristine list has to be
 * captured earlier. wp_loaded is used on purpose: it runs after every registration hook a
 * theme may use (after_setup_theme, init) and still before admin_init.
 *
 * @return void
 */
function ptai_menu_sync_capture_locations()
{
  $registered = get_registered_nav_menus();

  if (is_array($registered) && !empty($registered)) {
    $GLOBALS['ptai_menu_sync_locations'] = $registered;
  }
}

/**
 * The theme's real nav menu locations as [ location => name ].
 *
 * @return array<string, string>
 */
function ptai_menu_sync_get_locations()
{
  static $locations = null;

  if (null !== $locations) {
    return $locations;
  }

  $locations = [];

  $snapshot = (isset($GLOBALS['ptai_menu_sync_locations']) && is_array($GLOBALS['ptai_menu_sync_locations']))
    ? $GLOBALS['ptai_menu_sync_locations']
    : null;

  $registered = (null !== $snapshot) ? $snapshot : get_registered_nav_menus();

  if (!is_array($registered)) {
    return $locations;
  }

  foreach ($registered as $location => $name) {
    $location = (string) $location;

    // When the pristine list was not captured, strip Polylang's temporary language suffix.
    if (null === $snapshot && false !== strpos($location, '___')) {
      $location = substr($location, 0, strpos($location, '___'));
    }

    if ('' === $location || isset($locations[$location])) {
      continue;
    }

    $locations[$location] = (string) $name;
  }

  return $locations;
}

/**
 * Tells whether Polylang provides everything the menu sync needs.
 *
 * @return bool
 */
function ptai_menu_sync_polylang_ready()
{
  return function_exists('pll_languages_list')
    && function_exists('pll_default_language')
    && function_exists('pll_get_post')
    && function_exists('pll_get_term');
}

/**
 * Safe absint() for values read out of third party options.
 *
 * Polylang stores integers, but a corrupted or hand edited option can hold null, an array
 * or a non numeric string. All of those mean "no menu".
 *
 * @param mixed $value Raw value.
 * @return int
 */
function ptai_menu_sync_absint($value)
{
  return is_scalar($value) ? absint($value) : 0;
}

/**
 * Languages managed by Polylang.
 *
 * @return array<string, array{slug: string, name: string, is_default: bool}>
 */
function ptai_menu_sync_get_languages()
{
  static $languages = null;

  if (null !== $languages) {
    return $languages;
  }

  $languages = [];

  if (!function_exists('pll_languages_list')) {
    return $languages;
  }

  // An empty `fields` argument keeps Polylang from plucking: maybe_convert_list() only
  // converts when `fields` is non empty, so we get the full PLL_Language objects.
  $list = pll_languages_list(['fields' => '']);

  if (!is_array($list)) {
    return $languages;
  }

  foreach ($list as $language) {
    $slug = '';
    $name = '';
    $is_default = false;

    if (is_object($language)) {
      $slug = isset($language->slug) ? (string) $language->slug : '';
      $name = isset($language->name) ? (string) $language->name : '';
      $is_default = !empty($language->is_default);
    } elseif (is_array($language)) {
      $slug = isset($language['slug']) ? (string) $language['slug'] : '';
      $name = isset($language['name']) ? (string) $language['name'] : '';
      $is_default = !empty($language['is_default']);
    }

    $slug = sanitize_key($slug);

    if ('' === $slug) {
      continue;
    }

    $languages[$slug] = [
      'slug' => $slug,
      'name' => '' !== $name ? $name : $slug,
      'is_default' => $is_default,
    ];
  }

  return $languages;
}

/**
 * Slug of Polylang's default language (the reference language of every sync).
 *
 * @return string Empty string when it cannot be determined.
 */
function ptai_menu_sync_get_reference_language()
{
  static $reference = null;

  if (null !== $reference) {
    return $reference;
  }

  $reference = '';
  $languages = ptai_menu_sync_get_languages();

  foreach ($languages as $slug => $language) {
    if (!empty($language['is_default'])) {
      $reference = $slug;
      return $reference;
    }
  }

  // Fall back to Polylang's own accessor when `is_default` is not available.
  if (function_exists('pll_default_language')) {
    $slug = pll_default_language();

    if (is_string($slug) && '' !== $slug && isset($languages[$slug])) {
      $reference = $slug;
    }
  }

  return $reference;
}

/**
 * Whether a menu exists (a deleted menu id counts as unassigned).
 *
 * @param int $menu_id Menu id.
 * @return bool
 */
function ptai_menu_sync_menu_exists($menu_id)
{
  $menu_id = absint($menu_id);

  if (!$menu_id) {
    return false;
  }

  $menu = wp_get_nav_menu_object($menu_id);

  return ($menu instanceof WP_Term);
}

/**
 * Name of a menu, ready for display.
 *
 * @param int $menu_id Menu id.
 * @return string
 */
function ptai_menu_sync_get_menu_name($menu_id)
{
  $menu_id = absint($menu_id);

  if (!$menu_id) {
    return '';
  }

  $menu = wp_get_nav_menu_object($menu_id);

  return ($menu instanceof WP_Term) ? (string) $menu->name : '';
}

/**
 * Menu assigned to a theme location for a language.
 *
 * 0 means unassigned: a missing level, a value of 0, '', null, a non numeric value and an
 * id pointing at a deleted menu are all treated the same way.
 *
 * @param string $location Theme location slug.
 * @param string $lang     Language slug.
 * @return int Menu id, 0 when unassigned.
 */
function ptai_menu_sync_get_language_menu_id($location, $lang)
{
  $location = (string) $location;
  $lang = (string) $lang;

  if ('' === $location || '' === $lang) {
    return 0;
  }

  $theme = get_option('stylesheet');

  if (!is_string($theme) || '' === $theme) {
    return 0;
  }

  $menu_id = 0;
  $option = get_option('polylang');

  // Every level is validated: a missing level simply means "unassigned".
  if (
    is_array($option)
    && isset($option['nav_menus'])
    && is_array($option['nav_menus'])
    && isset($option['nav_menus'][$theme])
    && is_array($option['nav_menus'][$theme])
    && isset($option['nav_menus'][$theme][$location])
    && is_array($option['nav_menus'][$theme][$location])
    && isset($option['nav_menus'][$theme][$location][$lang])
  ) {
    $menu_id = ptai_menu_sync_absint($option['nav_menus'][$theme][$location][$lang]);
  }

  // The reference language is the only one Polylang also keeps in the theme mods option,
  // so it is the only one with a fallback. Read raw: get_theme_mod() is filtered.
  if (!$menu_id && $lang === ptai_menu_sync_get_reference_language()) {
    $theme_mods = get_option('theme_mods_' . $theme);

    if (
      is_array($theme_mods)
      && isset($theme_mods['nav_menu_locations'])
      && is_array($theme_mods['nav_menu_locations'])
      && isset($theme_mods['nav_menu_locations'][$location])
    ) {
      $menu_id = ptai_menu_sync_absint($theme_mods['nav_menu_locations'][$location]);
    }
  }

  if ($menu_id && !ptai_menu_sync_menu_exists($menu_id)) {
    $menu_id = 0;
  }

  return $menu_id;
}

/**
 * Whether a menu is currently used by the theme in Polylang.
 *
 * Only the live storages are checked: Polylang's own option for every language and the
 * default language entry in the raw theme mods. The language suffixed theme mods keys are
 * ignored on purpose: Polylang migrated away from them and they can still point at menus
 * that are no longer assigned (or no longer exist).
 *
 * @param int    $menu_id Menu id.
 * @param string $theme   Stylesheet slug.
 * @return bool
 */
function ptai_menu_sync_menu_is_assigned($menu_id, $theme)
{
  $menu_id = absint($menu_id);
  $theme = (string) $theme;

  if (!$menu_id || '' === $theme) {
    return false;
  }

  $option = get_option('polylang');

  if (
    is_array($option)
    && isset($option['nav_menus'][$theme])
    && is_array($option['nav_menus'][$theme])
  ) {
    foreach ($option['nav_menus'][$theme] as $locations) {
      if (!is_array($locations)) {
        continue;
      }

      foreach ($locations as $assigned) {
        if ($menu_id === ptai_menu_sync_absint($assigned)) {
          return true;
        }
      }
    }
  }

  $theme_mods = get_option('theme_mods_' . $theme);

  if (
    is_array($theme_mods)
    && isset($theme_mods['nav_menu_locations'])
    && is_array($theme_mods['nav_menu_locations'])
  ) {
    foreach ($theme_mods['nav_menu_locations'] as $location => $assigned) {
      if (false !== strpos((string) $location, '___')) {
        continue;
      }

      if ($menu_id === ptai_menu_sync_absint($assigned)) {
        return true;
      }
    }
  }

  return false;
}

/**
 * Creates an empty menu for a location + language and assigns it in Polylang.
 *
 * When a menu with the generated name already exists and nothing else uses it, that menu is
 * reused instead of failing on WordPress' duplicate name error.
 *
 * This is the only place where the feature writes a menu assignment: it always runs from an
 * explicit action in the settings tab.
 *
 * @param string $location Theme location slug.
 * @param string $lang     Language slug.
 * @return int|WP_Error Created menu id, or an error.
 */
function ptai_menu_sync_create_menu($location, $lang)
{
  $location = (string) $location;
  $lang = (string) $lang;

  $locations = ptai_menu_sync_get_locations();
  $languages = ptai_menu_sync_get_languages();
  $theme = get_option('stylesheet');

  if ('' === $location || !isset($locations[$location]) || '' === $lang || !isset($languages[$lang])) {
    return new WP_Error('ptai_menu_sync_invalid_target', __('Unknown menu location or language.', 'polytranslate-ai'));
  }

  if (!is_string($theme) || '' === $theme) {
    return new WP_Error('ptai_menu_sync_invalid_theme', __('The active theme could not be detected.', 'polytranslate-ai'));
  }

  // Never touch an existing assignment.
  if (ptai_menu_sync_get_language_menu_id($location, $lang)) {
    return new WP_Error('ptai_menu_sync_already_assigned', __('This language already has a menu for that location.', 'polytranslate-ai'));
  }

  $name = sprintf('%s (%s)', $locations[$location], $languages[$lang]['name']);
  $menu_id = 0;

  // A menu with the generated name may already exist (for example a manual menu whose
  // assignment was removed). Reuse it when it is not assigned anywhere.
  $existing = wp_get_nav_menu_object($name);

  if ($existing instanceof WP_Term) {
    $menu_id = absint($existing->term_id);
  }

  if ($menu_id && ptai_menu_sync_menu_is_assigned($menu_id, $theme)) {
    return new WP_Error(
      'ptai_menu_sync_name_conflict',
      sprintf(
        /* translators: %s: menu name. */
        __('A menu named "%s" already exists and is assigned to another location. Rename it or assign it manually.', 'polytranslate-ai'),
        $name
      )
    );
  }

  if (!$menu_id) {
    $created = wp_create_nav_menu($name);

    if (is_wp_error($created)) {
      return $created;
    }

    $menu_id = absint($created);
  }

  if (!$menu_id) {
    return new WP_Error('ptai_menu_sync_menu_failed', __('The menu could not be created.', 'polytranslate-ai'));
  }

  // Polylang keeps the assignment of every language, the default one included, in its own
  // option. The default language also lives in the raw theme mods, which is what the theme
  // reads for that location, so both are written to keep them in sync.
  update_option('polylang', ptai_menu_sync_set_path(get_option('polylang'), ['nav_menus', $theme, $location, $lang], $menu_id));

  if ($lang === ptai_menu_sync_get_reference_language()) {
    update_option('theme_mods_' . $theme, ptai_menu_sync_set_path(get_option('theme_mods_' . $theme), ['nav_menu_locations', $location], $menu_id));
  }

  return $menu_id;
}

/**
 * Sets a value at the end of a nested path, rebuilding any level that is not an array.
 *
 * @param mixed    $value Current value.
 * @param string[] $path  Keys to walk.
 * @param mixed    $set   Value to store at the last level.
 * @return array
 */
function ptai_menu_sync_set_path($value, array $path, $set)
{
  if (!is_array($value)) {
    $value = [];
  }

  $key = array_shift($path);

  if (empty($path)) {
    $value[$key] = $set;

    return $value;
  }

  $value[$key] = ptai_menu_sync_set_path(isset($value[$key]) ? $value[$key] : null, $path, $set);

  return $value;
}
