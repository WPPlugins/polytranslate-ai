<?php
if (!defined('ABSPATH')) exit;

/**
 * Reconciles a full (source menu, target menu, language) triple.
 *
 * Idempotent: a second run produces no changes and no writes. Only items carrying our
 * `_ptai_menu_sync_source_menu` marker are ever deleted.
 */
class PTAI_Menu_Sync_Engine
{
  // Keep the visibility marker in the source meta key that uninstall already removes.
  // The leading item id is still read by meta_int().
  private const HIDDEN_SUFFIX = ':hidden';

  /**
   * Triples already reconciled in this request: "source:target:lang".
   *
   * @var array<string, bool>
   */
  private static $done = [];

  /**
   * Reconciles one source menu into one target menu for one language.
   *
   * @param int    $source_menu_id Reference menu id.
   * @param int    $target_menu_id Target menu id.
   * @param string $lang           Target language slug.
   * @param string $location       Theme location slug, used for the pending list.
   * @return void
   */
  public static function reconcile($source_menu_id, $target_menu_id, $lang, $location)
  {
    $source_menu_id = absint($source_menu_id);
    $target_menu_id = absint($target_menu_id);
    $lang = (string) $lang;
    $location = (string) $location;

    if (!$source_menu_id || !$target_menu_id || '' === $lang) {
      return;
    }

    // Never sync a menu into itself.
    if ($source_menu_id === $target_menu_id) {
      return;
    }

    if (!ptai_menu_sync_menu_exists($source_menu_id) || !ptai_menu_sync_menu_exists($target_menu_id)) {
      return;
    }

    $source_lang = ptai_menu_sync_get_reference_language();

    if ('' === $source_lang || $source_lang === $lang) {
      return;
    }

    $dedupe_key = $source_menu_id . ':' . $target_menu_id . ':' . $lang;

    if (isset(self::$done[$dedupe_key])) {
      return;
    }

    $lock_name = 'ptai_menu_sync_lock_' . md5($dedupe_key);
    $lock_token = (time() + 120) . ':' . wp_generate_uuid4();

    if (!self::acquire_lock($lock_name, $lock_token)) {
      return;
    }

    self::$done[$dedupe_key] = true;

    // Every write below has to stay invisible to the trigger hooks.
    PTAI_Menu_Sync_Hooks::begin_sync();

    try {
      self::do_reconcile($source_menu_id, $target_menu_id, $lang, $location);
    } catch (Throwable $e) {
      if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('PTAI menu sync failed for menu ' . $source_menu_id . ': ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
      }
    } finally {
      PTAI_Menu_Sync_Hooks::end_sync();
      self::release_lock($lock_name, $lock_token);
    }
  }

  /**
   * Waits briefly for the pair, or takes over a lock left by an interrupted request.
   */
  private static function acquire_lock($name, $token)
  {
    global $wpdb;

    $deadline = microtime(true) + 3;

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- The lock needs an atomic insert and compare-and-set; a cached read would defeat it.
    do {
      $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
        $name,
        $token
      ));

      if (false === $inserted || $inserted) {
        return (bool) $inserted;
      }

      $current = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));

      if (null !== $current && (int) $current <= time() && $wpdb->update(
        $wpdb->options,
        ['option_value' => $token],
        ['option_name' => $name, 'option_value' => $current],
        ['%s'],
        ['%s', '%s']
      )) {
        return true;
      }

      usleep(100000);
    } while (microtime(true) < $deadline);
    // phpcs:enable

    return false;
  }

  /**
   * Releases the lock only if this request still owns it.
   */
  private static function release_lock($name, $token)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deletes the lock row only if this request still owns it.
    $wpdb->delete($wpdb->options, ['option_name' => $name, 'option_value' => $token], ['%s', '%s']);
  }

  /**
   * Whether a synced item is hidden pending a translation.
   */
  public static function is_hidden($item_id)
  {
    $source = get_post_meta($item_id, '_ptai_menu_sync_source', true);

    return is_string($source) && str_ends_with($source, self::HIDDEN_SUFFIX);
  }

  /**
   * Reconciles a single location/language pair.
   *
   * @param string $location Location slug.
   * @param string $lang     Language slug.
   * @return void
   */
  public static function reconcile_location_lang($location, $lang)
  {
    $state = PTAI_Menu_Sync_State::get_location_state($location);

    if (empty($state['available']) || empty($state['languages'][$lang])) {
      return;
    }

    $language = $state['languages'][$lang];

    // Only locations that are enabled and available, and languages that are selected and
    // usable, are synced.
    if ('on' !== $language['state']) {
      return;
    }

    self::reconcile(
      isset($state['menu']) ? $state['menu'] : 0,
      $language['menu_id'],
      $lang,
      $location
    );
  }

  /**
   * Removes every target item synced from a source menu that no longer exists.
   *
   * A deleted reference menu leaves no other trace, and without this its previously synced
   * items would stay in the target menus forever.
   *
   * @param int $source_menu_id Deleted menu id.
   * @return int Number of deleted items.
   */
  public static function purge_source_menu($source_menu_id)
  {
    $source_menu_id = absint($source_menu_id);

    if (!$source_menu_id) {
      return 0;
    }

    $ids = get_posts([
      'post_type' => 'nav_menu_item',
      'post_status' => 'any',
      'posts_per_page' => -1,
      'fields' => 'ids',
      'no_found_rows' => true,
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Matches a single marker meta key.
      'meta_query' => [
        [
          'key' => '_ptai_menu_sync_source_menu',
          'value' => (string) $source_menu_id,
        ],
      ],
    ]);

    if (empty($ids) || !is_array($ids) || is_wp_error($ids)) {
      return 0;
    }

    $deleted = 0;
    PTAI_Menu_Sync_Hooks::begin_sync();

    try {
      foreach ($ids as $target_id) {
        if (self::delete_item($target_id)) {
          $deleted++;
        }
      }
    } catch (Throwable $e) {
      if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('PTAI menu sync purge failed for menu ' . $source_menu_id . ': ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
      }
    } finally {
      PTAI_Menu_Sync_Hooks::end_sync();
    }

    return $deleted;
  }

  /**
   * Does the actual work. The sync guard is held by the caller.
   *
   * @param int    $source_menu_id Source menu id.
   * @param int    $target_menu_id Target menu id.
   * @param string $lang           Target language slug.
   * @param string $location       Location slug.
   * @return void
   */
  private static function do_reconcile($source_menu_id, $target_menu_id, $lang, $location)
  {
    $source_items = self::read_items($source_menu_id);
    $target_items = self::read_items($target_menu_id);

    // ── Resolve the source items ────────────────────────────────────────────────
    self::prime_object_cache($source_items, $lang);

    $resolved = [];
    $pending = [];
    $skipped = [];

    foreach ($source_items as $source_id => $item) {
      $result = PTAI_Menu_Sync_Resolver::resolve($item, $lang);
      $resolved[$source_id] = $result;

      if (empty($result['skip'])) {
        continue;
      }

      $skipped[$source_id] = true;
      $pending[] = [
        'source_item' => $source_id,
        'type' => $item['type'],
        'object' => $item['object'],
        'object_id' => $item['object_id'],
        'reason' => $result['reason'],
      ];
    }

    // ── Markers already on the target menu ──────────────────────────────────────
    $map = [];      // source id => target id, live pairs only.
    $marked = [];   // target id => source id, every item this source menu owns.
    $unmarked = []; // target id => item, candidates for adoption.

    foreach ($target_items as $target_id => $item) {
      if ($item['source'] && $item['source_menu'] === $source_menu_id) {
        $marked[$target_id] = $item['source'];

        if (isset($source_items[$item['source']])) {
          $map[$item['source']] = $target_id;
        }

        continue;
      }

      // Items marked for another source menu are ignored and treated as unmarked: the
      // default language may have changed, and they can be re-adopted by matching.
      $unmarked[$target_id] = $item;
    }

    // ── Adoption ────────────────────────────────────────────────────────────────
    self::adopt($source_items, $unmarked, $resolved, $skipped, $source_menu_id, $lang, $map);

    // ── Plan ────────────────────────────────────────────────────────────────────
    $plan = [];
    $retained = [];
    $position = 0;

    foreach ($source_items as $source_id => $item) {
      if (isset($skipped[$source_id])) {
        if (isset($map[$source_id])) {
          $target_id = $map[$source_id];
          update_post_meta($target_id, '_ptai_menu_sync_source', $source_id . self::HIDDEN_SUFFIX);
          $retained[$target_id] = true;
          unset($map[$source_id]); // Visible children can use their nearest visible ancestor.
        }

        continue;
      }

      $position++;
      $target_id = isset($map[$source_id]) ? absint($map[$source_id]) : 0;

      // Object-backed items show the translated object's own name: the reference text is
      // never copied, so a translated page keeps its real title. Custom links have no
      // object to read a name from, so their text is copied when the item is created.
      // Once an item exists its text belongs to the user and is never overwritten.
      $text = [];
      $is_custom = ('custom' === $resolved[$source_id]['type']);

      foreach (self::text_fields($item) as $field => $source_text) {
        if ($target_id) {
          $text[$field] = (string) get_post_field($field, $target_id, 'raw');
          continue;
        }

        $text[$field] = $is_custom ? $source_text : '';
      }

      $plan[$source_id] = [
        'target_id' => $target_id,
        'item' => $item,
        'current' => $target_id && isset($target_items[$target_id]) ? $target_items[$target_id] : [],
        'text' => $text,
        'position' => $position,
        'written' => false,
      ];
    }

    // ── Pass 1: create and update every item ────────────────────────────────────
    foreach ($plan as $source_id => &$planned) {
      // The parent is preserved here and set in pass 2, so an update never flattens the
      // hierarchy of a nested item.
      $parent_id = !empty($planned['current']) ? absint($planned['current']['parent']) : 0;

      if ($planned['target_id'] && !self::needs_write($planned, $resolved[$source_id])) {
        if (self::is_hidden($planned['target_id'])) {
          self::write_markers($planned['target_id'], $source_id, $source_menu_id);
        }
        continue;
      }

      $args = self::build_args($planned, $resolved[$source_id], $parent_id);
      $written = wp_update_nav_menu_item($target_menu_id, absint($planned['target_id']), wp_slash($args));

      if (is_wp_error($written) || !$written) {
        continue;
      }

      $planned['target_id'] = absint($written);
      $planned['written'] = true;
      $planned['parent_used'] = $parent_id;
      $map[$source_id] = $planned['target_id'];

      self::write_markers($planned['target_id'], $source_id, $source_menu_id);
    }
    unset($planned);

    // ── Pass 2: parents ─────────────────────────────────────────────────────────
    foreach ($plan as $source_id => $planned) {
      $target_id = absint($planned['target_id']);

      if (!$target_id) {
        continue;
      }

      $parent_id = self::resolve_parent($planned['item']['parent'], $source_items, $map);
      $current_parent = !empty($planned['written'])
        ? (isset($planned['parent_used']) ? absint($planned['parent_used']) : 0)
        : (!empty($planned['current']) ? absint($planned['current']['parent']) : 0);

      if ($current_parent === $parent_id) {
        continue;
      }

      $args = self::build_args($planned, $resolved[$source_id], $parent_id);
      wp_update_nav_menu_item($target_menu_id, $target_id, wp_slash($args));
    }

    // ── Remove duplicates and items whose source is gone ────────────────────────
    $live = $retained;

    foreach ($map as $mapped_target_id) {
      $live[absint($mapped_target_id)] = true;
    }

    foreach ($marked as $target_id => $source_id) {
      if (isset($live[$target_id])) {
        continue;
      }

      self::delete_item($target_id);
    }

    // ── Meta ────────────────────────────────────────────────────────────────────
    foreach ($map as $source_id => $target_id) {
      self::copy_meta($source_id, $target_id);
    }

    // ── Bookkeeping ─────────────────────────────────────────────────────────────
    if ('' !== $location) {
      PTAI_Menu_Sync_Settings::set_pending($location, $lang, $pending);
    }

    PTAI_Menu_Sync_Settings::set_last_sync(time());
  }

  /**
   * Adopts pre-existing target items by matching them against the source items.
   *
   * Matching uses the same keys as the resolver, so a post or taxonomy item is matched on
   * type + object + resolved object id and a custom link on its URL. Unmatched items are
   * left in place and never deleted.
   *
   * @param array  $source_items   Source items.
   * @param array  $unmarked       Adoptable target items.
   * @param array  $resolved       Resolved source items.
   * @param array  $skipped        Skipped source item ids.
   * @param int    $source_menu_id Source menu id.
   * @param string $lang           Target language slug.
   * @param array  $map            Source id => target id map, updated in place.
   * @return int Number of adopted items.
   */
  private static function adopt($source_items, $unmarked, $resolved, $skipped, $source_menu_id, $lang, &$map)
  {
    if (empty($unmarked) || empty($source_items)) {
      return 0;
    }

    $by_key = [];

    foreach ($unmarked as $target_id => $item) {
      $own = PTAI_Menu_Sync_Resolver::resolve($item, $lang);

      foreach (array_unique([$own['key'], $own['key_raw']]) as $key) {
        if ('' === $key) {
          continue;
        }

        $by_key[$key][] = $target_id;
      }
    }

    $adopted = 0;
    $used = [];

    foreach ($source_items as $source_id => $item) {
      if (isset($skipped[$source_id]) || isset($map[$source_id])) {
        continue;
      }

      $keys = array_unique([$resolved[$source_id]['key'], $resolved[$source_id]['key_raw']]);

      foreach ($keys as $key) {
        if (empty($by_key[$key])) {
          continue;
        }

        foreach ($by_key[$key] as $index => $target_id) {
          if (isset($used[$target_id])) {
            continue;
          }

          $used[$target_id] = true;
          unset($by_key[$key][$index]);

          $map[$source_id] = $target_id;
          $adopted++;

          self::write_markers($target_id, $source_id, $source_menu_id);

          break 2;
        }
      }
    }

    return $adopted;
  }

  /**
   * Whether an existing item has to be written.
   *
   * The parent is deliberately ignored here: pass 2 owns the hierarchy.
   *
   * @param array $planned       Planned item.
   * @param array $resolved_item Resolved source item.
   * @return bool
   */
  private static function needs_write($planned, $resolved_item)
  {
    $current = $planned['current'];

    if (empty($current)) {
      return true;
    }

    if ((string) $current['type'] !== (string) $resolved_item['type']) {
      return true;
    }

    if ((string) $current['object'] !== (string) $resolved_item['object']) {
      return true;
    }

    // For custom items WordPress stores the item's own id in `_menu_item_object_id`
    // (wp_update_nav_menu_item() overwrites whatever was passed), so the resolved object
    // id of the source item can never match it: leave that field out of the comparison.
    if ('custom' === $resolved_item['type']) {
      return (string) $current['url'] !== (string) $resolved_item['url'] || absint($current['order']) !== absint($planned['position']);
    }

    if (absint($current['object_id']) !== absint($resolved_item['object_id'])) {
      return true;
    }

    return absint($current['order']) !== absint($planned['position']);
  }

  /**
   * Arguments for wp_update_nav_menu_item().
   *
   * Values are returned unslashed: the caller slashes them, exactly like the admin does
   * with its $_POST data.
   *
   * @param array $planned       Planned item.
   * @param array $resolved_item Resolved source item.
   * @param int   $parent_id     Target parent item id.
   * @return array
   */
  private static function build_args($planned, $resolved_item, $parent_id)
  {
    $item = $planned['item'];
    $values = $planned['text'];

    $args = [
      'menu-item-db-id' => absint($planned['target_id']),
      'menu-item-object-id' => absint($resolved_item['object_id']),
      'menu-item-object' => (string) $resolved_item['object'],
      'menu-item-parent-id' => absint($parent_id),
      'menu-item-position' => absint($planned['position']),
      'menu-item-type' => (string) $resolved_item['type'],
      'menu-item-status' => ('draft' === $item['status']) ? 'draft' : 'publish',
      'menu-item-title' => isset($values['post_title']) ? (string) $values['post_title'] : '',
      'menu-item-attr-title' => isset($values['post_excerpt']) ? (string) $values['post_excerpt'] : '',
      'menu-item-description' => isset($values['post_content']) ? (string) $values['post_content'] : '',
      'menu-item-classes' => implode(' ', $item['classes']),
      'menu-item-xfn' => (string) $item['xfn'],
      'menu-item-target' => (string) $item['target'],
    ];

    if ('custom' === $resolved_item['type']) {
      $args['menu-item-url'] = (string) $resolved_item['url'];
    }

    return $args;
  }

  /**
   * Nearest synced ancestor of a source item.
   *
   * When the direct parent was skipped (or does not exist), the walk goes up until a
   * synced item is found, and the item ends up at the top level otherwise.
   *
   * @param int   $parent_source_id Source parent item id.
   * @param array $source_items     Source items.
   * @param array $map              Source id => target id map.
   * @return int Target parent item id, 0 for top level.
   */
  private static function resolve_parent($parent_source_id, $source_items, $map)
  {
    $walk = absint($parent_source_id);
    $guard = 0;

    while ($walk && $guard < 1000) {
      $guard++;

      if (isset($map[$walk])) {
        return absint($map[$walk]);
      }

      if (!isset($source_items[$walk])) {
        return 0;
      }

      $walk = absint($source_items[$walk]['parent']);
    }

    return 0;
  }

  /**
   * Writes the ownership markers of a target item.
   *
   * @param int   $target_id      Target item id.
   * @param int   $source_id      Source item id.
   * @param int   $source_menu_id Source menu id.
   * @return void
   */
  private static function write_markers($target_id, $source_id, $source_menu_id)
  {
    $target_id = absint($target_id);

    if (!$target_id) {
      return;
    }

    update_post_meta($target_id, '_ptai_menu_sync_source', absint($source_id));
    update_post_meta($target_id, '_ptai_menu_sync_source_menu', absint($source_menu_id));
  }

  /**
   * Text fields of an item, keyed by post field.
   *
   * @param array $item Source item.
   * @return array
   */
  private static function text_fields($item)
  {
    return [
      'post_title' => isset($item['title']) ? (string) $item['title'] : '',
      'post_excerpt' => isset($item['attr_title']) ? (string) $item['attr_title'] : '',
      'post_content' => isset($item['description']) ? (string) $item['description'] : '',
    ];
  }

  /**
   * Reads the raw items of a menu, ordered by menu_order.
   *
   * Uses the posts and their meta directly: filtered output such as wp_nav_menu_objects is
   * altered by Polylang and by themes.
   *
   * @param int $menu_id Menu id.
   * @return array<int, array> Items keyed by item id.
   */
  private static function read_items($menu_id)
  {
    $items = [];
    $menu = wp_get_nav_menu_object($menu_id);

    if (!$menu instanceof WP_Term) {
      return $items;
    }

    $posts = get_posts([
      'post_type' => 'nav_menu_item',
      'post_status' => ['publish', 'draft'],
      'orderby' => 'menu_order',
      'order' => 'ASC',
      'nopaging' => true,
      'no_found_rows' => true,
      // Another request may have written this menu while we waited for the lock.
      'cache_results' => false,
      'update_post_meta_cache' => false,
      'update_post_term_cache' => false,
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Reads the items of one nav_menu term.
      'tax_query' => [
        [
          'taxonomy' => 'nav_menu',
          'field' => 'term_taxonomy_id',
          'terms' => (int) $menu->term_taxonomy_id,
        ],
      ],
    ]);

    if (empty($posts) || !is_array($posts) || is_wp_error($posts)) {
      return $items;
    }

    $ids = [];
    $items = [];

    foreach ($posts as $post) {
      if (!is_object($post) || empty($post->ID)) {
        continue;
      }

      $ids[] = absint($post->ID);
    }

    if (!empty($ids)) {
      wp_cache_delete_multiple($ids, 'post_meta');
      update_meta_cache('post', $ids);
    }

    foreach ($posts as $post) {
      $id = absint($post->ID);
      $meta = get_post_meta($id);

      $items[$id] = [
        'id' => $id,
        'title' => (string) $post->post_title,
        'attr_title' => (string) $post->post_excerpt,
        'description' => (string) $post->post_content,
        'status' => (string) $post->post_status,
        'order' => absint($post->menu_order),
        'parent' => self::meta_int($meta, '_menu_item_menu_item_parent'),
        'type' => self::meta_string($meta, '_menu_item_type'),
        'object' => self::meta_string($meta, '_menu_item_object'),
        'object_id' => self::meta_int($meta, '_menu_item_object_id'),
        'url' => self::meta_string($meta, '_menu_item_url'),
        'target' => self::meta_string($meta, '_menu_item_target'),
        'xfn' => self::meta_string($meta, '_menu_item_xfn'),
        'classes' => self::meta_array($meta, '_menu_item_classes'),
        'source' => self::meta_int($meta, '_ptai_menu_sync_source'),
        'source_menu' => self::meta_int($meta, '_ptai_menu_sync_source_menu'),
      ];
    }

    return $items;
  }

  /**
   * Primes the object cache of every linked object in one query per type.
   *
   * Keeps the published status checks of the resolver from becoming one query per item.
   *
   * @param array  $items Source items.
   * @param string $lang  Target language slug.
   * @return void
   */
  private static function prime_object_cache($items, $lang)
  {
    if (empty($items) || !function_exists('pll_get_post') || !function_exists('pll_get_term')) {
      return;
    }

    $post_ids = [];
    $term_ids = [];

    foreach ($items as $item) {
      if (!$item['object_id'] || '' === $item['object']) {
        continue;
      }

      if ('post_type' === $item['type'] && function_exists('pll_is_translated_post_type') && pll_is_translated_post_type($item['object'])) {
        $translated = absint(pll_get_post($item['object_id'], $lang));

        if ($translated) {
          $post_ids[$translated] = true;
        }

        continue;
      }

      if (
        'taxonomy' === $item['type']
        && taxonomy_exists($item['object'])
        && function_exists('pll_is_translated_taxonomy')
        && pll_is_translated_taxonomy($item['object'])
      ) {
        $translated = absint(pll_get_term($item['object_id'], $lang));

        if ($translated) {
          $term_ids[$item['object']][$translated] = true;
        }
      }
    }

    if (!empty($post_ids)) {
      $ids = array_keys($post_ids);

      get_posts([
        'post__in' => $ids,
        'post_type' => 'any',
        'post_status' => 'any',
        'posts_per_page' => count($ids),
        'orderby' => 'none',
        'no_found_rows' => true,
        'update_post_term_cache' => false,
        'update_post_meta_cache' => false,
      ]);
    }

    foreach ($term_ids as $taxonomy => $terms) {
      get_terms([
        'taxonomy' => $taxonomy,
        'include' => array_keys($terms),
        'hide_empty' => false,
        'suppress_filter' => true,
        'update_term_meta_cache' => false,
      ]);
    }
  }

  /**
   * Deletes a target item for good.
   *
   * @param int $target_id Item id.
   * @return bool
   */
  private static function delete_item($target_id)
  {
    $target_id = absint($target_id);

    if (!$target_id) {
      return false;
    }

    $post = get_post($target_id);

    if (!$post || 'nav_menu_item' !== $post->post_type) {
      return false;
    }

    return (bool) wp_delete_post($target_id, true);
  }

  /**
   * Integer meta value with a sane default for every unexpected shape.
   *
   * @param array  $meta All meta of an item.
   * @param string $key  Meta key.
   * @return int
   */
  private static function meta_int($meta, $key)
  {
    return (isset($meta[$key][0])) ? ptai_menu_sync_absint($meta[$key][0]) : 0;
  }

  /**
   * String meta value with a sane default for every unexpected shape.
   *
   * @param array  $meta All meta of an item.
   * @param string $key  Meta key.
   * @return string
   */
  private static function meta_string($meta, $key)
  {
    return (isset($meta[$key][0]) && is_scalar($meta[$key][0])) ? (string) $meta[$key][0] : '';
  }

  /**
   * Array meta value with a sane default for every unexpected shape.
   *
   * @param array  $meta All meta of an item.
   * @param string $key  Meta key.
   * @return string[]
   */
  private static function meta_array($meta, $key)
  {
    if (!isset($meta[$key]) || !is_array($meta[$key])) {
      return [];
    }

    $values = $meta[$key];

    // A single serialized array is stored as one value.
    if (1 === count($values) && isset($values[0]) && is_array($values[0])) {
      $values = $values[0];
    }

    $result = [];

    foreach ($values as $value) {
      if (is_scalar($value) && '' !== (string) $value) {
        $result[] = (string) $value;
      }
    }

    return $result;
  }

  /**
   * Copies the meta of one source item onto one target item.
   *
   * Keys present on the target but absent from the source are left alone: they may belong
   * to an integration, and deleting them would destroy data the sync does not own.
   *
   * @param int $source_id Source nav_menu_item id.
   * @param int $target_id Target nav_menu_item id.
   * @return void
   */
  private static function copy_meta($source_id, $target_id)
  {
    $source_id = absint($source_id);
    $target_id = absint($target_id);

    if (!$source_id || !$target_id || $source_id === $target_id) {
      return;
    }

    $source_meta = get_post_meta($source_id);

    if (!is_array($source_meta) || empty($source_meta)) {
      return;
    }

    $excluded = self::excluded_meta_keys();

    foreach ($source_meta as $meta_key => $values) {
      $meta_key = (string) $meta_key;

      if (self::is_excluded_meta($meta_key, $excluded)) {
        continue;
      }

      $values = is_array($values) ? array_values($values) : [$values];

      // get_post_meta() already unserialized each value once. A value that is still a
      // serialized string was serialized twice by whoever wrote it, and storing that string
      // again would serialize it a second time: maybe_serialize() keeps strings that look
      // serialized untouched, so the target would end up with a string where the source has
      // an array and integrations (Menu Icons, Max Mega Menu, ...) could not read it back.
      // Unserializing here stores the structure the source really holds.
      foreach ($values as $index => $value) {
        $values[$index] = maybe_unserialize($value);
      }

      $current = get_post_meta($target_id, $meta_key);

      if (!is_array($current)) {
        $current = [];
      }

      if ($current === $values) {
        continue; // Nothing changed: keeps a second reconcile free of writes.
      }

      delete_post_meta($target_id, $meta_key);

      foreach ($values as $value) {
        update_post_meta($target_id, $meta_key, wp_slash($value));
      }
    }
  }

  /**
   * Meta keys the engine handles itself, or that must never travel.
   *
   * @return string[]
   */
  private static function excluded_meta_keys()
  {
    return [
      // Written by wp_update_nav_menu_item() from the engine arguments.
      '_menu_item_menu_item_parent',
      '_menu_item_object_id',
      '_menu_item_object',
      '_menu_item_type',
      '_menu_item_url',
      // Editor bookkeeping.
      '_edit_lock',
      '_edit_last',
      '_wp_old_slug',
      // Marks an item that was created without belonging to a menu: copying it would make
      // the menu editor treat a live target item as orphaned.
      '_menu_item_orphaned',
    ];
  }

  /**
   * Whether a meta key has to be skipped.
   *
   * @param string   $meta_key Meta key.
   * @param string[] $excluded Excluded keys.
   * @return bool
   */
  private static function is_excluded_meta($meta_key, $excluded)
  {
    if (in_array($meta_key, $excluded, true)) {
      return true;
    }

    // Our own markers are engine state, never copied.
    return (0 === strpos($meta_key, '_ptai_menu_sync_'));
  }
}
