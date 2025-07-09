=== PolyTranslate AI for Polylang ===
Contributors: almhdy  
Tags: polylang, multilingual, translation, woocommerce, ai translation
Requires at least: 5.5
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv3
License URI: https://opensource.org/licenses/GPL-3.0

🚀 AI translator for Polylang! Auto-translate posts, WooCommerce & SEO metadata with OpenAI/DeepL. Supports Yoast, Rank Math & more.

== Description ==

**PolyTranslate AI for Polylang** brings powerful AI-based translation tools to your multilingual WordPress website.

This plugin uses your own API keys to connect with top translation engines such as OpenAI (ChatGPT), DeepL Pro, Google Translate, and OpenRouter. It makes it easy to translate your site's content and metadata with a single click — directly within the WordPress admin.

**This plugin is not affiliated with the developers of Polylang.**

Note : This plugin works with Polylang. Make sure you have [Polylang](https://wordpress.org/plugins/polylang/) installed.

PolyTranslate AI includes both free and premium features. See below for the breakdown.

== Free Features ==

- Translate WordPress **posts** and **pages** instantly
- Translate **WooCommerce Products**
- Translate **custom post types**
- Use your own API keys from:
  - OpenAI (ChatGPT, GPT-4o, GPT-4-turbo)
  - DeepL Pro
  - Google Translate API
  - OpenRouter.ai
- Choose models and control temperature settings
- Tabbed settings interface
- Easy-to-use interface inside WordPress admin

== Premium Features ==

- Translate **categories** and **tags**
- Translate **custom taxonomies**
- **Bulk translation** for faster content localization
- Translate **SEO meta descriptions** for:
  - **Yoast**
  - **Rank Math**
  - **SEOPress**
  - **All in One SEO Pack**

== External Services ==

PolyTranslate AI connects to the following third-party APIs to provide translation services. **You must provide your own API keys** for these services:

1. **OpenAI (ChatGPT/GPT-4)**  
   - **Purpose**: Translates content using AI models.  
   - **Data Sent**: Post/page content, language codes, and your API key.  
   - **Links**: [Terms of Service](https://openai.com/policies/terms-of-use) | [Privacy Policy](https://openai.com/policies/privacy-policy)  

2. **DeepL Pro**  
   - **Purpose**: High-quality machine translations.  
   - **Data Sent**: Post/page content, source/target languages, and your API key.  
   - **Links**: [Terms of Service](https://www.deepl.com/pro-license/) | [Privacy Policy](https://www.deepl.com/privacy/)  

3. **Google Translate API**  
   - **Purpose**: Machine translations via Google Cloud.  
   - **Data Sent**: Post/page content, language codes, and your API key.  
   - **Links**: [Terms of Service](https://policies.google.com/terms) | [Privacy Policy](https://policies.google.com/privacy)  

4. **OpenRouter.ai**  
   - **Purpose**: Alternative API gateway for multiple AI models.  
   - **Data Sent**: Post/page content, language codes, and your API key.  
   - **Links**: [Terms of Service](https://openrouter.ai/terms) | [Privacy Policy](https://openrouter.ai/privacy)  

**Note**: This plugin only sends data to these services when you manually trigger a translation or use bulk translation. Your API keys are stored securely in your WordPress database and are never shared with the plugin developer.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/polytranslate-ai` directory, or install it via the WordPress plugin repository.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to **PolyTranslate AI > Settings** to configure your API keys and preferences.

== Frequently Asked Questions ==

= Is this plugin free? =  
Yes, the core plugin is free and includes powerful features. Some advanced functionality (like taxonomy translation and extended SEO plugin support) is available with a premium license.

= Is this plugin affiliated with Polylang? =  
No. This plugin is not affiliated with or endorsed by the developers of Polylang.

= Do I need API keys? =  
Yes. You will need your own API keys for OpenAI, DeepL, Google Translate, or OpenRouter to use their respective services.

= Can I translate custom post types and taxonomies? =  
Yes, this is available in the premium version.

= Which SEO plugins are supported? =  
- Premium: Yoast, Rank Math, SEOPress, All in One SEO Pack

== Screenshots ==
1. API Settings.
2. Translation Settings.
3. Single Translation.
4. Bulk Translation.

== Upgrade Notice ==

1.0.0 — Initial release of PolyTranslate AI for Polylang. Supports AI-powered translations using OpenAI, DeepL, Google, and OpenRouter.

== Changelog ==

= 1.0.0 =
* Initial release
