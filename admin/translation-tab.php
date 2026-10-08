<?php
if (!defined('ABSPATH')) exit;


function polytranslate_ai_translation_settings_page()
{
  // Get current settings
  $post_status = ptai_get_option('polytranslate_ai_options', 'post_status', 'publish');
  $translate_seo_meta_descriptions = ptai_get_option('polytranslate_ai_options', 'translate_seo_meta_descriptions', 1);
  $translate_seo_meta_titles = ptai_get_option('polytranslate_ai_options', 'translate_seo_meta_titles', 1);
  $enable_bulk_translation = ptai_get_option('polytranslate_ai_options', 'enable_bulk_translation', 1);
  $translate_categories = ptai_get_option('polytranslate_ai_options', 'translate_categories', 1);
  $translate_tags = ptai_get_option('polytranslate_ai_options', 'translate_tags', 1);
  $translate_custom_taxonomies = ptai_get_option('polytranslate_ai_options', 'translate_custom_taxonomies', 1);
  $translate_link_targets = ptai_get_option('polytranslate_ai_options', 'translate_link_targets', 1);
  $original_publish_date = ptai_get_option('polytranslate_ai_options', 'original_publish_date', 0);
  $original_publish_author = ptai_get_option('polytranslate_ai_options', 'original_publish_author', 0);
  $preserve_original_titles = ptai_get_option('polytranslate_ai_options', 'preserve_original_titles', 0);
  $bulk_translate_polylang_strings = ptai_get_option('polytranslate_ai_options', 'bulk_translate_polylang_strings', 1);
  $automatic_retranslation = ptai_get_option('polytranslate_ai_options', 'automatic_retranslation_detection', 1);
  $premium = ptai_fs()->can_use_premium_code__premium_only() ? true : false;
  $upgradeUrl = ptai_fs()->get_upgrade_url();
?>

  <form method="post" action="options.php" class="polytranslate-ai-settings-form">
    <?php settings_fields('polytranslate_ai_options'); ?>

    <table class="form-table">
      <!-- Translated Post Status -->
      <tr>
        <th scope="row">
          <label
            for="polytranslate_ai_post_status"><?php esc_html_e('Translated Post Status', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <select id="polytranslate_ai_post_status" name="polytranslate_ai_options[post_status]">
            <option value="publish" <?php selected($post_status, 'publish'); ?>>
              <?php esc_html_e('Publish', 'polytranslate-ai'); ?></option>
            <option value="pending" <?php selected($post_status, 'pending'); ?>>
              <?php esc_html_e('Pending Review', 'polytranslate-ai'); ?></option>
            <option value="draft" <?php selected($post_status, 'draft'); ?>>
              <?php esc_html_e('Draft', 'polytranslate-ai'); ?></option>
          </select>
          <p class="description"><?php esc_html_e('Status for newly translated posts', 'polytranslate-ai'); ?></p>
        </td>
      </tr>
      <!-- Enable Features -->
      <tr>
        <th scope="row">
          <label><?php esc_html_e('Enable Features', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <!-- Translate Categories -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_translate_categories"
                name="polytranslate_ai_options[translate_categories]" <?php checked($translate_categories, 1); ?> />
              <?php esc_html_e('Translate Categories', 'polytranslate-ai'); ?>
            </label>
          </p>
          <!-- Translate Tags -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_translate_tags"
                name="polytranslate_ai_options[translate_tags]" <?php checked($translate_tags, 1); ?> />
              <?php esc_html_e('Translate Tags', 'polytranslate-ai'); ?>
            </label>
          </p>
          <!-- Translate Custom Taxonomies -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_translate_custom_taxonomies"
                name="polytranslate_ai_options[translate_custom_taxonomies]"
                <?php checked($translate_custom_taxonomies, 1); ?> />
              <?php esc_html_e('Translate Custom Taxonomies', 'polytranslate-ai'); ?>
            </label>
          </p>
          <!-- Translate Link Targets -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_translate_link_targets"
                name="polytranslate_ai_options[translate_link_targets]" <?php checked($translate_link_targets, 1); ?> />
              <?php esc_html_e('Translate Link Targets', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle;  color: #515962;"
              title="<?php esc_html_e('Adjust links in posts so they point to the translated content', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
          </p>
          <!-- Use original publish date -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_original_publish_date"
                name="polytranslate_ai_options[original_publish_date]" <?php checked($original_publish_date, 1); ?> />
              <?php esc_html_e('Preserve Original Date', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle;  color: #515962;"
              title="<?php esc_html_e('Keep the original publish date', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
          </p>
          <!-- Use original publish author -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_original_publish_author"
                name="polytranslate_ai_options[original_publish_author]" <?php checked($original_publish_author, 1); ?> />
              <?php esc_html_e('Preserve Original Author', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle;  color: #515962;"
              title="<?php esc_html_e('Keep the original author', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
          </p>
          <!-- Preserve Original Title -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_preserve_original_titles"
                name="polytranslate_ai_options[preserve_original_titles]" <?php checked($preserve_original_titles, 1); ?> />
              <?php esc_html_e('Preserve Original Title', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('Keep the original title for translated posts, pages and terms instead of translating it. When enabled, titles are copied as-is from the original language.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
          </p>
          <!-- Enable Bulk Translation -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_enable_bulk_translation" name="polytranslate_ai_options[enable_bulk_translation]"
                <?php checked($enable_bulk_translation, 1); ?> />
              <?php esc_html_e('Bulk Translation', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('When using Bulk Translation for Categories, Tags, or Custom Taxonomies, you must translate parent terms first before translating their child terms.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>

          </p>
          <!-- Translate SEO Meta Descriptions -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_translate_seo_meta_descriptions"
                name="polytranslate_ai_options[translate_seo_meta_descriptions]"
                <?php checked($translate_seo_meta_descriptions, 1); ?> />
              <?php esc_html_e('SEO Meta Descriptions Translation', 'polytranslate-ai'); ?>
            </label>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to Unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <!-- Translate SEO Meta Titles -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_translate_seo_meta_titles"
                name="polytranslate_ai_options[translate_seo_meta_titles]"
                <?php checked($translate_seo_meta_titles, 1); ?> />
              <?php esc_html_e('SEO Meta Titles Translation', 'polytranslate-ai'); ?>
            </label>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to Unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <!-- Polylang Strings Bulk Translation -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_bulk_translate_polylang_strings"
                name="polytranslate_ai_options[bulk_translate_polylang_strings]"
                <?php checked($bulk_translate_polylang_strings, 1); ?> />
              <?php esc_html_e('Polylang Strings Bulk Translation', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('When enabled, you can bulk translate Polylang strings from the Translatable Strings tab.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to Unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <!-- Automatic Retranslation Detection -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_automatic_retranslation_detection"
                name="polytranslate_ai_options[automatic_retranslation_detection]"
                <?php checked($automatic_retranslation, 1); ?> />
              <?php esc_html_e('Automatic Retranslation Detection', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('When the original content is updated, PolyTranslate AI will automatically flag existing translations as outdated and show an update icon next to them in the post list, so you know exactly which translations need refreshing.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to Unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
        </td>
      </tr>

    </table>
    <?php submit_button(); ?>
    <div class="notice notice-warning inline" style="margin: 15px 0 0 0; padding: 12px 15px; max-width:800px">
      <p>
        <strong><?php esc_html_e('⚠️ Important: Automatic Retranslation Detection Option', 'polytranslate-ai'); ?></strong><br><br>
        <?php esc_html_e('This only tracks changes made while this option is enabled. If you disable it and re-enable it later, or if a translation was created before this feature existed, it won\'t automatically appear as outdated. To force it to show as needing an update, edit and save the original post: changing the title only updates the title, changing the content only updates the content, and so on for excerpt and tracked custom fields, each is tracked separately.', 'polytranslate-ai'); ?>
        <br>
        <?php esc_html_e('Custom fields are only tracked if they\'re selected under ', 'polytranslate-ai'); ?>
        <strong><?php esc_html_e('Advanced Settings → Translatable Meta Fields', 'polytranslate-ai'); ?></strong>
        <?php esc_html_e(', any custom field not selected there will not trigger the update icon, even if it changes.', 'polytranslate-ai'); ?>
      </p>
    </div>
  </form>
<?php
}
