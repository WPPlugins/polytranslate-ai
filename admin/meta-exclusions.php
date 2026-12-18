<?php
if (!defined('ABSPATH')) exit;

/**
 * Central registry for meta fields that PolyTranslate handles internally.
 *
 * hidden_* rules only control what appears in the Advanced settings table.
 * skip_copy_* rules are a hard block used while copying meta values; they are
 * intentionally narrower because some hidden fields (for example Elementor
 * data) must still be copied before their dedicated translation pass runs.
 */
function ptai_get_meta_exclusions()
{
  static $exclusions = null;

  if (null === $exclusions) {
    $exclusions = [
      // Post types left out of the Advanced table; their fields keep the default.
      'hidden_post_types' => [
        'elementor_library',
      ],

      // WordPress, SEO, builder and multilingual internals.
      'hidden_prefixes' => [
        '_wp_',
        '_edit_',
        '_menu_item_',
        '_yoast_',
        '_aioseo_',
        '_seopress_',
        '_genesis_',
        '_elementor_',
        '_bbp_',
        '_wpml_',
        '_ptai_',
        '_oembed_',
        '_pll_',
        '_icl_',
        '_polylang_',
        'rank_math_primary_',
      ],

      // Exact keys that should not be offered as editable fields.
      'hidden_keys' => [
        '_thumbnail_id',
        '_wp_page_template',
        '_wp_attached_file',
        '_wp_attachment_metadata',
        '_yoast_wpseo_metadesc',
        'rank_math_description',
        'rank_math_title',
        'rank_math_contentai_score',
        'rank_math_seo_score',
        'rank_math_canonical_url',
        'rank_math_internal_links_processed',
        'rank_math_robots',
        '_aioseo_description',
        '_seopress_titles_desc',
        '_genesis_description',
      ],

      // Term-only internals.
      'term_hidden_keys' => [
        'order',
        'count',
        'term_order',
        'product_count_product_cat',
      ],

      // Content fields that would otherwise match a broad hidden prefix.
      'visible_keys' => [
        '_wp_attachment_image_alt',
        '_yoast_wpseo_focuskw',
        '_yoast_wpseo_focuskw_text_input',
        '_aioseo_keywords',
        '_seopress_analysis_target_kw',
        'rank_math_focus_keyword',
        // SEO social texts (B11): offered so a user can set them to Translate.
        '_yoast_wpseo_opengraph-title',
        '_yoast_wpseo_opengraph-description',
        '_yoast_wpseo_twitter-title',
        '_yoast_wpseo_twitter-description',
        '_yoast_wpseo_bctitle',
        '_seopress_social_fb_title',
        '_seopress_social_fb_desc',
        '_seopress_social_twitter_title',
        '_seopress_social_twitter_desc',
        // AIOSEO social texts and keyphrases (B12); its title and description stay with our SEO options.
        '_aioseo_og_title',
        '_aioseo_og_description',
        '_aioseo_twitter_title',
        '_aioseo_twitter_description',
        '_aioseo_focus_keyword',
        '_aioseo_additional_keywords',
      ],

      // WooCommerce's own product data is left to WooCommerce and Polylang for WooCommerce:
      // WooCommerce's internal list, plus these keys.
      'wc_product_hidden_keys' => [
        '_children', // Grouped products keep their linked products here.
      ],

      // Product text from WooCommerce's list that stays in the Advanced table,
      // so it can be translated (Polylang for WooCommerce treats it as text).
      'wc_product_visible_keys' => [
        '_purchase_note',
        '_button_text',
        '_product_url',
      ],

      // Hard blocks applied while copying meta values.
      'skip_copy_prefixes' => [
        '_ptai_',
        '_yoast_wpseo_primary_',
        'rank_math_primary_',
        '_oembed_',
      ],

      'skip_copy_keys' => [
        '_edit_lock',
        '_edit_last',
        '_wp_old_date',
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
        '_yoast_wpseo_linkdex',
        '_yoast_wpseo_wordproof_timestamp',
        'rank_math_seo_score',
        'rank_math_contentai_score',
        'rank_math_internal_links_processed',
        'rank_math_robots',
        // Canonical URLs point at the source page; a translation must use its own.
        '_yoast_wpseo_canonical',
        'rank_math_canonical_url',
        '_seopress_robots_canonical',
        '_genesis_canonical_uri',
      ],
    ];
  }

  return $exclusions;
}

/**
 * Whether a meta key should be removed from the Advanced settings table.
 *
 * @param string $meta_key Meta key.
 * @param string $context  'post' or 'term'.
 */
function ptai_is_hidden_meta_key($meta_key, $context = 'post')
{
  $exclusions = ptai_get_meta_exclusions();

  // Content fields always win over broad prefixes.
  if (in_array($meta_key, $exclusions['visible_keys'], true)) {
    return false;
  }

  if ('term' === $context && in_array($meta_key, $exclusions['term_hidden_keys'], true)) {
    return true;
  }

  if (in_array($meta_key, $exclusions['hidden_keys'], true)) {
    return true;
  }

  foreach ($exclusions['hidden_prefixes'] as $prefix) {
    if (0 === strpos($meta_key, $prefix)) {
      return true;
    }
  }

  return false;
}

/**
 * Whether a meta key must never be copied, regardless of the user's choice.
 */
function ptai_should_skip_meta_key($meta_key)
{
  $exclusions = ptai_get_meta_exclusions();

  if (in_array($meta_key, $exclusions['skip_copy_keys'], true)) {
    return true;
  }

  foreach ($exclusions['skip_copy_prefixes'] as $prefix) {
    if (0 === strpos($meta_key, $prefix)) {
      return true;
    }
  }

  return false;
}

/**
 * WooCommerce's own product data keys (prices, stock, SKU, ...), left to WooCommerce.
 * Edit the lists in ptai_get_meta_exclusions() to add or keep back a key.
 */
function ptai_get_wc_product_data_keys()
{
  static $keys = null;

  // Not cached before WooCommerce has loaded.
  if (null === $keys && class_exists('WC_Data_Store')) {
    try {
      $keys = WC_Data_Store::load('product')->get_internal_meta_keys();
    } catch (Exception $e) {
      $keys = [];
    }
    $exclusions = ptai_get_meta_exclusions();
    $keys = array_values(array_diff(
      array_merge($keys, $exclusions['wc_product_hidden_keys']),
      $exclusions['wc_product_visible_keys']
    ));
  }

  return $keys ?? [];
}
