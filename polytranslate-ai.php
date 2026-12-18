<?php

/**
 * Plugin Name: PolyTranslate AI for Polylang
 * Description: AI automatic translation for Polylang. Translate posts, pages, WooCommerce, ACF, SEO meta & custom fields using OpenAI, DeepL, Google or OpenRouter.
 * Version: 7.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Almhdy
 * Text Domain: polytranslate-ai
 * Domain Path: /languages
 * Author URI: https://github.com/almhdy
 * License: GPLv3
 * License URI: https://opensource.org/licenses/GPL-3.0
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
if ( function_exists( 'ptai_fs' ) ) {
    ptai_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if ( !function_exists( 'ptai_fs' ) ) {
        // Create a helper function for easy SDK access.
        function ptai_fs() {
            global $ptai_fs;
            if ( !isset( $ptai_fs ) ) {
                // Include Freemius SDK.
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $ptai_fs = fs_dynamic_init( array(
                    'id'               => '19310',
                    'slug'             => 'polytranslate-ai',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_77bf2e53282ccae346dece922158a',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 7,
                        'is_require_payment' => true,
                    ),
                    'menu'             => array(
                        'slug'    => 'polytranslate-ai',
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $ptai_fs;
        }

        // Init Freemius.
        ptai_fs();
        // Signal that SDK was initiated.
        do_action( 'ptai_fs_loaded' );
    }
    /**
     * Deactivate plugin if Polylang is not active
     */
    add_action( 'admin_init', 'polytranslate_ai_check_polylang_dependency' );
    function polytranslate_ai_check_polylang_dependency() {
        if ( !function_exists( 'pll_languages_list' ) ) {
            // Show error notice
            add_action( 'admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible">';
                echo '<p><strong>PolyTranslate AI</strong> requires <a href="https://wordpress.org/plugins/polylang/" target="_blank">Polylang</a> or Polylang Pro to function. Please install and activate Polylang first.</p>';
                echo '</div>';
            } );
            // Deactivate the plugin
            // deactivate_plugins(plugin_basename(__FILE__));
            // Hide "Plugin activated" notice if polylang is not active
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            // if (isset($_GET['activate'])) {
            //   unset($_GET['activate']);
            // }
        }
    }

    /**
     * Keep the admin language in PolyTranslate AI AJAX requests.
     *
     * Polylang treats every admin-ajax request as a front-end request unless it
     * receives the `pll_ajax_backend` flag. That switches the locale to the
     * front-end (default) language, so our AJAX responses would come back in
     * the wrong language. Tell Polylang our own AJAX requests come from the admin.
     *
     * @param bool $is_ajax_on_front Whether Polylang treats the request as front-end ajax.
     * @return bool
     */
    add_filter( 'pll_is_ajax_on_front', function ( $is_ajax_on_front ) {
        if ( !wp_doing_ajax() ) {
            return $is_ajax_on_front;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only used to detect our own AJAX actions.
        $ptai_action = ( isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '' );
        if ( 0 === strpos( $ptai_action, 'ptai_' ) || 0 === strpos( $ptai_action, 'polytranslate_ai_' ) ) {
            return false;
        }
        return $is_ajax_on_front;
    } );
    define( 'PTAI_PLUGIN_VERSION', '7.0.0' );
    define( 'PTAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'PTAI_INCLUDES_DIR', PTAI_PLUGIN_DIR . 'includes/' );
    define( 'PTAI_ADMIN_DIR', PTAI_PLUGIN_DIR . 'admin/' );
    define( 'PTAI_ASSETS_DIR', PTAI_PLUGIN_DIR . 'assets/' );
    require_once PTAI_INCLUDES_DIR . 'enqueue.php';
    require_once PTAI_INCLUDES_DIR . 'editor-bridge.php';
    require_once PTAI_ADMIN_DIR . 'settings.php';
    require_once PTAI_ADMIN_DIR . 'api-tab.php';
    require_once PTAI_ADMIN_DIR . 'translation-tab.php';
    require_once PTAI_ADMIN_DIR . 'advanced-tab.php';
    require_once PTAI_ADMIN_DIR . 'translatable-strings-tab.php';
    require_once PTAI_ADMIN_DIR . 'free-vs-pro-tab.php';
    require_once PTAI_ADMIN_DIR . 'helper.php';
    // One-time option migration. Safe to delete after every site is on schema 2.
    if ( file_exists( PTAI_ADMIN_DIR . 'migrations/advanced-options-migration-v2.php' ) ) {
        require_once PTAI_ADMIN_DIR . 'migrations/advanced-options-migration-v2.php';
    }
    require_once PTAI_ADMIN_DIR . 'row-actions.php';
    require_once PTAI_ADMIN_DIR . 'polylang-register-strings.php';
    require_once PTAI_ADMIN_DIR . 'restrictor.php';
    require_once PTAI_ADMIN_DIR . 'list-filters.php';
    require_once PTAI_INCLUDES_DIR . 'translation-handler.php';
    require_once PTAI_INCLUDES_DIR . 'content-handler.php';
    require_once PTAI_INCLUDES_DIR . 'link-targets.php';
    require_once PTAI_INCLUDES_DIR . 'ai-connection.php';
    require_once PTAI_INCLUDES_DIR . 'api-test-handler.php';
    require_once PTAI_INCLUDES_DIR . 'polylang-synchronization.php';
    require_once PTAI_INCLUDES_DIR . 'menu-sync.php';
    /**
     * Add settings link on plugin page
     */
    add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'polytranslate_ai_plugin_action_links' );
    function polytranslate_ai_plugin_action_links(  $links  ) {
        $settings_link = '<a href="' . admin_url( 'admin.php?page=polytranslate-ai' ) . '">' . __( 'Settings', 'polytranslate-ai' ) . '</a>';
        array_unshift( $links, $settings_link );
        // Add at the beginning
        return $links;
    }

}
if ( !function_exists( 'ptai_fs_uninstall_cleanup' ) ) {
    function ptai_fs_uninstall_cleanup() {
        // Free and Pro share data: keep it while another copy is installed, active or not.
        // Freemius has its own check, but it misses this case (tests/uninstall.sh).
        wp_clean_plugins_cache( false );
        foreach ( get_plugins() as $file => $plugin ) {
            if ( $plugin['TextDomain'] === 'polytranslate-ai' && $file !== plugin_basename( __FILE__ ) ) {
                return;
            }
        }
        // Delete only when the site opted in.
        $settings = get_option( 'polytranslate_ai_options', [] );
        if ( empty( $settings['delete_data_on_uninstall'] ) ) {
            return;
        }
        delete_post_meta_by_key( '_ptai_outdated_fields' );
        delete_metadata(
            'term',
            0,
            '_ptai_outdated_fields',
            '',
            true
        );
        delete_post_meta_by_key( '_ptai_menu_sync_source' );
        delete_post_meta_by_key( '_ptai_menu_sync_source_menu' );
        delete_option( 'polytranslate_ai_api_options' );
        delete_option( 'polytranslate_ai_advanced_options' );
        delete_option( 'polytranslate_ai_strings' );
        delete_option( 'ptai_menu_sync' );
        delete_option( 'ptai_menu_sync_pending' );
        delete_option( 'polytranslate_ai_options' );
    }

    // Register uninstall callback with Freemius.
    ptai_fs()->add_action( 'after_uninstall', 'ptai_fs_uninstall_cleanup' );
}