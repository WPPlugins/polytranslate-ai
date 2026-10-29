<?php
if (!defined('ABSPATH')) exit;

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

  foreach ($posts as $post_id) {
    $meta = get_post_meta($post_id);
    $keys = array_merge($keys, array_keys($meta));
  }

  $keys = array_unique($keys);

  // Common prefixes and keys to exclude
  $excluded_prefixes = ['_wp_', '_edit_', '_menu_item_', '_yoast_', '_aioseo_', '_seopress_', '_genesis_', '_elementor_', '_wpb_', '_bbp_', '_wpml_'];

  $excluded_keys = [
    '_thumbnail_id',
    '_wp_page_template',
    '_wp_attached_file',
    '_wp_attachment_metadata',
    '_yoast_wpseo_metadesc',
    'rank_math_description',
    'rank_math_title',
    '_aioseo_description',
    '_seopress_titles_desc',
    '_genesis_description'
  ];

  return array_filter($keys, function ($key) use ($excluded_prefixes, $excluded_keys) {
    // Skip keys that start with excluded prefixes
    foreach ($excluded_prefixes as $prefix) {
      if (strpos($key, $prefix) === 0) {
        return false;
      }
    }

    // Skip specific excluded keys
    return !in_array($key, $excluded_keys, true);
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

  foreach ($terms as $term_id) {
    $meta = get_term_meta($term_id);
    $keys = array_merge($keys, array_keys($meta));
  }

  $keys = array_unique($keys);

  // Common prefixes and keys to exclude for taxonomies
  $excluded_prefixes = ['_wp_', '_yoast_', '_aioseo_', '_seopress_', '_genesis_'];

  $excluded_keys = [
    'order',
    'count',
    'term_order',
    'product_count_product_cat',
    '_yoast_wpseo_metadesc',
    'rank_math_description',
    'rank_math_title',
    '_aioseo_description',
    '_seopress_titles_desc',
    '_genesis_description'
  ];

  return array_filter($keys, function ($key) use ($excluded_prefixes, $excluded_keys) {
    // Skip keys that start with excluded prefixes
    foreach ($excluded_prefixes as $prefix) {
      if (strpos($key, $prefix) === 0) {
        return false;
      }
    }

    // Skip specific excluded keys
    return !in_array($key, $excluded_keys, true);
  });
}

function ptai_should_skip_meta_key($meta_key)
{
  $exact = [
    '_edit_lock',
    '_edit_last',
    '_thumbnail_id',
    '_wp_old_slug',
    '_icl_lang_duplicate_of',
    '_polylang_translation',
    '_pll_language',
    '_pll_trid',
    '_ptai_outdated_fields',
    '_seopress_robots_primary_cat',
    '_yoast_wpseo_content_score',
    '_yoast_wpseo_seo_title_score',
    '_yoast_wpseo_meta_description_score',
    '_yoast_wpseo_inclusive_language_score',
    '_yoast_wpseo_estimated-reading-time-minutes',
    'rank_math_seo_score',
    'rank_math_contentai_score',
    'rank_math_internal_links_processed'
  ];

  if (in_array($meta_key, $exact, true)) {
    return true;
  }

  foreach (['_ptai_', '_yoast_wpseo_primary_', 'rank_math_primary_'] as $prefix) {
    if (0 === strpos($meta_key, $prefix)) {
      return true;
    }
  }

  return false;
}
