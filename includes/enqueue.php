<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Enqueue admin JS
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( $hook === 'toplevel_page_polytranslate-ai' ) {
        // Alpinjs
        wp_enqueue_script(
            'alpine-js',
            plugin_dir_url( __DIR__ ) . 'assets/js/alpinejs.min.js',
            [],
            '3.17.2',
            [
                'strategy' => 'defer',
            ]
        );
        wp_enqueue_script(
            'jquery.tablesorter-js',
            plugin_dir_url( __DIR__ ) . 'assets/js/jquery.tablesorter.min.js',
            ['jquery'],
            '2.32.0',
            true
        );
        wp_enqueue_script(
            'jquery.tablesorter.widgets-js',
            plugin_dir_url( __DIR__ ) . 'assets/js/jquery.tablesorter.widgets.min.js',
            ['jquery', 'jquery.tablesorter-js'],
            '2.32.0',
            true
        );
        wp_enqueue_script(
            'tablesorter.widget-grouping-js',
            plugin_dir_url( __DIR__ ) . 'assets/js/tablesorter.widget-grouping.min.js',
            ['jquery', 'jquery.tablesorter-js'],
            '2.32.0',
            true
        );
        wp_enqueue_script(
            'polytranslate-ai-advanced-tab-script',
            plugin_dir_url( __DIR__ ) . 'assets/js/advanced-tab.js',
            ['jquery', 'jquery.tablesorter-js'],
            PTAI_PLUGIN_VERSION,
            true
        );
        // Bulk-apply messages are generated in JS, so pass them through the text
        // domain instead of hardcoding English strings in the script.
        wp_localize_script( 'polytranslate-ai-advanced-tab-script', 'ptaiAdvancedData', [
            'i18n' => [
                'noExceptions'    => __( 'No exceptions', 'polytranslate-ai' ),
                'more'            => __( '+%s more', 'polytranslate-ai' ),
                'allFields'       => __( 'all fields', 'polytranslate-ai' ),
                'allFieldsExcept' => __( 'all fields except those currently set to %s', 'polytranslate-ai' ),
                'confirmSet'      => __( 'Set %1$s in this table to "%2$s"?', 'polytranslate-ai' ),
                'saveNote'        => __( 'Changes are not saved until you click Save Changes.', 'polytranslate-ai' ),
                'noFieldsChanged' => __( 'No fields changed.', 'polytranslate-ai' ),
                'appliedOne'      => __( 'Applied to %s field. Click Save Changes to keep it.', 'polytranslate-ai' ),
                'appliedMany'     => __( 'Applied to %s fields. Click Save Changes to keep them.', 'polytranslate-ai' ),
            ],
        ] );
        wp_enqueue_style(
            'jquery.tablesorter-css',
            plugin_dir_url( __DIR__ ) . 'assets/css/tablesorter.theme.default.min.css',
            [],
            '2.32.0'
        );
        wp_enqueue_style(
            'tablesorter.widget-grouping-css',
            plugin_dir_url( __DIR__ ) . 'assets/css/tablesorter.widget.grouping.min.css',
            [],
            '2.32.0'
        );
        // Menu sync tab (only rendered when Polylang is available).
        if ( class_exists( 'PTAI_Menu_Sync_Admin' ) ) {
            wp_enqueue_script(
                'polytranslate-ai-menu-sync-script',
                plugin_dir_url( __DIR__ ) . 'assets/js/menu-sync.js',
                [],
                PTAI_PLUGIN_VERSION,
                true
            );
            wp_enqueue_style(
                'polytranslate-ai-menu-sync-style',
                plugin_dir_url( __DIR__ ) . 'assets/css/menu-sync.css',
                [],
                PTAI_PLUGIN_VERSION
            );
            wp_localize_script( 'polytranslate-ai-menu-sync-script', 'ptaiMenuSyncData', [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'ptai_nonce' ),
                'pairs'   => PTAI_Menu_Sync_Admin::get_pairs(),
                'i18n'    => [
                    'saved'                => __( 'Saved', 'polytranslate-ai' ),
                    'error'                => __( 'Something went wrong. Please try again.', 'polytranslate-ai' ),
                    'notSyncing'           => __( 'Not synced', 'polytranslate-ai' ),
                    'syncing'              => __( 'Syncing %1$s of %2$s languages', 'polytranslate-ai' ),
                    'synced'               => __( 'Synced', 'polytranslate-ai' ),
                    'notSynced'            => __( 'Not synced', 'polytranslate-ai' ),
                    'unavailable'          => __( 'Unavailable', 'polytranslate-ai' ),
                    'noMenu'               => __( 'No menu assigned', 'polytranslate-ai' ),
                    'noReference'          => __( 'Assign a menu to the default language first', 'polytranslate-ai' ),
                    'sameMenu'             => __( 'Same menu', 'polytranslate-ai' ),
                    'sameMenuFull'         => __( 'Same menu used for several languages.', 'polytranslate-ai' ),
                    'conflict'             => __( 'Menu already synced from another menu', 'polytranslate-ai' ),
                    'conflictShort'        => __( 'Already synced elsewhere', 'polytranslate-ai' ),
                    'oneLanguage'          => __( 'Only one language is configured in Polylang.', 'polytranslate-ai' ),
                    'reference'            => __( '%s · Default', 'polytranslate-ai' ),
                    'create'               => __( '%s · Create menu', 'polytranslate-ai' ),
                    'createFor'            => __( 'Create a menu for %s', 'polytranslate-ai' ),
                    'pendingOne'           => __( '%s item waiting for translation', 'polytranslate-ai' ),
                    'pendingMany'          => __( '%s items waiting for translation', 'polytranslate-ai' ),
                    'pendingPublishedOne'  => __( '%s item waiting for its translation to be published', 'polytranslate-ai' ),
                    'pendingPublishedMany' => __( '%s items waiting for their translation to be published', 'polytranslate-ai' ),
                    'syncNow'              => __( 'Sync now', 'polytranslate-ai' ),
                    'syncingNow'           => __( 'Syncing… %1$s/%2$s', 'polytranslate-ai' ),
                ],
            ] );
        }
    }
    // Enqueue outside of the main plugin page
    wp_enqueue_script(
        'polytranslate-ai-script',
        plugin_dir_url( __DIR__ ) . 'assets/js/admin.js',
        ['jquery'],
        PTAI_PLUGIN_VERSION,
        true
    );
    wp_localize_script( 'polytranslate-ai-script', 'ptaiData', [
        'isPro' => ptai_fs()->can_use_premium_code__premium_only(),
        'nonce' => wp_create_nonce( 'ptai_nonce' ),
        'i18n'  => [
            'testingConnection'       => __( 'Testing connection...', 'polytranslate-ai' ),
            'connectionSuccessful'    => __( 'Connection successful!', 'polytranslate-ai' ),
            'connectionFailed'        => __( 'Connection failed. Please check your API key and try again.', 'polytranslate-ai' ),
            'upgradeToPro'            => __( 'Upgrade to Pro', 'polytranslate-ai' ),
            'bulkTranslate'           => __( 'AI Bulk Translate', 'polytranslate-ai' ),
            'aiBulkTranslate'         => __( '🤖 AI Bulk Translate', 'polytranslate-ai' ),
            'noTargetLanguage'        => __( 'Please select a target language', 'polytranslate-ai' ),
            'noMatches'               => __( 'No matching translations found for the selected language', 'polytranslate-ai' ),
            'unknownError'            => __( 'Unknown error', 'polytranslate-ai' ),
            'translationFailed'       => __( 'Translation failed: Unknown error', 'polytranslate-ai' ),
            'retranslationFailed'     => __( 'Retranslation failed: Unknown error', 'polytranslate-ai' ),
            'translatingPleaseWait'   => __( 'Translating… please wait', 'polytranslate-ai' ),
            'retranslatingPleaseWait' => __( 'Retranslating… please wait', 'polytranslate-ai' ),
            'bulkResult'              => __( 'Succeeded: %1$s · Failed: %2$s', 'polytranslate-ai' ),
            'enterApiKey'             => __( 'Please enter your API key first', 'polytranslate-ai' ),
            'networkError'            => __( 'Network error', 'polytranslate-ai' ),
            'valueTrue'               => __( 'Yes', 'polytranslate-ai' ),
            'BtnFill'                 => __( 'Fill Empty Translations', 'polytranslate-ai' ),
            'BtnWorking'              => __( '⏳ Working…', 'polytranslate-ai' ),
            'ErrorNothingToFill'      => __( '✅ Nothing to fill. Enable "Overwrite existing" to re-translate.', 'polytranslate-ai' ),
            'ErrorGeneric'            => __( '❌ Error:', 'polytranslate-ai' ),
            'Translating'             => __( 'Translating', 'polytranslate-ai' ),
            'Strings'                 => __( 'strings', 'polytranslate-ai' ),
            'OverwriteExisting'       => __( 'Overwrite existing', 'polytranslate-ai' ),
            'StatusDone'              => __( 'fields filled — review then click <em>Save Changes</em>.', 'polytranslate-ai' ),
        ],
    ] );
    wp_enqueue_style(
        'polytranslate-ai-style',
        plugin_dir_url( __DIR__ ) . 'assets/css/admin.css',
        [],
        PTAI_PLUGIN_VERSION
    );
} );
// Enqueue Loader
if ( is_admin() ) {
    add_action( 'admin_footer', function () {
        echo '<div class="polytranslate-ai-loader-overlay-container" style="display:none;"><div class="polytranslate-ai-loader-box"><svg class="loader-overlay" width="44" height="44" viewBox="0 0 50 50"><circle class="loader-overlay-track" cx="25" cy="25" r="20" fill="none" stroke="#e5e7eb" stroke-width="5"></circle><circle class="loader-overlay-arc" cx="25" cy="25" r="20" fill="none" stroke="#1d2327" stroke-width="5" stroke-linecap="round" stroke-dasharray="80 45.6"><animateTransform attributeName="transform" type="rotate" from="0 25 25" to="360 25 25" dur="0.9s" repeatCount="indefinite"></animateTransform></circle><text x="25" y="29" text-anchor="middle" font-size="11" fill="#1d2327" font-weight="600"></text></svg><div class="polytranslate-ai-loader-text"></div><div class="polytranslate-ai-loader-timer"></div></div></div>';
    } );
}