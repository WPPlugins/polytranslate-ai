<?php
if (!defined('ABSPATH')) exit;

/**
 * Resolves the link of a source menu item into a target language.
 *
 * Works on the stored item data (type/object/object_id), not on rendered URLs: WordPress
 * builds a menu item link out of `_menu_item_object_id`, so the translated object id has to
 * be known before the item is written.
 */
class PTAI_Menu_Sync_Resolver
{
  /**
   * Resolves one source item for a language.
   *
   * Never throws: unknown item types and unexpected data are copied as-is.
   *
   * @param array  $item Normalised source item (see PTAI_Menu_Sync_Engine::read_items()).
   * @param string $lang Target language slug.
   * @return array {
   *   @type bool   $skip      Whether the item has to be skipped.
   *   @type string $reason    'no_translation' | 'not_published' when skipped.
   *   @type string $type      Item type for the target item.
   *   @type string $object    Object name for the target item.
   *   @type int    $object_id Object id for the target item.
   *   @type string $url       Custom link URL (only used for custom items).
   *   @type string $key       Adoption key, computed from the resolved values.
   *   @type string $key_raw   Adoption key, computed from the source values.
   * }
   */
  public static function resolve($item, $lang)
  {
    $type = isset($item['type']) ? (string) $item['type'] : '';
    $object = isset($item['object']) ? (string) $item['object'] : '';
    $object_id = isset($item['object_id']) ? absint($item['object_id']) : 0;
    $url = isset($item['url']) ? (string) $item['url'] : '';

    $resolved = [
      'skip' => false,
      'reason' => '',
      'type' => $type,
      'object' => $object,
      'object_id' => $object_id,
      'url' => '',
      'key' => '',
      'key_raw' => '',
    ];

    switch ($type) {
      case 'post_type':
        $resolved['key_raw'] = 'post_type:' . $object . ':' . $object_id;
        $resolved = self::resolve_post($resolved, $object, $object_id, $lang);
        break;

      case 'taxonomy':
        $resolved['key_raw'] = 'taxonomy:' . $object . ':' . $object_id;
        $resolved = self::resolve_term($resolved, $object, $object_id, $lang);
        break;

      case 'post_type_archive':
        $resolved['key'] = 'post_type_archive:' . $object;
        $resolved['key_raw'] = $resolved['key'];
        break;

      case 'custom':
        $resolved = self::resolve_custom($resolved, $url, $lang);
        break;

      default:
        // `feed` and anything unknown: copied as-is, matched on the item type.
        $resolved['key'] = 'type:' . $type;
        $resolved['key_raw'] = $resolved['key'];
        break;
    }

    if (!$resolved['key']) {
      $resolved['key'] = $resolved['key_raw'] ? $resolved['key_raw'] : ('type:' . $type);
    }

    return $resolved;
  }

  /**
   * Post type items.
   *
   * @param array  $resolved  Result so far.
   * @param string $object    Post type.
   * @param int    $object_id Source post id.
   * @param string $lang      Target language slug.
   * @return array
   */
  private static function resolve_post($resolved, $object, $object_id, $lang)
  {
    $resolved['key'] = $resolved['key_raw'];

    if ('' === $object || !$object_id) {
      return $resolved;
    }

    // A post type Polylang does not translate keeps the same object on every language.
    if (!function_exists('pll_is_translated_post_type') || !pll_is_translated_post_type($object)) {
      return $resolved;
    }

    $translated = function_exists('pll_get_post') ? absint(pll_get_post($object_id, $lang)) : 0;

    if (!$translated) {
      $resolved['skip'] = true;
      $resolved['reason'] = 'no_translation';
      return $resolved;
    }

    // The post cache is primed by the engine in one batch, so this is not a query.
    if ('publish' !== get_post_status($translated)) {
      $resolved['skip'] = true;
      $resolved['reason'] = 'not_published';
      return $resolved;
    }

    $resolved['object_id'] = $translated;
    $resolved['key'] = 'post_type:' . $object . ':' . $translated;

    return $resolved;
  }

  /**
   * Taxonomy items.
   *
   * @param array  $resolved  Result so far.
   * @param string $object    Taxonomy name.
   * @param int    $object_id Source term id.
   * @param string $lang      Target language slug.
   * @return array
   */
  private static function resolve_term($resolved, $object, $object_id, $lang)
  {
    $resolved['key'] = $resolved['key_raw'];

    if ('' === $object || !$object_id || !taxonomy_exists($object)) {
      return $resolved;
    }

    if (!function_exists('pll_is_translated_taxonomy') || !pll_is_translated_taxonomy($object)) {
      return $resolved;
    }

    $translated = function_exists('pll_get_term') ? absint(pll_get_term($object_id, $lang)) : 0;

    if (!$translated) {
      $resolved['skip'] = true;
      $resolved['reason'] = 'no_translation';
      return $resolved;
    }

    $term = get_term($translated, $object);

    if (!$term instanceof WP_Term) {
      $resolved['skip'] = true;
      $resolved['reason'] = 'no_translation';
      return $resolved;
    }

    $resolved['object_id'] = $translated;
    $resolved['key'] = 'taxonomy:' . $object . ':' . $translated;

    return $resolved;
  }

  /**
   * Custom link items.
   *
   * The site home link is the only URL translated. Language switcher items (#pll_switcher)
   * and every other URL are copied unchanged, together with their meta.
   *
   * @param array  $resolved Result so far.
   * @param string $url      Source URL.
   * @param string $lang     Target language slug.
   * @return array
   */
  private static function resolve_custom($resolved, $url, $lang)
  {
    $is_home = self::is_home_url($url, $lang);

    if ($is_home && function_exists('pll_home_url')) {
      $home = pll_home_url($lang);

      if (is_string($home) && '' !== $home) {
        $resolved['url'] = $home;
      }
    }

    if (!$resolved['url']) {
      $resolved['url'] = $url;
    }

    // Home links share one key across languages, so a target item pointing at the
    // translated home URL is still recognised as the same item during adoption.
    $resolved['key'] = $is_home ? 'custom:@home' : ('custom:' . $url);
    $resolved['key_raw'] = $resolved['key'];

    return $resolved;
  }

  /**
   * Whether a URL is the site home, in the source or in the target language.
   *
   * @param string $url  URL to test.
   * @param string $lang Target language slug.
   * @return bool
   */
  private static function is_home_url($url, $lang)
  {
    $url = (string) $url;

    if ('' === $url) {
      return false;
    }

    $home = home_url('/');

    if (is_string($home) && untrailingslashit($url) === untrailingslashit($home)) {
      return true;
    }

    if (function_exists('pll_home_url')) {
      $lang_home = pll_home_url($lang);

      if (is_string($lang_home) && '' !== $lang_home && untrailingslashit($url) === untrailingslashit($lang_home)) {
        return true;
      }
    }

    return false;
  }
}
