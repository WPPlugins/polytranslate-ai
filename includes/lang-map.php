<?php
/**
 * Language code to name mapping for AI translation
 */

if (!defined('ABSPATH')) exit;

function ptai_get_lang_map() {
    return [
    'af'=>'Afrikaans', 'am'=>'Amharic', 'ar'=>'Arabic', 'az'=>'Azerbaijani', 'be'=>'Belarusian', 'bg'=>'Bulgarian', 'bn'=>'Bengali', 'bs'=>'Bosnian', 'ca'=>'Catalan', 'ceb'=>'Cebuano', 'cs'=>'Czech', 'cy'=>'Welsh', 'da'=>'Danish', 'de'=>'German', 'el'=>'Greek', 'en'=>'English', 'eo'=>'Esperanto', 'es'=>'Spanish', 'et'=>'Estonian', 'eu'=>'Basque', 'fa'=>'Persian', 'fi'=>'Finnish', 'fr'=>'French', 'fy'=>'Frisian', 'ga'=>'Irish', 'gd'=>'Scots Gaelic', 'gl'=>'Galician', 'gu'=>'Gujarati', 'ha'=>'Hausa', 'haw'=>'Hawaiian', 'he'=>'Hebrew', 'hi'=>'Hindi', 'hmn'=>'Hmong', 'hr'=>'Croatian', 'ht'=>'Haitian Creole', 'hu'=>'Hungarian', 'hy'=>'Armenian', 'id'=>'Indonesian', 'ig'=>'Igbo', 'is'=>'Icelandic', 'it'=>'Italian', 'ja'=>'Japanese', 'jv'=>'Javanese', 'ka'=>'Georgian', 'kk'=>'Kazakh', 'km'=>'Khmer', 'kn'=>'Kannada', 'ko'=>'Korean', 'ku'=>'Kurdish', 'ky'=>'Kyrgyz', 'la'=>'Latin', 'lb'=>'Luxembourgish', 'lo'=>'Lao', 'lt'=>'Lithuanian', 'lv'=>'Latvian', 'mg'=>'Malagasy', 'mi'=>'Maori', 'mk'=>'Macedonian', 'ml'=>'Malayalam', 'mn'=>'Mongolian', 'mr'=>'Marathi', 'ms'=>'Malay', 'mt'=>'Maltese', 'my'=>'Burmese', 'ne'=>'Nepali', 'nl'=>'Dutch', 'no'=>'Norwegian', 'ny'=>'Chichewa', 'pa'=>'Punjabi', 'pl'=>'Polish', 'ps'=>'Pashto', 'pt'=>'Portuguese', 'ro'=>'Romanian', 'ru'=>'Russian', 'rw'=>'Kinyarwanda', 'sd'=>'Sindhi', 'si'=>'Sinhala', 'sk'=>'Slovak', 'sl'=>'Slovenian', 'sm'=>'Samoan', 'sn'=>'Shona', 'so'=>'Somali', 'sq'=>'Albanian', 'sr'=>'Serbian', 'st'=>'Sesotho', 'su'=>'Sundanese', 'sv'=>'Swedish', 'sw'=>'Swahili', 'ta'=>'Tamil', 'te'=>'Telugu', 'tg'=>'Tajik', 'th'=>'Thai', 'tk'=>'Turkmen', 'tl'=>'Tagalog', 'tr'=>'Turkish', 'tt'=>'Tatar', 'ug'=>'Uyghur', 'uk'=>'Ukrainian', 'ur'=>'Urdu', 'uz'=>'Uzbek', 'vi'=>'Vietnamese', 'xh'=>'Xhosa', 'yi'=>'Yiddish', 'yo'=>'Yoruba', 'zh'=>'Chinese', 'zu'=>'Zulu',
  ];
}

/**
 * The language as each provider wants it, from the Polylang language code (pt-BR), not the slug (A4).
 */
function ptai_lang_code($slug, $engine) {
    $lang = function_exists('PLL') ? PLL()->model->get_language($slug) : null;
    $code = $lang ? $lang->w3c : $slug;           // pt-BR, zh-TW, ar
    $base = strtolower(strtok($code, '-'));         // pt, zh, ar
    if ($engine === 'DeepL') {
        $variants = ['pt-PT' => 'PT-PT', 'en-GB' => 'EN-GB', 'zh-TW' => 'ZH-HANT', 'zh-HK' => 'ZH-HANT'];
        return $variants[$code] ?? (['pt' => 'PT-BR', 'en' => 'EN-US', 'zh' => 'ZH-HANS'][$base] ?? strtoupper($base));
    }
    if ($engine === 'Google') {
        return in_array($code, ['pt-PT', 'zh-TW'], true) ? $code : $base;
    }
    if ($engine === 'GoogleFree') {
        // The website translator's own codes: iw for Hebrew, jw for Javanese, zh-CN for Chinese.
        return in_array($code, ['pt-PT', 'zh-TW'], true) ? $code : (['he' => 'iw', 'jv' => 'jw', 'zh' => 'zh-CN'][$base] ?? $base);
    }
    return (ptai_get_lang_map()[$base] ?? $base) . ($code !== $base ? " ($code)" : '');
}
