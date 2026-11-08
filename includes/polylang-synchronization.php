<?php

/**
 * Apply the plugin's per-field choices to Polylang custom field synchronization.
 */
if (! defined('ABSPATH')) exit;

class Ptai_Polylang_Synchronization
{
    public function __construct()
    {
        // Run after Polylang's wpml-config handler (priority 20).
        add_filter('pll_copy_post_metas', [$this, 'filter_post_metas'], 30, 4);
        add_filter('pll_copy_term_metas', [$this, 'filter_term_metas'], 30, 4);
    }

    public function filter_post_metas($metas, $sync = false, $from = 0, $to = 0)
    {
        if (! is_array($metas)) {
            return $metas;
        }

        $post_type = $from ? get_post_type($from) : false;
        if ($post_type) {
            $metas = ptai_apply_meta_sync_choices($metas, $post_type, false, true, $sync);
        }

        return $metas;
    }

    public function filter_term_metas($metas, $sync = false, $from = 0, $to = 0)
    {
        if (! is_array($metas)) {
            return $metas;
        }

        $term = $from ? get_term($from) : false;
        if ($term && ! is_wp_error($term)) {
            $metas = ptai_apply_meta_sync_choices($metas, $term->taxonomy, true, true, $sync);
        }

        return $metas;
    }
}

new Ptai_Polylang_Synchronization();
