<?php
if (!defined('ABSPATH')) exit;

/**
 * Translate post/page content safely (Gutenberg + Classic + Shortcodes)
 * Works with Google Translate API by using XML-safe placeholders
 */
function ptai_translate_content($content, $target_lang, $source_lang = '')
{
  if (trim($content) === '') return $content;
  
  $map = [];
  $i = 0;
  
  // 1. Protect Gutenberg comments <!-- wp:... -->
  $content = preg_replace_callback(
    '/<!--\s*\/?wp:[^>]+-->/',
    function ($m) use (&$map, &$i) {
      // Use base64 to make it unreadable/untranslatable
      $key = "XWPBLK" . base64_encode($i) . "X";
      $map[$key] = $m[0];
      $i++;
      return $key;
    },
    $content
  );
  
  // 2. Protect shortcodes [shortcode]
  $content = preg_replace_callback(
    '/\[[^\]]+\]/',
    function ($m) use (&$map, &$i) {
      $key = "XWPSHT" . base64_encode($i) . "X";
      $map[$key] = $m[0];
      $i++;
      return $key;
    },
    $content
  );
  
  // 3. Translate content
  $translated = ptai_call_translation_ai($content, $target_lang, $source_lang);
  
  if (!is_string($translated) || trim($translated) === '') {
    return $content;
  }
  
  // 4. Clean up any spaces Google might add around placeholders
  $translated = preg_replace('/\s*(XWPBLK[A-Za-z0-9+\/=]+X)\s*/', '$1', $translated);
  $translated = preg_replace('/\s*(XWPSHT[A-Za-z0-9+\/=]+X)\s*/', '$1', $translated);
  
  // 5. Restore protected content
  foreach ($map as $key => $value) {
    $translated = str_replace($key, $value, $translated);
  }
  
  return $translated;
}