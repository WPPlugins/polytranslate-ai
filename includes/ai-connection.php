<?php
if (!defined('ABSPATH')) exit;

/**
 * AI Connection - v5.0 JSON Array Format
 * 
 * Handles translation requests using clean JSON array format
 * Works with AI APIs (JSON mode) and traditional APIs (batch endpoints)
 * 
 * @version 5.0.0 - Universal API Compatible
 */

/**
 * Main translation function - accepts array of texts
 * 
 * @param array|string $content Array of texts or single string (backward compat)
 * @param string $langSlug Target language code
 * @param string $sourceLang Source language code
 * @return array|string Array of translations or single string
 */
function ptai_call_translation_ai($content, $langSlug, $sourceLang)
{
  $langMap = [
    'af' => 'Afrikaans',
    'am' => 'Amharic',
    'ar' => 'Arabic',
    'az' => 'Azerbaijani',
    'be' => 'Belarusian',
    'bg' => 'Bulgarian',
    'bn' => 'Bengali',
    'bs' => 'Bosnian',
    'ca' => 'Catalan',
    'ceb' => 'Cebuano',
    'cs' => 'Czech',
    'cy' => 'Welsh',
    'da' => 'Danish',
    'de' => 'German',
    'el' => 'Greek',
    'en' => 'English',
    'eo' => 'Esperanto',
    'es' => 'Spanish',
    'et' => 'Estonian',
    'eu' => 'Basque',
    'fa' => 'Persian',
    'fi' => 'Finnish',
    'fr' => 'French',
    'fy' => 'Frisian',
    'ga' => 'Irish',
    'gd' => 'Scots Gaelic',
    'gl' => 'Galician',
    'gu' => 'Gujarati',
    'ha' => 'Hausa',
    'haw' => 'Hawaiian',
    'he' => 'Hebrew',
    'hi' => 'Hindi',
    'hmn' => 'Hmong',
    'hr' => 'Croatian',
    'ht' => 'Haitian Creole',
    'hu' => 'Hungarian',
    'hy' => 'Armenian',
    'id' => 'Indonesian',
    'ig' => 'Igbo',
    'is' => 'Icelandic',
    'it' => 'Italian',
    'ja' => 'Japanese',
    'jv' => 'Javanese',
    'ka' => 'Georgian',
    'kk' => 'Kazakh',
    'km' => 'Khmer',
    'kn' => 'Kannada',
    'ko' => 'Korean',
    'ku' => 'Kurdish',
    'ky' => 'Kyrgyz',
    'la' => 'Latin',
    'lb' => 'Luxembourgish',
    'lo' => 'Lao',
    'lt' => 'Lithuanian',
    'lv' => 'Latvian',
    'mg' => 'Malagasy',
    'mi' => 'Maori',
    'mk' => 'Macedonian',
    'ml' => 'Malayalam',
    'mn' => 'Mongolian',
    'mr' => 'Marathi',
    'ms' => 'Malay',
    'mt' => 'Maltese',
    'my' => 'Burmese',
    'ne' => 'Nepali',
    'nl' => 'Dutch',
    'no' => 'Norwegian',
    'ny' => 'Chichewa',
    'pa' => 'Punjabi',
    'pl' => 'Polish',
    'ps' => 'Pashto',
    'pt' => 'Portuguese',
    'ro' => 'Romanian',
    'ru' => 'Russian',
    'rw' => 'Kinyarwanda',
    'sd' => 'Sindhi',
    'si' => 'Sinhala',
    'sk' => 'Slovak',
    'sl' => 'Slovenian',
    'sm' => 'Samoan',
    'sn' => 'Shona',
    'so' => 'Somali',
    'sq' => 'Albanian',
    'sr' => 'Serbian',
    'st' => 'Sesotho',
    'su' => 'Sundanese',
    'sv' => 'Swedish',
    'sw' => 'Swahili',
    'ta' => 'Tamil',
    'te' => 'Telugu',
    'tg' => 'Tajik',
    'th' => 'Thai',
    'tk' => 'Turkmen',
    'tl' => 'Tagalog',
    'tr' => 'Turkish',
    'tt' => 'Tatar',
    'ug' => 'Uyghur',
    'uk' => 'Ukrainian',
    'ur' => 'Urdu',
    'uz' => 'Uzbek',
    'vi' => 'Vietnamese',
    'xh' => 'Xhosa',
    'yi' => 'Yiddish',
    'yo' => 'Yoruba',
    'zh' => 'Chinese',
    'zu' => 'Zulu',
  ];

  $langName = $langMap[$langSlug] ?? $langSlug;
  $defaultLang = $langMap[$sourceLang] ?? $sourceLang;

  // Get settings from database
  $api_engine = ptai_get_option('polytranslate_ai_api_options', 'api_engine', 'OpenRouter');

  // Ensure content is array
  $is_batch = is_array($content);
  $texts = $is_batch ? $content : [$content];

  switch ($api_engine) {
    case 'OpenRouter':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openrouter_api_key', '');
      $model = ptai_get_option('polytranslate_ai_api_options', 'openrouter_model', 'google/gemini-2.5-flash-lite');
      $temperature = (float) ptai_get_option('polytranslate_ai_api_options', 'openrouter_temperature', '0.1');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenRouter AI API key'];
      }
      $result = ptai_call_openrouter_batch($apiKey, $model, $texts, $langName, $defaultLang, $temperature);
      break;

    case 'OpenAI':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openai_api_key', '');
      $model = ptai_get_option('polytranslate_ai_api_options', 'openai_model', 'gpt-3.5-turbo');
      $temperature = (float) ptai_get_option('polytranslate_ai_api_options', 'openai_temperature', '0.1');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenAI AI API key'];
      }
      $result = ptai_call_openai_batch($apiKey, $model, $texts, $langName, $defaultLang, $temperature);
      break;

    case 'DeepL':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'deepl_api_key', '');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your DeepL AI API key'];
      }
      $result = ptai_call_deepl_batch($apiKey, $texts, $langSlug, $sourceLang);
      break;

    case 'Google':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'google_api_key', '');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your Google AI API key'];
      }
      $result = ptai_call_google_translate_batch($apiKey, $texts, $langSlug, $sourceLang);
      break;

    default:
      return ['success' => false, 'error' => 'Unsupported API engine'];
  }

  // Return single string if input was string, array if input was array
  if (!$is_batch && is_array($result) && isset($result[0])) {
    return $result[0];
  }

  return $result;
}

/**
 * Get the system prompt for translation AI calls
 *
 * @param string $defaultLang Source language name
 * @param string $langName Target language name
 * @return string The formatted system prompt
 */
function ptai_get_translation_system_prompt($defaultLang, $langName)
{
  return sprintf(
    'You are a professional translator. Translate the provided JSON array of texts from %s to %s.

CRITICAL RULES:
1. Return ONLY a valid JSON array with the same number of elements as the input
2. Each element must be the translation of the corresponding input element
3. Preserve HTML tags, attributes, and structure exactly - only translate visible text
4. Preserve WordPress shortcodes like [shortcode] and [/shortcode] unchanged
5. Do not add any explanations, comments, or markdown formatting
6. Do not wrap the response in code blocks
7. Maintain the exact array order

Example input: ["Hello", "<p>World</p>"]
Example output: ["Bonjour", "<p>Monde</p>"]',
    $defaultLang,
    $langName
  );
}

/**
 * OpenRouter API - Batch translation with JSON mode
 */
function ptai_call_openrouter_batch($apiKey, $model, $texts, $langName, $defaultLang, $temperature = 0.1)
{
  $systemPrompt = ptai_get_translation_system_prompt($defaultLang, $langName);

  $userContent = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $response = wp_remote_post('https://openrouter.ai/api/v1/chat/completions', [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json',
      'HTTP-Referer'  => home_url(),
      'X-Title'       => 'PolyTranslate AI'
    ],
    'body' => json_encode([
      'model' => $model,
      'temperature' => $temperature,
      'response_format' => ['type' => 'json_object'],
      'messages' => [
        [
          'role'    => 'system',
          'content' => $systemPrompt
        ],
        [
          'role'    => 'user',
          'content' => "Translate this JSON array and return only the translated array:\n\n" . $userContent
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
    $error = $body['error']['message'] ?? 'Unknown error from OpenRouter';
    return ['success' => false, 'error' => $error];
  }

  $content = trim($body['choices'][0]['message']['content']);

  // Remove markdown code blocks if present
  $content = preg_replace('/^```json\s*/i', '', $content);
  $content = preg_replace('/^```\s*/i', '', $content);
  $content = preg_replace('/\s*```$/', '', $content);

  $decoded = json_decode($content, true);

  if (!is_array($decoded)) {
    return ['success' => false, 'error' => 'Invalid JSON response from OpenRouter'];
  }

  // Handle nested structure (some models wrap in an object)
  if (isset($decoded['translations']) && is_array($decoded['translations'])) {
    return $decoded['translations'];
  }
  if (isset($decoded['texts']) && is_array($decoded['texts'])) {
    return $decoded['texts'];
  }
  if (isset($decoded[0]) || empty($decoded)) {
    return array_values($decoded);
  }

  // Try to find array in object
  foreach ($decoded as $key => $value) {
    if (is_array($value) && isset($value[0])) {
      return $value;
    }
  }

  return ['success' => false, 'error' => 'Could not extract translation array from response'];
}

/**
 * OpenAI API - Batch translation with JSON mode
 */
function ptai_call_openai_batch($apiKey, $model, $texts, $langName, $defaultLang, $temperature = 0.1)
{
  $systemPrompt = ptai_get_translation_system_prompt($defaultLang, $langName);

  $userContent = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode([
      'model' => $model,
      'temperature' => $temperature,
      'response_format' => ['type' => 'json_object'],
      'messages' => [
        [
          'role'    => 'system',
          'content' => $systemPrompt
        ],
        [
          'role'    => 'user',
          'content' => "Translate this JSON array and return only the translated array:\n\n" . $userContent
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
    $error = $body['error']['message'] ?? 'Unknown error from OpenAI';
    return ['success' => false, 'error' => $error];
  }

  $content = trim($body['choices'][0]['message']['content']);

  // Remove markdown code blocks if present
  $content = preg_replace('/^```json\s*/i', '', $content);
  $content = preg_replace('/^```\s*/i', '', $content);
  $content = preg_replace('/\s*```$/', '', $content);

  $decoded = json_decode($content, true);

  if (!is_array($decoded)) {
    return ['success' => false, 'error' => 'Invalid JSON response from OpenAI'];
  }

  // Handle possible nested structures
  if (isset($decoded['translations']) && is_array($decoded['translations'])) {
    return $decoded['translations'];
  }
  if (isset($decoded['texts']) && is_array($decoded['texts'])) {
    return $decoded['texts'];
  }
  if (isset($decoded[0]) || empty($decoded)) {
    return array_values($decoded);
  }

  // Try to find array in object
  foreach ($decoded as $key => $value) {
    if (is_array($value) && isset($value[0])) {
      return $value;
    }
  }

  return ['success' => false, 'error' => 'Could not extract translation array from response'];
}

/**
 * DeepL API - Batch translation
 * DeepL supports multiple texts in a single request
 */
function ptai_call_deepl_batch($apiKey, $texts, $langSlug, $sourceLang = '')
{
  // Determine which endpoint to use based on the API key suffix
  $apiUrl = 'https://api.deepl.com/v2/translate';
  if (strpos($apiKey, ':fx') !== false) {
    $apiUrl = 'https://api-free.deepl.com/v2/translate';
  }

  // Build request body with multiple texts
  $body = [
    'text' => array_values($texts),
    'target_lang' => strtoupper($langSlug),
    'tag_handling' => 'html',
    'tag_handling_version' => 'v2',
    'preserve_formatting' => true,
  ];

  if (!empty($sourceLang)) {
    $body['source_lang'] = strtoupper($sourceLang);
  }

  $response = wp_remote_post($apiUrl, [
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
    $error = $body['message'] ?? 'Unknown error from DeepL';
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
function ptai_call_google_translate_batch($apiKey, $texts, $langSlug, $sourceLang)
{
  $url = 'https://translation.googleapis.com/language/translate/v2?key=' . urlencode($apiKey);

  // Build request with multiple texts
  $body = [
    'q' => array_values($texts),
    'target' => strtolower($langSlug),
    'format' => 'html',
  ];

  if (!empty($sourceLang)) {
    $body['source'] = strtolower($sourceLang);
  }

  $response = wp_remote_post($url, [
    'headers' => [
      'Content-Type' => 'application/json'
    ],
    'body' => json_encode($body),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);

  if (!isset($body['data']['translations']) || !is_array($body['data']['translations'])) {
    $error = $body['error']['message'] ?? 'Unknown error from Google Translate';
    return ['success' => false, 'error' => $error];
  }

  // Extract translated texts in order
  $results = [];
  foreach ($body['data']['translations'] as $translation) {
    $translatedText = $translation['translatedText'] ?? '';
    // Decode HTML entities returned by Google Translate
    $results[] = html_entity_decode($translatedText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  }

  return $results;
}
