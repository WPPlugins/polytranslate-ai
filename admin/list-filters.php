<?php
if (!defined('ABSPATH')) exit;

add_action('pre_get_posts', 'ptai_filter_outdated_posts_query');
add_action('pre_get_terms', 'ptai_filter_untranslated_terms_query');
add_action('admin_print_footer_scripts', 'ptai_print_translation_filter_scripts');

function ptai_is_outdated_filter_enabled()
{
  return ptai_fs()->can_use_premium_code__premium_only()
    && ptai_get_option('polytranslate_ai_options', 'automatic_retranslation_detection', 1);
}

function ptai_get_filter_languages()
{
  static $languages;

  if (isset($languages)) {
    return $languages;
  }

  if (!function_exists('pll_languages_list')) {
    return $languages = [];
  }

  $slugs = pll_languages_list();
  $names = pll_languages_list(['fields' => 'name']);

  return $languages = $slugs && $names ? array_combine($slugs, $names) : [];
}

function ptai_get_outdated_source_ids($ids, $type, $default_lang)
{
  $get_translation = 'term' === $type ? 'pll_get_term' : 'pll_get_post';
  if (!function_exists($get_translation)) {
    return [];
  }

  $source_ids = [];
  foreach ((array) $ids as $id) {
    $source_id = (int) $get_translation($id, $default_lang);
    if ($source_id && $source_id !== (int) $id) {
      $source_ids[] = $source_id;
    }
  }

  return array_values(array_unique($source_ids));
}

function ptai_get_untranslated_filter()
{
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameter.
  return isset($_GET['untranslated_in']) ? sanitize_key(wp_unslash($_GET['untranslated_in'])) : '';
}

function ptai_filter_outdated_posts_query($query)
{
  global $pagenow;

  if (!is_admin() || 'edit.php' !== $pagenow || !$query->is_main_query() || 'outdated' !== ptai_get_untranslated_filter()) {
    return;
  }

  if (!ptai_is_outdated_filter_enabled() || !function_exists('pll_get_post') || !function_exists('pll_default_language') || !function_exists('pll_is_translated_post_type')) {
    return;
  }

  $post_type = $query->get('post_type') ?: 'post';
  if (is_array($post_type)) {
    $post_type = reset($post_type);
  }
  if (!$post_type || !pll_is_translated_post_type($post_type)) {
    return;
  }

  $default_lang = pll_default_language();
  if (!$default_lang) {
    return;
  }

  $outdated_ids = get_posts([
    'post_type' => $post_type,
    'post_status' => 'any',
    'fields' => 'ids',
    'posts_per_page' => -1,
    'orderby' => 'none',
    'no_found_rows' => true,
    'update_post_meta_cache' => false,
    'update_post_term_cache' => false,
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Single-key lookup; no value comparison.
    'meta_key' => '_ptai_outdated_fields',
    'lang' => '',
  ]);

  $source_ids = ptai_get_outdated_source_ids($outdated_ids, 'post', $default_lang);
  $query->set('post__in', $source_ids ?: [0]);
}

function ptai_filter_untranslated_terms_query($query)
{
  global $pagenow;

  static $is_filtering = false;

  if ($is_filtering || !is_admin() || 'edit-tags.php' !== $pagenow || !($query instanceof WP_Term_Query)) {
    return;
  }

  if (!function_exists('pll_is_translated_taxonomy') || !function_exists('pll_languages_list')) {
    return;
  }

  $taxonomy = $query->query_vars['taxonomy'];
  if (is_array($taxonomy)) {
    $taxonomy = reset($taxonomy);
  }
  if (!$taxonomy || !pll_is_translated_taxonomy($taxonomy) || !empty($query->query_vars['class'])) {
    return;
  }

  $fields = $query->query_vars['fields'] ?? '';
  if (!('all' === $fields && isset($query->query_vars['page'])) && 'count' !== $fields) {
    return;
  }

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameter.
  $current_taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash($_GET['taxonomy'])) : '';
  if ($current_taxonomy && $current_taxonomy !== $taxonomy) {
    return;
  }

  $filter = ptai_get_untranslated_filter();
  if ('' === $filter || '0' === $filter) {
    return;
  }

  $is_filtering = true;

  try {
    if ('outdated' === $filter) {
      if (!ptai_is_outdated_filter_enabled() || !function_exists('pll_get_term') || !function_exists('pll_default_language')) {
        return;
      }

      $default_lang = pll_default_language();
      if (!$default_lang) {
        return;
      }

      $outdated_ids = get_terms([
        'taxonomy' => $taxonomy,
        'fields' => 'ids',
        'hide_empty' => false,
        'lang' => '',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Single-key EXISTS lookup.
        'meta_query' => [['key' => '_ptai_outdated_fields', 'compare' => 'EXISTS']],
      ]);
      if (is_wp_error($outdated_ids)) {
        return;
      }

      $source_ids = ptai_get_outdated_source_ids($outdated_ids, 'term', $default_lang);
      $existing_include = wp_parse_id_list($query->query_vars['include']);
      if ($existing_include) {
        $source_ids = array_values(array_intersect($source_ids, $existing_include));
      }
      $query->query_vars['include'] = $source_ids ?: [0];

      return;
    }

    $languages = ptai_get_filter_languages();
    if (!isset($languages[$filter])) {
      return;
    }

    $exclude = [];
    $terms_in_language = get_terms([
      'taxonomy' => $taxonomy,
      'fields' => 'ids',
      'hide_empty' => false,
      'lang' => $filter,
    ]);
    if (!is_wp_error($terms_in_language)) {
      $exclude = wp_parse_id_list($terms_in_language);
    }

    if (taxonomy_exists('term_translations')) {
      $groups = get_terms([
        'taxonomy' => 'term_translations',
        'fields' => 'ids',
        'hide_empty' => false,
        'description__like' => '"' . $filter . '";',
      ]);
      if (!is_wp_error($groups) && $groups) {
        $group_terms = get_objects_in_term($groups, 'term_translations');
        if (!is_wp_error($group_terms)) {
          $exclude = array_merge($exclude, wp_parse_id_list($group_terms));
        }
      }
    }

    if ($exclude) {
      $existing_exclude = wp_parse_id_list($query->query_vars['exclude']);
      // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Term query, not a post query.
      $query->query_vars['exclude'] = array_values(array_unique(array_merge($existing_exclude, $exclude)));
    }
  } finally {
    $is_filtering = false;
  }
}

function ptai_print_translation_filter_scripts()
{
  $screen = get_current_screen();
  if (!$screen) {
    return;
  }

  if ('edit' === $screen->base && !empty($screen->post_type) && function_exists('pll_is_translated_post_type') && pll_is_translated_post_type($screen->post_type)) {
    if (!ptai_is_outdated_filter_enabled()) {
      return;
    }

    $data = wp_json_encode([
      'label' => __('Needs update', 'polytranslate-ai'),
      'current' => ptai_get_untranslated_filter(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $script = sprintf(
      "(function(){var data=%s;var select=document.getElementById('pll_untranslated_in');if(!select){return;}var option=select.querySelector('option[value=outdated]');if(!option){option=document.createElement('option');option.value='outdated';option.textContent=data.label;select.appendChild(option);}if(data.current==='outdated'){select.value='outdated';}})();",
      $data
    );

    wp_print_inline_script_tag($script);
    return;
  }

  if ('edit-tags' === $screen->base && !empty($screen->taxonomy) && function_exists('pll_is_translated_taxonomy') && pll_is_translated_taxonomy($screen->taxonomy)) {
    $current = ptai_get_untranslated_filter();
    if ('0' === $current) {
      $current = '';
    }

    $options = [['value' => '', 'label' => __('All translation statuses', 'polytranslate-ai')]];
    foreach (ptai_get_filter_languages() as $slug => $name) {
      /* translators: %s: language name. */
      $options[] = ['value' => (string) $slug, 'label' => sprintf(__('Untranslated in %s', 'polytranslate-ai'), $name)];
    }
    if (ptai_is_outdated_filter_enabled()) {
      $options[] = ['value' => 'outdated', 'label' => __('Needs update', 'polytranslate-ai')];
    }

    $data = wp_json_encode([
      'options' => $options,
      'current' => $current,
      'label' => __('Filter untranslated items', 'polytranslate-ai'),
      'submit' => __('Filter', 'polytranslate-ai'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $script = sprintf(
      "(function(){var data=%s;if(document.getElementById('pll_untranslated_in')){return;}var form=document.querySelector('form.search-form');if(!form){return;}if(!form.id){form.id='ptai-terms-filter-form';}var formId=form.id;var wrap=document.createElement('div');wrap.className='alignleft actions ptai-terms-filter';var label=document.createElement('label');label.className='screen-reader-text';label.htmlFor='pll_untranslated_in';label.textContent=data.label;var select=document.createElement('select');select.id='pll_untranslated_in';select.name='untranslated_in';select.className='postform';select.setAttribute('form',formId);data.options.forEach(function(item){var option=document.createElement('option');option.value=item.value;option.textContent=item.label;if(item.value===data.current){option.selected=true;}select.appendChild(option);});var button=document.createElement('button');button.type='submit';button.className='button';button.textContent=data.submit;button.setAttribute('form',formId);wrap.appendChild(label);wrap.appendChild(select);wrap.appendChild(button);var top=document.querySelector('.tablenav.top');if(top){var bulk=top.querySelector('.actions.bulkactions');if(bulk){bulk.insertAdjacentElement('afterend',wrap);}else{var pages=top.querySelector('.tablenav-pages');top.insertBefore(wrap,pages||null);}}else{var search=form.querySelector('.search-box');if(search){form.insertBefore(wrap,search);}else{form.appendChild(wrap);}}})();",
      $data
    );

    wp_print_inline_script_tag($script);
  }
}
