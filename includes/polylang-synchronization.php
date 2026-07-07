<?php

/**
 * Disable synchronization of specific custom fields in Polylang.
 */
if (! defined('ABSPATH')) exit;

class Ptai_Polylang_Synchronization
{
    private $post_meta_fields;
    private $taxonomy_meta_fields;

    public function __construct()
    {
        $this->post_meta_fields = ptai_get_option('polytranslate_ai_advanced_options', 'translatable_meta_post_types', []);
        $this->taxonomy_meta_fields = ptai_get_option('polytranslate_ai_advanced_options', 'translatable_meta_taxonomies', []);
        add_filter('pll_copy_post_metas', [$this, 'disable_polylang_meta_sync'], 10, 2);
        add_filter('pll_copy_term_metas', [$this, 'disable_polylang_meta_sync'], 10, 2);
    }

    public function disable_polylang_meta_sync($metas, $sync)
    {
        // Only proceed if synchronization is enabled
        if (! $sync) {
            return $metas;
        }
        $postArrValues = array_values($this->post_meta_fields);
        $taxArrValues = array_values($this->taxonomy_meta_fields);
        $mergedArray = array_unique(array_merge(...$postArrValues, ...$taxArrValues));
        // Define the meta keys you want to EXCLUDE from sync
        $exclude_keys = $mergedArray;

        // Remove those keys from the sync list
        $metas = array_diff($metas, $exclude_keys);

        return $metas;
    }
}

new Ptai_Polylang_Synchronization();
