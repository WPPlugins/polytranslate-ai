<?php
if (!defined('ABSPATH')) exit;

/**
 * Menu-side triggers and the single place that flushes a dirty source menu into its targets.
 *
 * A trigger never syncs by itself, it only marks. The reconcile runs once per dirty source
 * menu on shutdown, so saving a 50 item menu costs one sync per target language instead of
 * fifty. On front end requests only the rendered-items filter is registered.
 */
class PTAI_Menu_Sync_Hooks
{
  /**
   * Depth counter of the sync guard.
   *
   * @var int
   */
  private static $is_syncing = 0;

  /**
   * Menus touched during the request.
   *
   * @var array<int, bool>
   */
  private static $dirty = [];

  /**
   * Whether the shutdown flush already ran.
   *
   * @var bool
   */
  private static $flushed = false;

  /**
   * Registers the triggers.
   */
  public function __construct()
  {
    // Rendered menus are filtered everywhere (AJAX previews run in the admin too).
    add_filter('wp_nav_menu_objects', [$this, 'hide_unavailable_items']);

    if (!self::should_register()) {
      return;
    }

    // Priorities are above Polylang's own handlers, so its meta is written first.
    add_action('wp_update_nav_menu_item', [$this, 'on_update_nav_menu_item'], 20, 3);
    add_action('wp_update_nav_menu', [$this, 'on_update_nav_menu'], 20, 2);
    add_action('delete_post', [$this, 'on_delete_post'], 10, 2);
    add_action('wp_delete_nav_menu', [$this, 'on_delete_nav_menu'], 10, 1);
    // Polylang persists menu assignments at priority 1000.
    add_action('shutdown', [$this, 'flush'], 1001);
  }

  /**
   * Hides synced items whose translations are unavailable from the rendered menu.
   */
  public function hide_unavailable_items($items)
  {
    foreach ($items as $key => $item) {
      if (PTAI_Menu_Sync_Engine::is_hidden($item->ID)) {
        unset($items[$key]);
      }
    }

    return $items;
  }

  /**
   * Whether the current request is allowed to sync.
   *
   * @return bool
   */
  public static function should_register()
  {
    // Menus are only edited in wp-admin (classic screen, Customizer, AJAX saves).
    return is_admin();
  }

  /**
   * Whether a sync is currently writing.
   *
   * @return bool
   */
  public static function is_syncing()
  {
    return self::$is_syncing > 0;
  }

  /**
   * Enters the sync guard: every trigger is ignored until end_sync().
   *
   * @return void
   */
  public static function begin_sync()
  {
    self::$is_syncing++;
  }

  /**
   * Leaves the sync guard.
   *
   * @return void
   */
  public static function end_sync()
  {
    if (self::$is_syncing > 0) {
      self::$is_syncing--;
    }
  }

  /**
   * Records a touched menu for the shutdown flush.
   *
   * @param int $menu_id Menu id.
   * @return void
   */
  public static function mark_dirty($menu_id)
  {
    $menu_id = absint($menu_id);

    if (!$menu_id || self::is_syncing()) {
      return;
    }

    self::$dirty[$menu_id] = true;
  }

  /**
   * Reconciles every dirty source menu. Runs on `shutdown`.
   *
   * @return void
   */
  public function flush()
  {
    if (self::$flushed || self::is_syncing() || empty(self::$dirty)) {
      return;
    }

    self::$flushed = true;
    PTAI_Menu_Sync_State::flush();

    self::begin_sync();

    try {
      foreach (array_keys(self::$dirty) as $source_menu_id) {
        self::sync_source_menu($source_menu_id);
      }
    } catch (Throwable $e) {
      if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('PTAI menu sync flush failed: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
      }
    } finally {
      self::end_sync();
    }
  }

  /**
   * Reconciles one source menu into every enabled location/language it feeds.
   *
   * @param int $source_menu_id Source menu id.
   * @return void
   */
  private static function sync_source_menu($source_menu_id)
  {
    $source_menu_id = absint($source_menu_id);
    $reference_menus = PTAI_Menu_Sync_State::get_reference_menus();

    if (!$source_menu_id || empty($reference_menus[$source_menu_id])) {
      return;
    }

    foreach ($reference_menus[$source_menu_id] as $location) {
      $state = PTAI_Menu_Sync_State::get_location_state($location);

      if (empty($state['available']) || empty($state['enabled'])) {
        continue;
      }

      foreach (PTAI_Menu_Sync_State::get_target_languages($state) as $lang) {
        if (empty($state['languages'][$lang]['menu_id'])) {
          continue;
        }

        PTAI_Menu_Sync_Engine::reconcile(
          $source_menu_id,
          $state['languages'][$lang]['menu_id'],
          $lang,
          $location
        );
      }
    }
  }

  /**
   * A menu item was saved (classic screen or Customizer).
   *
   * @param int   $menu_id         Menu id.
   * @param int   $menu_item_db_id Item id.
   * @param array $args            Item args.
   * @return void
   */
  public function on_update_nav_menu_item($menu_id = 0, $menu_item_db_id = 0, $args = [])
  {
    self::mark_dirty($menu_id);
  }

  /**
   * A menu was updated (renamed).
   *
   * @param int   $menu_id   Menu id.
   * @param array $menu_data Menu data.
   * @return void
   */
  public function on_update_nav_menu($menu_id = 0, $menu_data = [])
  {
    self::mark_dirty($menu_id);
  }

  /**
   * A menu item was deleted.
   *
   * Covers both directions: deleting a source item (the reference menu is marked dirty and
   * the item disappears from the targets) and deleting a synced item by hand (its source
   * menu is marked dirty, so it is recreated on the next reconcile).
   *
   * @param int          $post_id Post id.
   * @param WP_Post|null $post    Post object.
   * @return void
   */
  public function on_delete_post($post_id = 0, $post = null)
  {
    if (self::is_syncing()) {
      return;
    }

    if (!is_object($post) || 'nav_menu_item' !== $post->post_type) {
      return;
    }

    $source_menu = ptai_menu_sync_absint(get_post_meta($post_id, '_ptai_menu_sync_source_menu', true));

    if ($source_menu) {
      self::mark_dirty($source_menu);
      return;
    }

    foreach ($this->get_item_menus($post_id) as $menu_id) {
      self::mark_dirty($menu_id);
    }
  }

  /**
   * A menu was deleted: its synced items have to go with it.
   *
   * @param int $term_id Menu term id.
   * @return void
   */
  public function on_delete_nav_menu($term_id = 0)
  {
    if (self::is_syncing()) {
      return;
    }

    PTAI_Menu_Sync_Engine::purge_source_menu($term_id);
  }

  /**
   * Menus a nav menu item belongs to.
   *
   * @param int $item_id Item id.
   * @return int[]
   */
  private function get_item_menus($item_id)
  {
    $terms = wp_get_post_terms($item_id, 'nav_menu', ['fields' => 'ids']);

    if (is_wp_error($terms) || !is_array($terms)) {
      return [];
    }

    return array_map('absint', $terms);
  }
}
