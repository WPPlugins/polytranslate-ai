<?php
if (!defined('ABSPATH')) exit;

// Render the settings page
function polytranslate_ai_advanced_page()
{
  $args       = ['public' => true];
  $post_types = get_post_types($args, 'objects');
  $taxonomies = get_taxonomies($args, 'objects');
  $post_meta_behavior = ptai_get_option('polytranslate_ai_advanced_options', 'meta_field_behavior_post_types', []);
  $taxonomy_meta_behavior = ptai_get_option('polytranslate_ai_advanced_options', 'meta_field_behavior_taxonomies', []);
  $show_meta_fields = ptai_get_option('polytranslate_ai_advanced_options', 'show_meta_fields', 0);
  $items_to_scan = ptai_get_option('polytranslate_ai_advanced_options', 'items_to_scan', 100);
  $premium = ptai_fs()->can_use_premium_code__premium_only() ? true : false;
  $upgradeUrl = ptai_fs()->get_upgrade_url();
  $behavior_options = [
    'default' => __('Default', 'polytranslate-ai'),
    'sync' => __('Sync', 'polytranslate-ai'),
    'copy_once' => __('Copy once', 'polytranslate-ai'),
    'dont_copy' => __("Don't copy", 'polytranslate-ai'),
    'translate' => __('Translate', 'polytranslate-ai'),
  ];

  // Numeric prefix keeps the behavior controls sorting in menu order.
  $behavior_sort_values = [];
  $behavior_sort_index = 0;
  foreach ($behavior_options as $behavior_value => $behavior_label) {
    $behavior_sort_values[$behavior_value] = sprintf('%02d %s', $behavior_sort_index, $behavior_label);
    $behavior_sort_index++;
  }

  // Render the bulk controls for one table. The exception is compared with the
  // radio that is currently selected in each row, so it keeps every row the
  // user sees as one of the selected behaviors. The exception is a custom
  // multi-select so the user can keep more than one behavior in one pass.
  $render_bulk_toolbar = function ($table_id) use ($behavior_options, $premium) {
    $target_id = $table_id . '-bulk-target';
    $exception_id = $table_id . '-bulk-exception';
    $exception_label_id = $exception_id . '-label';
    $exception_value_id = $exception_id . '-value';
    $exception_menu_id = $exception_id . '-menu';
    $apply_id = $table_id . '-bulk-apply';
?>
    <div class="ptai-bulk-apply" data-table="#<?php echo esc_attr($table_id); ?>">
      <div class="ptai-bulk-apply-main">
        <div class="ptai-bulk-apply-intro">
          <span class="ptai-bulk-apply-icon" aria-hidden="true">
            <span class="dashicons dashicons-update"></span>
          </span>
          <div>
            <strong class="ptai-bulk-apply-title"><?php esc_html_e('Bulk apply', 'polytranslate-ai'); ?></strong>
            <p class="ptai-bulk-apply-subtitle"><?php esc_html_e('Set every field in this table at once.', 'polytranslate-ai'); ?></p>
          </div>
        </div>

        <div class="ptai-bulk-apply-controls">
          <div class="ptai-bulk-field">
            <label for="<?php echo esc_attr($target_id); ?>"><?php esc_html_e('Set all fields to', 'polytranslate-ai'); ?></label>
            <div class="ptai-bulk-select">
              <select id="<?php echo esc_attr($target_id); ?>" class="ptai-bulk-target">
                <option value=""><?php esc_html_e('Choose behavior', 'polytranslate-ai'); ?></option>
                <?php foreach ($behavior_options as $behavior_value => $behavior_label): ?>
                  <option value="<?php echo esc_attr($behavior_value); ?>" <?php disabled('translate' === $behavior_value && !$premium); ?>>
                    <?php echo esc_html($behavior_label); ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
            </div>
          </div>

          <div class="ptai-bulk-field">
            <span class="ptai-bulk-field-label" id="<?php echo esc_attr($exception_label_id); ?>"><?php esc_html_e('Except fields currently set to', 'polytranslate-ai'); ?></span>
            <div class="ptai-multiselect" id="<?php echo esc_attr($exception_id); ?>" data-placeholder="<?php echo esc_attr__('No exceptions', 'polytranslate-ai'); ?>">
              <button type="button" class="ptai-multiselect-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="<?php echo esc_attr($exception_menu_id); ?>" aria-labelledby="<?php echo esc_attr($exception_label_id . ' ' . $exception_value_id); ?>">
                <span class="ptai-multiselect-value" id="<?php echo esc_attr($exception_value_id); ?>"><?php esc_html_e('No exceptions', 'polytranslate-ai'); ?></span>
                <span class="ptai-multiselect-count" hidden></span>
                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
              </button>
              <div class="ptai-multiselect-menu" id="<?php echo esc_attr($exception_menu_id); ?>" hidden>
                <?php foreach ($behavior_options as $behavior_value => $behavior_label): ?>
                  <label class="ptai-multiselect-option">
                    <input type="checkbox" value="<?php echo esc_attr($behavior_value); ?>" />
                    <span><?php echo esc_html($behavior_label); ?></span>
                  </label>
                <?php endforeach; ?>
                <div class="ptai-multiselect-footer">
                  <button type="button" class="ptai-multiselect-clear"><?php esc_html_e('Clear', 'polytranslate-ai'); ?></button>
                </div>
              </div>
            </div>
          </div>

          <button type="button" class="button button-primary ptai-bulk-apply-button" id="<?php echo esc_attr($apply_id); ?>" disabled>
            <?php esc_html_e('Apply to table', 'polytranslate-ai'); ?>
          </button>
        </div>
      </div>

      <div class="ptai-bulk-apply-footer">
        <p class="ptai-bulk-apply-note"><?php esc_html_e('Applies to every row, including rows hidden by search. Click Save Changes to keep them.', 'polytranslate-ai'); ?></p>
        <span class="ptai-bulk-apply-status" role="status" aria-live="polite"></span>
      </div>
    </div>
<?php
  };
?>
  <?php if (!$premium): ?>
    <div x-cloak x-show="tab === 'advanced'" class="ptai-pro-feature-notice notice notice-warning">
      <p><strong><?php esc_html_e('Pro Feature Notice:', 'polytranslate-ai'); ?></strong>
        <?php esc_html_e('AI custom field translation is Pro. Translate is disabled in Free; Sync and copy options still work.', 'polytranslate-ai'); ?>
        <a href="<?php echo esc_url($upgradeUrl); ?>" class="button button-secondary" style="margin-left: 10px;">
          <?php esc_html_e('Upgrade to Pro', 'polytranslate-ai'); ?>
        </a>
      </p>
    </div>
  <?php endif; ?>
  <div x-cloak x-show="tab === 'advanced'" class="notice notice-info inline">
    <p><?php esc_html_e('For full control, turn off Custom Fields synchronization in Polylang, then use Sync below.', 'polytranslate-ai'); ?></p>
  </div>
  <h2><?php esc_html_e('Custom Fields Translation & Sync', 'polytranslate-ai'); ?></h2>
  <ul class="ul-disc">
    <li><?php esc_html_e('Default: uses the normal copy behavior for the field.', 'polytranslate-ai'); ?></li>
    <li><?php esc_html_e('Sync: copies the field and keeps it synchronized with Polylang.', 'polytranslate-ai'); ?></li>
    <li><?php esc_html_e('Copy once: copies the field once, then leaves it independent.', 'polytranslate-ai'); ?></li>
    <li><?php esc_html_e("Don't copy: never copies the field to translations.", 'polytranslate-ai'); ?></li>
    <li><?php esc_html_e('Translate: copies the field once, then translates it with AI (Pro).', 'polytranslate-ai'); ?></li>
  </ul>

  <form method="post" action="options.php" class="polytranslate-ai-advanced-form">
    <?php
    settings_fields('polytranslate_ai_advanced_options');
    ?>

    <!-- Enable Show Meta Fields Translation -->
    <table class="form-table">
      <tr>
        <th scope="row">
          <label><?php esc_html_e('Advanced Settings', 'polytranslate-ai'); ?></label>
        </th>
        <td>
          <p>
            <label>
              <input type="checkbox" class="checkbox-toggle-switch" id="polytranslate_ai_show_meta_fields" name="polytranslate_ai_advanced_options[show_meta_fields]" <?php checked($show_meta_fields, 1); ?> />
              <?php esc_html_e('Show Meta Fields', 'polytranslate-ai'); ?>
            </label>
          </p>
          <p class="description"><?php esc_html_e('Adds a Meta Fields panel to each list row for inspection only. It does not add columns or change copy/translation settings.', 'polytranslate-ai'); ?></p>
          <p>
            <label>
              <input style="max-width: 70px;" type="number" id="polytranslate_ai_items_to_scan" name="polytranslate_ai_advanced_options[items_to_scan]" min="10" step="10" value="<?php echo esc_attr($items_to_scan); ?>" />
              <?php esc_html_e('Items to Scan', 'polytranslate-ai'); ?>
            </label>
          </p>
          <p class="description"><?php esc_html_e('How many recent items of each type to check for custom fields. Set it to at least your largest post type or taxonomy count. It affects this page only, not site speed.', 'polytranslate-ai'); ?></p>
        </td>
      </tr>
    </table>
    <?php submit_button(); ?>

    <!-- Post Types Meta Fields Section -->
    <h3><?php esc_html_e('Post Type Meta Fields', 'polytranslate-ai'); ?></h3>
    <input type="search" style="max-width: fit-content;" id="polytranslate-ai-posts-meta-fields-search" data-column="0,1" placeholder="<?php esc_attr_e('Search', 'polytranslate-ai'); ?>">
    <?php $render_bulk_toolbar('polytranslate-ai-posts-meta-fields-table'); ?>
    <div style="max-height:400px; overflow-y:auto; border:1px solid #ccd0d4; width:100%; margin:20px 0; visibility:hidden;" class="polytranslate-ai-table-wrapper">
      <table id="polytranslate-ai-posts-meta-fields-table" class="form-table wp-list-table widefat fixed striped" style="margin: 0;">
        <thead>
          <tr>
            <th class="group-text"><?php esc_html_e('Post Type', 'polytranslate-ai'); ?></th>
            <th class="group-false"><?php esc_html_e('Meta Field', 'polytranslate-ai'); ?></th>
            <th class="filter-false sorter-behavior group-text ptai-behavior-cell"><?php esc_html_e('Behavior', 'polytranslate-ai'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($post_types as $post_type_obj):
            $meta_keys = ptai_get_meta_keys_for_cpt($post_type_obj->name, $items_to_scan);
            if (!empty($meta_keys)):
              foreach ($meta_keys as $key):
                $behavior = isset($post_meta_behavior[$post_type_obj->name][$key])
                  ? $post_meta_behavior[$post_type_obj->name][$key]
                  : 'default';
                if (!in_array($behavior, ['sync', 'copy_once', 'dont_copy', 'translate'], true)) {
                  $behavior = 'default';
                }
          ?>
                <tr>
                  <td><?php echo esc_html($post_type_obj->name); ?></td>
                  <td><?php echo esc_html($key); ?></td>
                  <td class="ptai-behavior-cell">
                    <?php // The wrapper carries the sort label so tablesorter never reads the radio inputs. ?>
                    <div class="ptai-behavior-segments" role="radiogroup"
                      data-sort-value="<?php echo esc_attr($behavior_sort_values[$behavior]); ?>"
                      aria-label="<?php echo esc_attr(sprintf(/* translators: %s: meta field name. */ __('Behavior for %s', 'polytranslate-ai'), $key)); ?>">
                      <?php // Put the Pro tooltip on the label; disabled inputs do not show native tooltips reliably. ?>
                      <?php foreach ($behavior_options as $behavior_value => $behavior_label): ?>
                        <label<?php if ('translate' === $behavior_value && !$premium): ?> title="<?php echo esc_attr__('Requires Pro', 'polytranslate-ai'); ?>"<?php endif; ?>>
                          <input type="radio"
                            name="polytranslate_ai_advanced_options[meta_field_behavior_post_types][<?php echo esc_attr($post_type_obj->name); ?>][<?php echo esc_attr($key); ?>]"
                            value="<?php echo esc_attr($behavior_value); ?>"
                            data-sort="<?php echo esc_attr($behavior_sort_values[$behavior_value]); ?>"
                            <?php if ('translate' === $behavior_value && !$premium): ?>
                              disabled
                            <?php endif; ?>
                            <?php checked($behavior, $behavior_value); ?>>
                          <span><?php echo esc_html($behavior_label); ?></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  </td>
                </tr>
          <?php endforeach;
            endif;
          endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php submit_button(); ?>

    <!-- Taxonomies Meta Fields Section -->
    <h3><?php esc_html_e('Taxonomy Meta Fields', 'polytranslate-ai'); ?></h3>
    <input type="search" style="max-width: fit-content;" id="polytranslate-ai-taxonomies-meta-fields-search" data-column="0,1" placeholder="<?php esc_attr_e('Search', 'polytranslate-ai'); ?>">
    <?php $render_bulk_toolbar('polytranslate-ai-taxonomies-meta-fields-table'); ?>
    <div style="max-height:400px; overflow-y:auto; border:1px solid #ccd0d4; width:100%; margin:20px 0; visibility:hidden;" class="polytranslate-ai-table-wrapper">
      <table id="polytranslate-ai-taxonomies-meta-fields-table" class="form-table wp-list-table widefat fixed striped" style="margin: 0;">
        <thead>
          <tr>
            <th class="group-text"><?php esc_html_e('Taxonomy Type', 'polytranslate-ai'); ?></th>
            <th class="group-false"><?php esc_html_e('Meta Field', 'polytranslate-ai'); ?></th>
            <th class="filter-false sorter-behavior group-text ptai-behavior-cell"><?php esc_html_e('Behavior', 'polytranslate-ai'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($taxonomies as $taxonomy_obj):
            $meta_keys = ptai_get_meta_keys_for_taxonomy($taxonomy_obj->name, $items_to_scan);
            if (!empty($meta_keys)):
              foreach ($meta_keys as $key):
                $behavior = isset($taxonomy_meta_behavior[$taxonomy_obj->name][$key])
                  ? $taxonomy_meta_behavior[$taxonomy_obj->name][$key]
                  : 'default';
                if (!in_array($behavior, ['sync', 'copy_once', 'dont_copy', 'translate'], true)) {
                  $behavior = 'default';
                }
          ?>
                <tr>
                  <td><?php echo esc_html($taxonomy_obj->name); ?></td>
                  <td><?php echo esc_html($key); ?></td>
                  <td class="ptai-behavior-cell">
                    <?php // The wrapper carries the sort label so tablesorter never reads the radio inputs. ?>
                    <div class="ptai-behavior-segments" role="radiogroup"
                      data-sort-value="<?php echo esc_attr($behavior_sort_values[$behavior]); ?>"
                      aria-label="<?php echo esc_attr(sprintf(/* translators: %s: meta field name. */ __('Behavior for %s', 'polytranslate-ai'), $key)); ?>">
                      <?php // Put the Pro tooltip on the label; disabled inputs do not show native tooltips reliably. ?>
                      <?php foreach ($behavior_options as $behavior_value => $behavior_label): ?>
                        <label<?php if ('translate' === $behavior_value && !$premium): ?> title="<?php echo esc_attr__('Requires Pro', 'polytranslate-ai'); ?>"<?php endif; ?>>
                          <input type="radio"
                            name="polytranslate_ai_advanced_options[meta_field_behavior_taxonomies][<?php echo esc_attr($taxonomy_obj->name); ?>][<?php echo esc_attr($key); ?>]"
                            value="<?php echo esc_attr($behavior_value); ?>"
                            data-sort="<?php echo esc_attr($behavior_sort_values[$behavior_value]); ?>"
                            <?php if ('translate' === $behavior_value && !$premium): ?>
                              disabled
                            <?php endif; ?>
                            <?php checked($behavior, $behavior_value); ?>>
                          <span><?php echo esc_html($behavior_label); ?></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  </td>
                </tr>
          <?php endforeach;
            endif;
          endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php submit_button(); ?>
  </form>
<?php
}
