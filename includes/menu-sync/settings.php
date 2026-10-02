<?php
if (!defined('ABSPATH')) exit;

/**
 * Storage for the menu sync settings and for the pending items list.
 *
 * Two options, both with autoload disabled:
 * - ptai_menu_sync         [ 'locations' => [ <location> => [ 'enabled' => bool, 'languages' => [ <lang> => bool ] ] ], 'last_sync' => int ]
 * - ptai_menu_sync_pending [ <location> ][ <lang> ] => [ [ 'source_item', 'type', 'object', 'object_id', 'reason' ], ... ]
 */
class PTAI_Menu_Sync_Settings
{
  const OPTION = 'ptai_menu_sync';
  const PENDING_OPTION = 'ptai_menu_sync_pending';

  /**
   * Raw settings, exactly as stored.
   *
   * Nothing is dropped on read: a theme that stops registering a location must not lose its
   * settings, they have to come back when the theme returns.
   *
   * @return array
   */
  public static function get_all()
  {
    $settings = get_option(self::OPTION, []);

    if (!is_array($settings)) {
      $settings = [];
    }

    if (!isset($settings['locations']) || !is_array($settings['locations'])) {
      $settings['locations'] = [];
    }

    $settings['last_sync'] = isset($settings['last_sync']) ? absint($settings['last_sync']) : 0;

    return $settings;
  }

  /**
   * Settings of one location.
   *
   * @param string $location Location slug.
   * @return array{enabled: bool, languages: array<string, bool>}
   */
  public static function get_location($location)
  {
    $empty = ['enabled' => false, 'languages' => []];
    $location = (string) $location;
    $settings = self::get_all();

    if ('' === $location || !isset($settings['locations'][$location]) || !is_array($settings['locations'][$location])) {
      return $empty;
    }

    $data = $settings['locations'][$location];
    $languages = [];

    if (isset($data['languages']) && is_array($data['languages'])) {
      foreach ($data['languages'] as $lang => $selected) {
        $languages[(string) $lang] = !empty($selected);
      }
    }

    return [
      'enabled' => !empty($data['enabled']),
      'languages' => $languages,
    ];
  }

  /**
   * Whether a location is enabled.
   *
   * @param string $location Location slug.
   * @return bool
   */
  public static function is_enabled($location)
  {
    $data = self::get_location($location);

    return !empty($data['enabled']);
  }

  /**
   * Locations that are enabled, in theme registration order.
   *
   * @return string[]
   */
  public static function get_enabled_locations()
  {
    $registered = get_registered_nav_menus();

    if (!is_array($registered)) {
      return [];
    }

    $enabled = [];

    foreach (array_keys($registered) as $location) {
      if (self::is_enabled($location)) {
        $enabled[] = $location;
      }
    }

    return $enabled;
  }

  /**
   * Writes one location's settings, sanitizing them on the way.
   *
   * Unknown languages are dropped here (a language removed in Polylang is gone for good).
   * Locations the current theme does not register are deliberately kept untouched: a theme
   * switch hides them temporarily and they must reappear with the theme.
   *
   * @param string $location Location slug.
   * @param array  $data     [ 'enabled' => bool, 'languages' => [ <lang> => bool ] ].
   * @return bool
   */
  public static function save_location($location, $data)
  {
    $location = (string) $location;

    if ('' === $location) {
      return false;
    }

    $known = array_fill_keys(array_keys(ptai_menu_sync_get_languages()), true);
    $raw_languages = (isset($data['languages']) && is_array($data['languages'])) ? $data['languages'] : [];
    $languages = [];

    foreach ($raw_languages as $lang => $selected) {
      $lang = sanitize_key($lang);

      if ('' === $lang || !isset($known[$lang])) {
        continue;
      }

      $languages[$lang] = !empty($selected);
    }

    $settings = self::get_all();
    $settings['locations'][$location] = [
      'enabled' => !empty($data['enabled']),
      'languages' => $languages,
    ];

    return self::persist($settings);
  }

  /**
   * Timestamp of the last completed sync.
   *
   * @return int
   */
  public static function get_last_sync()
  {
    $settings = self::get_all();

    return absint($settings['last_sync']);
  }

  /**
   * Records the timestamp of a completed sync.
   *
   * @param int $timestamp Unix timestamp.
   * @return void
   */
  public static function set_last_sync($timestamp)
  {
    $settings = self::get_all();
    $settings['last_sync'] = absint($timestamp);

    self::persist($settings);
  }

  /**
   * Pending (skipped) items of one location/language pair.
   *
   * @param string $location Location slug.
   * @param string $lang     Language slug.
   * @return array
   */
  public static function get_pending($location, $lang)
  {
    $pending = get_option(self::PENDING_OPTION, []);
    $location = (string) $location;
    $lang = (string) $lang;

    if (!is_array($pending) || '' === $location || '' === $lang) {
      return [];
    }

    return (isset($pending[$location][$lang]) && is_array($pending[$location][$lang])) ? $pending[$location][$lang] : [];
  }

  /**
   * Replaces the pending list of one location/language.
   *
   * Always overwritten on reconcile, so it can never go stale.
   *
   * @param string $location Location slug.
   * @param string $lang     Language slug.
   * @param array  $items    List of skipped items.
   * @return bool
   */
  public static function set_pending($location, $lang, $items)
  {
    $location = (string) $location;
    $lang = (string) $lang;

    if ('' === $location || '' === $lang) {
      return false;
    }

    $pending = get_option(self::PENDING_OPTION, []);

    if (!is_array($pending)) {
      $pending = [];
    }

    $items = is_array($items) ? array_values($items) : [];

    if (empty($items)) {
      if (isset($pending[$location]) && is_array($pending[$location])) {
        unset($pending[$location][$lang]);

        if (empty($pending[$location])) {
          unset($pending[$location]);
        }
      }
    } else {
      if (!isset($pending[$location]) || !is_array($pending[$location])) {
        $pending[$location] = [];
      }

      $pending[$location][$lang] = $items;
    }

    return self::persist_pending($pending);
  }

  /**
   * Drops the pending list of a location, or of one of its languages.
   *
   * Used when a language or a location stops syncing: nothing refreshes that list anymore,
   * so it would keep reporting items the user is not waiting for.
   *
   * @param string $location Location slug.
   * @param string $lang     Language slug, empty for every language of the location.
   * @return bool
   */
  public static function clear_pending($location, $lang = '')
  {
    $location = (string) $location;

    if ('' === $location) {
      return false;
    }

    $pending = get_option(self::PENDING_OPTION, []);

    if (!is_array($pending) || !isset($pending[$location]) || !is_array($pending[$location])) {
      return false;
    }

    $lang = (string) $lang;

    if ('' === $lang) {
      unset($pending[$location]);
    } else {
      unset($pending[$location][$lang]);

      if (empty($pending[$location])) {
        unset($pending[$location]);
      }
    }

    return self::persist_pending($pending);
  }

  /**
   * Settings and pending items are written with autoload disabled.
   *
   * @param array $settings Settings array.
   * @return bool
   */
  private static function persist($settings)
  {
    if (!isset($settings['locations']) || !is_array($settings['locations'])) {
      $settings['locations'] = [];
    }

    $settings['last_sync'] = isset($settings['last_sync']) ? absint($settings['last_sync']) : 0;

    return update_option(self::OPTION, $settings, false);
  }

  /**
   * @param array $pending Pending items array.
   * @return bool
   */
  private static function persist_pending($pending)
  {
    return update_option(self::PENDING_OPTION, $pending, false);
  }
}
