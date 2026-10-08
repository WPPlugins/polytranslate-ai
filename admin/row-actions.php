<?php
if (!defined('ABSPATH')) exit;

/**
 * Adds AI-translate / retranslate icons into Polylang's own per-language
 * admin columns (posts) and a simple "create translation" link for terms,
 * plus the optional meta-fields debug table in row actions.
 *
 * Always translates FROM the default-language original, even when viewing
 * a non-default row — chaining translation through an intermediate
 * language compounds errors, so every link resolves back to the source.
 * The only exception: when no default-language original exists (content
 * written directly in a non-default language), that post/term acts as its
 * own source so every missing language — including the default one — can
 * still be created from its row.
 */
class PTAI_Row_Translations
{
    private $translate_categories;
    private $translate_tags;
    private $translate_custom_taxonomies;
    private $show_meta_fields;
    private $enabled_taxonomies = null;
    private $automatic_retranslation;
    private $languages = null;
    private $premium = false;

    public function __construct()
    {
        $this->translate_categories        = ptai_get_option('polytranslate_ai_options', 'translate_categories', 1);
        $this->translate_tags              = ptai_get_option('polytranslate_ai_options', 'translate_tags', 1);
        $this->translate_custom_taxonomies = ptai_get_option('polytranslate_ai_options', 'translate_custom_taxonomies', 1);
        $this->show_meta_fields            = ptai_get_option('polytranslate_ai_advanced_options', 'show_meta_fields', 0);
        $this->automatic_retranslation = ptai_get_option('polytranslate_ai_options', 'automatic_retranslation_detection', 1);
        $this->premium = ptai_fs()->can_use_premium_code__premium_only() ? true : false;

        add_action('admin_init', [$this, 'register_column_hooks']);

        if ($this->show_meta_fields) {
            add_filter('post_row_actions', [$this, 'maybe_show_meta_fields'], 10, 2);
            add_filter('page_row_actions', [$this, 'maybe_show_meta_fields'], 10, 2);
            add_action('admin_init', [$this, 'register_meta_field_hooks']);
        }
    }

    public function register_column_hooks()
    {
        if (function_exists('pll_get_post')) {
            foreach (get_post_types(['public' => true]) as $post_type) {
                add_action("manage_{$post_type}_posts_custom_column", [$this, 'render_post_column'], 11, 2);
            }
        }

        if (function_exists('pll_get_term')) {
            foreach ($this->get_enabled_taxonomies() as $taxonomy) {
                add_filter("manage_{$taxonomy}_custom_column", [$this, 'render_term_column'], 11, 3);
            }
        }
    }

    public function register_meta_field_hooks()
    {
        foreach ($this->get_enabled_taxonomies() as $taxonomy) {
            add_filter("{$taxonomy}_row_actions", [$this, 'maybe_show_meta_fields'], 10, 2);
        }
    }

    public function render_post_column($column, $post_id)
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped inside get_translation_flag_html().
        echo $this->get_translation_flag_html($column, $post_id, 'post');
    }

    public function render_term_column($out, $column, $term_id)
    {
        return $out . $this->get_translation_flag_html($column, $term_id, 'term');
    }

    /**
     * Shared dispatcher for both post and term language columns.
     */
    private function get_translation_flag_html($column, $object_id, $type)
    {
        if (strpos($column, 'language_') !== 0 || !current_user_can('edit_posts')) {
            return '';
        }

        $target_slug  = substr($column, 9);
        $default_lang = function_exists('pll_default_language') ? pll_default_language() : '';

        return $type === 'post'
            ? $this->get_post_flag_html($object_id, $target_slug, $default_lang)
            : $this->get_term_flag_html($object_id, $target_slug, $default_lang);
    }

    private function get_post_flag_html($post_id, $target_slug, $default_lang)
    {
        if (!function_exists('pll_get_post_language') || !function_exists('pll_get_post')) {
            return '';
        }

        $source_lang = pll_get_post_language($post_id);
        if (!$source_lang) {
            return '';
        }

        // Always resolve back to the default-language original, even when viewing a non-default row.
        $default_id  = $source_lang === $default_lang ? $post_id : pll_get_post($post_id, $default_lang);
        $source_slug = $default_lang;
        if (!$default_id) {
            // No default-language original exists (e.g. the post was written directly in a
            // non-default language): the post itself acts as the translation source so its
            // row can create every missing language — including the default one.
            $default_id  = $post_id;
            $source_slug = $source_lang;
        }

        // The post's own language column — "update all" lives here, default-language rows only
        if ($target_slug === $source_lang) {
            if (!$this->automatic_retranslation || !$this->premium) return '';
            return $source_lang === $default_lang ? $this->get_retranslate_all_link($default_id, $default_lang) : '';
        }

        $translated_id = (int) pll_get_post($post_id, $target_slug);

        if ($translated_id) {
            if (!$this->automatic_retranslation || !$this->premium) return '';
            if ($source_lang === $default_lang && PTAI_Outdated_Handler::is_outdated($translated_id)) {
                $lang = $this->get_language($target_slug);
                return $lang ? $this->get_retranslate_link($default_id, $target_slug, $translated_id, $default_lang, $lang['name']) : '';
            }
            return ''; // Already in sync
        }

        $lang = $this->get_language($target_slug);
        return $lang ? $this->get_create_link('post_type=' . get_post_type($default_id) . '&id=' . $default_id, $source_slug, $lang) : '';
    }

    private function get_term_flag_html($term_id, $target_slug, $default_lang)
    {
        if (!function_exists('pll_get_term_language') || !function_exists('pll_get_term')) {
            return '';
        }

        $term = get_term($term_id);
        if (!$term || is_wp_error($term) || !in_array($term->taxonomy, $this->get_enabled_taxonomies(), true)) {
            return '';
        }

        $source_lang = pll_get_term_language($term_id);
        if (!$source_lang) {
            return '';
        }

        // Always resolve back to the default-language original, even when viewing a non-default row.
        $default_id  = $source_lang === $default_lang ? $term_id : pll_get_term($term_id, $default_lang);
        $source_slug = $default_lang;
        if (!$default_id) {
            // No default-language original exists (e.g. the term was created directly in a
            // non-default language): the term itself acts as the translation source so its
            // row can create every missing language — including the default one.
            $default_id  = $term_id;
            $source_slug = $source_lang;
        }

        // The term's own language column — "update all" lives here, default-language rows only
        if ($target_slug === $source_lang) {
            if (!$this->automatic_retranslation || !$this->premium) return '';
            return $source_lang === $default_lang ? $this->get_term_retranslate_all_link($default_id, $default_lang, $term->taxonomy) : '';
        }

        $translated_id = (int) pll_get_term($term_id, $target_slug);

        if ($translated_id) {
            if (!$this->automatic_retranslation || !$this->premium) return '';
            if ($source_lang === $default_lang && PTAI_Outdated_Handler::is_outdated($translated_id, 'term')) {
                $lang = $this->get_language($target_slug);
                return $lang ? $this->get_term_retranslate_link($default_id, $target_slug, $translated_id, $default_lang, $lang['name'], $term->taxonomy) : '';
            }
            return ''; // Already in sync
        }

        $lang = $this->get_language($target_slug);
        return $lang ? $this->get_create_link("post_type={$term->taxonomy}&term_id={$default_id}", $source_slug, $lang) : '';
    }

    /** Create a missing translation — goes through the original create endpoint. */
    private function get_create_link($item, $source_lang, $lang)
    {
        $url = admin_url('admin-ajax.php?action=polytranslate_ai_translate_content&' . $item
            . '&source=' . rawurlencode($source_lang)
            . '&slug=' . rawurlencode($lang['slug'])
            . '&_wpnonce=' . wp_create_nonce('polytranslate-ai-nonce'));

        // translators: %s: Language name.
        $title = sprintf(__('Translate to %s', 'polytranslate-ai'), $lang['name']);

        return '<a title="' . esc_attr($title) . '" href="' . esc_url($url) . '" class="ptai-ai-translate-link" id="ptai-ai-action-link">' . $lang['flag'] . '</a>';
    }

    /** Refresh one stale translation — goes through the dedicated retranslate endpoint. */
    private function get_retranslate_link($source_id, $target_slug, $translated_id, $source_lang, $lang_name)
    {
        
        $outdated_fields = PTAI_Outdated_Handler::get_outdated_fields($translated_id, 'post');
        $url = admin_url('admin-ajax.php?action=polytranslate_ai_retranslate'
            . '&type=post'
            . '&id=' . $source_id
            . '&slug=' . rawurlencode($target_slug)
            . '&target_id=' . $translated_id
            . '&_wpnonce=' . wp_create_nonce('polytranslate-ai-nonce'));

        // translators: %s: Language name.
        $title = sprintf(__('Update %s', 'polytranslate-ai'), $lang_name);

        return '<a title="' . esc_attr($title) . '" href="' . esc_url($url) . '" class="ptai-ai-retranslate-link" id="ptai-ai-action-link" outdated-fields="' . esc_attr(implode(',', $outdated_fields)) . '"><span class="dashicons dashicons-update"></span></a>';
    }

    /** Refresh every stale translation of this post in one click. */
    private function get_retranslate_all_link($source_id, $source_lang)
    {
        if (!function_exists('pll_get_post_translations')) return '';
        

        $any_outdated = false;
        // Scan All Translated content for outdated
        foreach (pll_get_post_translations($source_id) as $slug => $translated_id) {
            if ($slug === $source_lang || (int) $translated_id === (int) $source_id) {
                continue;
            }
            if (PTAI_Outdated_Handler::is_outdated((int) $translated_id)) {
                $any_outdated = true;
                break;
            }
        }
        if (!$any_outdated) {
            return '';
        }

        $url = admin_url('admin-ajax.php?action=polytranslate_ai_retranslate'
            . '&type=post'
            . '&id=' . $source_id
            . '&_wpnonce=' . wp_create_nonce('polytranslate-ai-nonce'));

        return '<a title="' . esc_attr__('Update all translations', 'polytranslate-ai') . '" href="' . esc_url($url) . '" class="ptai-ai-retranslate-all-link" id="ptai-ai-action-link"><span class="dashicons dashicons-controls-repeat"></span></a>';
    }

    /** Refresh one stale term translation — goes through the retranslate endpoint with type=term. */
    private function get_term_retranslate_link($source_id, $target_slug, $translated_id, $source_lang, $lang_name, $taxonomy)
    {
        
        $outdated_fields = PTAI_Outdated_Handler::get_outdated_fields($translated_id, 'term');
        $url = admin_url('admin-ajax.php?action=polytranslate_ai_retranslate'
            . '&type=term'
            . '&id=' . $source_id
            . '&slug=' . rawurlencode($target_slug)
            . '&target_id=' . $translated_id
            . '&taxonomy=' . rawurlencode($taxonomy)
            . '&_wpnonce=' . wp_create_nonce('polytranslate-ai-nonce'));

        // translators: %s: Language name.
        $title = sprintf(__('Update %s', 'polytranslate-ai'), $lang_name);

        return '<a title="' . esc_attr($title) . '" href="' . esc_url($url) . '" class="ptai-ai-retranslate-link" id="ptai-ai-action-link" outdated-fields="' . esc_attr(implode(',', $outdated_fields)) . '"><span class="dashicons dashicons-update"></span></a>';
    }

    /** Refresh every stale term translation in one click. */
    private function get_term_retranslate_all_link($source_id, $source_lang, $taxonomy)
    {
        if (!function_exists('pll_get_term_translations')) return '';
        

        $any_outdated = false;
        foreach (pll_get_term_translations($source_id) as $slug => $translated_id) {
            if ($slug === $source_lang || (int) $translated_id === (int) $source_id) {
                continue;
            }
            if (PTAI_Outdated_Handler::is_outdated((int) $translated_id, 'term')) {
                $any_outdated = true;
                break;
            }
        }
        if (!$any_outdated) {
            return '';
        }

        $url = admin_url('admin-ajax.php?action=polytranslate_ai_retranslate'
            . '&type=term'
            . '&id=' . $source_id
            . '&taxonomy=' . rawurlencode($taxonomy)
            . '&_wpnonce=' . wp_create_nonce('polytranslate-ai-nonce'));

        return '<a title="' . esc_attr__('Update all translations', 'polytranslate-ai') . '" href="' . esc_url($url) . '" class="ptai-ai-retranslate-all-link" id="ptai-ai-action-link"><span class="dashicons dashicons-controls-repeat"></span></a>';
    }

    private function get_language($slug)
    {
        if (null === $this->languages) {
            $this->languages = [];
            if (function_exists('pll_the_languages')) {
                foreach ((array) pll_the_languages(['raw' => true, 'hide_if_empty' => false, 'show_flags' => true]) as $l) {
                    $this->languages[$l['slug']] = $l;
                }
            }
        }
        return $this->languages[$slug] ?? null;
    }

    private function get_enabled_taxonomies()
    {
        if (null !== $this->enabled_taxonomies) {
            return $this->enabled_taxonomies;
        }

        $taxonomies = [];
        if ($this->translate_categories)        $taxonomies[] = 'category';
        if ($this->translate_tags)              $taxonomies[] = 'post_tag';
        if ($this->translate_custom_taxonomies) $taxonomies = array_merge($taxonomies, get_taxonomies(['_builtin' => false], 'names'));

        return $this->enabled_taxonomies = $taxonomies;
    }


    public function maybe_show_meta_fields($actions, $object)
    {
        if (!$this->show_meta_fields) {
            return $actions;
        }

        $meta_fields = $object instanceof WP_Term
            ? get_term_meta($object->term_id)
            : get_post_meta($object->ID);

        if (empty($meta_fields)) {
            return $actions;
        }

        $hidden = ['_elementor_data', '_uag_page_assets', '_elementor_controls_usage'];
        $rows  = '';
        $count = 0;
        foreach ($meta_fields as $key => $values) {
            if (in_array($key, $hidden, true)) {
                continue;
            }
            foreach ($values as $value) {
                $value_str  = is_scalar($value) ? (string) $value : wp_json_encode($value);
                $value_full = $value_str;
                $value_disp = mb_strlen($value_full) > 200
                    ? mb_substr($value_full, 0, 200) . '…'
                    : $value_full;

                $rows .= sprintf(
                    '<tr><td class="ptai-meta-key" title="%s">%s</td><td class="ptai-meta-value" title="%s">%s</td></tr>',
                    esc_attr($key),
                    esc_html($key),
                    esc_attr($value_full),
                    esc_html($value_disp)
                );
                $count++;
            }
        }

        if (!$rows) {
            return $actions;
        }

        printf(
            '<div class="polytranslate-ai-meta-wrap" role="region" aria-label="%s">
                <div class="polytranslate-ai-meta-header">
                    <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
                    <span>%s</span>
                    <span class="ptai-meta-count">%d</span>
                </div>
                <table class="polytranslate-ai-meta-table">
                    <thead><tr>
                        <th scope="col">%s</th>
                        <th scope="col">%s</th>
                    </tr></thead>
                    <tbody>%s</tbody>
                </table>
            </div>',
            esc_attr__('Meta fields', 'polytranslate-ai'),
            esc_html__('Meta fields', 'polytranslate-ai'),
            (int) $count,
            esc_html__('Meta Key', 'polytranslate-ai'),
            esc_html__('Meta Value', 'polytranslate-ai'),
            wp_kses_post($rows)
        );

        return $actions;
    }
}

new PTAI_Row_Translations();
