<?php
if (!defined('ABSPATH')) {
  exit;
}

/**
 * One-time migration from the legacy translatable_meta_* lists to the unified
 * meta_field_behavior_* maps.
 *
 * SAFE TO DELETE once every site has schema = 2. The runtime code reads only
 * the behavior maps, so removing this file after the migration has no effect.
 */

function ptai_maybe_migrate_advanced_options()
{
  $option_name = 'polytranslate_ai_advanced_options';
  $option = get_option($option_name, null);

  if (!is_array($option)) {
    return;
  }

  if (isset($option['schema']) && 2 === (int) $option['schema']) {
    return;
  }

  $migrations = [
    'translatable_meta_post_types' => 'meta_field_behavior_post_types',
    'translatable_meta_taxonomies' => 'meta_field_behavior_taxonomies',
  ];

  foreach ($migrations as $legacy_key => $behavior_key) {
    $legacy_list = isset($option[$legacy_key]) && is_array($option[$legacy_key])
      ? $option[$legacy_key]
      : [];
    $behavior_map = isset($option[$behavior_key]) && is_array($option[$behavior_key])
      ? $option[$behavior_key]
      : [];

    foreach ($legacy_list as $object_type => $meta_keys) {
      if (!is_array($meta_keys)) {
        continue;
      }

      foreach ($meta_keys as $meta_key) {
        // An explicit behavior already stored wins over the legacy list.
        if (!isset($behavior_map[$object_type][$meta_key])) {
          $behavior_map[$object_type][$meta_key] = 'translate';
        }
      }
    }

    $option[$behavior_key] = $behavior_map;
    unset($option[$legacy_key]);
  }

  $option['schema'] = 2;

  // The sanitizer sees schema = 2 and treats this as a complete state.
  update_option($option_name, $option);
}
add_action('plugins_loaded', 'ptai_maybe_migrate_advanced_options');
