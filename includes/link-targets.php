<?php
if (!defined('ABSPATH')) exit;

/**
 * Rewrite internal links to point to translated versions in the current language
 * 
 * How it works:
 * 1. Finds all <a href="..."> tags in the content
 * 2. Skips Polylang language switcher links (identified by lang attribute or specific classes)
 * 3. For each remaining link, checks if it's an internal link to a post/page
 * 4. If yes, finds the translated version in the current language
 * 5. Replaces the original URL with the translated URL
 * 6. Preserves query strings (?param=value) and fragments (#anchor)
 * 
 * @param string $content The post content with links
 * @return string Content with rewritten links
 */
function ptai_rewrite_links_to_current_language($content)
{
  // Exit early if Polylang is not available
  if (!function_exists('pll_current_language')) {
    return $content;
  }

  $current_lang = pll_current_language();
  if (empty($current_lang)) {
    return $content;
  }

  // Skip processing if no links found (performance optimization)
  if (strpos($content, '<a ') === false) {
    return $content;
  }

  // Check post type and skip if it's an attachment
  $post_id = get_the_ID();
  if ($post_id) {
    $post_type = get_post_type($post_id);
    if ($post_type === 'attachment') {
      return $content;
    }
  }

  // Get site information
  $home_url = home_url('/');
  $site_host = wp_parse_url($home_url, PHP_URL_HOST);

  // Links to skip (external protocols)
  $skip_protocols = ['mailto:', 'tel:', 'javascript:', '#'];

  // Process each link found in the content
  $callback = function ($matches) use ($current_lang, $home_url, $site_host, $skip_protocols) {
    $full_tag = $matches[0];  // Complete <a> tag
    $quote = $matches[1];     // Quote type (" or ')
    $href = html_entity_decode($matches[2]); // URL

    // Skip Polylang language switcher links
    if (
      stripos($full_tag, 'lang=') !== false || // Check for lang attribute
      preg_match('/\b(lang-item|polylang)\b/', $full_tag) // Check for Polylang-specific classes
    ) {
      return $full_tag;
    }

    // Skip special protocols (mailto:, tel:, etc.)
    foreach ($skip_protocols as $proto) {
      if (stripos($href, $proto) === 0) {
        return $full_tag;
      }
    }

    // Convert relative URLs to absolute
    $parsed = wp_parse_url($href);
    if (!isset($parsed['host'])) {
      $href = rtrim($home_url, '/') . '/' . ltrim($href, '/');
    }

    // Only process internal links (same domain)
    $href_host = wp_parse_url($href, PHP_URL_HOST);
    if (!empty($href_host) && !empty($site_host) && strcasecmp($href_host, $site_host) !== 0) {
      return $full_tag;
    }

    // Remove query string and fragment temporarily
    $clean_url = $href;
    $pos_query = strpos($clean_url, '?');
    if ($pos_query !== false) {
      $clean_url = substr($clean_url, 0, $pos_query);
    }
    $pos_fragment = strpos($clean_url, '#');
    if ($pos_fragment !== false) {
      $clean_url = substr($clean_url, 0, $pos_fragment);
    }

    // Save the query string and fragment to add back later
    $query_fragment = substr($href, strlen($clean_url));

    // Check if this is the home page
    if (rtrim($clean_url, '/') === rtrim($home_url, '/')) {
      if (function_exists('pll_home_url')) {
        $translated_url = pll_home_url($current_lang);
        $new_href = $translated_url . ltrim($query_fragment, '/');
        return str_replace($quote . $matches[2] . $quote, $quote . esc_url($new_href) . $quote, $full_tag);
      }
      return $full_tag;
    }

    // Try to find the post ID from the URL
    $post_id = url_to_postid($clean_url);

    if (empty($post_id)) {
      return $full_tag; // Not a post/page link
    }

    // Get the translated post ID
    $translated_id = $post_id;

    // Try pll_get_post first (simpler method)
    if (function_exists('pll_get_post')) {
      $maybe_translated = pll_get_post($post_id, $current_lang);
      if (!empty($maybe_translated)) {
        $translated_id = $maybe_translated;
      }
    }
    // Fallback to pll_get_post_translations
    elseif (function_exists('pll_get_post_translations')) {
      $translations = pll_get_post_translations($post_id);
      if (is_array($translations) && !empty($translations[$current_lang])) {
        $translated_id = $translations[$current_lang];
      }
    }

    // Get the permalink for the translated post
    $translated_url = get_permalink($translated_id);

    if (!empty($translated_url)) {
      // Add back the query string and fragment
      $new_href = $translated_url . $query_fragment;
      return str_replace($quote . $matches[2] . $quote, $quote . esc_url($new_href) . $quote, $full_tag);
    }

    return $full_tag;
  };

  // Find and replace all href attributes in anchor tags
  $pattern = '/<a\s[^>]*href=("|\')(.*?)(\1)[^>]*>/i';
  return preg_replace_callback($pattern, $callback, $content);
}

// Apply the filter to post content and excerpts
if (ptai_get_option('polytranslate_ai_options', 'translate_link_targets', 1)) {
  add_filter('the_content', 'ptai_rewrite_links_to_current_language', 20);
  add_filter('the_excerpt', 'ptai_rewrite_links_to_current_language', 20);
  add_filter('elementor/frontend/the_content', 'ptai_rewrite_links_to_current_language', 20);
}