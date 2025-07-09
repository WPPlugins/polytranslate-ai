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
    __('Settings', 'polytranslate-ai'), // menu title
    'manage_options',
    'polytranslate-ai',
    'polytranslate_ai_settings_page'
  );
}

// Register settings
add_action('admin_init', 'polytranslate_ai_register_settings');

function polytranslate_ai_register_settings()
{
  register_setting('polytranslate_ai_api', 'polytranslate_ai_api_options', 'polytranslate_ai_sanitize_api_options');
  register_setting('polytranslate_ai_settings', 'polytranslate_ai_options', 'polytranslate_ai_sanitize_options');
}


// Sanitization functions
function polytranslate_ai_sanitize_api_options($input)
{
  $sanitized = [];
  $sanitized['api_engine'] = sanitize_text_field($input['api_engine'] ?? 'OpenRouter');
  $sanitized['openrouter_api_key'] = sanitize_text_field($input['openrouter_api_key'] ?? '');
  $sanitized['openrouter_model'] = sanitize_text_field($input['openrouter_model'] ?? 'google/gemini-2.0-flash-001');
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
  $sanitized['enable_bulk_translation'] = isset($input['enable_bulk_translation']) ? 1 : 0;
  $sanitized['translate_categories'] = isset($input['translate_categories']) ? 1 : 0;
  $sanitized['translate_tags'] = isset($input['translate_tags']) ? 1 : 0;
  $sanitized['translate_custom_taxonomies'] = isset($input['translate_custom_taxonomies']) ? 1 : 0;
  return $sanitized;
}

// Polytranslate Settings page HTML
function polytranslate_ai_settings_page()
{
  if (isset($_GET['tab'], $_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'switch_tab')) {
    $active_tab = sanitize_key(wp_unslash($_GET['tab']));
  } else {
    $active_tab = 'api'; // Default tab
  }

?>
  <div class="wrap">
    <h1><?php esc_html_e('Polytranslate AI', 'polytranslate-ai'); ?></h1>

    <h2 class="nav-tab-wrapper">
      <a href="?page=polytranslate-ai&tab=api&_wpnonce=<?php echo esc_attr( wp_create_nonce('switch_tab') ); ?>" class="nav-tab <?php echo $active_tab === 'api' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('API Settings', 'polytranslate-ai'); ?>
      </a>
      <a href="?page=polytranslate-ai&tab=translation&_wpnonce=<?php echo esc_attr( wp_create_nonce('switch_tab') ); ?>" class="nav-tab <?php echo $active_tab === 'translation' ? 'nav-tab-active' : ''; ?>">
        <?php esc_html_e('Translation Settings', 'polytranslate-ai'); ?>
      </a>
    </h2>

    <?php
    if ($active_tab === 'api') {
      polytranslate_ai_api_page(); // Render API settings
    } elseif ($active_tab === 'translation') {
      polytranslate_ai_translation_settings_page(); // Render translation settings
    }
    ?>
  </div>
<?php
}
