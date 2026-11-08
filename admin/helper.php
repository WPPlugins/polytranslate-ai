<?php
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/meta-exclusions.php';

// returns array of translated categories
function ptai_categories_relations($id, $targetLang, $postType = 'post')
{
  $catLang = [];

  if ($postType != 'post' && $postType != 'page') { // for custom post types
    $taxonomies_obj = get_object_taxonomies($postType);

    foreach ($taxonomies_obj as $tax) {
      $term_all =  wp_get_post_terms($id, $tax, ['fields' => 'ids']);
      foreach ($term_all as $term) {
        $translations = pll_get_term_translations($term);
        if (!empty($translations)) {
          $catLang[] = $translations;
        }
      }
    }
  } else {
    foreach (wp_get_post_categories($id) as $cat) {
      $catLang[] = pll_get_term_translations($cat);
    }
  }

  $values = array_column($catLang, $targetLang);
  return $values; //return empty array if no translations found
}


// This function is used to get the translated tags of a post
function ptai_tags_relations($id, $targetLang)
{
  $catLang = [];
  foreach (array_column(wp_get_post_tags($id), 'term_id') as $cat) {
    $catLang[] = pll_get_term_translations($cat);
  }
  $values = array_column($catLang, $targetLang);
  return $values; //return empty array if no translations found
}

// This function is used to get the translated parent categoryies
function ptai_parent_category_relations($id, $targetLang) // return parent category translated id or 0 if no parent
{
  $parent = get_term($id)->parent;
  if ($parent) {
    $parentLang = pll_get_term_translations($parent);
    if (empty($parentLang[$targetLang])) {
      return 0; // return 0 if no translation found
    } else {
      return $parentLang[$targetLang]; // return translated parent category id
    }
  } else {
    return 0; // return 0 if no parent category
  }
}

// Get a setting from the plugin options
function ptai_get_option($optionName, $key, $default = '')
{
  $options = get_option($optionName, array());
  return isset($options[$key]) ? $options[$key] : $default;
}

/**
 * Get the saved behavior choice for a meta field.
 *
 * A protected field without an explicit choice inherits the choice of its
 * non-protected sibling (for example ACF's _field inherits field). When the
 * sibling uses Translate, the protected field is returned as Copy once so its
 * structural value (for example ACF's field_... reference) is never sent to
 * the AI translator.
 */
function ptai_get_field_choice($meta_key, $object_type, $is_term = false)
{
  return ptai_resolve_field_choice($meta_key, ptai_get_field_choices($object_type, $is_term));
}

/**
 * Read the stored behavior map for one object type.
 *
 * Callers that resolve several keys for the same object type should read the
 * map once and reuse it, because this runs inside Polylang's meta write path.
 */
function ptai_get_field_choices($object_type, $is_term = false)
{
  if (empty($object_type)) {
    return [];
  }

  $option_key = $is_term ? 'meta_field_behavior_taxonomies' : 'meta_field_behavior_post_types';
  $all_choices = ptai_get_option('polytranslate_ai_advanced_options', $option_key, []);

  return is_array($all_choices) && isset($all_choices[$object_type]) && is_array($all_choices[$object_type])
    ? $all_choices[$object_type]
    : [];
}

/**
 * Resolve a choice from an already-read behavior map.
 */
function ptai_resolve_field_choice($meta_key, $choices)
{
  $allowed = ['sync', 'copy_once', 'dont_copy', 'translate'];

  if (isset($choices[$meta_key]) && in_array($choices[$meta_key], $allowed, true)) {
    return $choices[$meta_key];
  }

  if (0 === strpos($meta_key, '_')) {
    $sibling = substr($meta_key, 1);
    if ('' !== $sibling && isset($choices[$sibling]) && in_array($choices[$sibling], $allowed, true)) {
      // Translate only needs a one-time copy of the protected sibling. Sending
      // its structural value (for example ACF's field_... reference) to the AI
      // translator would corrupt the reference. Other choices, including
      // Don't copy, are inherited as-is.
      return 'translate' === $choices[$sibling] ? 'copy_once' : $choices[$sibling];
    }
  }

  return 'default';
}

/**
 * Backward-compatible check for an AI-translatable field.
 *
 * @deprecated Use ptai_get_ai_translatable_fields() for lists or
 *             ptai_get_field_choice() for a single field.
 */
function ptai_is_ai_translatable_field($meta_key, $object_type, $is_term = false)
{
  return 'translate' === ptai_get_field_choice($meta_key, $object_type, $is_term);
}

/**
 * Get the meta keys that are explicitly marked as Translate for an object type.
 *
 * This is the single source for the AI translatable list; the legacy
 * translatable_meta_* option keys are migrated into the behavior maps.
 */
function ptai_get_ai_translatable_fields($object_type, $is_term = false)
{
  if (empty($object_type)) {
    return [];
  }

  $choices = ptai_get_field_choices($object_type, $is_term);

  $fields = [];
  foreach ($choices as $meta_key => $behavior) {
    if ('translate' === $behavior) {
      $fields[] = $meta_key;
    }
  }

  return $fields;
}

/**
 * Get the effective runtime behavior for a field.
 *
 * Translate needs the AI pass plus a one-time copy, so it is mapped to Copy
 * once. All other choices (including protected-field inheritance) are used as
 * stored.
 */
function ptai_get_field_behavior($meta_key, $object_type, $is_term = false)
{
  return ptai_resolve_field_behavior($meta_key, ptai_get_field_choices($object_type, $is_term));
}

/**
 * Map a resolved choice to its effective runtime behavior.
 */
function ptai_resolve_field_behavior($meta_key, $choices)
{
  $choice = ptai_resolve_field_choice($meta_key, $choices);

  return 'translate' === $choice ? 'copy_once' : $choice;
}

/**
 * Resolve a behavior into an action for a copy context.
 */
function ptai_get_behavior_action($behavior, $context)
{
  $matrix = [
    'plugin_copy' => [
      'default' => 'copy',
      'sync' => 'copy',
      'copy_once' => 'copy',
      'dont_copy' => 'skip',
    ],
    'polylang_create' => [
      'default' => 'keep',
      'sync' => 'add',
      'copy_once' => 'add',
      'dont_copy' => 'remove',
    ],
    'polylang_sync' => [
      'default' => 'keep',
      'sync' => 'add',
      'copy_once' => 'remove',
      'dont_copy' => 'remove',
    ],
  ];

  return isset($matrix[$context][$behavior]) ? $matrix[$context][$behavior] : 'keep';
}

/**
 * Apply the user's per-field behavior choices to a list of meta keys.
 */
function ptai_apply_meta_sync_choices($meta_keys, $object_type, $is_term = false, $for_polylang = false, $sync = false)
{
  if (!is_array($meta_keys) || empty($object_type)) {
    return $meta_keys;
  }

  $context = $for_polylang ? ($sync ? 'polylang_sync' : 'polylang_create') : 'plugin_copy';
  $original = array_flip($meta_keys);
  $result = [];

  // Read the behavior map once: this runs inside Polylang's meta write path,
  // so re-reading the option per candidate key would be wasteful.
  $choices = ptai_get_field_choices($object_type, $is_term);

  if ($for_polylang) {
    // Start from the keys Polylang already offers, then add every stored
    // behavior key (and its protected sibling) so an explicit Sync/Copy once
    // choice can add a key that Polylang did not include.
    $candidates = $meta_keys;
    foreach (array_keys($choices) as $key) {
      $candidates[] = $key;
      if (0 !== strpos($key, '_')) {
        $candidates[] = '_' . $key;
      }
    }
    $candidates = array_values(array_unique($candidates));
  } else {
    $candidates = $meta_keys;
  }

  foreach ($candidates as $meta_key) {
    $behavior = ptai_resolve_field_behavior($meta_key, $choices);
    $action = ptai_get_behavior_action($behavior, $context);

    if ('keep' === $action) {
      if (isset($original[$meta_key])) {
        $result[] = $meta_key;
      }
      continue;
    }

    if ('remove' === $action || 'skip' === $action) {
      continue;
    }

    if ('add' === $action && ptai_should_skip_meta_key($meta_key)) {
      continue;
    }

    $result[] = $meta_key;
  }

  return array_values(array_unique($result));
}


// Set product type and variations for WooCommerce products
function ptai_set_product_type($productId, $newProductId)
{

  $productType = wc_get_product($productId)->get_type();
  wp_set_object_terms($newProductId, $productType, 'product_type');

  // For variable products, copy variations
  if ($productType === 'variable') {

    $source_product = wc_get_product($productId);
    $target_product = wc_get_product($newProductId);
    $target_product->set_attributes($source_product->get_attributes());
    $target_product->save();
  }
}




/**
 * Check whether a value is the protected ACF reference for a meta key.
 *
 * ACF stores a field's key in `_field_name`. Those rows only point to the
 * field definition and must not appear in the Advanced table; the public
 * `field_name` row is the one users edit.
 */
function ptai_is_acf_protected_meta_key($meta_key, $meta_value)
{
  if (!function_exists('acf_get_field') || 0 !== strpos($meta_key, '_') || !is_string($meta_value)) {
    return false;
  }

  $field = acf_get_field($meta_value);

  return $field && isset($field['name']) && $field['name'] === substr($meta_key, 1);
}

/**
 * Collect meta keys for posts and custom post types
 */
function ptai_get_meta_keys_for_cpt($post_type, $limit = 50)
{
  $posts = get_posts([
    'post_type'      => $post_type,
    'posts_per_page' => $limit,
    'fields'         => 'ids',
  ]);

  $keys = [];
  $acf_protected = [];

  foreach ($posts as $post_id) {
    $meta = get_post_meta($post_id);
    $keys = array_merge($keys, array_keys($meta));

    foreach ($meta as $key => $values) {
      if (0 === strpos($key, '_')) {
        $acf_protected[$key] = ($acf_protected[$key] ?? true)
          && !array_filter($values, function ($value) use ($key) {
            return !ptai_is_acf_protected_meta_key($key, $value);
          });
      }
    }
  }

  $keys = array_unique($keys);

  // Drop ACF's protected `_field_name` references; the public row remains.
  $keys = array_diff($keys, array_keys(array_filter($acf_protected)));

  return array_filter($keys, function ($key) {
    return !ptai_is_hidden_meta_key($key, 'post');
  });
}

/**
 * Collect meta keys for taxonomies
 */
function ptai_get_meta_keys_for_taxonomy($taxonomy, $limit = 50)
{
  $terms = get_terms([
    'taxonomy'   => $taxonomy,
    'hide_empty' => false,
    'number'     => $limit,
    'fields'     => 'ids',
  ]);

  if (is_wp_error($terms)) {
    return [];
  }

  $keys = [];
  $acf_protected = [];

  foreach ($terms as $term_id) {
    $meta = get_term_meta($term_id);
    $keys = array_merge($keys, array_keys($meta));

    foreach ($meta as $key => $values) {
      if (0 === strpos($key, '_')) {
        $acf_protected[$key] = ($acf_protected[$key] ?? true)
          && !array_filter($values, function ($value) use ($key) {
            return !ptai_is_acf_protected_meta_key($key, $value);
          });
      }
    }
  }

  $keys = array_unique($keys);

  // Drop ACF's protected `_field_name` references; the public row remains.
  $keys = array_diff($keys, array_keys(array_filter($acf_protected)));

  return array_filter($keys, function ($key) {
    return !ptai_is_hidden_meta_key($key, 'term');
  });
}
