<?php
if (!defined('ABSPATH')) exit;

function polytranslate_ai_api_page()
{
  // Get current settings
  $api_engine = ptai_get_option('polytranslate_ai_api_options', 'api_engine');
  $openrouter_api_key = ptai_get_option('polytranslate_ai_api_options', 'openrouter_api_key');
  $openrouter_model = ptai_get_option('polytranslate_ai_api_options', 'openrouter_model');
  $openai_api_key = ptai_get_option('polytranslate_ai_api_options', 'openai_api_key');
  $openai_model = ptai_get_option('polytranslate_ai_api_options', 'openai_model');
  $aistudio_api_key = ptai_get_option('polytranslate_ai_api_options', 'aistudio_api_key');
  $aistudio_model = ptai_get_option('polytranslate_ai_api_options', 'aistudio_model');
  $deepl_api_key = ptai_get_option('polytranslate_ai_api_options', 'deepl_api_key');
  $google_api_key = ptai_get_option('polytranslate_ai_api_options', 'google_api_key');
  $custom_prompt = ptai_get_option('polytranslate_ai_api_options', 'custom_prompt');
?>

  <form x-data="{ apiEngine: '<?php echo esc_attr($api_engine); ?>' }" method="post" action="options.php" class="polytranslate-ai-settings-form">
    <?php settings_fields('polytranslate_ai_api_options'); ?>

    <table class="form-table" id="polytranslate_ai_api_form_table" x-data="ptaiApiTest">

      <!-- API Engine Selection -->
      <tr>
        <th scope="row">
          <label for="polytranslate_ai_api_engine"><?php esc_html_e('Choose API Engine', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <select id="polytranslate_ai_api_engine" x-model="apiEngine" name="polytranslate_ai_api_options[api_engine]">
            <option value="OpenRouter" <?php selected($api_engine, 'OpenRouter'); ?>>OpenRouter</option>
            <option value="OpenAI" <?php selected($api_engine, 'OpenAI'); ?>>OpenAI</option>
            <option value="AIStudio" <?php selected($api_engine, 'AIStudio'); ?>>Google AI Studio</option>
            <option value="DeepL" <?php selected($api_engine, 'DeepL'); ?>>DeepL</option>
            <option value="Google" <?php selected($api_engine, 'Google'); ?>><?php esc_html_e('Google Cloud Translation (API key)', 'polytranslate-ai'); ?></option>
            <option value="GoogleFree" <?php selected($api_engine, 'GoogleFree'); ?>><?php esc_html_e('Google Translate (free, no key)', 'polytranslate-ai'); ?></option>
          </select>
          <p class="description" x-cloak x-show="apiEngine === 'GoogleFree'">
            <?php esc_html_e('Basic machine translation (not recommended). No site context or custom prompt, and Polylang strings translation does not work. Choose another engine for better quality.', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>

      <!-- Google Translate (free): Google's website translator, run in the admin's browser. No key. -->
      <tr class="section" data-section="GoogleFree" style="display: none;">
        <th scope="row"><?php esc_html_e('How it works', 'polytranslate-ai'); ?></th>
        <td>
          <ul class="ptai-google-free-notes">
            <li><?php esc_html_e("Translates in your browser with Google's website translator. No account or key.", 'polytranslate-ai'); ?></li>
            <li><?php esc_html_e('The text you translate is sent to Google.', 'polytranslate-ai'); ?></li>
            <li><?php esc_html_e('Keep the page open until the translation finishes.', 'polytranslate-ai'); ?></li>
          </ul>
          <button type="button" class="button ptai-test-connections ptai-google-free-test"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test in this browser', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
        </td>
      </tr>


      <!-- OpenRouter API Key and Model Configuration -->
      <tr class="section" data-section="OpenRouter" style="display: none;">
        <th scope="row">
          <label for="polytranslate_openrouter_api_key"><?php esc_html_e('OpenRouter API Key', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input
            type="password"
            id="polytranslate_openrouter_api_key"
            name="polytranslate_ai_api_options[openrouter_api_key]"
            value="<?php echo esc_attr($openrouter_api_key); ?>"
            class="required regular-text">
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://openrouter.ai/keys"><?php esc_html_e('Get API Key', 'polytranslate-ai'); ?></a></span>
          <button class="button ptai-test-connections" @click.prevent="testApiConnection($event)" data-provider="OpenRouter"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test Connection', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
          <p class="description"><?php esc_html_e('Your OpenRouter.ai API key (starts with sk-or-v1-...)', 'polytranslate-ai'); ?></p>
        </td>
      </tr>

      <tr class="section" data-section="OpenRouter" style="display: none;">
        <th scope="row">
          <label for="polytranslate_openrouter_model"><?php esc_html_e('AI Model', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input type="text" id="polytranslate_openrouter_model" name="polytranslate_ai_api_options[openrouter_model]" class="required regular-text" value="<?php echo esc_attr($openrouter_model); ?>" />
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://openrouter.ai/rankings?category=translation#categories"><?php esc_html_e('Browse AI Models', 'polytranslate-ai'); ?></a></span>
          <p class="description">
            <?php esc_html_e('Enter the OpenRouter model ID to use for translations.', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>

      <!-- OpenAI API Key Configuration -->
      <tr class="section" data-section="OpenAI" style="display: none;">
        <th scope="row">
          <label for="polytranslate_openai_api_key"><?php esc_html_e('OpenAI API Key', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input
            type="password"
            value="<?php echo esc_attr($openai_api_key); ?>"
            name="polytranslate_ai_api_options[openai_api_key]"
            id="polytranslate_openai_api_key"
            class="required regular-text">
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://platform.openai.com/account/api-keys"><?php esc_html_e('Get API Key', 'polytranslate-ai'); ?></a></span>
          <button class="button ptai-test-connections" @click.prevent="testApiConnection($event)" data-provider="OpenAI"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test Connection', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
          <p class="description"><?php esc_html_e('Your OpenAI API key (starts with sk-...)', 'polytranslate-ai'); ?></p>
        </td>
      </tr>

      <tr class="section" data-section="OpenAI" style="display: none;">
        <th scope="row">
          <label for="polytranslate_openai_model"><?php esc_html_e('AI Model', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input type="text" id="polytranslate_openai_model" name="polytranslate_ai_api_options[openai_model]" class="required regular-text" value="<?php echo esc_attr($openai_model); ?>" />
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://platform.openai.com/docs/models"><?php esc_html_e('View OpenAI Models', 'polytranslate-ai'); ?></a></span>
          <p class="description">
            <?php esc_html_e('Enter the OpenAI model ID to use for translations.', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>

      <!-- Google AI Studio API Key and Model Configuration -->
      <tr class="section" data-section="AIStudio" style="display: none;">
        <th scope="row">
          <label for="polytranslate_aistudio_api_key"><?php esc_html_e('Google AI Studio API Key', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input
            type="password"
            value="<?php echo esc_attr($aistudio_api_key); ?>"
            name="polytranslate_ai_api_options[aistudio_api_key]"
            id="polytranslate_aistudio_api_key"
            class="required regular-text">
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://aistudio.google.com/apikey"><?php esc_html_e('Get API Key', 'polytranslate-ai'); ?></a></span>
          <button class="button ptai-test-connections" @click.prevent="testApiConnection($event)" data-provider="AIStudio"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test Connection', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
          <p class="description"><?php esc_html_e('Your Google AI Studio API key. Create one at aistudio.google.com/apikey.', 'polytranslate-ai'); ?></p>
        </td>
      </tr>

      <tr class="section" data-section="AIStudio" style="display: none;">
        <th scope="row">
          <label for="polytranslate_aistudio_model"><?php esc_html_e('Google AI Studio Model', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input type="text" id="polytranslate_aistudio_model" name="polytranslate_ai_api_options[aistudio_model]" class="required regular-text" value="<?php echo esc_attr($aistudio_model); ?>" />
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://ai.google.dev/gemini-api/docs/models"><?php esc_html_e('View Models', 'polytranslate-ai'); ?></a></span>
          <p class="description">
            <?php esc_html_e('Enter the model ID to use for translations (for example gemini-3.5-flash-lite).', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>


      <!-- DeepL API Key Configuration -->
      <tr class="section" data-section="DeepL" style="display: none;">
        <th scope="row">
          <label for="polytranslate_deepl_api_key"><?php esc_html_e('DeepL API Key', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input
            type="password"
            value="<?php echo esc_attr($deepl_api_key); ?>"
            name="polytranslate_ai_api_options[deepl_api_key]"
            id="polytranslate_deepl_api_key"
            class="required regular-text">
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://www.deepl.com/translator"><?php esc_html_e('Get API Key', 'polytranslate-ai'); ?></a></span>
          <button class="button ptai-test-connections" @click.prevent="testApiConnection($event)" data-provider="DeepL"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test Connection', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
        </td>
      </tr>

      <!-- Google API Key Configuration -->
      <tr class="section" data-section="Google" style="display: none;">
        <th scope="row">
          <label for="polytranslate_google_api_key"><?php esc_html_e('Google Translate API Key', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input
            type="password"
            value="<?php echo esc_attr($google_api_key); ?>"
            name="polytranslate_ai_api_options[google_api_key]"
            id="polytranslate_google_api_key"
            class="required regular-text">
          <span style="margin: 5px;"><a style="text-decoration: none;" target="_blank" href="https://cloud.google.com/translate/"><?php esc_html_e('Get API Key', 'polytranslate-ai'); ?></a></span>
          <button class="button ptai-test-connections" @click.prevent="testApiConnection($event)" data-provider="Google"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Test Connection', 'polytranslate-ai'); ?></button>
          <span class="ptai-test-key-result" style="display: none;"></span>
        </td>
      </tr>

      <!-- Custom Prompt (shared by the AI engines) -->
      <tr class="section" data-section="OpenAI OpenRouter AIStudio" style="display: none;">
        <th scope="row">
          <label for="polytranslate_custom_prompt_openai"><?php esc_html_e('Custom AI Prompt', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <textarea id="polytranslate_custom_prompt_openai" name="polytranslate_ai_api_options[custom_prompt]" rows="5" class="large-text code" placeholder="<?php esc_attr_e('e.g. Always use a formal tone, keep brand names untranslated, and adapt units to the target region.', 'polytranslate-ai'); ?>"><?php echo esc_textarea($custom_prompt); ?></textarea>
          <p class="description">
            <?php esc_html_e('Optional. Extra instructions sent to the AI with every request.', 'polytranslate-ai'); ?>
          </p>
        </td>
      </tr>

    </table>

    <?php submit_button(); ?>
    <div x-cloak x-show="apiEngine === 'OpenAI' || apiEngine === 'OpenRouter' || apiEngine === 'AIStudio'" class="notice notice-warning inline" style="margin: 15px 0 0 0; padding: 12px 15px; max-width:800px">
      <p>
        <strong><?php esc_html_e('Important: Model Selection Tips', 'polytranslate-ai'); ?></strong><br>
        <?php esc_html_e('Use a fast, standard chat model for translation. Reasoning or thinking models are slower and may time out.', 'polytranslate-ai'); ?>
      </p>
      <p>
        <strong><?php esc_html_e('Shared Hosting Users', 'polytranslate-ai'); ?></strong>:
        <?php esc_html_e('If translation requests time out, switch to Google Translate or DeepL.', 'polytranslate-ai'); ?>
      </p>
    </div>

  </form>

<?php
}
