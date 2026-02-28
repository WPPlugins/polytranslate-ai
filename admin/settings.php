<?php
if (!defined('ABSPATH')) exit;

// Add admin submenu under Polylang with a later priority
add_action('admin_menu', 'polytranslate_ai_admin_menu');

function polytranslate_ai_admin_menu()
{
  add_menu_page(
    __('Polytranslate AI', 'polytranslate-ai'),
    __('Polytranslate AI', 'polytranslate-ai'),
    'manage_options',
    'polytranslate-ai',
    'polytranslate_ai_settings_page',
    'dashicons-admin-site-alt',
  );
  add_submenu_page(
    'polytranslate-ai',
    __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    __('API', 'polytranslate-ai'), // menu title
    'manage_options',
    'polytranslate-ai',
    'polytranslate_ai_settings_page'
  );
  add_submenu_page(
    'polytranslate-ai',
    __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    __('Translation', 'polytranslate-ai'), // menu title
    'manage_options',
    'polytranslate-ai&tab=translation',
    'polytranslate_ai_settings_page'
  );
  add_submenu_page(
    'polytranslate-ai',
    __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    __('Advanced', 'polytranslate-ai'), // menu title
    'manage_options',
    'polytranslate-ai&tab=advanced',
    'polytranslate_ai_settings_page'
  );
  add_submenu_page(
    'polytranslate-ai',
    __('Polytranslate AI Settings', 'polytranslate-ai'), // page title
    __('Register Strings', 'polytranslate-ai'), // menu title
    'manage_options',
    'polytranslate-ai&tab=strings',
    'polytranslate_ai_translatable_strings_settings_page'
  );
}

// Register settings
add_action('admin_init', 'polytranslate_ai_register_settings');

function polytranslate_ai_register_settings()
{
  register_setting('polytranslate_ai_api_options', 'polytranslate_ai_api_options', 'polytranslate_ai_sanitize_api_options');
  register_setting('polytranslate_ai_options', 'polytranslate_ai_options', 'polytranslate_ai_sanitize_options');
  register_setting('polytranslate_ai_advanced_options', 'polytranslate_ai_advanced_options', 'polytranslate_ai_sanitize_advanced_options');
  register_setting('polytranslate_ai_strings', 'polytranslate_ai_strings', 'polytranslate_ai_strings_sanitize_callback');
}


// Sanitization functions

function polytranslate_ai_strings_sanitize_callback($input)
{
  $sanitized = [];
  // Remove empty lines and sanitize each string
  $sanitized['translatable_strings'] = array_values(array_filter(array_map('sanitize_text_field', explode("\n", (string)($input['translatable_strings'] ?? '')))));

  return $sanitized;
}



function polytranslate_ai_sanitize_api_options($input)
{
  $sanitized = [];
  $sanitized['api_engine'] = sanitize_text_field($input['api_engine'] ?? 'OpenRouter');
  $sanitized['openrouter_api_key'] = sanitize_text_field($input['openrouter_api_key'] ?? '');
  $sanitized['openrouter_model'] = sanitize_text_field($input['openrouter_model'] ?? 'google/gemini-2.5-flash-lite');
  $sanitized['openrouter_temperature'] = sanitize_text_field($input['openrouter_temperature'] ?? '0.1');
  $sanitized['openai_api_key'] = sanitize_text_field($input['openai_api_key'] ?? '');
  $sanitized['openai_model'] = sanitize_text_field($input['openai_model'] ?? 'gpt-4o-mini');
  $sanitized['openai_temperature'] = sanitize_text_field($input['openai_temperature'] ?? '0.1');
  $sanitized['deepl_api_key'] = sanitize_text_field($input['deepl_api_key'] ?? '');
  $sanitized['google_api_key'] = sanitize_text_field($input['google_api_key'] ?? '');
  return $sanitized;
}

function polytranslate_ai_sanitize_options($input)
{
  $sanitized = [];
  $sanitized['post_status'] = sanitize_text_field($input['post_status'] ?? 'publish');
  $sanitized['translate_seo_meta_descriptions'] = isset($input['translate_seo_meta_descriptions']) ? 1 : 0;
  $sanitized['translate_seo_meta_titles'] = isset($input['translate_seo_meta_titles']) ? 1 : 0;
  $sanitized['enable_bulk_translation'] = isset($input['enable_bulk_translation']) ? 1 : 0;
  $sanitized['translate_categories'] = isset($input['translate_categories']) ? 1 : 0;
  $sanitized['translate_tags'] = isset($input['translate_tags']) ? 1 : 0;
  $sanitized['translate_custom_taxonomies'] = isset($input['translate_custom_taxonomies']) ? 1 : 0;
  $sanitized['translate_link_targets'] = isset($input['translate_link_targets']) ? 1 : 0;
  $sanitized['original_publish_date'] = isset($input['original_publish_date']) ? 1 : 0;
  $sanitized['original_publish_author'] = isset($input['original_publish_author']) ? 1 : 0;
  return $sanitized;
}

function polytranslate_ai_sanitize_advanced_options($input)
{
  $sanitized = [];

  // Sanitize nested post types meta fields
  $sanitized['translatable_meta_post_types'] = [];
  foreach (($input['translatable_meta_post_types'] ?? []) as $post_type => $fields) {
    $sanitized['translatable_meta_post_types'][$post_type] = array_map(
      'sanitize_text_field',
      (array)$fields
    );
  }

  // Sanitize nested taxonomy meta fields
  $sanitized['translatable_meta_taxonomies'] = [];
  foreach (($input['translatable_meta_taxonomies'] ?? []) as $taxonomy => $fields) {
    $sanitized['translatable_meta_taxonomies'][$taxonomy] = array_map(
      'sanitize_text_field',
      (array)$fields
    );
  }

  $sanitized['show_meta_fields'] = isset($input['show_meta_fields']) ? 1 : 0;
  $sanitized['items_to_scan'] = isset($input['items_to_scan']) ? intval($input['items_to_scan']) : 50;

  return $sanitized;
}


// Add this function to handle admin notices
// add_action('admin_notices', 'polytranslate_ai_admin_notices');

// function polytranslate_ai_admin_notices()
// {
//   // Only show on our plugin pages
//   if (!isset($_GET['page']) || $_GET['page'] !== 'polytranslate-ai') {
//     return;
//   }

//   // Check if settings were updated
//   if (isset($_GET['settings-updated']) && $_GET['settings-updated'] == 'true') {
//     echo '<div class="notice notice-success is-dismissible">';
//     echo '<p><strong>' . esc_html__('Settings saved successfully!', 'polytranslate-ai') . '</strong></p>';
//     echo '</div>';
//   }
// }

// Polytranslate Settings page HTML
function polytranslate_ai_settings_page()
{
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
  if (isset($_GET['tab'])) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $active_tab = sanitize_key(wp_unslash($_GET['tab']));
  } else {
    $active_tab = 'api'; // Default tab
  }

?>
  <div class="wrap">
    <h1><?php esc_html_e('Polytranslate AI', 'polytranslate-ai'); ?></h1>

    <h2 class="nav-tab-wrapper">
      <a href="?page=polytranslate-ai&tab=api"
        class="nav-tab <?php echo $active_tab === 'api' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('API Settings', 'polytranslate-ai'); ?>
      </a>
      <a href="?page=polytranslate-ai&tab=translation"
        class="nav-tab <?php echo $active_tab === 'translation' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('Translation Settings', 'polytranslate-ai'); ?>
      </a>
      <a href="?page=polytranslate-ai&tab=advanced"
        class="nav-tab <?php echo $active_tab === 'advanced' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('Advanced Settings', 'polytranslate-ai'); ?>
      </a>
      <a href="?page=polytranslate-ai&tab=strings"
        class="nav-tab <?php echo $active_tab === 'strings' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('Register Strings', 'polytranslate-ai'); ?>
      </a>
    </h2>

    <?php
    if ($active_tab === 'api') {
      polytranslate_ai_api_page(); // Render API settings
    } elseif ($active_tab === 'translation') {
      polytranslate_ai_translation_settings_page(); // Render translation settings
    } elseif ($active_tab === 'advanced') {
      polytranslate_ai_advanced_page(); // Render advanced settings
    } elseif ($active_tab === 'strings') {
      polytranslate_ai_translatable_strings_page(); // Render translatable strings settings
    }
    ?>
  </div>
<?php
}
