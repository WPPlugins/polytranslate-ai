<?php
if (!defined('ABSPATH')) exit;

/**
 * WordPress Content Translation - v6.1 Block Attributes Support
 * 
 * Splits content at block-level boundaries only.
 * Inline HTML tags (<a>, <strong>, <em>, etc.) stay inside text segments
 * so the API handles them natively with format=html / tag_handling=html.
 * 
 * NEW: Translates block attributes from WordPress block comments
 * - Uses a generic list of translatable attribute names
 * - Works with any block type (core + third-party like Spectra/UAGB)
 * - No per-block registry needed
 * 
 * @version 6.1.0 - Block Attributes Support
 */

require_once PTAI_INCLUDES_DIR . 'gutenberg-translatable-attributes.php';

// phpcs:disable WordPress.PHP.DevelopmentFunctions
function ptai_translate_content($content, $target_lang, $source_lang = '')
{

    $log = function ($msg, $data = null) {
        if (!defined('WP_DEBUG') || !WP_DEBUG)
            return;
        $prefix = '[PTAI v6.1] ';
        if ($data !== null) {
            $msg .= ' ' . (is_array($data) || is_object($data) ? print_r($data, true) : $data);
        }
        error_log($prefix . $msg);
    };

    $log('═══════════════════════════════════════════════════════');

    // ──────────────────────────────────────────────────────────
    // API-SPECIFIC SAFE LIMITS
    // ──────────────────────────────────────────────────────────

    $api_engine = ptai_get_option('polytranslate_ai_api_options', 'api_engine', 'OpenRouter');
    $is_ai_api = in_array($api_engine, ['OpenAI', 'OpenRouter'], true);

    switch ($api_engine) {
        case 'DeepL':
            $MAX_BATCH_SIZE = 50;
            $MAX_CHARS = 70000;
            $SKIP_THRESHOLD = 2;
            $DELAY_BETWEEN_BATCHES = 1;
            break;
        case 'Google':
        case 'GoogleTranslate':
            $MAX_BATCH_SIZE = 100;
            $MAX_CHARS = 30000;
            $SKIP_THRESHOLD = 2;
            $DELAY_BETWEEN_BATCHES = 1;
            break;
        case 'OpenAI':
        case 'OpenRouter':
            $MAX_BATCH_SIZE = 100;
            $MAX_CHARS = 60000;
            $SKIP_THRESHOLD = 2;
            $DELAY_BETWEEN_BATCHES = 0;
            break;
        default:
            $MAX_BATCH_SIZE = 30;
            $MAX_CHARS = 10000;
            $SKIP_THRESHOLD = 2;
            $DELAY_BETWEEN_BATCHES = 1;
            break;
    }

    $log('API: ' . $api_engine . ' | Batch: ' . $MAX_BATCH_SIZE . ' | Chars: ' . $MAX_CHARS);
    $log('TRANSLATION START (v6.1 - Block-Level Split + Block Attributes)');
    $log('Target: ' . $target_lang . ' | Source: ' . ($source_lang ?: 'auto'));
    $log('Input size: ' . strlen($content) . ' bytes');

    if (empty($content) || trim($content) === '') {
        $log('Content is empty.');
        return $content;
    }

    // ──────────────────────────────────────────────────────────
    // STEP 0: TRANSLATE BLOCK ATTRIBUTES FIRST
    // Process block comments (<!-- wp:block {"attr":"value"} -->)
    // ──────────────────────────────────────────────────────────

    $log('STEP 0: Translating block attributes...');
    $content = ptai_translate_block_attributes($content, $target_lang, $source_lang, $log);
    $log('Block attributes translation complete');

    // ──────────────────────────────────────────────────────────
    // STEP 1: BUILD STRUCTURE MAP (BLOCK-LEVEL SPLIT)
    // Inline tags stay INSIDE text segments for native API handling
    // ──────────────────────────────────────────────────────────

    $log('STEP 1: Building block-level structure map...');

    $block_tags = 'p|div|h[1-6]|ul|ol|li|table|thead|tbody|tfoot|tr|td|th'
        . '|blockquote|pre|hr|figure|figcaption|section|article'
        . '|header|footer|nav|main|aside|details|summary'
        . '|dl|dt|dd|form|fieldset|address|hgroup';

    $pattern = '/'
        . '('
        // WordPress block comments
        . '<!--\s*wp:.*?-->'
        . '|<!--\s*\/wp:.*?-->'
        // HTML comments (non-block)
        . '|<!--(?!\s*\/?wp:)[\s\S]*?-->'
        // Script tags
        . '|<script\b[^>]*>[\s\S]*?<\/script>'
        // Style tags
        . '|<style\b[^>]*>[\s\S]*?<\/style>'
        // SVG tags
        . '|<svg\b[^>]*>[\s\S]*?<\/svg>'
        // WordPress shortcodes
        . '|\[[a-zA-Z_][a-zA-Z0-9_-]*(?:\s+[^\]]*)?\\]'
        . '|\[\/[a-zA-Z_][a-zA-Z0-9_-]*\]'
        // Block-level HTML tags only (inline tags like <a>, <strong> stay in text)
        . '|<\/?(?:' . $block_tags . ')(?:\s[^>]*)?\/?>'
        // Blank lines (paragraph breaks in classic editor content)
        . '|\n\s*\n'
        . ')'
        . '/is';

    $segments = preg_split($pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

    if ($segments === false) {
        $log('ERROR: preg_split failed');
        return $content;
    }

    // ──────────────────────────────────────────────────────────
    // MERGE SEGMENTS WITH SPLIT INLINE TAGS
    // When inline tags like <a>, <span> wrap around delimiters (SVG, etc.),
    // they get split. Merge segments to keep inline tags intact.
    // ──────────────────────────────────────────────────────────
    $inline_tags = 'a|span|strong|b|em|i|u|small|big|code|kbd|samp|var|mark|del|ins|sub|sup|time|abbr|dfn|q|cite|s|strike|label|font';
    $segments = ptai_merge_inline_tag_segments($segments, $pattern, $inline_tags);

    $log('Split into segments: ' . count($segments));

    $structure = array();
    $text_segments = array();
    $text_segment_indices = array();

    foreach ($segments as $i => $segment) {
        if (empty($segment))
            continue;

        // Check if this segment is ONLY a delimiter (the entire segment is markup)
        // vs text that happens to contain inline markup like <a> with SVG inside
        $is_delimiter = false;
        if (preg_match($pattern, $segment, $matches)) {
            // Check if the entire segment is just the delimiter (with optional whitespace)
            $matched_text = $matches[0];
            $remaining = trim(str_replace($matched_text, '', $segment, $count));
            // If we replaced something and what's left has no letters, it's a delimiter
            if ($count > 0 && ($remaining === '' || !preg_match('/\p{L}/u', $remaining))) {
                $is_delimiter = true;
            }
        }

        if ($is_delimiter) {
            $structure[] = array('type' => 'markup', 'content' => $segment);
        } else {
            // Check for translatable text OUTSIDE of inline HTML tags
            // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
            $text_only = strip_tags($segment);
            $trimmed = trim($text_only);
            $has_letters = preg_match('/\p{L}/u', $trimmed);

            if (!$has_letters || $trimmed === '' || mb_strlen($trimmed) < $SKIP_THRESHOLD) {
                $structure[] = array('type' => 'whitespace', 'content' => $segment);
                continue;
            }

            $text_index = count($text_segments);
            $structure_index = count($structure);

            // Capture leading/trailing whitespace
            $seg_leading = '';
            $seg_trailing = '';
            if (preg_match('/^(\s+)/s', $segment, $wm))
                $seg_leading = $wm[1];
            if (preg_match('/(\s+)$/s', $segment, $wm))
                $seg_trailing = $wm[1];

            $structure[] = array(
                'type' => 'text',
                'content' => $segment,
                'text_index' => $text_index,
                'leading_ws' => $seg_leading,
                'trailing_ws' => $seg_trailing,
            );

            $text_segments[] = trim($segment);
            $text_segment_indices[] = $structure_index;
        }
    }

    $text_count = count($text_segments);
    $log('Translatable text segments: ' . $text_count);

    if ($text_count === 0) {
        $log('No translatable text found.');
        return $content;
    }

    $sample_count = min(3, $text_count);
    for ($s = 0; $s < $sample_count; $s++) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
        $preview = mb_substr(trim(strip_tags($text_segments[$s])), 0, 80);
        $log(sprintf('  [%d] "%s"', $s, $preview));
    }

    // ──────────────────────────────────────────────────────────
    // STEP 2: CREATE BATCHES
    // ──────────────────────────────────────────────────────────

    $log('STEP 2: Creating batches...');

    $batches = array();
    $current_batch = array();
    $current_indices = array();
    $current_size = 0;

    foreach ($text_segments as $idx => $text) {
        $text_size = strlen(json_encode($text, JSON_UNESCAPED_UNICODE));

        if (count($current_batch) >= $MAX_BATCH_SIZE || ($current_size + $text_size + 10) > $MAX_CHARS) {
            if (!empty($current_batch)) {
                $batches[] = array('texts' => $current_batch, 'indices' => $current_indices);
                $log('Batch ' . count($batches) . ': ' . count($current_batch) . ' segments, ~' . $current_size . ' chars');
                $current_batch = array();
                $current_indices = array();
                $current_size = 0;
            }
        }

        $current_batch[] = $text;
        $current_indices[] = $idx;
        $current_size += $text_size + 10;
    }

    if (!empty($current_batch)) {
        $batches[] = array('texts' => $current_batch, 'indices' => $current_indices);
        $log('Batch ' . count($batches) . ': ' . count($current_batch) . ' segments, ~' . $current_size . ' chars');
    }

    $batch_count = count($batches);
    $log('Total batches: ' . $batch_count);

    // ──────────────────────────────────────────────────────────
    // STEP 3: TRANSLATE ALL BATCHES
    // ──────────────────────────────────────────────────────────

    $log('STEP 3: Translating ' . $batch_count . ' batch(es)...');

    if (!function_exists('ptai_call_translation_ai')) {
        $log('ERROR: ptai_call_translation_ai() not found!');
        return $content;
    }

    $translated_segments = array();
    $overall_timer = microtime(true);

    foreach ($batches as $batch_num => $batch) {
        if ($batch_num > 0 && $DELAY_BETWEEN_BATCHES > 0) {
            sleep($DELAY_BETWEEN_BATCHES);
        }

        $batch_display = $batch_num + 1;
        $log("Translating batch {$batch_display}/{$batch_count}...");

        $batch_timer = microtime(true);
        $log('PRE-TRANSLATION BATCH:', $batch['texts']);
        $result = ptai_call_translation_ai($batch['texts'], $target_lang, $source_lang);
        $log('POST-TRANSLATION RESULT:', $result);
        $batch_elapsed = round(microtime(true) - $batch_timer, 2);
        $log("Batch {$batch_display} done in {$batch_elapsed}s");
        $log('Input texts count: ' . count($batch['texts']));

        // Detailed logging of what we got back
        if (is_array($result)) {
            if (isset($result['success']) && $result['success'] === false) {
                $log('API returned error: ' . ($result['error'] ?? 'Unknown'));
            } else {
                $log('Translations received: ' . count($result) . ' items');
            }
        } elseif (is_string($result)) {
            $log('String response received (unexpected format)');
        } else {
            $log('Unexpected response type: ' . gettype($result));
        }

        // Handle errors
        if (is_array($result) && isset($result['success']) && $result['success'] === false) {
            $log("ERROR batch {$batch_display}: " . ($result['error'] ?? 'Unknown'));
            foreach ($batch['indices'] as $i => $idx) {
                $translated_segments[$idx] = $batch['texts'][$i];
            }
            continue;
        }

        if (empty($result)) {
            $log("ERROR batch {$batch_display}: Empty response");
            foreach ($batch['indices'] as $i => $idx) {
                $translated_segments[$idx] = $batch['texts'][$i];
            }
            continue;
        }

        // Process results
        if ($is_ai_api && !is_array($result)) {
            $result = json_decode($result, true);
        }

        if (is_array($result)) {
            // Handle nested structures from AI APIs
            if (isset($result['translations']))
                $result = $result['translations'];
            elseif (isset($result['texts']))
                $result = $result['texts'];

            foreach ($batch['indices'] as $i => $idx) {
                if (isset($result[$i])) {
                    $translated_segments[$idx] = $result[$i];
                } else {
                    $log("WARNING: Missing index {$idx}");
                    $translated_segments[$idx] = $batch['texts'][$i];
                }
            }
        } else {
            $log("ERROR: Unexpected response type: " . gettype($result));
            foreach ($batch['indices'] as $i => $idx) {
                $translated_segments[$idx] = $batch['texts'][$i];
            }
        }
    }

    $log("All batches done in " . round(microtime(true) - $overall_timer, 2) . "s");

    // ──────────────────────────────────────────────────────────
    // STEP 4: INJECT TRANSLATIONS INTO STRUCTURE
    // ──────────────────────────────────────────────────────────

    $log('STEP 4: Injecting translations...');
    $injected = 0;

    foreach ($text_segment_indices as $text_idx => $struct_idx) {
        if (!isset($translated_segments[$text_idx]))
            continue;

        $translation = trim($translated_segments[$text_idx]);
        $leading_ws = $structure[$struct_idx]['leading_ws'] ?? '';
        $trailing_ws = $structure[$struct_idx]['trailing_ws'] ?? '';

        $structure[$struct_idx]['content'] = $leading_ws . $translation . $trailing_ws;
        $injected++;
    }

    $log('Injected: ' . $injected);

    // ──────────────────────────────────────────────────────────
    // STEP 5: REBUILD CONTENT
    // ──────────────────────────────────────────────────────────

    $result = '';
    foreach ($structure as $item) {
        $result .= $item['content'];
    }

    $log('Final size: ' . strlen($result) . ' bytes');
    $log('TRANSLATION COMPLETE');
    $log('═══════════════════════════════════════════════════════');

    return $result;
}

/**
 * Extract translatable strings from WordPress block attributes.
 * 
 * @param string $block_comment The block comment (<!-- wp:block {...} -->)
 * @return array Array with 'attributes_json' and 'translatables' (key => value pairs)
 */
function ptai_extract_block_attribute_strings($block_comment)
{
    // Match block name and attributes JSON
    // Format: <!-- wp:block-name {"attr":"value"} --> or <!-- wp:block-name -->
    if (!preg_match('/<!--\s*wp:([a-zA-Z0-9\-\/]+)\s*(\{.*?\})?\s*\/?-->/', $block_comment, $matches)) {
        return null;
    }

    $block_name = $matches[1];
    $attributes_json = isset($matches[2]) ? $matches[2] : null;

    if (empty($attributes_json)) {
        return null;
    }

    // Decode JSON
    $attributes = json_decode($attributes_json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($attributes)) {
        return null;
    }

    // Get translatable attribute names
    $translatable_names = ptai_get_translatable_attributes();

    // Build lookup for faster checking (case-insensitive)
    $translatable_lookup = array();
    foreach ($translatable_names as $name) {
        $translatable_lookup[strtolower($name)] = true;
    }

    // Find translatable attributes
    $translatables = array();

    foreach ($attributes as $key => $value) {
        // Check if this attribute name is in our translatable list
        $key_lower = strtolower($key);

        // Direct match
        $is_translatable = isset($translatable_lookup[$key_lower]);

        // Also check for partial matches (e.g., "title" matches "hero_title")
        if (!$is_translatable) {
            foreach ($translatable_names as $tname) {
                // Check if key ends with translatable name (e.g., "hero_title" ends with "title")
                if (strlen($key) > strlen($tname)) {
                    $suffix = substr($key, -strlen($tname));
                    if (
                        strtolower($suffix) === strtolower($tname) &&
                        (substr($key, -strlen($tname) - 1, 1) === '_' || substr($key, -strlen($tname) - 1, 1) === '-')
                    ) {
                        $is_translatable = true;
                        break;
                    }
                }
            }
        }

        // Check if value is a translatable string
        if ($is_translatable && is_string($value) && trim($value) !== '') {
            // Skip if it looks like HTML with only non-text content (SVG, etc.)
            if (preg_match('/^<(svg|script|style|img|video|audio|iframe)/i', trim($value))) {
                continue;
            }

            // Skip if it's only whitespace or special characters
            if (!preg_match('/\p{L}/u', $value)) {
                continue;
            }

            $translatables[$key] = $value;
        }
    }

    if (empty($translatables)) {
        return null;
    }

    return array(
        'block_name' => $block_name,
        'attributes_json' => $attributes_json,
        'translatables' => $translatables,
    );
}

/**
 * Replace translated strings back into block attributes JSON.
 * 
 * @param string $original_json Original JSON string from block comment
 * @param array $translations Key => translated value pairs
 * @return string Updated JSON string
 */
function ptai_replace_block_attribute_translations($original_json, $translations)
{
    // We need to carefully replace values in the JSON string
    // to preserve formatting and avoid breaking the structure

    $updated_json = $original_json;

    foreach ($translations as $key => $translated_value) {
        // Build pattern to match "key":"value" or "key": "value"
        // We need to escape special regex characters in the original JSON value
        // Instead, we'll use a different approach: decode, modify, re-encode

        // Actually, let's decode and re-encode for safety
    }

    // Decode original
    $attributes = json_decode($original_json, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return $original_json; // Return original on error
    }

    // Update with translations
    foreach ($translations as $key => $translated_value) {
        if (isset($attributes[$key])) {
            $attributes[$key] = $translated_value;
        }
    }

    // Re-encode with same formatting style (no pretty print to match original)
    $new_json = json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return $new_json;
}

/**
 * Process and translate block attributes in content.
 * 
 * @param string $content The content with block comments
 * @param string $target_lang Target language
 * @param string $source_lang Source language (optional)
 * @param callable $log Logging function
 * @return string Content with translated block attributes
 */
function ptai_translate_block_attributes($content, $target_lang, $source_lang, $log)
{
    // Find all block opening comments with attributes
    // Format: <!-- wp:block-name {...} -->
    $pattern = '/<!--\s*wp:([a-zA-Z0-9\-\/]+)\s*(\{.*?\})?\s*\/?-->/s';

    if (!preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
        $log('No block attributes found to translate');
        return $content;
    }

    $log('Found ' . count($matches) . ' block comments with attributes');

    // Collect all translatable attribute strings
    $all_translatables = array();
    $block_map = array(); // Maps translation index to block comment position

    foreach ($matches as $match_index => $match) {
        $full_match = $match[0];
        $block_name = $match[1];
        $attributes_json = isset($match[2]) ? $match[2] : '';

        $result = ptai_extract_block_attribute_strings($full_match);

        if ($result && !empty($result['translatables'])) {
            $log("Block '{$block_name}' has translatable attributes: " . implode(', ', array_keys($result['translatables'])));

            foreach ($result['translatables'] as $attr_key => $attr_value) {
                $text_index = count($all_translatables);
                $all_translatables[] = $attr_value;
                $block_map[$text_index] = array(
                    'full_match' => $full_match,
                    'block_name' => $block_name,
                    'attributes_json' => $attributes_json,
                    'attr_key' => $attr_key,
                    'attr_value' => $attr_value,
                    'match_index' => $match_index,
                );
            }
        }
    }

    if (empty($all_translatables)) {
        $log('No translatable block attribute strings found');
        return $content;
    }

    $log('Total translatable attribute strings: ' . count($all_translatables));

    // Translate all attribute strings in one batch
    if (!function_exists('ptai_call_translation_ai')) {
        $log('ERROR: ptai_call_translation_ai() not found!');
        return $content;
    }

    $log('Translating block attribute strings...');
    $log('Original attribute strings: ', $all_translatables);
    $translated = ptai_call_translation_ai($all_translatables, $target_lang, $source_lang);
    $log('Translated attribute strings: ', $translated);
    if (empty($translated) || (is_array($translated) && isset($translated['success']) && $translated['success'] === false)) {
        $log('ERROR: Block attribute translation failed');
        return $content;
    }

    // Handle API response format
    if (isset($translated['translations'])) {
        $translated = $translated['translations'];
    } elseif (isset($translated['texts'])) {
        $translated = $translated['texts'];
    }

    // Build translations map per block comment
    $block_translations = array(); // match_index => [attr_key => translated_value]

    foreach ($block_map as $text_index => $info) {
        if (!isset($translated[$text_index])) {
            $log("WARNING: Missing translation for index {$text_index}");
            continue;
        }

        $match_index = $info['match_index'];
        $attr_key = $info['attr_key'];

        if (!isset($block_translations[$match_index])) {
            $block_translations[$match_index] = array();
        }
        $block_translations[$match_index][$attr_key] = $translated[$text_index];
    }

    // Now replace in content, processing from end to start to preserve positions
    // We need to rebuild matches with offsets
    preg_match_all($pattern, $content, $all_matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    // Sort by offset descending (process from end to start)
    usort($all_matches, function ($a, $b) {
        return $b[0][1] - $a[0][1];
    });

    foreach ($all_matches as $match) {
        $full_match = $match[0][0];
        $offset = $match[0][1];
        $block_name = $match[1][0];
        $attributes_json = isset($match[2][0]) ? $match[2][0] : '';

        // Find if this block has translations
        $match_index = null;
        foreach ($block_map as $info) {
            if ($info['full_match'] === $full_match) {
                $match_index = $info['match_index'];
                break;
            }
        }

        if ($match_index === null || !isset($block_translations[$match_index])) {
            continue;
        }

        $translations = $block_translations[$match_index];

        // Decode attributes
        $attributes = json_decode($attributes_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            continue;
        }

        // Update attributes with translations
        foreach ($translations as $attr_key => $translated_value) {
            if (isset($attributes[$attr_key])) {
                $attributes[$attr_key] = $translated_value;
            }
        }

        // Re-encode
        $new_attributes_json = json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Check if self-closing
        $is_self_closing = preg_match('/\/\s*-->$/', $full_match);
        $closing = $is_self_closing ? ' /-->' : ' -->';

        // Build new block comment
        $new_block_comment = '<!-- wp:' . $block_name . ' ' . $new_attributes_json . $closing;

        // Replace in content
        $content = substr_replace($content, $new_block_comment, $offset, strlen($full_match));

        $log("Updated block '{$block_name}' attributes");
    }

    return $content;
}

/**
 * Merge segments that have split inline tags across delimiters.
 *
 * When inline tags like <a>, <span> wrap around delimiters (SVG, scripts, etc.),
 * preg_split breaks them apart. This function merges such segments to keep
 * inline tags intact.
 *
 * @param array  $segments    The segments from preg_split
 * @param string $delimiter_pattern Pattern used to split (to identify delimiters)
 * @param string $inline_tags Pipe-separated list of inline tag names
 * @return array Merged segments
 */
function ptai_merge_inline_tag_segments($segments, $delimiter_pattern, $inline_tags)
{
    if (empty($segments)) {
        return $segments;
    }

    // Pattern for delimiters that are safe to merge across (self-contained elements)
    $safe_delimiter_pattern = '/^(\s*|<svg\b[^>]*>[\s\S]*?<\/svg>|<script\b[^>]*>[\s\S]*?<\/script>|<style\b[^>]*>[\s\S]*?<\/style>|<!--[\s\S]*?-->)$/is';

    $merged = array();
    $i = 0;
    $count = count($segments);

    while ($i < $count) {
        $segment = $segments[$i];

        // If this is a delimiter (markup), just add it and continue
        if (preg_match($delimiter_pattern, $segment)) {
            $merged[] = $segment;
            $i++;
            continue;
        }

        // Check for unclosed inline tags in this segment
        $tag_pattern = '/<(' . $inline_tags . ')\b[^>]*>/i';
        $close_pattern = '/<\/(' . $inline_tags . ')>/i';

        // Find all opening tags
        preg_match_all($tag_pattern, $segment, $opens, PREG_SET_ORDER);
        // Find all closing tags
        preg_match_all($close_pattern, $segment, $closes, PREG_SET_ORDER);

        // Build list of unclosed tags using a stack
        $open_stack = array();
        foreach ($opens as $open) {
            $open_stack[] = strtolower($open[1]);
        }
        foreach ($closes as $close) {
            $tag_name = strtolower($close[1]);
            $pos = array_search($tag_name, $open_stack);
            if ($pos !== false) {
                unset($open_stack[$pos]);
                $open_stack = array_values($open_stack);
            }
        }

        // If no unclosed tags, just add the segment
        if (empty($open_stack)) {
            $merged[] = $segment;
            $i++;
            continue;
        }

        // We have unclosed tags - look ahead to find where they close
        $merged_content = $segment;
        $j = $i + 1;
        $found_closing = false;

        while ($j < $count && !empty($open_stack)) {
            $next_segment = $segments[$j];

            // Check if it's a delimiter
            if (preg_match($delimiter_pattern, $next_segment)) {
                // Check if it's a "safe" delimiter we can merge across
                // (whitespace, SVG, script, style, or HTML comments)
                if (preg_match($safe_delimiter_pattern, $next_segment)) {
                    $merged_content .= $next_segment;
                    $j++;
                    continue;
                }
                // It's a block-level delimiter, stop looking
                break;
            }

            // Add this text segment
            $merged_content .= $next_segment;

            // Check if any of our open tags are now closed
            preg_match_all($close_pattern, $next_segment, $next_closes, PREG_SET_ORDER);
            foreach ($next_closes as $close) {
                $tag_name = strtolower($close[1]);
                $pos = array_search($tag_name, $open_stack);
                if ($pos !== false) {
                    unset($open_stack[$pos]);
                    $open_stack = array_values($open_stack);
                    $found_closing = true;
                }
            }

            // Also track new opens in the merged content
            preg_match_all($tag_pattern, $next_segment, $next_opens, PREG_SET_ORDER);
            foreach ($next_opens as $open) {
                $tag_name = strtolower($open[1]);
                // Check if this tag is self-closing
                if (substr($open[0], -2) === '/>') {
                    continue;
                }
                // Count opens and closes of this tag in this segment
                $close_count = substr_count(strtolower($next_segment), '</' . $tag_name . '>');
                $open_count = substr_count(strtolower($next_segment), '<' . $tag_name);
                // Check if it's self-closed with />
                $self_close_count = substr_count($next_segment, '/>');
                $net_opens = $open_count - $close_count - $self_close_count;
                if ($net_opens > 0) {
                    for ($k = 0; $k < $net_opens; $k++) {
                        $open_stack[] = $tag_name;
                    }
                }
            }

            $j++;
        }

        // If we found closing tags, use the merged content
        if ($found_closing || empty($open_stack)) {
            $merged[] = $merged_content;
            $i = $j;
        } else {
            // No closing found, keep original segment
            $merged[] = $segment;
            $i++;
        }
    }

    return $merged;
}
