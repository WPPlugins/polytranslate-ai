<?php
if (!defined('ABSPATH')) exit;


function polytranslate_ai_translation_settings_page()
{
  // Get current settings
  $post_status = ptai_get_option('polytranslate_ai_options', 'post_status');
  $translate_seo_meta_descriptions = ptai_get_option('polytranslate_ai_options', 'translate_seo_meta_descriptions');
  $translate_seo_meta_titles = ptai_get_option('polytranslate_ai_options', 'translate_seo_meta_titles');
  $enable_bulk_translation = ptai_get_option('polytranslate_ai_options', 'enable_bulk_translation');
  $translate_categories = ptai_get_option('polytranslate_ai_options', 'translate_categories');
  $translate_tags = ptai_get_option('polytranslate_ai_options', 'translate_tags');
  $translate_custom_taxonomies = ptai_get_option('polytranslate_ai_options', 'translate_custom_taxonomies');
  $translate_link_targets = ptai_get_option('polytranslate_ai_options', 'translate_link_targets');
  $original_publish_date = ptai_get_option('polytranslate_ai_options', 'original_publish_date');
  $original_publish_author = ptai_get_option('polytranslate_ai_options', 'original_publish_author');
  $preserve_original_titles = ptai_get_option('polytranslate_ai_options', 'preserve_original_titles');
  $bulk_translate_polylang_strings = ptai_get_option('polytranslate_ai_options', 'bulk_translate_polylang_strings');
  $automatic_retranslation = ptai_get_option('polytranslate_ai_options', 'automatic_retranslation_detection');
  $slugMode = ptai_slug_mode();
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
            for="polytranslate_ai_post_status"><?php esc_html_e('Translation Status', 'polytranslate-ai'); ?></label>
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
          <p class="description"><?php esc_html_e('Status for newly translated posts, pages, and custom post types.', 'polytranslate-ai'); ?></p>
        </td>
      </tr>
      <!-- Enable Features -->
      <tr>
        <th scope="row">
          <label><?php esc_html_e('Translation Features', 'polytranslate-ai'); ?></label>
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
              <?php esc_html_e('Update Internal Links in Translations', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle;  color: #515962;"
              title="<?php esc_html_e('Update internal links in translated content to point to the translated pages.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
          </p>
          <!-- Use original publish date -->
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_original_publish_date"
                name="polytranslate_ai_options[original_publish_date]" <?php checked($original_publish_date, 1); ?> />
              <?php esc_html_e('Preserve Original Publish Date', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle;  color: #515962;"
              title="<?php esc_html_e('Keep the original publish date on translations.', 'polytranslate-ai'); ?>"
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
              title="<?php esc_html_e('Keep the original author on translations.', 'polytranslate-ai'); ?>"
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
              <?php esc_html_e('AI Bulk Translation', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('When using AI Bulk Translation for Categories, Tags, or Custom Taxonomies, you must translate parent terms first before translating their child terms.', 'polytranslate-ai'); ?>"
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
              <?php esc_html_e('AI Translation of SEO Meta Descriptions', 'polytranslate-ai'); ?>
            </label>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <!-- Translate SEO Meta Titles -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_translate_seo_meta_titles"
                name="polytranslate_ai_options[translate_seo_meta_titles]"
                <?php checked($translate_seo_meta_titles, 1); ?> />
              <?php esc_html_e('AI Translation of SEO Meta Titles', 'polytranslate-ai'); ?>
            </label>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <!-- Polylang Strings Bulk Translation -->
          <p>
            <label>
              <input <?php if (!$premium) echo 'disabled'; ?> type="checkbox" class="checkbox-toggle-switch"
                id="polytranslate_ai_bulk_translate_polylang_strings"
                name="polytranslate_ai_options[bulk_translate_polylang_strings]"
                <?php checked($bulk_translate_polylang_strings, 1); ?> />
              <?php esc_html_e('Bulk AI Translation of Polylang Strings', 'polytranslate-ai'); ?>
            </label>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php esc_html_e('When enabled, you can bulk translate Polylang strings from the Register Strings tab.', 'polytranslate-ai'); ?>"
              class="dashicons dashicons-info"></span>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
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
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
          <p class="ptai-slug-mode">
            <?php esc_html_e('Slug Translation', 'polytranslate-ai'); ?>
            <span style="vertical-align: middle; color: #515962;"
              title="<?php echo esc_attr(implode("\n", [
                __('The slug is the post name in its URL.', 'polytranslate-ai'),
                __('Example: "Our Summer Sale Starts Today" (summer-sale) in French:', 'polytranslate-ai'),
                __('Use Translated Title: nos-soldes-dete-commencent-aujourdhui', 'polytranslate-ai'),
                __('Translate Original Slug: soldes-dete', 'polytranslate-ai'),
                __('Keep Original Slug: summer-sale', 'polytranslate-ai'),
              ])); ?>" class="dashicons dashicons-info"></span>
            <span class="ptai-behavior-segments" role="radiogroup" aria-label="<?php echo esc_attr__('Slug Translation', 'polytranslate-ai'); ?>">
              <?php
              $slugOptions = [
                'title' => __('Use Translated Title', 'polytranslate-ai'),
                'translate' => __('Translate Original Slug', 'polytranslate-ai'),
                'keep' => __('Keep Original Slug', 'polytranslate-ai'),
              ];
              foreach ($slugOptions as $value => $label):
                $requiresPro = !$premium && $value !== 'title';
              ?>
                <label<?php if ($requiresPro): ?> title="<?php echo esc_attr__('Requires Pro', 'polytranslate-ai'); ?>"<?php endif; ?>>
                  <input type="radio" name="polytranslate_ai_options[slug_mode]" value="<?php echo esc_attr($value); ?>"
                    <?php checked($slugMode, $value); ?> <?php disabled($requiresPro); ?>>
                  <span><?php echo esc_html($label); ?></span>
                </label>
              <?php endforeach; ?>
            </span>
            <?php if (!$premium) echo '<a style="text-decoration: none;" href="' . esc_url($upgradeUrl) . '" title="' . esc_attr__('Upgrade to Pro to unlock', 'polytranslate-ai') . '"><span class="dashicons dashicons-lock"></span></a>'; ?>
          </p>
        </td>
      </tr>

      <tr>
        <th scope="row">
          <label for="ptai-delete-data-on-uninstall"><?php esc_html_e('Delete plugin data on uninstall', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <input type="checkbox" class="checkbox-toggle-switch" id="ptai-delete-data-on-uninstall"
            name="polytranslate_ai_options[delete_data_on_uninstall]" value="1"
            <?php checked(ptai_get_option('polytranslate_ai_options', 'delete_data_on_uninstall'), 1); ?> />
          <p class="description"><?php esc_html_e('When you delete the plugin, its settings, API keys and Menu Sync settings are deleted too. Your translated content and menus are kept.', 'polytranslate-ai'); ?></p>
        </td>
      </tr>
    </table>
    <?php submit_button(); ?>
    <div class="notice notice-warning inline" style="margin: 15px 0 0 0; padding: 12px 15px; max-width:800px">
      <p>
        <strong><?php esc_html_e('⚠️ Important: Automatic Retranslation Detection Option', 'polytranslate-ai'); ?></strong><br><br>
        <?php esc_html_e('Only changes made while this option is enabled are tracked. To flag older translations, edit and save the original. Titles, content, excerpts, and custom fields are tracked separately.', 'polytranslate-ai'); ?>
        <br>
        <?php esc_html_e('Custom fields are only tracked if their behavior is set to ', 'polytranslate-ai'); ?>
        <strong><?php esc_html_e('Translate under Advanced Settings → Custom Fields Translation & Sync', 'polytranslate-ai'); ?></strong>.
        <?php esc_html_e("Fields set to Sync, Copy once, or Don't copy are not tracked.", 'polytranslate-ai'); ?>
      </p>
    </div>
  </form>
<?php
}
