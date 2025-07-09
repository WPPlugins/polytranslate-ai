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
