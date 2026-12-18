<?php
if (!defined('ABSPATH')) exit;
// On a translation (a post whose default-language post is another post), loads the editor bridge
// with the source post and this translation. See assets/js/editor-bridge.js. Free and Pro.
add_action('enqueue_block_editor_assets', function () {
    $post = get_post();
    if (!$post || !function_exists('pll_get_post') || !function_exists('pll_default_language') || !has_blocks($post->post_content)) return;
    $source_id = pll_get_post($post->ID, pll_default_language());
    // The source is the linked default-language post; without that Polylang link, the bridge cannot align blocks.
    if (!$source_id || (int) $source_id === (int) $post->ID || !current_user_can('read_post', $source_id)) return;
    $source = get_post($source_id);
    if (!$source || !has_blocks($source->post_content)) return;
    wp_enqueue_script('polytranslate-ai-editor-bridge', plugin_dir_url(__DIR__) . 'assets/js/editor-bridge.js', array('wp-blocks', 'wp-hooks', 'wp-element', 'wp-block-serialization-default-parser'), PTAI_PLUGIN_VERSION, true);
    // JSON_HEX_TAG: the block comments and any "<script" in the content cannot change how the browser reads this script.
    wp_add_inline_script('polytranslate-ai-editor-bridge', 'window.ptaiEditorBridgeData = ' . wp_json_encode(array('source' => $source->post_content, 'target' => $post->post_content), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ';', 'before');
});
