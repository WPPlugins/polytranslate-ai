=== PolyTranslate AI for Polylang ===
Contributors: almhdy, freemius
Tags: polylang, ai translation, automatic translation, translation, translate
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 7.0.0
License: GPLv3
License URI: https://opensource.org/licenses/GPL-3.0

AI automatic translation for Polylang. Translate posts, pages, WooCommerce, ACF, SEO meta & custom fields using OpenAI, DeepL, Google or OpenRouter.

== Description ==

https://youtu.be/x0TKE4xZF44

**With one click, you can automatically translate:**

- Posts and Pages
- Custom Post Types
- WooCommerce Products (including variable product variations), Categories, Tags, Attributes & Brands
- Categories and Tags
- Custom Taxonomies
- AI Custom Fields Translation (ACF, Meta Box, etc.) - Pro
- SEO meta data (Yoast, Rank Math, SEOPress, AIOSEO) - Pro
- Elementor pages, Elementor Pro templates & template references - Pro
- Gutenberg block content
- Polylang Strings (bulk AI translation) - Pro

This plugin enhances Polylang by adding professional AI translation capabilities directly inside the WordPress admin.

**This is NOT a standalone translation plugin** - it works exclusively with Polylang to add automatic translation capabilities.

== How It Works ==

1. Install and configure Polylang.
2. Install PolyTranslate AI.
3. Choose your translation service in PolyTranslate AI → Settings and add its API key if it needs one.
4. Open the list of the content you want to translate (Pages, Posts, Products, or a taxonomy).
5. On the row of the original item, find the column of the language you want to translate into and click the PolyTranslate AI flag icon (the small language flag next to Polylang's "+" icon).

   The flag only appears when that translation does not exist yet. You can also click Polylang's "+" icon: the new translation screen shows an "AI Translate" box with the same button.

6. PolyTranslate AI translates the title, content and excerpt, creates the translation, links it to the original, and saves it with the status chosen in Settings → Translation Settings.

Your translated content is saved as a normal Polylang translation.

== Key Features ==

- **Per-field Polylang Custom Fields Sync** - Choose which custom fields Polylang syncs.
- **Multiple Translation Services** - Google Translate (free, no API key), Google Cloud Translation, DeepL, OpenAI, OpenRouter, Google AI Studio (Gemini)
- **WooCommerce Variable Products** - Translated variable products get their variations; upsells and cross-sells point to the translated products
- **Slug Translation** - Use the translated title as the slug (Free); translate or keep the original slug (Pro)
- **Smart Language Detection** - Automatically detects source language
- **Update Internal Links in Translations** - Automatically update post links to point to translated versions.
- **Menu Sync** - Translated menus follow your default language menu automatically (items, order, links and settings).
- **Preserve Original Publish Date** - Keep the original post date on translations
- **Preserve Original Author** - Keep the original post author on translations
- **AI Custom Fields Translation (Pro)** - ACF text, textarea, WYSIWYG and link titles; Meta Box and other custom fields, including fields kept in several rows
- **Meta Box Fields (Pro)** - Complete Meta Box plugin support
- **Any Custom Fields (Pro)** - Universal custom field translation
- **Elementor Pages, Pro Templates & Atomic Widgets (Pro)** - Elementor pages, Elementor Pro templates and template references, Elementor v4 atomic widgets and fields from popular Elementor addons
- **AI Bulk Translation (Pro)** - Translate hundreds of posts at once
- **Bulk AI Translation of Polylang Strings (Pro)** - Translate all registered strings in bulk
- **AI SEO Meta Translation (Pro)** - (Yoast, Rank Math, SEOPress, All in One SEO Pack)
- **One Progress Dialog with Stop** - Long pages are translated in short steps, with progress, results and a Stop button
- **Automatic Retranslation Detection (Pro)** - Flags translations when the source text changes, so you know which translations need updating

== FREE vs Premium ==

The **Free version** includes:

✅ Posts & Pages Translation
✅ Custom Post Types Translation
✅ WooCommerce Products & Variable Products Translation
✅ WooCommerce Categories, Tags, Attributes & Brands
✅ Categories, Tags & Custom Taxonomies Translation
✅ Gutenberg Block Content Translation
✅ Update Internal Links in Translations
✅ Per-field Polylang Custom Fields Sync
✅ Menu Sync
✅ Preserve Original Publish Date
✅ Preserve Original Author
✅ Register Polylang Strings
✅ Unlimited Translations
✅ Multiple Translation Services (Google Translate free with no API key, Google Cloud Translation, DeepL, OpenAI, OpenRouter, Google AI Studio)
✅ Slug Translation (translated title)
✅ Language Auto-Detection

The **Premium version** includes:

✨ Everything in Free, plus:
✨ AI Bulk Translation
✨ Bulk AI Translation of Polylang Strings
✨ AI Custom Fields Translation (ACF, Meta Box, etc.)
✨ AI SEO Meta Translation
✨ Elementor Pages, Pro Templates & Atomic Widgets Translation
✨ Slug Translation Options (translate or keep the original slug)
✨ Priority Support
✨ Automatic Retranslation Detection

[How to Configure API Settings](https://www.youtube.com/watch?v=5JHaU3IGB3o)

[Translate ACF & Custom Meta Fields in WordPress](https://www.youtube.com/watch?v=9Hx3v5b_Tbc)

== External Services ==

PolyTranslate AI connects to third-party translation APIs when you trigger translations. **You control your data and costs**: provide your own API keys where a service needs one (Google Translate free needs no account or key):

1. OpenAI  
   - Links: [Terms](https://openai.com/policies/terms-of-use) | [Privacy](https://openai.com/policies/privacy-policy)

2. DeepL API (Free and Pro)
   - Links: [Terms](https://www.deepl.com/pro-license/) | [Privacy](https://www.deepl.com/privacy/)

3. Google Translate (free website translator and Cloud Translation API)  
   - Links: [Terms](https://policies.google.com/terms) | [Privacy](https://policies.google.com/privacy)

4. OpenRouter.ai  
   - Links: [Terms](https://openrouter.ai/terms) | [Privacy](https://openrouter.ai/privacy)

5. Google AI Studio (Gemini API)  
   - Links: [Terms](https://ai.google.dev/gemini-api/terms) | [Privacy](https://policies.google.com/privacy)

**This is a third-party addon for Polylang - not affiliated with or endorsed by Polylang.**

== Installation ==

**⚠️ PREREQUISITES: You MUST have Polylang installed first!**

**Quick Start (5 minutes):**

1. **Install & Configure Polylang**
   - Install [Polylang](https://wordpress.org/plugins/polylang/) if you haven't already
   - Go to Languages → Settings in your WordPress admin
   - Add your site's languages
   - Configure URL structure and language switcher

2. **Install PolyTranslate AI Addon**
   - Go to Plugins → Add New
   - Search for "PolyTranslate AI"
   - Click Install & Activate
   - (Or upload manually to `/wp-content/plugins/polytranslate-ai/`)

3. **Configure Translation API**
   - Go to **PolyTranslate AI → Settings**  
   - Choose your preferred translation service
   - Add its API key if it needs one (Google Cloud Translation, DeepL, OpenAI, OpenRouter, or Google AI Studio)
   - Save settings

4. **Start Translating**
   - Go to Pages, Posts, Products, or the taxonomy list
   - Make sure the language columns are visible in Screen Options
   - On the original item's row, click the PolyTranslate AI flag in the target language column
   - Wait for the translation to finish, then open the new translation to review it

[How to Configure API Settings](https://www.youtube.com/watch?v=5JHaU3IGB3o)

[Translate ACF & Custom Meta Fields in WordPress](https://www.youtube.com/watch?v=9Hx3v5b_Tbc)

== Frequently Asked Questions ==

= Does this work without Polylang? =
**No.** This is an addon that adds automatic translation to Polylang. You must install and configure [Polylang](https://wordpress.org/plugins/polylang/) first. Without Polylang, this plugin will not function at all.

= Why do I need both Polylang and this addon? =
**Polylang** handles the multilingual structure (language management, URL structure, language switcher, manual translations).
**PolyTranslate AI** handles automatic content translation (machine and AI translation with Google Translate, DeepL, OpenAI, OpenRouter or Google AI Studio).

= Do I need an API key? =
No. Google Translate (free) needs no account or API key and is the default on new sites. It runs in your browser, so keep the page open until the translation finishes. It is a basic machine translation engine: it does not use your site context or a custom prompt, Polylang strings bulk translation is not available with it, and it is not the best choice for quality. For higher quality and all features, choose DeepL, Google Cloud Translation, OpenAI, OpenRouter or Google AI Studio and add that service's API key.

= Is this an official Polylang product? =
No. This is an independent third-party addon created to work with Polylang. We are not affiliated with or endorsed by the Polylang team. We simply integrate with their excellent language management system.

= Will this work with Polylang Pro? =
Yes! This addon works with both the free Polylang and Polylang Pro. It extends either version with automatic AI translation capabilities.

= Is this plugin completely free? =
The core plugin is free with powerful translation features. Premium features (ACF fields, bulk translation, advanced SEO support) require a license, but you'll still save thousands compared to traditional translation methods.

= Can I translate Advanced Custom Fields? =
Yes, in the premium version. Set a field to Translate in Advanced Settings. Text, textarea and WYSIWYG fields and the title of a link field are translated. Other ACF types (numbers, images, choices, dates) keep the original value. Meta Box and other custom field plugins work the same way.

= Can I translate Polylang strings? =
Yes, in the Premium version. Enable Bulk AI Translation of Polylang Strings in Translation Settings, then go to Languages → Translations, use the AI Bulk Translate toolbar and click Fill Empty Translations (or Overwrite existing). Every engine works except Google Translate (free). The fill keeps HTML, skips format, tag and placeholder-only strings, and continues with the other languages if one language fails.

= Is there a restriction on how many languages I can translate? =
No. You can translate to as many languages as you want. Polylang handles the language management, and this addon translates content between those languages.

= What happens if I uninstall the plugin? Do all translations get lost or are they still there? =
All translations will still be there. This plugin only adds automatic translation capabilities. Once content is translated and saved, it becomes part of your WordPress database just like any other content.

= Where do I start a translation? =
Go to Pages, Posts, or Products. Make sure the original item has a language assigned in Polylang and the language columns are visible in Screen Options. On the row of the original item, click the PolyTranslate AI flag in the column of the language you want to create. The flag only appears when that translation does not exist yet. You can also click Polylang's "+" icon in that column: the new translation screen shows an "AI Translate" box with the same button. If you already created an empty translation manually, remove it first so the flag and the box reappear.

= Does this plugin support the classic editor? =
Yes. Translation is not tied to the editor: PolyTranslate AI translates the saved title, content and excerpt, so Gutenberg and the Classic Editor both work. Translation is started from the content list or from the AI Translate box on Polylang's new translation screen.

= Is my content secure? =
Your content goes only to the translation service you choose, and only when you start a translation. With an API key, it goes from your site to that service. With Google Translate (free), it goes from your browser to Google. We never see, store, or have access to your content or API keys.

= Can I translate WooCommerce stores? =
Yes! Both free and premium versions support WooCommerce products. The free version also includes categories, tags, attributes, and brands. Premium adds advanced WooCommerce SEO meta translation.

= Does it work with page builders? =
Premium version supports Elementor fully. Gutenberg works out of the box. Other page builders work for basic content - contact us for specific compatibility questions.

= How does Menu Sync work? =
Go to **PolyTranslate AI → Settings → Menu Sync** and turn on the menu locations you want to keep in sync. Every menu assigned to your default language becomes the reference: items, order, nesting, links, CSS classes, icons and any other menu item setting are mirrored into the menus of the languages you select.

Two things worth knowing:
* Page, archive and taxonomy items show the translated title from WordPress. Custom links keep the label from the reference menu. Once you edit a label in a translated menu, your text is kept and is not overwritten on later syncs.
* Items without a translation, or whose translation is still a draft, are skipped and counted on the same screen as "waiting for translation" or "waiting for their translation to be published". After the translation is published, save the menu again (or click Sync now on the same screen) and the item appears.

== Screenshots ==

1. OpenAI API Settings.
2. OpenRouter API Settings.
3. Single translation from the content list.
4. AI Bulk Translation.

== Changelog ==

= 7.0.0 =
* **NEW**: Google Translate (free, no API key) engine. It runs Google's website translator in your browser and is the default on new sites. Bulk translation of Polylang strings needs another engine.
* **NEW**: Google AI Studio (Gemini API) engine.
* **NEW**: "AI Translate" box on Polylang's new translation screen, so a translation can start from the "+" icon too.
* **NEW**: One progress dialog for every translation, with steps, results and a Stop button that really stops the work.
* **NEW**: Long pages are translated in short steps, so host time limits no longer cut them off.
* **NEW**: Slug Translation setting: use the translated title (Free), translate the original slug or keep it (Pro). A slug already taken gets the language code at the end.
* **NEW**: Translated WooCommerce variable products get their variations, and linked products (upsells, cross-sells) point to the translations.
* **NEW**: Elementor Pro templates, Theme Builder references and Elementor v4 atomic widgets are translated (Pro).
* **NEW**: More Elementor addon fields: Premium Addons, ElementsKit, Exclusive Addons, Master Addons, UAEL, Happy Addons, Elementor Pro forms, multi-step buttons and Loop Grid pagination (Pro).
* **NEW**: ACF fields set to Translate are translated by field type: text, textarea, WYSIWYG and link titles; other types keep the source value (Pro).
* **NEW**: Custom fields kept in several rows (Meta Box clones, WordPress custom fields) are translated row by row and keep their order (Pro).
* **NEW**: All in One SEO post texts are saved into AIOSEO's own table; Yoast, SEOPress and AIOSEO social titles and descriptions can be set to Translate in Advanced Settings (Pro).
* **NEW**: Option to delete the plugin's data on uninstall (off by default).
* **IMPROVED**: Menu Sync no longer deletes a translated menu item (and your edits to it) when its translation is unpublished: the item is hidden until the translation is published again. It also syncs on the first save and never creates duplicate items.
* **IMPROVED**: A translation stops as soon as any part fails, instead of saving a half-translated page, and the error shows the service's own reason and HTTP code.
* **IMPROVED**: Titles, excerpts, SEO texts and fields are sent with their context for more accurate AI translation.
* **IMPROVED**: Block editor content stays valid after translation; block attributes and their copies are translated once and the same way.
* **IMPROVED**: Placeholders, shortcodes, code samples, form fields and HTML attributes are kept intact on Google and DeepL.
* **IMPROVED**: New translations keep visibility, password, parent and menu order, get every taxonomy, and default to Draft.
* **IMPROVED**: Internal links point only to published translations.
* **IMPROVED**: Polylang strings bulk fill keeps HTML, goes on after a failing language and skips format, tag and placeholder strings (Pro).
* **IMPROVED**: The translate flag is shown only to users allowed to publish that content.
* **IMPROVED**: "Update all translations" is shown under the title when the language column is hidden (Pro).
* **IMPROVED**: The Advanced Settings tab loads faster on large sites.
* **FIXED**: Elementor translations are flagged as outdated only when text changes, and only the translated page's Elementor cache is reset.
* **FIXED**: Backslashes are kept in translated titles, excerpts, terms, SEO values and saved settings.
* **FIXED**: Canonical URLs are no longer copied to new translations.
* **FIXED**: Yoast term SEO data is rebuilt after the term is translated.
* **FIXED**: The translation language comes from Polylang's language code, not the slug.
* **FIXED**: Pages with no translatable text can be translated.

= 6.0.1 =
* **FIXED**: Term name and description changes are now detected when Polylang saves the translation group.
* **FIXED**: Yoast taxonomy SEO title and description changes now mark term translations as outdated.

= 6.0.0 =
* **NEW**: Per-field custom field behavior. Every custom field now has its own choice of Default, Sync, Copy once, Don't copy, or Translate (Pro), set from Advanced Settings for each post type and taxonomy. Translate copies the field once, then translates it with AI.
* **NEW**: Bulk apply a behavior to every field in a table at once, with optional multi-select exceptions.
* **NEW**: Per-field Polylang custom field synchronization for posts and terms, available in both Free and Pro.
* **IMPROVED**: Custom field handling for existing installs is migrated automatically. Fields previously marked as translatable become Translate.
* **IMPROVED**: ACF protected `_field_name` rows are hidden from Advanced Settings; the public field row remains the one you edit.
* **IMPROVED**: Clearer settings screens, with a Polylang status badge, language count, and a consistent "AI …" naming for Pro features.
* **IMPROVED**: The behavior controls in Advanced Settings have clearer labels for screen readers.
* **IMPROVED**: Advanced Settings tables sort and group by the chosen behavior and stay readable while filtering.
* **IMPROVED**: Advanced Settings table groups can be collapsed and expanded by clicking a group header.
* **IMPROVED**: Saving Advanced Settings stores only the fields currently shown, so hidden fields and fields outside the scan limit no longer keep old choices.
* **IMPROVED**: Advanced Settings hides internal WordPress, SEO, builder, and multilingual fields while keeping content fields such as SEO focus keywords and image alt text available.
* **IMPROVED**: Updated bundled translations and fixed plural forms in Arabic, German, Spanish, French, Portuguese, and Russian.
* **FIXED**: Real ACF field keys (including subfields) are never sent to the AI translator, even when the field is set to Translate. Values that only look like `field_…` are still translated.
* **FIXED**: AI-translated custom field values keep their backslashes.
* **FIXED**: `_wpb_` custom fields are visible in Advanced Settings.
* **FIXED**: Rank Math score fields are excluded from the custom field lists.
* **FIXED**: oEmbed cache fields (`_oembed_*`) are no longer copied to translations; WordPress regenerates the cache when needed.
* **FIXED**: `_wp_old_date` and Yoast SEO `_yoast_wpseo_linkdex` / `_yoast_wpseo_wordproof_timestamp` are no longer copied to translations.

= 5.5.0 =
* **NEW**: Translation status filters for taxonomy term lists, with an "Untranslated in …" option per language
* **IMPROVED**: A new translation gets its language and translation group as soon as it is created, so SEO plugins build indexables with the correct language and permalink
* **FIXED**: Custom fields are copied once and no longer duplicated on the source post, and internal fields (outdated/sync flags, edit locks, SEO primary-term and score data) are no longer copied to translations
* **FIXED**: Elementor data and serialized custom fields keep their backslashes when copied
* **FIXED**: Creating a translation no longer unlinks the other languages already in its translation group
* **FIXED**: The new translation is deleted instead of left orphaned when Polylang cannot link it to its source
* **FIXED**: Translation status filters in post lists now work with Polylang's untranslated filter and add a "Needs update" option
* **FIXED**: Long meta keys are no longer cut off in the meta settings table 

= 5.4.0 =
* **NEW**: Translation status filters in post lists to find untranslated posts and posts that need an update
* **IMPROVED**: Redesigned translation progress loader with a clear message, a timer and a progress counter
* **IMPROVED**: Bulk Translate scrolls to the target language selector when clicked
* **IMPROVED**: Updated default AI models (OpenRouter Gemini 3.5 Flash Lite, OpenAI GPT-4.1 mini)
* **IMPROVED**: Updated translations
* **FIXED**: Translation Settings no longer enable every option by themselves on the first save
* **FIXED**: Register Strings no longer turns the first saved word into an array, and its cache is cleared on the first save
* **FIXED**: aria_label attribute values are now translated

= 5.3.3 =
* **FIXED**: Translation is now aborted with an error message instead of creating a translation with untranslated content when the AI response is invalid
* **FIXED**: Custom AI Prompt instructions now take priority and no longer prevent translation of image alt/title attribute values
* **IMPROVED**: Premium features (Bulk Translation, SEO Meta, Bulk Polylang Strings, Automatic Retranslation) are now enabled by default
* **IMPROVED**: Updated translations

= 5.3.2 =
* **FIXED**: "Fill with AI" not detecting the fields on the Polylang Strings translations page in newer WordPress versions.

= 5.3.1 =
* **FIXED**: Fatal error when activating the premium version while the free version is active.

= 5.3.0 =
* **NEW**: Menu Sync - translated menus follow your default language menu automatically (items, order, nesting, links, item settings)
* **NEW**: Arabic (العربية), German, Spanish, French, Portuguese (Brazil) and Russian translations added
* **IMPROVED**: All admin and AJAX messages are now translatable
* **FIXED**: Admin language is now kept in AJAX requests

= 5.2.0 =
* **NEW**: Option to Custom AI Prompt
* **NEW**: Option to Preserve Original Title

= 5.1.3 =
* **FIXED**: show translate flags when no default-language original exists

= 5.1.2 =
* **FIXED**: Remove Polylang requirement

= 5.1.1 =
* **FIXED**: Polylang dependency slug to Polylang Pro

= 5.1.0 =
* **NEW**: Add automatic retranslation detection option
* **IMPROVED**: update plugin translations
* **IMPROVED**: Remove default language on bulk translation
* **IMPROVED**: style improvements

= 5.0.2 =
* **IMPROVED**: Compatibility with WordPress 7.0
* **NEW**: option to enable string replacement on default language

= 5.0.1 =
* **FIXED**: Referer header added to AI connection requests on google
* **NOTICE**: Model selection tips added to API tab
* **IMPROVED**: Support most of Essential Addon fields.

= 5.0.0 =
* **NEW**: Move Categories, Tags & Custom Taxonomies translation to Free version
* **NEW**: Move WooCommerce categories, tags, attributes & brands translation to Free version
* **NEW**: Move Preserve publish date & author options to Free version
* **NEW**: Move Polylang register strings to Free version
* **NEW**: API connection test handler & endpoint in settings page
* **IMPROVED**: Bulk translation now continues on partial failures
* **SECURITY**: Capability check updated from edit_posts to publish_posts
* **FIXED**: Multiple translate links on same page
* **FIXED**: Broken link in row action
* **FIXED**: Source title sent as array instead of string
* **FIXED**: Fatal error when WooCommerce is inactive
* **FIXED**: Incomplete AJAX response in translation handler
* **FIXED**: Table header markup in advanced settings tab

= 4.1.0 =
* **FIXED**: Nested array translation in block attributes
* **FIXED**: JSON code handling in block attributes
* **FIXED**: Duplicate space in Google API calls
* **FIXED**: Redundant translations between block attributes and HTML blocks
* **IMPROVED**: Enhanced styling and performance

= 4.0.0 =
* **NEW**: Automatic translation for polylang strings
* **NEW**: Option to register strings to polylang
* **IMPROVED**: Link target translation functionality

= 3.0.2 =
* **FIXED**: Translation of content containing special characters
* **IMPROVED**: Block attributes translation for better Gutenberg compatibility

= 3.0.1 =
* **FIXED**: Could not extract translation array from response

= 3.0.0 =
* **NEW**: Option to Preserve original publish author
* **NEW**: Smart batch translation for long content to prevent timeouts
* **NEW**: Reduced API cost by sending visible text only
* **NEW**: Rank Math focus keyword translation
* **IMPROVED**: Faster translation processing for large content
* **FIXED**: Gutenberg compatibility issues


= 2.2.0 =
* **NEW**: Added option to preserve original publish date

= 2.1.3 =
* Fixed Bugs
* Work with deepL free and Pro
* Fix DeepL issue with Gutenberg editor

= 2.1.2 =
* Fixed: Compatibility with latest Polylang version
* Fixed Bugs

= 2.1.1 =
* Fixed Bugs
* Enhanced security

= 2.1.0 =
* **NEW**: Add SEO meta title translation support
* Fixed Bugs

= 2.0.5 =
* Fix Skip Polylang language switcher links

= 2.0.4 =
* Fixed Bugs

= 2.0.3 =
* Fixed Bugs

= 2.0.2 =
* **NEW**: Add Translate Link Targets

= 2.0.1 =
* Fixed Bugs

= 2.0.0 =
* **NEW**: Advanced Custom Fields (ACF) complete integration - translate all ACF field types
* **NEW**: Meta Box plugin support - translate Meta Box custom fields
* **NEW**: Universal custom fields translation - works with any custom field plugin
* **NEW**: Enhanced bulk translation with progress indicators
* **IMPROVED**: Faster translation processing for large content
* **IMPROVED**: Better error handling and user feedback
* **FIXED**: Minor UI improvements and bug fixes

= 1.1.0 =
* NEW: Added compatibility for translating Elementor pages
* IMPROVED: Enhanced WooCommerce product translation  
* FIXED: Various stability improvements

= 1.0.0 =
* Initial release with OpenAI, DeepL, Google Translate, and OpenRouter support
* Free translation for posts, pages, and WooCommerce products
* Premium features for taxonomies and SEO plugin integration