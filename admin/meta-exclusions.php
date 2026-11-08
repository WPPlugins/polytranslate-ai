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
