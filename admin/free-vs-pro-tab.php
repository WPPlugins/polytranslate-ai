<?php
if (!defined('ABSPATH')) exit;

function polytranslate_ai_free_vs_pro_page()
{
  $is_premium = ptai_fs()->can_use_premium_code__premium_only();

  if ($is_premium) { ?>
    <div class="polytranslate-ai-free-vs-pro">
      <div class="ptai-compare-intro">
        <p>✅ <?php esc_html_e('You are using the Pro version. All features are unlocked.', 'polytranslate-ai'); ?></p>
      </div>
    </div>
  <?php return;
  }

  $upgrade_url = ptai_fs()->get_upgrade_url();

  $free_features = [
    __('Posts & Pages Translation', 'polytranslate-ai'),
    __('Custom Post Types Translation', 'polytranslate-ai'),
    __('WooCommerce Products & Variable Products Translation', 'polytranslate-ai'),
    __('WooCommerce Categories, Tags, Attributes & Brands', 'polytranslate-ai'),
    __('Categories, Tags & Custom Taxonomies Translation', 'polytranslate-ai'),
    __('Gutenberg Block Content Translation', 'polytranslate-ai'),
    __('Update Internal Links in Translations', 'polytranslate-ai'),
    __('Menu Sync', 'polytranslate-ai'),
    __('Preserve Original Publish Date', 'polytranslate-ai'),
    __('Preserve Original Author', 'polytranslate-ai'),
    __('Register Polylang Strings', 'polytranslate-ai'),
    __('Unlimited Translations', 'polytranslate-ai'),
    __('Multiple AI Services (OpenAI, DeepL, Google, OpenRouter, Google AI Studio)', 'polytranslate-ai'),
    __('Language Auto-Detection', 'polytranslate-ai'),
  ];

  $pro_features = [
    __('AI Bulk Translation', 'polytranslate-ai'),
    __('Bulk AI Translation of Polylang Strings', 'polytranslate-ai'),
    __('AI Custom Fields Translation (ACF, Meta Box, etc.)', 'polytranslate-ai'),
    __('AI SEO Meta Translation', 'polytranslate-ai'),
    __('Elementor Pages, Pro Templates & Atomic Widgets Translation', 'polytranslate-ai'),
    __('Slug Translation Options (translate or keep the original slug)', 'polytranslate-ai'),
    __('Automatic Retranslation Detection', 'polytranslate-ai'),
    __('Priority Support', 'polytranslate-ai'),
    
  ];
  ?>
  <div class="polytranslate-ai-free-vs-pro">
    <div class="ptai-compare-intro">
      <div class="ptai-compare-header">
        <h2 class="ptai-compare-title"><?php esc_html_e('Free vs Pro Comparison', 'polytranslate-ai'); ?></h2>
        <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-primary button-large">
          <?php esc_html_e('Upgrade to Pro ➜', 'polytranslate-ai'); ?>
        </a>
      </div>
      <p class="description"><?php esc_html_e('Compare the features to find the best option for your website.', 'polytranslate-ai'); ?></p>
      <p class="description"><?php esc_html_e('Free includes unlimited translations from the content list. Pro adds bulk translation, automatic retranslation, ACF/Meta Box custom fields, SEO meta, and Elementor support.', 'polytranslate-ai'); ?></p>
    </div>

    <table class="wp-list-table widefat fixed striped">
      <thead>
        <tr>
          <th scope="col"><?php esc_html_e('Feature', 'polytranslate-ai'); ?></th>
          <th scope="col" class="ptai-compare-col"><?php esc_html_e('Free', 'polytranslate-ai'); ?></th>
          <th scope="col" class="ptai-compare-col"><?php esc_html_e('Pro', 'polytranslate-ai'); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($free_features as $feature) : ?>
          <tr>
            <td><?php echo esc_html($feature); ?></td>
            <td class="ptai-compare-col">
              <span class="dashicons dashicons-yes-alt ptai-compare-yes" aria-hidden="true"></span>
              <span class="screen-reader-text"><?php esc_html_e('Included', 'polytranslate-ai'); ?></span>
            </td>
            <td class="ptai-compare-col">
              <span class="dashicons dashicons-yes-alt ptai-compare-yes" aria-hidden="true"></span>
              <span class="screen-reader-text"><?php esc_html_e('Included', 'polytranslate-ai'); ?></span>
            </td>
          </tr>
        <?php endforeach; ?>

        <?php foreach ($pro_features as $feature) : ?>
          <tr>
            <td><?php echo esc_html($feature); ?></td>
            <td class="ptai-compare-col">
              <span class="dashicons dashicons-minus ptai-compare-no" aria-hidden="true"></span>
              <span class="screen-reader-text"><?php esc_html_e('Not included', 'polytranslate-ai'); ?></span>
            </td>
            <td class="ptai-compare-col">
              <span class="dashicons dashicons-yes-alt ptai-compare-yes" aria-hidden="true"></span>
              <span class="screen-reader-text"><?php esc_html_e('Included', 'polytranslate-ai'); ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php }
