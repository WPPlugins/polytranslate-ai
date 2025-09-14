<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// returns array of translated categories
function ptai_categories_relations(  $id, $targetLang, $postType = 'post'  ) {
    $catLang = [];
    if ( $postType != 'post' && $postType != 'page' ) {
        // for custom post types
        $taxonomies_obj = get_object_taxonomies( $postType );
        foreach ( $taxonomies_obj as $tax ) {
            $term_all = wp_get_post_terms( $id, $tax, [
                'fields' => 'ids',
            ] );
            foreach ( $term_all as $term ) {
                $translations = pll_get_term_translations( $term );
                if ( !empty( $translations ) ) {
                    $catLang[] = $translations;
                }
            }
        }
    } else {
        foreach ( wp_get_post_categories( $id ) as $cat ) {
            $catLang[] = pll_get_term_translations( $cat );
        }
    }
    $values = array_column( $catLang, $targetLang );
    return $values;
    //return empty array if no translations found
}

// This function is used to get the translated tags of a post
function ptai_tags_relations(  $id, $targetLang  ) {
    $catLang = [];
    foreach ( array_column( wp_get_post_tags( $id ), 'term_id' ) as $cat ) {
        $catLang[] = pll_get_term_translations( $cat );
    }
    $values = array_column( $catLang, $targetLang );
    return $values;
    //return empty array if no translations found
}

// This function is used to get the translated parent categoryies
function ptai_parent_category_relations(  $id, $targetLang  ) {
    $parent = get_term( $id )->parent;
    if ( $parent ) {
        $parentLang = pll_get_term_translations( $parent );
        if ( empty( $parentLang[$targetLang] ) ) {
            return 0;
            // return 0 if no translation found
        } else {
            return $parentLang[$targetLang];
            // return translated parent category id
        }
    } else {
        return 0;
        // return 0 if no parent category
    }
}

// Get a setting from the plugin options
function ptai_get_option(  $optionName, $key, $default = ''  ) {
    $options = get_option( $optionName, array() );
    return ( isset( $options[$key] ) ? $options[$key] : $default );
}

// Set product type and variations for WooCommerce products
function ptai_set_product_type(  $productId, $newProductId  ) {
    $productType = wc_get_product( $productId )->get_type();
    wp_set_object_terms( $newProductId, $productType, 'product_type' );
    // For variable products, copy variations
    if ( $productType === 'variable' ) {
        $source_product = wc_get_product( $productId );
        $target_product = wc_get_product( $newProductId );
        $target_product->set_attributes( $source_product->get_attributes() );
        $target_product->save();
    }
}

// Collect meta keys for posts and custom post types
function ptai_get_meta_keys_for_cpt(  $post_type, $limit = 50  ) {
    $posts = get_posts( [
        'post_type'      => $post_type,
        'posts_per_page' => $limit,
        'fields'         => 'ids',
    ] );
    $keys = [];
    foreach ( $posts as $post_id ) {
        $meta = get_post_meta( $post_id );
        $keys = array_merge( $keys, array_keys( $meta ) );
    }
    $keys = array_unique( $keys );
    // Common prefixes and keys to exclude
    $excluded_prefixes = [
        '_wp_',
        '_edit_',
        '_menu_item_',
        '_yoast_',
        'rank_math_',
        '_aioseo_',
        '_seopress_',
        '_genesis_',
        '_elementor_',
        '_wpb_',
        '_bbp_',
        '_wpml_'
    ];
    $excluded_keys = [
        '_thumbnail_id',
        '_wp_page_template',
        '_wp_attached_file',
        '_wp_attachment_metadata',
        '_yoast_wpseo_metadesc',
        'rank_math_description',
        '_aioseo_description',
        '_seopress_titles_desc',
        '_genesis_description'
    ];
    return array_filter( $keys, function ( $key ) use($excluded_prefixes, $excluded_keys) {
        // Skip keys that start with excluded prefixes
        foreach ( $excluded_prefixes as $prefix ) {
            if ( strpos( $key, $prefix ) === 0 ) {
                return false;
            }
        }
        // Skip specific excluded keys
        return !in_array( $key, $excluded_keys, true );
    } );
}

// Collect meta keys for taxonomies
function get_meta_keys_for_taxonomy(  $taxonomy, $limit = 50  ) {
    $terms = get_terms( [
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'number'     => $limit,
        'fields'     => 'ids',
    ] );
    if ( is_wp_error( $terms ) ) {
        return [];
    }
    $keys = [];
    foreach ( $terms as $term_id ) {
        $meta = get_term_meta( $term_id );
        $keys = array_merge( $keys, array_keys( $meta ) );
    }
    $keys = array_unique( $keys );
    // Common prefixes and keys to exclude for taxonomies
    $excluded_prefixes = [
        '_wp_',
        '_yoast_',
        'rank_math_',
        '_aioseo_',
        '_seopress_',
        '_genesis_'
    ];
    $excluded_keys = [
        'order',
        'count',
        'term_order',
        'product_count_product_cat',
        '_yoast_wpseo_metadesc',
        'rank_math_description',
        '_aioseo_description',
        '_seopress_titles_desc',
        '_genesis_description'
    ];
    return array_filter( $keys, function ( $key ) use($excluded_prefixes, $excluded_keys) {
        // Skip keys that start with excluded prefixes
        foreach ( $excluded_prefixes as $prefix ) {
            if ( strpos( $key, $prefix ) === 0 ) {
                return false;
            }
        }
        // Skip specific excluded keys
        return !in_array( $key, $excluded_keys, true );
    } );
}

// Translate post meta fields based on stored options
function ptai_translate_post_meta_fields(
    $source_post_id,
    $new_post_id,
    $target_lang,
    $source_lang
) {
    $translatable_meta_fields = ptai_get_option( 'polytranslate_ai_advanced_options', 'translatable_meta_post_types', [] );
    if ( empty( $translatable_meta_fields ) ) {
        return;
    }
    // Get the post type
    $post_type = get_post_type( $source_post_id );
    // Check if this post type has translatable meta fields
    if ( !isset( $translatable_meta_fields[$post_type] ) || empty( $translatable_meta_fields[$post_type] ) ) {
        return;
    }
    $meta_fields_to_translate = $translatable_meta_fields[$post_type];
    foreach ( $meta_fields_to_translate as $meta_key ) {
        $meta_value = get_post_meta( $source_post_id, $meta_key, true );
        // Only translate if the meta field exists and has content
        if ( !empty( $meta_value ) && is_string( $meta_value ) ) {
            $translation_result = ptai_call_translation_ai( $meta_value, $target_lang, $source_lang );
            // Check if translation was not successful
            if ( is_array( $translation_result ) && isset( $translation_result['success'] ) && $translation_result['success'] === false ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // Translation failed - log error but continue with other fields
                    error_log( "Translation failed for meta key {$meta_key}: " . $translation_result['error'] );
                }
                continue;
            }
            // If we get here, translation was successful - update the meta field
            // $translation_result is either a string (success) or array with success=true
            $translated_text = ( is_string( $translation_result ) ? $translation_result : $translation_result );
            update_post_meta( $new_post_id, $meta_key, $translated_text );
        }
    }
}

// Translate term meta fields based on stored options
function ptai_translate_term_meta_fields(
    $source_term_id,
    $new_term_id,
    $target_lang,
    $source_lang,
    $taxonomy
) {
    $translatable_meta_fields = ptai_get_option( 'polytranslate_ai_advanced_options', 'translatable_meta_taxonomies', [] );
    if ( empty( $translatable_meta_fields ) ) {
        return;
    }
    // Check if this taxonomy has translatable meta fields
    if ( !isset( $translatable_meta_fields[$taxonomy] ) || empty( $translatable_meta_fields[$taxonomy] ) ) {
        return;
    }
    $meta_fields_to_translate = $translatable_meta_fields[$taxonomy];
    foreach ( $meta_fields_to_translate as $meta_key ) {
        $meta_value = get_term_meta( $source_term_id, $meta_key, true );
        // Only translate if the meta field exists and has content
        if ( !empty( $meta_value ) && is_string( $meta_value ) ) {
            $translation_result = ptai_call_translation_ai( $meta_value, $target_lang, $source_lang );
            // Check if translation was not successful
            if ( is_array( $translation_result ) && isset( $translation_result['success'] ) && $translation_result['success'] === false ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // Translation failed - log error but continue with other fields
                    error_log( "Translation failed for meta key {$meta_key}: " . $translation_result['error'] );
                }
                continue;
            }
            // If we get here, translation was successful - update the meta field
            // $translation_result is either a string (success) or array with success=true
            $translated_text = ( is_string( $translation_result ) ? $translation_result : $translation_result );
            update_term_meta( $new_term_id, $meta_key, $translated_text );
        }
    }
}
