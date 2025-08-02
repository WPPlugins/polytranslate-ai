<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once PTAI_ADMIN_DIR . 'helper.php';
/**
 * Add missing translation flag to row actions for posts, pages, categories, tags, and custom taxonomies
 */
$translate_categories = ptai_get_option( 'polytranslate_ai_options', 'translate_categories', 0 );
$translate_tags = ptai_get_option( 'polytranslate_ai_options', 'translate_tags', 0 );
$translate_custom_taxonomies = ptai_get_option( 'polytranslate_ai_options', 'translate_custom_taxonomies', 0 );
add_filter(
    'post_row_actions',
    'polytranslate_ai_add_missing_translation_flag_to_row_actions',
    10,
    2
);
add_filter(
    'page_row_actions',
    'polytranslate_ai_add_missing_translation_flag_to_row_actions',
    10,
    2
);
if ( $translate_categories ) {
}
if ( $translate_tags ) {
}
// Dynamically add to ALL custom taxonomies
if ( $translate_custom_taxonomies ) {
}
function polytranslate_ai_add_translation_flag_to_custom_taxonomies() {
    // Get custom taxonomies
    $taxonomies = get_taxonomies( [
        '_builtin' => false,
    ], 'names' );
    foreach ( $taxonomies as $taxonomy ) {
        add_filter(
            $taxonomy . '_row_actions',
            'polytranslate_ai_add_missing_translation_flag_to_row_actions',
            10,
            2
        );
    }
}

function polytranslate_ai_add_missing_translation_flag_to_row_actions(  $actions, $post  ) {
    // Only show translation actions if user can edit posts
    if ( !current_user_can( 'edit_posts' ) ) {
        return $actions;
    }
    // Check if Polylang functions exist
    if ( function_exists( 'pll_the_languages' ) && function_exists( 'pll_get_post_language' ) ) {
        $languages = pll_the_languages( [
            'raw'           => true,
            'hide_if_empty' => false,
            'show_flags'    => true,
        ] );
        $langSlug = [];
        $langFlag = [];
        $langName = [];
        if ( isset( $post->ID ) ) {
            // Work on posts
            $sourceLang = pll_get_post_language( $post->ID );
            // Get default language slug
            if ( !$sourceLang ) {
                return $actions;
            }
            // If no source language, return actions
            foreach ( $languages as $lang ) {
                // Check if the translation is missing
                if ( !pll_get_post( $post->ID, $lang['slug'] ) ) {
                    // Exclude that have translation
                    $langFlag[] = $lang['flag'];
                    $langSlug[] = $lang['slug'];
                    $langName[] = $lang['name'];
                }
            }
            $item = "post_type={$post->post_type}&id={$post->ID}";
        } elseif ( isset( $post->term_id ) ) {
            // Work on Taxonomies
            $sourceLang = pll_get_term_language( $post->term_id );
            // Get default language slug
            if ( !$sourceLang ) {
                return $actions;
            }
            // If no source language, return actions
            foreach ( $languages as $lang ) {
                // Check if the translation is missing
                if ( !pll_get_term( $post->term_id, $lang['slug'] ) ) {
                    $langFlag[] = $lang['flag'];
                    $langSlug[] = $lang['slug'];
                    $langName[] = $lang['name'];
                }
            }
            $item = "post_type={$post->taxonomy}&term_id={$post->term_id}";
        }
        $mapArr = array_map(
            function ( $slug, $flag, $name ) use($item, $sourceLang) {
                return '<a title="' . $name . '" href="' . admin_url( "admin-ajax.php?action=polytranslate_ai_translate_content&" . $item . "&source=" . $sourceLang . "&slug=" . $slug . "&_wpnonce=" . wp_create_nonce( 'polytranslate-ai-nonce' ) ) . '"id="polytranslate-ai-translate-link" style="margin: 0 4px;">' . $flag . '<a>';
            },
            $langSlug,
            $langFlag,
            $langName
        );
        $finalLang = implode( '', $mapArr );
        $actions['missing_translation'] = '<span class="missing-translation-flag"><a>' . esc_html__( 'Translate', 'polytranslate-ai' ) . ':</a> ' . $finalLang . '</span>';
    }
    //-------------------------
    // $elementor_data = get_post_meta($post->ID, '_elementor_data', true);
    //  print_r (json_decode($elementor_data));
    // echo $elementor_data;
    return $actions;
}
