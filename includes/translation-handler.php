<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Handle AJAX translation requests
function polytranslate_ai_translate_content_ajax_handler() {
    if ( isset( $_REQUEST['translate'] ) && $_REQUEST['translate'] == 'true' ) {
        // Check if the request is valid
        if ( !isset( $_REQUEST['_wpnonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'polytranslate-ai-nonce' ) ) {
            wp_send_json_error( 'Invalid nonce', 403 );
        }
        // Check if the user has permission to edit posts
        if ( !current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Permission denied', 403 );
        }
        // Validate and sanitize all input variables
        if ( !isset( $_REQUEST['post_type'], $_REQUEST['slug'], $_REQUEST['source'] ) ) {
            wp_send_json_error( 'Missing required parameters', 400 );
        }
        $postType = sanitize_text_field( wp_unslash( $_REQUEST['post_type'] ) );
        $targetLang = sanitize_text_field( wp_unslash( $_REQUEST['slug'] ) );
        $sourceLang = sanitize_text_field( wp_unslash( $_REQUEST['source'] ) );
        $translatedTitle = '';
        $translatedContent = '';
        // Check post type
        if ( isset( $_REQUEST['id'] ) ) {
            // ================== Posts/Pages
            $id = intval( $_REQUEST['id'] );
            $post = get_post( $id );
            if ( !$post ) {
                wp_send_json_error( 'Invalid post ID', 400 );
            }
            // Check for existing translation
            if ( function_exists( 'pll_get_post_translations' ) ) {
                $existingTranslations = pll_get_post_translations( $id );
                if ( !empty( $existingTranslations[$targetLang] ) ) {
                    wp_send_json_error( 'Translation for this language already exists', 409 );
                }
            }
            $sourceTitle = $post->post_title;
            $sourceContent = $post->post_content;
            $sourceExcerpt = $post->post_excerpt;
            $translatedTitle = ptai_call_translation_ai( $sourceTitle, $targetLang, $sourceLang );
            if ( isset( $translatedTitle['success'] ) && $translatedTitle['success'] === false ) {
                wp_send_json_error( 'Translation failed: ' . $translatedTitle['error'], 500 );
            }
            // Check if this is an Elementor page
            $is_elementor_page = get_post_meta( $id, '_elementor_edit_mode', true ) === 'builder';
            if ( $is_elementor_page ) {
                // if post type = post or product
                if ( $postType === 'post' || $postType === 'product' ) {
                    $translatedContent = ( !empty( $sourceContent ) ? ptai_call_translation_ai( $sourceContent, $targetLang, $sourceLang ) : '' );
                } else {
                    $translatedContent = '';
                }
            } else {
                // For regular posts/pages, use the standard translation method
                $translatedContent = ( !empty( $sourceContent ) ? ptai_call_translation_ai( $sourceContent, $targetLang, $sourceLang ) : '' );
            }
            $translatedExcerpt = ( !empty( $sourceExcerpt ) ? ptai_call_translation_ai( $sourceExcerpt, $targetLang, $sourceLang ) : '' );
            $postStatus = ptai_get_option( 'polytranslate_ai_options', 'post_status', 'publish' );
            // Create a new post with the translated content
            $newPost = [
                'post_title'   => $translatedTitle,
                'post_content' => $translatedContent,
                'post_excerpt' => $translatedExcerpt,
                'post_status'  => $postStatus,
                'post_type'    => $postType,
                'post_author'  => get_current_user_id(),
            ];
            $newPostId = wp_insert_post( $newPost );
            // Check if the post was created successfully
            if ( is_wp_error( $newPostId ) ) {
                wp_send_json_error( 'Post creation failed: ' . $newPostId->get_error_message(), 500 );
            }
            // 1. Copy all custom fields (metabox data)
            $meta = get_post_meta( $id );
            if ( !empty( $meta ) ) {
                foreach ( $meta as $key => $values ) {
                    // Skip Polylang and WordPress core fields if needed
                    if ( in_array( $key, [
                        '_edit_lock',
                        '_edit_last',
                        '_thumbnail_id',
                        '_wp_old_slug',
                        '_icl_lang_duplicate_of',
                        '_polylang_translation',
                        '_pll_language',
                        '_pll_trid'
                    ] ) ) {
                        continue;
                    }
                    foreach ( $values as $value ) {
                        add_post_meta( $newPostId, $key, maybe_unserialize( $value ) );
                    }
                }
            }
            // Translate met description if it exists
            $translate_seo_meta_descriptions = ptai_get_option( 'polytranslate_ai_options', 'translate_seo_meta_descriptions', 0 );
            if ( $translate_seo_meta_descriptions ) {
            }
            // Copy featured image
            $thumbnail_id = get_post_thumbnail_id( $id );
            if ( $thumbnail_id && get_post( $thumbnail_id ) ) {
                // Make sure the image exists before setting
                set_post_thumbnail( $newPostId, $thumbnail_id );
            }
            // Set the language for the new post
            if ( function_exists( 'pll_set_post_language' ) ) {
                pll_set_post_language( $newPostId, $targetLang );
                // Get existing translations
                $translations = pll_get_post_translations( $id );
                // Add the new translation
                if ( !isset( $translations[$targetLang] ) ) {
                    $translations[$targetLang] = $newPostId;
                    // Save the updated translations
                    pll_save_post_translations( $translations );
                }
                // 1. Categories relations
                $catRelations = ptai_categories_relations( $id, $targetLang, $postType );
                if ( !empty( $catRelations ) ) {
                    if ( $postType != 'post' && $postType != 'page' ) {
                        foreach ( $catRelations as $cat ) {
                            $catType = get_term( $cat )->taxonomy;
                            wp_set_object_terms(
                                $newPostId,
                                [$cat],
                                $catType,
                                true
                            );
                        }
                    } else {
                        wp_set_post_categories( $newPostId, ptai_categories_relations( $id, $targetLang, $postType ) );
                    }
                }
                // 2. Tags relations
                if ( !empty( ptai_tags_relations( $id, $targetLang ) ) ) {
                    wp_set_post_tags( $newPostId, ptai_tags_relations( $id, $targetLang ) );
                }
                // Set product Type and variations for WooCommerce products
                if ( $postType === 'product' ) {
                    ptai_set_product_type( $id, $newPostId );
                }
            }
            //===============================================================//
        } elseif ( isset( $_REQUEST['term_id'] ) ) {
            // ======================= Taxonomies
            $termId = intval( $_REQUEST['term_id'] );
            $taxonomy = $postType;
            $sourceTerm = get_term( $termId );
            if ( !$sourceTerm || is_wp_error( $sourceTerm ) ) {
                wp_send_json_error( 'Invalid term ID', 400 );
            }
            // Check for existing translation
            if ( function_exists( 'pll_get_term_translations' ) ) {
                $existingTranslations = pll_get_term_translations( $termId );
                if ( !empty( $existingTranslations[$targetLang] ) ) {
                    wp_send_json_error( 'Translation for this language already exists', 409 );
                }
            }
            $sourceTitle = $sourceTerm->name;
            $sourceContent = $sourceTerm->description;
            $translatedTitle = ptai_call_translation_ai( $sourceTitle, $targetLang, $sourceLang );
            if ( isset( $translatedTitle['success'] ) && $translatedTitle['success'] === false ) {
                wp_send_json_error( 'Translation failed: ' . $translatedTitle['error'], 500 );
            }
            $translatedContent = ( !empty( $sourceContent ) ? ptai_call_translation_ai( $sourceContent, $targetLang, $sourceLang ) : '' );
            // Create the translated term
            $parentCat = ptai_parent_category_relations( $termId, $targetLang );
            // Check if the Term exists in the target language To append new lang sulg
            $termExists = term_exists( $translatedTitle, $taxonomy, $parentCat );
            // If the term already exists, append the language slug to the title
            $translatedSlug = ( !empty( $termExists ) ? $translatedTitle . '-' . $targetLang : $translatedTitle );
            $newTerm = wp_insert_term( $translatedTitle, $taxonomy, [
                'slug'        => $translatedSlug,
                'description' => $translatedContent,
                'parent'      => $parentCat,
            ] );
            if ( is_wp_error( $newTerm ) ) {
                wp_send_json_error( 'Term creation failed: ' . $newTerm->get_error_message(), 500 );
            }
            if ( !isset( $newTerm['term_id'] ) ) {
                wp_send_json_error( 'Term ID not returned', 500 );
            }
            $newTermId = $newTerm['term_id'];
            // Set the language for the new term
            if ( function_exists( 'pll_set_term_language' ) ) {
                pll_set_term_language( $newTermId, $targetLang );
            }
            // Get existing translations
            if ( function_exists( 'pll_get_term_translations' ) && function_exists( 'pll_save_term_translations' ) ) {
                $translations = pll_get_term_translations( $termId );
                if ( !isset( $translations[$targetLang] ) ) {
                    // Add the new translation
                    $translations[$targetLang] = $newTermId;
                    // Save the updated translations
                    pll_save_term_translations( $translations );
                }
            }
            // Translate met description if it exists
            $translate_seo_meta_descriptions = ptai_get_option( 'polytranslate_ai_options', 'translate_seo_meta_descriptions', 0 );
            if ( $translate_seo_meta_descriptions ) {
            }
            // Copy all term meta (taxonomy term data)
            $meta = get_term_meta( $termId );
            if ( !empty( $meta ) ) {
                foreach ( $meta as $key => $values ) {
                    foreach ( $values as $value ) {
                        add_term_meta( $newTermId, $key, maybe_unserialize( $value ) );
                    }
                }
            }
        }
        //////////////////////////////////////////////////////// For Testing only
        // wp_send_json_success([$sourceTitle, $sourceContent, $translatedTitle, $translatedContent]);
        //===============================================================//
    } else {
        // Redirect to referrer page
        $referrer = wp_get_referer();
        if ( $referrer ) {
            wp_redirect( $referrer );
            exit;
        }
    }
}

add_action( 'wp_ajax_polytranslate_ai_translate_content', 'polytranslate_ai_translate_content_ajax_handler' );
/**
 * Rewrite internal links to point to translated versions in the current language
 * 
 * How it works:
 * 1. Finds all <a href="..."> tags in the content
 * 2. Skips Polylang language switcher links (identified by lang attribute or specific classes)
 * 3. For each remaining link, checks if it's an internal link to a post/page
 * 4. If yes, finds the translated version in the current language
 * 5. Replaces the original URL with the translated URL
 * 6. Preserves query strings (?param=value) and fragments (#anchor)
 * 
 * @param string $content The post content with links
 * @return string Content with rewritten links
 */
function ptai_rewrite_links_to_current_language(  $content  ) {
    // Exit early if Polylang is not available
    if ( !function_exists( 'pll_current_language' ) ) {
        return $content;
    }
    $current_lang = pll_current_language();
    if ( empty( $current_lang ) ) {
        return $content;
    }
    // Skip processing if no links found (performance optimization)
    if ( strpos( $content, '<a ' ) === false ) {
        return $content;
    }
    // Check post type and skip if it's an attachment
    $post_id = get_the_ID();
    if ( $post_id ) {
        $post_type = get_post_type( $post_id );
        if ( $post_type === 'attachment' ) {
            return $content;
        }
    }
    // Get site information
    $home_url = home_url( '/' );
    $site_host = wp_parse_url( $home_url, PHP_URL_HOST );
    // Links to skip (external protocols)
    $skip_protocols = [
        'mailto:',
        'tel:',
        'javascript:',
        '#'
    ];
    // Process each link found in the content
    $callback = function ( $matches ) use(
        $current_lang,
        $home_url,
        $site_host,
        $skip_protocols
    ) {
        $full_tag = $matches[0];
        // Complete <a> tag
        $quote = $matches[1];
        // Quote type (" or ')
        $href = html_entity_decode( $matches[2] );
        // URL
        // Skip Polylang language switcher links
        if ( stripos( $full_tag, 'lang=' ) !== false || preg_match( '/\\b(lang-item|polylang)\\b/', $full_tag ) ) {
            return $full_tag;
        }
        // Skip special protocols (mailto:, tel:, etc.)
        foreach ( $skip_protocols as $proto ) {
            if ( stripos( $href, $proto ) === 0 ) {
                return $full_tag;
            }
        }
        // Convert relative URLs to absolute
        $parsed = wp_parse_url( $href );
        if ( !isset( $parsed['host'] ) ) {
            $href = rtrim( $home_url, '/' ) . '/' . ltrim( $href, '/' );
        }
        // Only process internal links (same domain)
        $href_host = wp_parse_url( $href, PHP_URL_HOST );
        if ( !empty( $href_host ) && !empty( $site_host ) && strcasecmp( $href_host, $site_host ) !== 0 ) {
            return $full_tag;
        }
        // Remove query string and fragment temporarily
        $clean_url = $href;
        $pos_query = strpos( $clean_url, '?' );
        if ( $pos_query !== false ) {
            $clean_url = substr( $clean_url, 0, $pos_query );
        }
        $pos_fragment = strpos( $clean_url, '#' );
        if ( $pos_fragment !== false ) {
            $clean_url = substr( $clean_url, 0, $pos_fragment );
        }
        // Save the query string and fragment to add back later
        $query_fragment = substr( $href, strlen( $clean_url ) );
        // Check if this is the home page
        if ( rtrim( $clean_url, '/' ) === rtrim( $home_url, '/' ) ) {
            if ( function_exists( 'pll_home_url' ) ) {
                $translated_url = pll_home_url( $current_lang );
                $new_href = $translated_url . ltrim( $query_fragment, '/' );
                return str_replace( $quote . $matches[2] . $quote, $quote . esc_url( $new_href ) . $quote, $full_tag );
            }
            return $full_tag;
        }
        // Try to find the post ID from the URL
        $post_id = url_to_postid( $clean_url );
        if ( empty( $post_id ) ) {
            return $full_tag;
            // Not a post/page link
        }
        // Get the translated post ID
        $translated_id = $post_id;
        // Try pll_get_post first (simpler method)
        if ( function_exists( 'pll_get_post' ) ) {
            $maybe_translated = pll_get_post( $post_id, $current_lang );
            if ( !empty( $maybe_translated ) ) {
                $translated_id = $maybe_translated;
            }
        } elseif ( function_exists( 'pll_get_post_translations' ) ) {
            $translations = pll_get_post_translations( $post_id );
            if ( is_array( $translations ) && !empty( $translations[$current_lang] ) ) {
                $translated_id = $translations[$current_lang];
            }
        }
        // Get the permalink for the translated post
        $translated_url = get_permalink( $translated_id );
        if ( !empty( $translated_url ) ) {
            // Add back the query string and fragment
            $new_href = $translated_url . $query_fragment;
            return str_replace( $quote . $matches[2] . $quote, $quote . esc_url( $new_href ) . $quote, $full_tag );
        }
        return $full_tag;
    };
    // Find and replace all href attributes in anchor tags
    $pattern = '/<a\\s[^>]*href=("|\')(.*?)(\\1)[^>]*>/i';
    return preg_replace_callback( $pattern, $callback, $content );
}

// Apply the filter to post content and excerpts
if ( ptai_get_option( 'polytranslate_ai_options', 'translate_link_targets', 1 ) ) {
    add_filter( 'the_content', 'ptai_rewrite_links_to_current_language', 20 );
    add_filter( 'the_excerpt', 'ptai_rewrite_links_to_current_language', 20 );
    add_filter( 'elementor/frontend/the_content', 'ptai_rewrite_links_to_current_language', 20 );
}