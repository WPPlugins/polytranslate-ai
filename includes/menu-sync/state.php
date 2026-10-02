<?php
if (!defined('ABSPATH')) exit;

/**
 * State of every registered menu location.
 *
 * This is what the admin UI renders and what the sync works from. Computed live on each
 * call (a per request memo only), so unassigned, missing or broken Polylang data can never
 * be reported from a stale value.
 */
class PTAI_Menu_Sync_State
{
  /**
   * Memoised states, keyed by location slug.
   *
   * @var array|null
   */
  private static $states = null;

  /**
   * Memoised reference menus of the enabled locations.
   *
   * @var array|null
   */
  private static $reference_menus = null;

  /**
   * States of every registered location, in theme registration order.
   *
   * @return array<string, array>
   */
  public static function get_all_states()
  {
    if (null === self::$states) {
      self::$states = self::build_states();
    }

    return self::$states;
  }

  /**
   * State of one location.
   *
   * @param string $location Location slug.
   * @return array
   */
  public static function get_location_state($location)
  {
    $location = (string) $location;
    $states = self::get_all_states();

    if (isset($states[$location])) {
      return $states[$location];
    }

    return self::empty_state($location);
  }

  /**
   * Drops the memo so everything is recomputed after a settings change.
   *
   * @return void
   */
  public static function flush()
  {
    self::$states = null;
    self::$reference_menus = null;
  }

  /**
   * Whether a menu is the reference (source) menu of at least one enabled location.
   *
   * Only reference menus trigger a sync: a target menu is never a source.
   *
   * @param int $menu_id Menu id.
   * @return bool
   */
  public static function is_reference_menu($menu_id)
  {
    $menu_id = absint($menu_id);

    if (!$menu_id) {
      return false;
    }

    return isset(self::get_reference_menus()[$menu_id]);
  }

  /**
   * Reference menus of every enabled location.
   *
   * @return array<int, string[]> Menu id => location slugs.
   */
  public static function get_reference_menus()
  {
    if (null !== self::$reference_menus) {
      return self::$reference_menus;
    }

    self::$reference_menus = [];
    $reference_lang = ptai_menu_sync_get_reference_language();

    if ('' === $reference_lang) {
      return self::$reference_menus;
    }

    foreach (PTAI_Menu_Sync_Settings::get_enabled_locations() as $location) {
      $menu_id = ptai_menu_sync_get_language_menu_id($location, $reference_lang);

      if (!$menu_id) {
        continue;
      }

      if (!isset(self::$reference_menus[$menu_id])) {
        self::$reference_menus[$menu_id] = [];
      }

      self::$reference_menus[$menu_id][] = $location;
    }

    return self::$reference_menus;
  }

  /**
   * Languages of a location that are actually being synced.
   *
   * @param array $state Location state.
   * @return string[] Language slugs.
   */
  public static function get_target_languages($state)
  {
    $targets = [];

    if (empty($state['languages']) || !is_array($state['languages'])) {
      return $targets;
    }

    foreach ($state['languages'] as $lang => $language) {
      if ('on' === $language['state']) {
        $targets[] = $lang;
      }
    }

    return $targets;
  }

  /**
   * State placeholder for a location the theme no longer registers.
   *
   * @param string $location Location slug.
   * @return array
   */
  private static function empty_state($location)
  {
    return [
      'location' => (string) $location,
      'name' => (string) $location,
      'enabled' => false,
      'available' => false,
      'reason' => 'not_registered',
      'reference' => [],
      'languages' => [],
      'linked_count' => 0,
      'total_languages' => 0,
      'pending_translation' => 0,
      'pending_published' => 0,
      'menu' => 0,
    ];
  }

  /**
   * Computes the state of every location.
   *
   * @return array<string, array>
   */
  private static function build_states()
  {
    $locations = ptai_menu_sync_get_locations();
    $languages = ptai_menu_sync_get_languages();
    $reference_lang = ptai_menu_sync_get_reference_language();
    $states = [];

    if (empty($locations)) {
      return $states;
    }

    // Raw per language menus and the location settings.
    $raw = [];
    $settings = [];

    foreach ($locations as $location => $name) {
      $raw[$location] = [
        'name' => $name,
        'menus' => [],
        'has_menu' => false,
        'reference_menu' => 0,
      ];

      $settings[$location] = PTAI_Menu_Sync_Settings::get_location($location);

      foreach ($languages as $lang => $language) {
        $menu_id = ptai_menu_sync_get_language_menu_id($location, $lang);
        $raw[$location]['menus'][$lang] = $menu_id;

        if ($menu_id) {
          $raw[$location]['has_menu'] = true;
        }
      }

      if ('' !== $reference_lang) {
        $raw[$location]['reference_menu'] = isset($raw[$location]['menus'][$reference_lang])
          ? absint($raw[$location]['menus'][$reference_lang])
          : 0;
      }
    }

    $conflicts = self::resolve_conflicts($raw, $languages, $reference_lang);
    $one_language = (count($languages) < 2);

    foreach ($locations as $location => $name) {
      $states[$location] = self::build_location_state(
        $location,
        $name,
        $raw[$location],
        $settings[$location],
        $languages,
        $reference_lang,
        $conflicts,
        $one_language
      );
    }

    return $states;
  }

  /**
   * Finds target menus claimed by more than one location/language.
   *
   * Only enabled locations claim a target, because a disabled one never writes, and a
   * location's own reference menu is reserved first so nobody syncs into somebody else's
   * source. Remaining conflicts go to the first claimant in theme registration order.
   *
   * A conflict is per target menu, so it is reported per language: a location with three
   * languages but one clashing target keeps syncing the other two.
   *
   * @param array  $raw            Raw per location data.
   * @param array  $languages      Languages.
   * @param string $reference_lang Reference language slug.
   * @return array<string, array>  [ location ][ lang ] => reason code.
   */
  private static function resolve_conflicts($raw, $languages, $reference_lang)
  {
    $conflicts = [];
    $claims = [];
    $tuples = [];

    // Pass 1: reserve the reference menu of every enabled location.
    foreach ($raw as $location => $data) {
      if (!PTAI_Menu_Sync_Settings::is_enabled($location)) {
        continue;
      }

      $reference_menu = absint($data['reference_menu']);

      if (!$reference_menu || isset($claims[$reference_menu])) {
        continue;
      }

      $claims[$reference_menu] = [
        'identity' => 'reference',
        'source' => $reference_menu,
        'is_reference' => true,
      ];
    }

    // Pass 2: collect every target an enabled location would write to.
    foreach ($raw as $location => $data) {
      if (!PTAI_Menu_Sync_Settings::is_enabled($location)) {
        continue;
      }

      $reference_menu = absint($data['reference_menu']);

      if (!$reference_menu) {
        continue;
      }

      foreach ($languages as $lang => $language) {
        if ($lang === $reference_lang) {
          continue;
        }

        $target = isset($data['menus'][$lang]) ? absint($data['menus'][$lang]) : 0;

        // No menu assigned, or the very same menu as the reference: handled elsewhere.
        if (!$target || $target === $reference_menu) {
          continue;
        }

        $tuples[] = [
          'location' => $location,
          'lang' => $lang,
          'target' => $target,
          'source' => $reference_menu,
          'identity' => $reference_menu . ':' . $lang,
        ];
      }
    }

    // Pass 3: claim the targets.
    foreach ($tuples as $tuple) {
      $target = $tuple['target'];

      if (!isset($claims[$target])) {
        $claims[$target] = [
          'identity' => $tuple['identity'],
          'source' => $tuple['source'],
          'is_reference' => false,
        ];
        continue;
      }

      $claim = $claims[$target];

      if (!$claim['is_reference'] && $claim['identity'] === $tuple['identity']) {
        continue; // Same source menu and same language: the same work, done once.
      }

      if ($claim['is_reference']) {
        // The target is another location's reference menu: syncing into it would be
        // overwritten the next time that source menu is edited.
        $conflicts[$tuple['location']][$tuple['lang']] = 'conflict';
        continue;
      }

      $conflicts[$tuple['location']][$tuple['lang']] = ($claim['source'] === $tuple['source'])
        ? 'same_menu'
        : 'conflict';
    }

    return $conflicts;
  }

  /**
   * Builds the state of a single location.
   *
   * @param string $location       Location slug.
   * @param string $name           Location name.
   * @param array  $data           Raw data of the location.
   * @param array  $settings       Settings of the location.
   * @param array  $languages      Languages.
   * @param string $reference_lang Reference language slug.
   * @param array  $conflicts      Conflict reasons.
   * @param bool   $one_language   Whether Polylang only has one language.
   * @return array
   */
  private static function build_location_state($location, $name, $data, $settings, $languages, $reference_lang, $conflicts, $one_language)
  {
    $reference_menu = absint($data['reference_menu']);
    $enabled = !empty($settings['enabled']);
    $selected = isset($settings['languages']) && is_array($settings['languages']) ? $settings['languages'] : [];
    $language_states = [];
    $linked_count = 0;
    $total_languages = 0;

    foreach ($languages as $lang => $language) {
      $menu_id = isset($data['menus'][$lang]) ? absint($data['menus'][$lang]) : 0;
      $is_reference = ($lang === $reference_lang);
      $is_selected = !empty($selected[$lang]);
      $reason = '';
      $state = 'off';

      if ($is_reference) {
        // The reference is never "selected": it is always synced when the location is on.
        $is_selected = true;
        $state = 'reference';

        if (!$menu_id) {
          $reason = 'no_menu';
        }
      } elseif (!$menu_id) {
        $state = 'unavailable';
        $reason = 'no_menu';
      } elseif ($menu_id === $reference_menu && $reference_menu) {
        $state = 'unavailable';
        $reason = 'same_menu';
      } elseif (isset($conflicts[$location][$lang])) {
        $state = 'unavailable';
        $reason = $conflicts[$location][$lang];
      } elseif ($enabled && $is_selected) {
        $state = 'on';
      }

      if ('reference' === $state || 'on' === $state || 'off' === $state) {
        $total_languages++;
      }

      if ('reference' === $state || 'on' === $state) {
        $linked_count++;
      }

      $language_states[$lang] = [
        'slug' => $lang,
        'name' => $language['name'],
        'is_default' => !empty($language['is_default']),
        'menu_id' => $menu_id,
        'menu_name' => $menu_id ? ptai_menu_sync_get_menu_name($menu_id) : '',
        'state' => $state,
        'reason' => $reason,
        'selected' => $is_selected,
      ];
    }

    // Card level availability. Target conflicts are reported per language, because a
    // location with several languages can still sync the ones that do not clash.
    $reason = '';
    $available = true;

    if ($one_language) {
      $available = false;
      $reason = 'one_language';
    } elseif (empty($data['has_menu'])) {
      $available = false;
      $reason = 'no_menu';
    } elseif (!$reference_menu) {
      $available = false;
      $reason = 'no_reference';
    }

    $pending = self::get_pending_summary($location, $language_states);

    return [
      'location' => $location,
      'name' => $name,
      'enabled' => $enabled,
      'available' => $available,
      'reason' => $reason,
      'reference' => isset($language_states[$reference_lang]) ? [
        'lang' => $reference_lang,
        'lang_name' => $language_states[$reference_lang]['name'],
        'menu_id' => $language_states[$reference_lang]['menu_id'],
        'menu_name' => $language_states[$reference_lang]['menu_name'],
      ] : [],
      'languages' => $language_states,
      'linked_count' => $linked_count,
      'total_languages' => $total_languages,
      'pending_translation' => $pending['translation'],
      'pending_published' => $pending['published'],
      'menu' => $reference_menu,
    ];
  }

  /**
   * Pending (skipped) items of a location, most serious reason per item.
   *
   * An item missing in several languages is counted once, and its reason is the one the
   * user has to act on: a missing translation outranks a pending publication.
   *
   * @param string $location        Location slug.
   * @param array  $language_states Language states.
   * @return array{translation: int, published: int}
   */
  private static function get_pending_summary($location, $language_states)
  {
    $items = [];

    foreach ($language_states as $lang => $language) {
      if ('on' !== $language['state']) {
        continue;
      }

      $pending = PTAI_Menu_Sync_Settings::get_pending($location, $lang);

      if (empty($pending) || !is_array($pending)) {
        continue;
      }

      foreach ($pending as $item) {
        if (!is_array($item) || empty($item['source_item'])) {
          continue;
        }

        $source_item = absint($item['source_item']);
        $reason = isset($item['reason']) ? (string) $item['reason'] : '';

        if (!isset($items[$source_item]) || 'not_published' === $items[$source_item]) {
          $items[$source_item] = $reason;
        }
      }
    }

    $translation = 0;
    $published = 0;

    foreach ($items as $reason) {
      if ('not_published' === $reason) {
        $published++;
      } else {
        $translation++;
      }
    }

    return [
      'translation' => $translation,
      'published' => $published,
    ];
  }
}
