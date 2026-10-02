<?php
if (!defined('ABSPATH')) exit;

/**
 * Bootstrap of the menu sync feature.
 *
 * Loaded on `plugins_loaded`, so Polylang's API is available, and completely inert when
 * Polylang is missing: no hook and no endpoint is registered.
 */
add_action('plugins_loaded', 'ptai_menu_sync_bootstrap', 20);

/**
 * Renders the Menu sync tab, or a notice when Polylang is missing.
 *
 * @return void
 */
function ptai_menu_sync_render_tab()
{
  if (!class_exists('PTAI_Menu_Sync_Admin')) {
    echo '<p>' . esc_html__('Menu sync requires Polylang.', 'polytranslate-ai') . '</p>';
    return;
  }

  PTAI_Menu_Sync_Admin::render_tab();
}

/**
 * Loads the feature.
 *
 * @return void
 */
function ptai_menu_sync_bootstrap()
{
  require_once __DIR__ . '/menu-sync/polylang.php';

  if (!ptai_menu_sync_polylang_ready()) {
    return;
  }

  require_once __DIR__ . '/menu-sync/settings.php';
  require_once __DIR__ . '/menu-sync/state.php';
  require_once __DIR__ . '/menu-sync/resolver.php';
  require_once __DIR__ . '/menu-sync/engine.php';
  require_once __DIR__ . '/menu-sync/hooks.php';
  require_once __DIR__ . '/menu-sync/admin.php';

  // Captures the theme's locations before Polylang rewrites the global on admin_init.
  add_action('wp_loaded', 'ptai_menu_sync_capture_locations');

  new PTAI_Menu_Sync_Hooks();

  // The tab lives in wp-admin, the endpoints in admin-ajax.php: both are is_admin().
  if (is_admin()) {
    new PTAI_Menu_Sync_Admin();
  }
}
