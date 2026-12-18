<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Add admin submenu under Polylang with a later priority
add_action( 'admin_menu', 'polytranslate_ai_admin_menu' );
function polytranslate_ai_admin_menu() {
    add_menu_page(
        __( 'Polytranslate AI', 'polytranslate-ai' ),
        __( 'Polytranslate AI', 'polytranslate-ai' ),
        'manage_options',
        'polytranslate-ai',
        'polytranslate_ai_settings_page',
        'dashicons-admin-site-alt'
    );
    add_submenu_page(
        'polytranslate-ai',
        __( 'Polytranslate AI Settings', 'polytranslate-ai' ),
        // page title
        __( 'Settings', 'polytranslate-ai' ),
        // menu title
        'manage_options',
        'polytranslate-ai',
        'polytranslate_ai_settings_page'
    );
    // add_submenu_page(
    //   'polytranslate-ai',
    //   __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    //   __('Translation', 'polytranslate-ai'), // menu title
    //   'manage_options',
    //   'polytranslate-ai&tab=translation',
    //   'polytranslate_ai_settings_page'
    // );
    // add_submenu_page(
    //   'polytranslate-ai',
    //   __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    //   __('Advanced', 'polytranslate-ai'), // menu title
    //   'manage_options',
    //   'polytranslate-ai&tab=advanced',
    //   'polytranslate_ai_settings_page'
    // );
    // add_submenu_page(
    //   'polytranslate-ai',
    //   __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    //   __('Register Strings', 'polytranslate-ai'), // menu title
    //   'manage_options',
    //   'polytranslate-ai&tab=strings',
    //   'polytranslate_ai_translatable_strings_settings_page'
    // );
}

// Register settings
add_action( 'admin_init', 'polytranslate_ai_register_settings' );
function polytranslate_ai_register_settings() {
    register_setting( 'polytranslate_ai_api_options', 'polytranslate_ai_api_options', 'polytranslate_ai_sanitize_api_options' );
    register_setting( 'polytranslate_ai_options', 'polytranslate_ai_options', 'polytranslate_ai_sanitize_options' );
    register_setting( 'polytranslate_ai_advanced_options', 'polytranslate_ai_advanced_options', 'polytranslate_ai_sanitize_advanced_options' );
    register_setting( 'polytranslate_ai_strings', 'polytranslate_ai_strings', 'polytranslate_ai_strings_sanitize_callback' );
}

// Sanitization functions
function polytranslate_ai_strings_sanitize_callback(  $input  ) {
    $sanitized = [];
    // Remove empty lines and sanitize each string
    $translatable_strings = $input['translatable_strings'] ?? '';
    $sanitized['translatable_strings'] = array_values( array_filter( array_map( 'sanitize_text_field', ( is_array( $translatable_strings ) ? $translatable_strings : explode( "\n", $translatable_strings ) ) ) ) );
    $sanitized['default_lang_replacement'] = ( !empty( $input['default_lang_replacement'] ) ? 1 : 0 );
    return $sanitized;
}

function polytranslate_ai_sanitize_api_options(  $input  ) {
    $d = ptai_default_options()['polytranslate_ai_api_options'];
    return [
        'api_engine'         => ptai_choice( $input['api_engine'] ?? '', [
            'OpenRouter',
            'OpenAI',
            'AIStudio',
            'DeepL',
            'Google',
            'GoogleFree'
        ], $d['api_engine'] ),
        'openrouter_api_key' => sanitize_text_field( $input['openrouter_api_key'] ?? $d['openrouter_api_key'] ),
        'openrouter_model'   => sanitize_text_field( $input['openrouter_model'] ?? $d['openrouter_model'] ),
        'openai_api_key'     => sanitize_text_field( $input['openai_api_key'] ?? $d['openai_api_key'] ),
        'openai_model'       => sanitize_text_field( $input['openai_model'] ?? $d['openai_model'] ),
        'aistudio_api_key'   => sanitize_text_field( $input['aistudio_api_key'] ?? $d['aistudio_api_key'] ),
        'aistudio_model'     => sanitize_text_field( $input['aistudio_model'] ?? $d['aistudio_model'] ),
        'deepl_api_key'      => sanitize_text_field( $input['deepl_api_key'] ?? $d['deepl_api_key'] ),
        'google_api_key'     => sanitize_text_field( $input['google_api_key'] ?? $d['google_api_key'] ),
        'custom_prompt'      => ( isset( $input['custom_prompt'] ) ? sanitize_textarea_field( $input['custom_prompt'] ) : $d['custom_prompt'] ),
    ];
}

/** A choice from the allowed list, or the default. */
function ptai_choice(  $value, $allowed, $default  ) {
    return ( in_array( $value, $allowed, true ) ? $value : $default );
}

function polytranslate_ai_sanitize_options(  $input  ) {
    $d = ptai_default_options()['polytranslate_ai_options'];
    $pro = [];
    return [
        'post_status' => sanitize_text_field( $input['post_status'] ?? $d['post_status'] ),
    ] + $pro + [
        'translate_categories'        => ( !empty( $input['translate_categories'] ) ? 1 : 0 ),
        'translate_tags'              => ( !empty( $input['translate_tags'] ) ? 1 : 0 ),
        'translate_custom_taxonomies' => ( !empty( $input['translate_custom_taxonomies'] ) ? 1 : 0 ),
        'translate_link_targets'      => ( !empty( $input['translate_link_targets'] ) ? 1 : 0 ),
        'original_publish_date'       => ( !empty( $input['original_publish_date'] ) ? 1 : 0 ),
        'original_publish_author'     => ( !empty( $input['original_publish_author'] ) ? 1 : 0 ),
        'preserve_original_titles'    => ( !empty( $input['preserve_original_titles'] ) ? 1 : 0 ),
        'delete_data_on_uninstall'    => ( !empty( $input['delete_data_on_uninstall'] ) ? 1 : 0 ),
    ];
}

/**
 * Sanitize the Advanced tab form.
 *
 * The behavior maps are rebuilt from the submitted form only. A field that is
 * not rendered (hidden, outside the scan limit, or no longer available) is
 * dropped, so the stored option always matches what the user can see. A second
 * sanitize pass receives the complete state and must not be merged again.
 */
function polytranslate_ai_sanitize_advanced_options(  $input  ) {
    $input = ( is_array( $input ) ? $input : [] );
    // The second sanitize pass receives the first pass output, which already
    // contains schema = 2. Treat it as the complete state.
    if ( isset( $input['schema'] ) && 2 === (int) $input['schema'] ) {
        return polytranslate_ai_sanitize_advanced_state( $input );
    }
    $d = ptai_default_options()['polytranslate_ai_advanced_options'];
    $state = [];
    // Each map is keyed by object type, then meta key. A submitted object type
    // is accepted only while it still exists in WordPress.
    $behavior_options = [
        'meta_field_behavior_post_types' => 'post_type_exists',
        'meta_field_behavior_taxonomies' => 'taxonomy_exists',
    ];
    foreach ( $behavior_options as $option_key => $exists_callback ) {
        $behavior_map = [];
        $submitted = ( isset( $input[$option_key] ) && is_array( $input[$option_key] ) ? $input[$option_key] : [] );
        // Only submitted rows are stored. Anything missing from the form is
        // intentionally dropped.
        foreach ( $submitted as $object_type => $fields ) {
            $object_type = sanitize_key( $object_type );
            if ( !$object_type || !$exists_callback( $object_type ) || !is_array( $fields ) ) {
                continue;
            }
            foreach ( $fields as $meta_key => $behavior ) {
                if ( !is_string( $behavior ) ) {
                    continue;
                }
                $meta_key = sanitize_text_field( (string) $meta_key );
                $behavior = sanitize_key( $behavior );
                if ( '' === $meta_key ) {
                    continue;
                }
                // Default means "no explicit choice", so it is not stored.
                if ( 'default' === $behavior ) {
                    continue;
                }
                // Ignore unknown values.
                if ( !in_array( $behavior, [
                    'sync',
                    'copy_once',
                    'dont_copy',
                    'translate'
                ], true ) ) {
                    continue;
                }
                $behavior_map[$object_type][$meta_key] = $behavior;
            }
        }
        $state[$option_key] = $behavior_map;
    }
    // These controls always come from the form. The checkbox is absent when
    // unchecked, so an absent value means 0. items_to_scan keeps the floor the
    // number input advertises, otherwise an empty submit stores 0 and the
    // Advanced tables scan nothing.
    $state['show_meta_fields'] = ( !empty( $input['show_meta_fields'] ) ? 1 : 0 );
    $state['items_to_scan'] = ( isset( $input['items_to_scan'] ) ? max( 10, intval( $input['items_to_scan'] ) ) : $d['items_to_scan'] );
    $state['schema'] = 2;
    return polytranslate_ai_sanitize_advanced_state( $state );
}

/**
 * Sanitize a complete advanced-options state.
 *
 * This path is used for the second sanitize pass and for the one-time
 * migration. It never merges with the stored option.
 */
function polytranslate_ai_sanitize_advanced_state(  $state  ) {
    $state = ( is_array( $state ) ? $state : [] );
    $d = ptai_default_options()['polytranslate_ai_advanced_options'];
    foreach ( ['meta_field_behavior_post_types', 'meta_field_behavior_taxonomies'] as $option_key ) {
        $behavior_map = ( isset( $state[$option_key] ) && is_array( $state[$option_key] ) ? $state[$option_key] : [] );
        $clean_map = [];
        foreach ( $behavior_map as $object_type => $fields ) {
            $object_type = sanitize_key( $object_type );
            if ( !$object_type || !is_array( $fields ) ) {
                continue;
            }
            foreach ( $fields as $meta_key => $behavior ) {
                $meta_key = sanitize_text_field( (string) $meta_key );
                $behavior = sanitize_key( $behavior );
                if ( '' === $meta_key || !in_array( $behavior, [
                    'sync',
                    'copy_once',
                    'dont_copy',
                    'translate'
                ], true ) ) {
                    continue;
                }
                $clean_map[$object_type][$meta_key] = $behavior;
            }
        }
        $state[$option_key] = $clean_map;
    }
    // Drop the legacy lists if a stale option still contains them.
    unset($state['translatable_meta_post_types'], $state['translatable_meta_taxonomies']);
    $state['show_meta_fields'] = ( !empty( $state['show_meta_fields'] ) ? 1 : 0 );
    $state['items_to_scan'] = ( isset( $state['items_to_scan'] ) ? max( 10, intval( $state['items_to_scan'] ) ) : $d['items_to_scan'] );
    $state['schema'] = 2;
    return $state;
}

// Polytranslate Settings page HTML
function polytranslate_ai_settings_page() {
    settings_errors();
    $premium = ( ptai_fs()->can_use_premium_code__premium_only() ? true : false );
    $upgradeUrl = ptai_fs()->get_upgrade_url();
    ?>
  <?php 
    $polylang_active = function_exists( 'PLL' ) && function_exists( 'pll_languages_list' );
    $language_count = 0;
    if ( $polylang_active ) {
        $languages = pll_languages_list();
        $language_count = ( is_array( $languages ) ? count( $languages ) : 0 );
    }
    ?>
  <div class="wrap" x-data="{ 
		tab: window.location.hash.substring(1) || 'api',
		init() {
			// Watch for form submissions
			this.$el.querySelectorAll('form').forEach(form => {
				form.addEventListener('submit', () => {
					sessionStorage.setItem('rame_active_tab', this.tab);
				});
			});
			
			// Restore tab after redirect
			const savedTab = sessionStorage.getItem('rame_active_tab');
			if (savedTab) {
				this.tab = savedTab;
				window.location.hash = savedTab;
				sessionStorage.removeItem('rame_active_tab');
			}
		}
	}">
    <h1 class="ptai-settings-title">
      <span class="ptai-header-icon dashicons dashicons-translation" aria-hidden="true"></span>
      <span class="ptai-header-copy">
        <span class="ptai-header-text"><?php 
    esc_html_e( 'Polytranslate AI', 'polytranslate-ai' );
    ?></span>
        <span class="ptai-header-subtitle"><?php 
    esc_html_e( 'AI-powered translation for your WordPress content.', 'polytranslate-ai' );
    ?></span>
      </span>
      <span class="ptai-version">v<?php 
    echo esc_html( PTAI_PLUGIN_VERSION );
    ?></span>
    </h1>
    <div class="ptai-header-meta">
      <span class="ptai-status-badge <?php 
    echo ( $polylang_active ? 'is-active' : 'is-inactive' );
    ?>">
        <span class="dashicons dashicons-<?php 
    echo ( $polylang_active ? 'yes-alt' : 'warning' );
    ?>" aria-hidden="true"></span>
        <?php 
    echo ( $polylang_active ? esc_html__( 'Polylang Active', 'polytranslate-ai' ) : esc_html__( 'Polylang Inactive', 'polytranslate-ai' ) );
    ?>
      </span>
      <?php 
    if ( $polylang_active && $language_count > 0 ) {
        ?>
        <span class="ptai-status-badge">
          <span class="dashicons dashicons-translation" aria-hidden="true"></span>
          <?php 
        echo esc_html( sprintf( 
            /* translators: %s: number of languages. */
            _n(
                '%s Language',
                '%s Languages',
                $language_count,
                'polytranslate-ai'
            ),
            number_format_i18n( $language_count )
         ) );
        ?>
        </span>
      <?php 
    }
    ?>
      <a class="button ptai-header-docs" href="#" hidden><?php 
    esc_html_e( 'Documentation', 'polytranslate-ai' );
    ?></a>
    </div>

    <h2 class="nav-tab-wrapper">
      <a @click="tab = 'api'" href="#api"
        class="nav-tab" :class="{ 'nav-tab-active' : tab==='api' }">
        <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
        <?php 
    esc_html_e( 'API Settings', 'polytranslate-ai' );
    ?>
      </a>
      <a @click="tab = 'translation'" href="#translation"
        class="nav-tab" :class="{ 'nav-tab-active' : tab==='translation' }">
        <span class="dashicons dashicons-translation" aria-hidden="true"></span>
        <?php 
    esc_html_e( 'Translation Settings', 'polytranslate-ai' );
    ?>
      </a>
      <a @click="tab = 'strings'" href="#strings"
        class="nav-tab" :class="{'nav-tab-active' : tab==='strings' }">
        <span class="dashicons dashicons-editor-spellcheck" aria-hidden="true"></span>
        <?php 
    esc_html_e( 'Register Strings', 'polytranslate-ai' );
    ?>
      </a>
      <a @click="tab = 'menu-sync'" href="#menu-sync"
        class="nav-tab" :class="{ 'nav-tab-active' : tab==='menu-sync' }">
        <span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
        <?php 
    esc_html_e( 'Menu Sync', 'polytranslate-ai' );
    ?>
      </a>
      <a @click="tab = 'advanced'; $nextTick(() => window.ptaiInitAdvancedTables && window.ptaiInitAdvancedTables())" href="#advanced"
        class="nav-tab" :class="{ 'nav-tab-active' : tab==='advanced' }">
        <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
        <?php 
    if ( !$premium ) {
        echo '<span title="' . esc_attr__( 'AI custom field translation requires Pro; Polylang Sync is available in Free.', 'polytranslate-ai' ) . '" class="dashicons dashicons-lock ptai-tab-lock" aria-hidden="true"></span>';
    }
    ?>
        <?php 
    esc_html_e( 'Advanced Settings', 'polytranslate-ai' );
    ?>
      </a>
      <a x-cloak x-show="ptaiData.isPro == false" @click="tab = 'free-vs-pro'" href="#free-vs-pro"
        class="nav-tab" :class="{ 'nav-tab-active' : tab==='free-vs-pro' }">
        <span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
        <?php 
    esc_html_e( 'Free vs Pro', 'polytranslate-ai' );
    ?>
      </a>

    </h2>

    <div x-cloak x-show="tab === 'api'"><?php 
    polytranslate_ai_api_page();
    ?></div>
    <div x-cloak x-show="tab === 'translation'"><?php 
    polytranslate_ai_translation_settings_page();
    ?></div>
    <div x-cloak x-show="tab === 'advanced'"><?php 
    polytranslate_ai_advanced_page();
    ?></div>
    <div x-cloak x-show="tab === 'strings'"><?php 
    polytranslate_ai_translatable_strings_page();
    ?></div>
    <div x-cloak x-show="tab === 'menu-sync'"><?php 
    ptai_menu_sync_render_tab();
    ?></div>
    <div x-cloak x-show="tab === 'free-vs-pro'"><?php 
    polytranslate_ai_free_vs_pro_page();
    ?></div>
  </div>
<?php 
}
