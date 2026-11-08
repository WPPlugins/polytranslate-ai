<?php

/**
 * Translatable Strings 
 */
if (!defined('ABSPATH')) exit;

function polytranslate_ai_translatable_strings_page()
{
  // Get current settings
  $translatable_strings = ptai_get_option('polytranslate_ai_strings', 'translatable_strings', []);
  $default_lang_replacement = ptai_get_option('polytranslate_ai_strings', 'default_lang_replacement', 0);
?>
  <h2><?php esc_html_e('Register Strings', 'polytranslate-ai'); ?></h2>
  <p class="description"><?php esc_html_e('Register theme and plugin strings with Polylang, then translate them from Languages → Translations.', 'polytranslate-ai'); ?></p>
  <form method="post" action="options.php" class="polytranslate-ai-settings-form">
    <?php settings_fields('polytranslate_ai_strings'); ?>
    <table class="form-table">
      <!-- Strings to Translate -->
      <tr>
        <th scope="row">
          <label for="polytranslate_ai_translatable_strings"><?php esc_html_e('Strings to Translate', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <textarea id="polytranslate_ai_translatable_strings" name="polytranslate_ai_strings[translatable_strings]" rows="10" cols="50"
            placeholder="<?php esc_attr_e('Enter one string per line.', 'polytranslate-ai'); ?>"><?php echo esc_textarea(implode("\n", $translatable_strings)); ?></textarea>
          <p class="description"><?php esc_html_e('Add one string per line. Registered strings appear in Languages → Translations.', 'polytranslate-ai'); ?></p>
        </td>
      </tr>
      <!-- Default Language Translations -->
      <tr>
        <th scope="row">
          <label><?php esc_html_e('Enable string replacement in the default language', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <p>
            <label>
              <input type="checkbox" id="polytranslate_ai_default_lang_replacement" class="checkbox-toggle-switch" name="polytranslate_ai_strings[default_lang_replacement]" <?php checked($default_lang_replacement, 1); ?> />
            </label>
          </p>
          <p class="description">
            <strong><?php esc_html_e('OFF (default):', 'polytranslate-ai'); ?></strong> <?php esc_html_e('Replacement is skipped in the default language.', 'polytranslate-ai'); ?><br>
            <strong><?php esc_html_e('ON:', 'polytranslate-ai'); ?></strong> <?php esc_html_e('Replacement runs in all languages, including the default language.', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>
    </table>
    <?php submit_button(); ?>
  </form>
<?php
}
