<?php
if (!defined('ABSPATH')) exit;

/**
 * Main translation function - accepts array of texts
 * Handles translation requests using clean JSON array format
 * Works with AI APIs (JSON mode) and traditional APIs (batch endpoints)
 * @param array|string $content Array of texts or single string (backward compat)
 * @param string $targetLang Target language code
 * @param string $sourceLang Source language code
 * @return array|string Array of translations or single string
 */

require_once PTAI_INCLUDES_DIR . 'lang-map.php';

/**
 * wp_remote_post with one short retry for a quick, temporary failure or a connection timeout.
 * A slow answer is never retried, so slow providers and shared hosting time limits are safe.
 */
function ptai_remote_post($url, $args)
{
  do_action('ptai_provider_checkpoint');
  if (isset($GLOBALS['ptai_translation_job'])) {
    $GLOBALS['ptai_translation_job']['sent'] = true;
    $GLOBALS['ptai_translation_job']['last_sent'] = true;
  }
  $start = microtime(true);
  $response = wp_remote_post($url, $args);
  do_action('ptai_provider_checkpoint');
  $code = (int) wp_remote_retrieve_response_code($response);
  $failed = is_wp_error($response) || $code === 429 || $code >= 500;
  $connect_timed_out = is_wp_error($response) && stripos($response->get_error_message(), 'Connection timed out') !== false;
  if ($failed && (microtime(true) - $start < 10 || $connect_timed_out)) {
    sleep(2);
    do_action('ptai_provider_checkpoint');
    $response = wp_remote_post($url, $args);
    do_action('ptai_provider_checkpoint');
  }
  return $response;
}

function ptai_batch_pause($seconds)
{
  if (!isset($GLOBALS['ptai_translation_job']) || !empty($GLOBALS['ptai_translation_job']['last_sent'])) {
    sleep($seconds);
  }
}

function ptai_call_translation_ai($content, $targetLang, $sourceLang = '')
{
  $job_mode = isset($GLOBALS['ptai_translation_job']);
  if ($job_mode) {
    $job = &$GLOBALS['ptai_translation_job'];
    $job['last_sent'] = false;
  }

  // After the first provider error the translation is rejected anyway (A3): send nothing more.
  if (!empty($GLOBALS['ptai_translation_error'])) {
    return ['success' => false, 'error' => $GLOBALS['ptai_translation_error']];
  }

  $langName = ptai_lang_code($targetLang, 'AI');
  $defaultLang = $sourceLang !== '' ? ptai_lang_code($sourceLang, 'AI') : '';

  // Get settings from database
  $api_engine = ptai_get_option('polytranslate_ai_api_options', 'api_engine');
  $model = '';
  if ($api_engine === 'OpenRouter') {
    $model = ptai_get_option('polytranslate_ai_api_options', 'openrouter_model');
  } elseif ($api_engine === 'OpenAI') {
    $model = ptai_get_option('polytranslate_ai_api_options', 'openai_model');
  } elseif ($api_engine === 'AIStudio') {
    $model = ptai_get_option('polytranslate_ai_api_options', 'aistudio_model');
  }

  // Ensure content is array
  $is_batch = is_array($content);
  $texts = $is_batch ? $content : [$content];

  if ($job_mode) {
    $key = md5(wp_json_encode([$api_engine, $model, $targetLang, $sourceLang, $GLOBALS['ptai_translation_context'] ?? '', array_values($texts)]));
    if (isset($job['cache'][$key])) {
      $cached = $job['cache'][$key];
      return !$is_batch && isset($cached[0]) ? $cached[0] : $cached;
    }
    if (!empty($job['sent']) && microtime(true) - $job['start'] >= $job['budget']) {
      $GLOBALS['ptai_translation_yielded'] = true;
      $GLOBALS['ptai_translation_error'] = 'ptai_yield';
      return ['success' => false, 'error' => $GLOBALS['ptai_translation_error']];
    }
  }

  switch ($api_engine) {
    case 'OpenRouter':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openrouter_api_key');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenRouter AI API key'];
      }
      $result = ptai_call_openrouter_batch($apiKey, $model, $texts, $langName, $defaultLang, $sourceLang);
      break;

    case 'OpenAI':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openai_api_key');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenAI AI API key'];
      }
      $result = ptai_call_openai_batch($apiKey, $model, $texts, $langName, $defaultLang, $sourceLang);
      break;

    case 'AIStudio':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'aistudio_api_key');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your Google AI Studio API key'];
      }
      $result = ptai_call_openai_batch($apiKey, $model, $texts, $langName, $defaultLang, $sourceLang, 'AIStudio');
      break;

    case 'DeepL':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'deepl_api_key');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your DeepL AI API key'];
      }
      $result = ptai_call_deepl_batch($apiKey, ptai_protect_placeholders($texts),ptai_lang_code($targetLang, 'DeepL'), $sourceLang !== '' ? ptai_lang_code($sourceLang, 'DeepL') : '');
      break;

    case 'Google':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'google_api_key');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your Google AI API key'];
      }
      $result = ptai_call_google_translate_batch($apiKey, ptai_protect_placeholders($texts),ptai_lang_code($targetLang, 'Google'), $sourceLang !== '' ? ptai_lang_code($sourceLang, 'Google') : '');
      break;

    // Two Google engines: 'Google' is Google Cloud Translation, the paid API with the site's key (the saved value
    // of every earlier version); 'GoogleFree' is Google's free website translator, run in the admin's browser.
    case 'GoogleFree':
      $result = ptai_google_free_translation(ptai_protect_placeholders($texts, true), $targetLang, $sourceLang);
      break;

    default:
      return ['success' => false, 'error' => 'Unsupported API engine'];
  }

  // Remove the protection spans Google and DeepL return (A11).
  if (in_array($api_engine, ['DeepL', 'Google', 'GoogleFree'], true) && is_array($result) && !isset($result['success'])) {
    $result = preg_replace('/<span translate="no">(.*?)<\/span>/s', '$1', $result);
  }

  // Google Translate (free) answers come from the browser (E6): for users who may not post unfiltered HTML,
  // texts with tags pass WordPress's post filter, as their own content does. Plain texts are left alone.
  if ('GoogleFree' === $api_engine && is_array($result) && !isset($result['success'])) {
    $result = array_map('ptai_filter_html_for_user', $result);
  }

  // A different number of translations than texts would put translations in the wrong places (A2).
  if (is_array($result) && !isset($result['success']) && count($result) !== count($texts)) {
    $result = ['success' => false, 'error' => __('The AI response did not contain a valid translation. Please try again.', 'polytranslate-ai')];
  }

  // HTML guard (A8): put back attributes the provider changed or broke.
  if (is_array($result) && !isset($result['success'])) {
    $sources = array_values($texts);
    foreach ($result as $i => $translation) {
      $result[$i] = ptai_guard_html((string) $sources[$i], (string) $translation);
    }
    if ($job_mode) {
      $job['cache'][$key] = $result;
    }
  }

  // Remember the first provider error, so the handler can stop instead of saving a partial translation (A3).
  if (isset($result['success']) && $result['success'] === false && empty($GLOBALS['ptai_translation_error'])) {
    $GLOBALS['ptai_translation_error'] = $result['error'];
  }

  // Return single string if input was string, array if input was array
  if (!$is_batch && is_array($result) && isset($result[0])) {
    return $result[0];
  }

  return $result;
}

/**
 * HTML guard (A8): the translation must have the source's tags, in the same order. A tag whose attributes the
 * provider changed or broke is put back from the source, keeping a translated alt, title, aria-label or placeholder.
 * A tag that is one of the source's tags is left alone (two links can swap places with the word order).
 * When tags are missing, added or out of order, the translation is returned as it is.
 */
function ptai_guard_html($source, $translation)
{
  $pattern = '/<\/?[a-z][^>]*>/i';
  preg_match_all($pattern, $source, $src);
  preg_match_all($pattern, $translation, $out, PREG_OFFSET_CAPTURE);
  $name = fn($tag) => strtolower(preg_replace('/^<(\/?[a-z0-9]+).*$/is', '$1', $tag));
  if (array_map($name, $src[0]) !== array_map(fn($m) => $name($m[0]), $out[0])) {
    return $translation;
  }
  // From the last tag back, so the offsets of the earlier ones stay valid.
  for ($i = count($src[0]) - 1; $i >= 0; $i--) {
    [$tag, $offset] = $out[0][$i];
    if (in_array($tag, $src[0], true)) {
      continue;
    }
    $fixed = $src[0][$i];
    foreach (['alt', 'title', 'aria-label', 'placeholder'] as $attr) {
      if (preg_match('/\s' . $attr . '="([^"]*)"/i', $tag, $m)) {
        $fixed = preg_replace_callback('/(\s' . $attr . '=")[^"]*"/i', fn($x) => $x[1] . $m[1] . '"', $fixed, 1);
      }
    }
    $translation = substr_replace($translation, $fixed, $offset, strlen($tag));
  }
  return $translation;
}

/**
 * Placeholders and shortcodes (A11): Google and DeepL get no prompt and translate %title%, [price] or the strings
 * page's ⟦0⟧ tokens. Wrapped in translate="no" they are left alone (live: 10 of 10 on both). Only text outside tags
 * is wrapped, and only registered shortcodes: other text in brackets is translated (A19).
 */
function ptai_protect_placeholders($texts, $with_spaces = false)
{
  $pattern = '/%%[a-z0-9_]+%%|%[a-z0-9_]+%|\{[a-z0-9_]+\}|%(?:\d+\$)?[sd]\b|⟦\d+⟧|\[\/?([a-z0-9_-]+)[^\]]*\]/iu';
  $wrap = fn($m) => empty($m[1]) || shortcode_exists($m[1]) ? '<span translate="no">' . $m[0] . '</span>' : $m[0];
  foreach ($texts as $k => $text) {
    $parts = preg_split('/(<[^>]*>)/', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
      if ($i % 2 === 0) {
        $parts[$i] = preg_replace_callback($pattern, $wrap, $part);
      }
    }
    $texts[$k] = implode('', $parts);
    // Google's website translator drops the spaces next to a translate="no" span (#52, #53): keep them inside it.
    if ($with_spaces) {
      $texts[$k] = preg_replace('/(\s*)<span translate="no">(.*?)<\/span>(\s*)/su', '<span translate="no">$1$2$3</span>', $texts[$k]);
    }
  }
  return $texts;
}

/**
 * GoogleFree engine, "Google Translate (free, no key)": Google's website translator in the admin's browser (30c). A step that needs texts stops and sends them
 * (ptai_yield_translation_job()); the browser sends the translations with the next step, which runs again.
 */
function ptai_google_free_translation($texts, $targetLang, $sourceLang)
{
  if (!isset($GLOBALS['ptai_translation_job'])) {
    return ['success' => false, 'error' => __('Google Translate (free) works from the translate buttons only. Choose another engine in Settings to use it here.', 'polytranslate-ai')];
  }
  $job = &$GLOBALS['ptai_translation_job'];
  $texts = array_values($texts);
  $to = ptai_lang_code($targetLang, 'GoogleFree');
  $done = $job['browser'][md5(wp_json_encode($texts))] ?? null;
  if ($done !== null) {
    return array_map(fn($text) => ptai_clean_google_text($text, $to), $done);
  }
  if (!empty($job['browser_error'])) {
    return ['success' => false, 'error' => $job['browser_error']];
  }
  $job['pending'] = [
    'texts' => $texts,
    'from' => $sourceLang !== '' ? ptai_lang_code($sourceLang, 'GoogleFree') : 'auto',
    'to' => $to,
  ];
  $GLOBALS['ptai_translation_yielded'] = true;
  return ['success' => false, 'error' => 'ptai_yield'];
}

/**
 * Context of the object being translated (A1): its title, excerpt and the start of its text, plain, max 300 characters.
 * Sent with every request of this translation (AI: in the system prompt, DeepL: `context`), never translated.
 */
function ptai_set_translation_context($title, $excerpt = '', $content = '')
{
  $text = wp_strip_all_tags($title . "\n" . $excerpt . "\n" . $content);
  $text = preg_replace(['/\[[^\]]*\]/', '/\s+/u'], ['', ' '], $text);
  $GLOBALS['ptai_translation_context'] = mb_substr(trim($text), 0, 300);
}

/**
 * Get the system prompt for translation AI calls
 *
 * @param string $defaultLang Source language name
 * @param string $langName Target language name
 * @return string The formatted system prompt
 */
function ptai_get_translation_system_prompt($defaultLang, $langName, $sourceLang)
{
  $defaultLang = (!empty($sourceLang)) ? 'from ' . $defaultLang : '';

  $prompt = sprintf(
    'You are a professional translator. You MUST respond with ONLY valid JSON - nothing else.

MANDATORY RESPONSE FORMAT:
You MUST return a JSON object with exactly this structure:
{
  "translations": [translation1, translation2, ...]
}

TRANSLATION RULES:
1. Translate each input text %s to %s
2. Return translations in the exact same order as inputs
3. Preserve ALL HTML tags, attributes, and structure - only translate visible text
4. When translating HTML, keep attribute values inside tags unchanged (alt, title, aria-label, etc.). Standalone strings are always translated, even if they came from such an attribute
5. Do not translate placeholders like %%title%%, %%%%title%%%% and similar placeholders - keep them unchanged
6. Preserve WordPress shortcodes like [shortcode], [/shortcode], [shortcode attr="value"] unchanged
7. Do NOT add any text outside the JSON object - no markdown, no explanations
8. NEVER wrap the response in code blocks (no ```json markers)
9. Ensure the array has exactly the same number of elements as the input
10. Return ONLY the JSON object, nothing else

CRITICAL: Your response must be valid JSON that can be parsed. Test it before responding.

Example:
Input: ["Hello", "<p>World</p>", "[gallery]"]
Output: {"translations": ["Bonjour", "<p>Monde</p>", "[gallery]"]}',
    $defaultLang,
    $langName
  );

  // Append optional custom instructions configured by the site admin.
  $customPrompt = ptai_get_option('polytranslate_ai_api_options', 'custom_prompt');
  if (!empty(trim($customPrompt))) {
    $prompt .= "\n\nUSER INSTRUCTIONS (HIGHEST PRIORITY for translation style, tone and terminology; you must still obey the rules above for the JSON format, the element count and order, and the HTML/shortcode/placeholder preservation):\n" . $customPrompt;
  }

  // The object's context (A1): helps short strings like titles get the right meaning.
  $context = (string) ($GLOBALS['ptai_translation_context'] ?? '');
  if ($context !== '') {
    $prompt .= "\n\nCONTEXT (for meaning only, do not translate it, do not include it in the output):\n" . $context;
  }

  return $prompt;
}

/**
 * OpenRouter API - Batch translation with JSON mode
 */
function ptai_call_openrouter_batch($apiKey, $model, $texts, $langName, $defaultLang, $sourceLang = '')
{

  // phpcs:disable WordPress.PHP.DevelopmentFunctions

  $systemPrompt = ptai_get_translation_system_prompt($defaultLang, $langName, $sourceLang);

  $userContent = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $response = ptai_remote_post('https://openrouter.ai/api/v1/chat/completions', [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json',
      'HTTP-Referer'  => home_url(),
      'X-OpenRouter-Title'       => 'PolyTranslate AI'
    ],
    'body' => json_encode([
      'model' => $model,
      'temperature' => 0.1, // Same text, same translation (measured on 7 models). OpenRouter ignores it when unsupported.
      'response_format' => ['type' => 'json_object'],
      'messages' => [
        [
          'role'    => 'system',
          'content' => $systemPrompt
        ],
        [
          'role'    => 'user',
          'content' => $userContent
        ]
      ]
    ]),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);

  if (!isset($body['choices'][0]['message']['content'])) {
    $error = ptai_provider_error($body['error']['message'] ?? null, $response, 'OpenRouter');
    return ['success' => false, 'error' => $error];
  }

  $content = trim($body['choices'][0]['message']['content']);

  // Remove markdown code blocks if present (in case AI adds them despite instructions)
  $content = preg_replace('/^```json\s*/i', '', $content);
  $content = preg_replace('/^```\s*/i', '', $content);
  $content = preg_replace('/\s*```$/', '', $content);
  $content = trim($content);

  $decoded = json_decode($content, true);

  if ($decoded === null) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
      error_log('[PTAI OpenRouter JSON Error] ' . json_last_error_msg() . ' | Content: ' . mb_substr($content, 0, 500));
    }
    return ['success' => false, 'error' => 'Invalid JSON response from OpenRouter: ' . json_last_error_msg()];
  }

  if (!is_array($decoded) && !is_object($decoded)) {
    return ['success' => false, 'error' => 'Response is not an object or array from OpenRouter'];
  }

  // Convert object to array if needed
  $decoded = (array)$decoded;

  // PRIMARY: Check for the mandatory "translations" key
  if (isset($decoded['translations']) && is_array($decoded['translations'])) {
    $result = array_values($decoded['translations']);
    if (!empty($result)) {
      return $result;
    }
  }

  // FALLBACK: Check for "texts" key
  if (isset($decoded['texts']) && is_array($decoded['texts'])) {
    $result = array_values($decoded['texts']);
    if (!empty($result)) {
      return $result;
    }
  }

  // FALLBACK: If root is already an indexed array
  if (isset($decoded[0])) {
    return array_values($decoded);
  }

  // FALLBACK: Try to find any array in the object
  foreach ($decoded as $key => $value) {
    if (is_array($value) && !empty($value) && isset($value[0]) && is_string($value[0])) {
      return array_values($value);
    }
  }

  // If all else fails, log what we got
  if (defined('WP_DEBUG') && WP_DEBUG) {
    error_log('[PTAI OpenRouter Parse Error] Could not extract translations. Response keys: ' . implode(', ', array_keys($decoded)));
  }

  return ['success' => false, 'error' => 'Could not extract translation array from response. Expected {"translations": [...]} format.'];
}

/**
 * OpenAI and Google AI Studio (OpenAI-compatible endpoint) - Batch translation with JSON mode
 */
function ptai_call_openai_batch($apiKey, $model, $texts, $langName, $defaultLang, $sourceLang = '', $provider = 'OpenAI')
{
  $url = $provider === 'AIStudio' ? 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' : 'https://api.openai.com/v1/chat/completions';
  $name = $provider === 'AIStudio' ? 'Google AI Studio' : 'OpenAI';

  $systemPrompt = ptai_get_translation_system_prompt($defaultLang, $langName, $sourceLang);

  $userContent = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $payload = [
    'model' => $model,
    'temperature' => 0.1, // Same text, same translation (measured on 7 models).
    'response_format' => ['type' => 'json_object'],
    'messages' => [
      [
        'role'    => 'system',
        'content' => $systemPrompt
      ],
      [
        'role'    => 'user',
        'content' => $userContent
      ]
    ]
  ];
  $args = [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode($payload),
    'timeout' => 240,
  ];
  $response = ptai_remote_post($url, $args);

  // Reasoning models (gpt-5, o-series) accept only the default temperature: send once more without it.
  if ((json_decode(wp_remote_retrieve_body($response), true)['error']['param'] ?? '') === 'temperature') {
    unset($payload['temperature']);
    $args['body'] = json_encode($payload);
    $response = ptai_remote_post($url, $args);
  }

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);

  if (!isset($body['choices'][0]['message']['content'])) {
    // Google AI Studio wraps the error in a list: [{"error": {...}}].
    $error = ptai_provider_error($body['error']['message'] ?? $body[0]['error']['message'] ?? null, $response, $name);
    return ['success' => false, 'error' => $error];
  }

  $content = trim($body['choices'][0]['message']['content']);

  // Remove markdown code blocks if present (in case AI adds them despite instructions)
  $content = preg_replace('/^```json\s*/i', '', $content);
  $content = preg_replace('/^```\s*/i', '', $content);
  $content = preg_replace('/\s*```$/', '', $content);
  $content = trim($content);

  $decoded = json_decode($content, true);

  if ($decoded === null) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
      error_log('[PTAI ' . $name . ' JSON Error] ' . json_last_error_msg() . ' | Content: ' . mb_substr($content, 0, 500));
    }
    return ['success' => false, 'error' => 'Invalid JSON response from ' . $name . ': ' . json_last_error_msg()];
  }

  if (!is_array($decoded) && !is_object($decoded)) {
    return ['success' => false, 'error' => 'Response is not an object or array from ' . $name];
  }

  // Convert object to array if needed
  $decoded = (array)$decoded;

  // PRIMARY: Check for the mandatory "translations" key
  if (isset($decoded['translations']) && is_array($decoded['translations'])) {
    $result = array_values($decoded['translations']);
    if (!empty($result)) {
      return $result;
    }
  }

  // FALLBACK: Check for "texts" key
  if (isset($decoded['texts']) && is_array($decoded['texts'])) {
    $result = array_values($decoded['texts']);
    if (!empty($result)) {
      return $result;
    }
  }

  // FALLBACK: If root is already an indexed array
  if (isset($decoded[0])) {
    return array_values($decoded);
  }

  // FALLBACK: Try to find any array in the object
  foreach ($decoded as $key => $value) {
    if (is_array($value) && !empty($value) && isset($value[0]) && is_string($value[0])) {
      return array_values($value);
    }
  }

  // If all else fails, log what we got
  if (defined('WP_DEBUG') && WP_DEBUG) {
    error_log('[PTAI ' . $name . ' Parse Error] Could not extract translations. Response keys: ' . implode(', ', array_keys($decoded)));
  }

  return ['success' => false, 'error' => 'Could not extract translation array from response. Expected {"translations": [...]} format.'];
}

/**
 * DeepL API - Batch translation
 * DeepL supports multiple texts in a single request
 */
function ptai_call_deepl_batch($apiKey, $texts, $targetLang, $sourceLang = '')
{
  // Determine which endpoint to use based on the API key suffix
  $apiUrl = 'https://api.deepl.com/v2/translate';
  if (strpos($apiKey, ':fx') !== false) {
    $apiUrl = 'https://api-free.deepl.com/v2/translate';
  }

  // Build request body with multiple texts
  $body = [
    'text' => array_values($texts),
    'target_lang' => $targetLang,
    'tag_handling' => 'html',
    'tag_handling_version' => 'v2',
    'preserve_formatting' => true,
  ];

  if (!empty($sourceLang)) {
    $body['source_lang'] = strtok($sourceLang, '-'); // DeepL takes no variant for the source
  }

  // The object's context (A1): DeepL uses it for meaning, does not translate it and does not bill it.
  $context = (string) ($GLOBALS['ptai_translation_context'] ?? '');
  if ($context !== '') {
    $body['context'] = $context;
  }

  $response = ptai_remote_post($apiUrl, [
    'headers' => [
      'Authorization' => 'DeepL-Auth-Key ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode($body),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);

  if (!isset($body['translations']) || !is_array($body['translations'])) {
    $error = ptai_provider_error($body['message'] ?? null, $response, 'DeepL');
    return ['success' => false, 'error' => $error];
  }

  // Extract translated texts in order
  $results = [];
  foreach ($body['translations'] as $translation) {
    $results[] = $translation['text'] ?? '';
  }

  return $results;
}

/**
 * Google Translate API - Batch translation
 * Google supports multiple texts in a single request
 */
function ptai_call_google_translate_batch($apiKey, $texts, $targetLang, $sourceLang)
{
  $url = 'https://translation.googleapis.com/language/translate/v2?key=' . urlencode($apiKey);

  // Build request with multiple texts
  $body = [
    'q' => array_values($texts),
    'target' => $targetLang,
    'format' => 'html',
  ];

  if (!empty($sourceLang)) {
    $body['source'] = $sourceLang;
  }

  $response = ptai_remote_post($url, [
    'headers' => [
      'Content-Type' => 'application/json',
      'Referer' => home_url(),
    ],
    'body' => json_encode($body),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);

  if (!isset($body['data']['translations']) || !is_array($body['data']['translations'])) {
    $error = ptai_provider_error($body['error']['message'] ?? null, $response, 'Google Translate');
    return ['success' => false, 'error' => $error];
  }

  // Extract translated texts in order
  $results = [];
  foreach ($body['data']['translations'] as $translation) {
    $results[] = ptai_clean_google_text($translation['translatedText'] ?? '', $targetLang);
  }

  return $results;
}

/**
 * Clean Google's HTML-mode output: the API's (Google) and the website translator's (GoogleFree).
 */
function ptai_clean_google_text($translatedText, $targetLang)
{
  // Decode HTML entities returned by Google Translate (&#39; &quot; &amp;), but keep
  // &lt; &gt; (code shown as text) and &nbsp; as they were in the source (A9).
  $translatedText = preg_replace_callback('/&(?!lt;|gt;|nbsp;)#?\w+;/i', fn($m) => html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $translatedText);

  // Google's HTML mode inserts spaces before punctuation and near HTML tags
  // in all language pairs. Strip them here so callers receive clean text.
  // French writes a space before ? ! : ; on purpose, so keep it there (A10).
  $punct = strpos($targetLang, 'fr') === 0 ? '.،,\)\]' : '.،,!?;:\)\]';
  $translatedText = preg_replace('/\s+([' . $punct . '])/u', '$1', $translatedText);
  return preg_replace('/([\(\[])\s+/u', '$1', $translatedText);
}
