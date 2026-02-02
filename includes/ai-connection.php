<?php
if (!defined('ABSPATH')) exit;
// AI Connection - Improved Version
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

  switch ($api_engine) {
    case 'OpenRouter':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openrouter_api_key', '');
      $model = ptai_get_option('polytranslate_ai_api_options', 'openrouter_model', 'google/gemini-2.5-flash-lite');
      $temperature = (float) ptai_get_option('polytranslate_ai_api_options', 'openrouter_temperature', '0.1');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenRouter AI API key'];
      }
      $connection = ptai_call_openrouter($apiKey, $model, $content, $langName, $defaultLang, $temperature);
      break;
    case 'OpenAI':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'openai_api_key', '');
      $model = ptai_get_option('polytranslate_ai_api_options', 'openai_model', 'gpt-3.5-turbo');
      $temperature = (float) ptai_get_option('polytranslate_ai_api_options', 'openai_temperature', '0.1');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your OpenAI AI API key'];
      }
      $connection = ptai_call_openai($apiKey, $model, $content, $langName, $defaultLang, $temperature);
      break;
    case 'DeepL':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'deepl_api_key', '');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your DeepL AI API key'];
      }
      $connection = ptai_call_deepl($apiKey, $content, $langSlug, $sourceLang);
      break;
    case 'Google':
      $apiKey = ptai_get_option('polytranslate_ai_api_options', 'google_api_key', '');
      if (empty($apiKey)) {
        return ['success' => false, 'error' => 'Please configure your Google AI API key'];
      }
      $connection = ptai_call_google_translate($apiKey, $content, $langSlug, $sourceLang);
      break;
    default:
      return ['success' => false, 'error' => 'Unsupported API engine'];
  }

  return $connection;
}

// Define the shared AI prompt globally using heredoc
$polytranslate_ai_prompt = "You are a professional translator.

Translate everything in the user's message from {defaultLang} to {langName}.

Important rules:
1. If the content includes HTML tags, do not translate or change the HTML tags — only translate the visible text between the tags.
2. Keep the HTML structure, tag names, attributes, indentation, and spacing exactly the same.
3. If the content does NOT contain HTML, translate it normally.
4. Do not add or remove any words.
5. Do not add explanations, extra text, or comments.
6. Only output the translated result — no extra messages.";


// OpenRouter API call function
function ptai_call_openrouter($apiKey, $model, $content, $langName, $defaultLang, $temperature = 0.1)
{
  global $polytranslate_ai_prompt;
  // Inject the dynamic language placeholders into the prompt
  $final_prompt = str_replace(
    ['{defaultLang}', '{langName}'],
    [$defaultLang, $langName],
    $polytranslate_ai_prompt
  );
  $response = wp_remote_post('https://openrouter.ai/api/v1/chat/completions', [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode([
      'model' => $model,
      'temperature' => $temperature,
      'messages' => [
        [
          'role'    => 'system',
          'content' => $final_prompt
        ],
        [
          'role'    => 'user',
          'content' => $content
        ]
      ]
    ]),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);
  if (isset($body['choices'][0]['message']['content'])) {
    return trim($body['choices'][0]['message']['content']);
  } else {
    return ['success' => false, 'error' => $body['error']['message'] ?? 'Unknown error'];
  }
}

// OpenAI API call function
function ptai_call_openai($apiKey, $model, $content, $langName, $defaultLang, $temperature = 0.1)
{
  global $polytranslate_ai_prompt;
  // Inject the dynamic language placeholders into the prompt
  $final_prompt = str_replace(
    ['{defaultLang}', '{langName}'],
    [$defaultLang, $langName],
    $polytranslate_ai_prompt
  );
  $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
    'headers' => [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode([
      'model' => $model,
      'temperature' => $temperature,
      'messages' => [
        [
          'role'    => 'system',
          'content' => $final_prompt
        ],
        [
          'role'    => 'user',
          'content' => $content
        ]
      ]
    ]),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);
  if (isset($body['choices'][0]['message']['content'])) {
    return trim($body['choices'][0]['message']['content']);
  } else {
    return ['success' => false, 'error' => $body['error']['message'] ?? 'Unknown error'];
  }
}

// DeepL API call function
function ptai_call_deepl($apiKey, $content, $langSlug, $sourceLang = '')
{
  // Determine which endpoint to use based on the API key suffix
  $apiUrl = 'https://api.deepl.com/v2/translate'; // Default to Pro URL

  if (strpos($apiKey, ':fx') !== false) {
    $apiUrl = 'https://api-free.deepl.com/v2/translate'; // Use Free URL
  }

  $response = wp_remote_post($apiUrl, [
    'headers' => [
      'Authorization' => 'DeepL-Auth-Key ' . $apiKey,
      'Content-Type'  => 'application/json'
    ],
    'body' => json_encode([
      'text' => [$content],
      'target_lang' => strtoupper($langSlug),
      'tag_handling' => 'html',
      'preserve_formatting' => true,
      'tag_handling_version' => 'v2',
    ]),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);
  if (isset($body['translations'][0]['text'])) {
    return trim($body['translations'][0]['text']);
  } else {
    return ['success' => false, 'error' => $body['message'] ?? 'Unknown error'];
  }
}

// Google Translate API call function
function ptai_call_google_translate($apiKey, $content, $langSlug, $sourceLang)
{
  $response = wp_remote_post('https://translation.googleapis.com/language/translate/v2?key=' . urlencode($apiKey), [
    'headers' => [
      'Content-Type' => 'application/json'
    ],
    'body' => json_encode([
      'q' => $content,
      'source' => strtolower($sourceLang),
      'target' => strtolower($langSlug),
      'format' => 'html',
    ]),
    'timeout' => 240,
  ]);

  if (is_wp_error($response)) {
    return ['success' => false, 'error' => $response->get_error_message()];
  }

  $body = json_decode(wp_remote_retrieve_body($response), true);
  if (isset($body['data']['translations'][0]['translatedText'])) {
    return trim($body['data']['translations'][0]['translatedText']);
  } else {
    return ['success' => false, 'error' => $body['error']['message'] ?? 'Unknown error'];
  }
}
