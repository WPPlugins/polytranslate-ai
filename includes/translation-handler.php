<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Handle AJAX translation requests
function polytranslate_ai_translate_content_ajax_handler() {
    $start = microtime( true );
    // The same checkpoint runs around provider calls, including retries, and before saving.
    $discard = null;
    $check_stop = static function () use(&$discard) {
        ptai_check_run( $discard );
    };
    add_action( 'ptai_provider_checkpoint', $check_stop );
    try {
        ptai_create_translation( $discard, $start );
    } finally {
        remove_action( 'ptai_provider_checkpoint', $check_stop );
        unset($GLOBALS['ptai_translation_job'], $GLOBALS['ptai_translation_yielded']);
    }
}

function ptai_create_translation_failed(  $error, $discard = null  ) {
    if ( $discard ) {
        $discard();
    }
    ptai_yield_translation_job();
    /* translators: %s: error message from the translation API. */
    wp_send_json_error( sprintf( __( 'Translation failed: %s', 'polytranslate-ai' ), $error ), 500 );
}

function ptai_create_translation(  &$discard, $start  ) {
    if ( !isset( $_REQUEST['translate'] ) || $_REQUEST['translate'] !== 'true' ) {
        $referrer = wp_get_referer();
        if ( $referrer ) {
            wp_safe_redirect( $referrer );
        }
        exit;
    }
    // Check if the request is valid
    if ( !isset( $_REQUEST['_wpnonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'polytranslate-ai-nonce' ) ) {
        wp_send_json_error( __( 'Invalid nonce', 'polytranslate-ai' ), 403 );
    }
    // Validate and sanitize all input variables
    if ( !isset( $_REQUEST['post_type'], $_REQUEST['slug'], $_REQUEST['source'] ) ) {
        wp_send_json_error( __( 'Missing required parameters', 'polytranslate-ai' ), 400 );
    }
    $postType = sanitize_text_field( wp_unslash( $_REQUEST['post_type'] ) );
    $targetLang = sanitize_text_field( wp_unslash( $_REQUEST['slug'] ) );
    $sourceLang = sanitize_text_field( wp_unslash( $_REQUEST['source'] ) );
    // Job state is read only after the nonce check, as in retranslation.
    if ( is_string( $_REQUEST['slug'] ) && (isset( $_REQUEST['id'] ) || isset( $_REQUEST['term_id'] )) ) {
        $kind = ( isset( $_REQUEST['id'] ) ? 'post' : 'term' );
        $job_id = ( $kind === 'post' ? (int) $_REQUEST['id'] : (int) $_REQUEST['term_id'] );
        ptai_start_translation_job(
            'create',
            $kind,
            $job_id,
            $targetLang,
            $start
        );
    }
    ptai_check_run();
    $preserveOriginalTitles = ptai_get_option( 'polytranslate_ai_options', 'preserve_original_titles' );
    $translatedTitle = '';
    $translatedContent = '';
    // First provider error of this translation, set by ptai_call_translation_ai() (A3).
    $GLOBALS['ptai_translation_error'] = '';
    // The object's context, sent with every request of this translation (A1).
    $GLOBALS['ptai_translation_context'] = '';
    // Check post type
    if ( isset( $_REQUEST['id'] ) ) {
        // ================== Posts/Pages
        $id = intval( $_REQUEST['id'] );
        $post = get_post( $id );
        if ( !$post ) {
            wp_send_json_error( __( 'Invalid post ID', 'polytranslate-ai' ), 400 );
        }
        if ( !ptai_user_can_translate( 'post', $id ) ) {
            wp_send_json_error( __( 'Permission denied', 'polytranslate-ai' ), 403 );
        }
        $postType = $post->post_type;
        // From the source, not the request (E1).
        // Check for existing translation
        if ( function_exists( 'pll_get_post_translations' ) ) {
            $existingTranslations = pll_get_post_translations( $id );
            if ( !empty( $existingTranslations[$targetLang] ) ) {
                wp_send_json_error( __( 'Translation for this language already exists', 'polytranslate-ai' ), 409 );
            }
        }
        $sourceTitle = $post->post_title;
        $sourceContent = $post->post_content;
        $sourceExcerpt = $post->post_excerpt;
        $originalDate = $post->post_date;
        // Check if this is an Elementor page
        $is_elementor_page = get_post_meta( $id, '_elementor_edit_mode', true ) === 'builder';
        // Free cannot translate Elementor data: refuse instead of creating a copy in the source language (B4).
        $premium = ( ptai_fs()->can_use_premium_code__premium_only() ? true : false );
        if ( $is_elementor_page && !$premium ) {
            wp_send_json_error( __( 'Elementor translation is a Pro feature.', 'polytranslate-ai' ), 403 );
        }
        // An Elementor item's post_content is Elementor's text copy of _elementor_data. It is not translated on its own:
        // _elementor_data is translated once and Elementor rebuilds post_content from it below (B4, B5).
        // Without Elementor active (or without valid data) the site shows post_content, so it is translated as usual.
        $elementor_rebuilds_content = ptai_elementor_rebuilds_content( $id );
        $translatedContent = ( !$elementor_rebuilds_content && !empty( $sourceContent ) ? ptai_translate_content(
            $sourceContent,
            $targetLang,
            $sourceLang,
            $textFound
        ) : '' );
        // From here on (title, excerpt, SEO, fields, Elementor) every request carries the post's context (A1).
        // The content above goes without it: it is its own context, and repeating it confused a small model.
        ptai_set_translation_context( $sourceTitle, $sourceExcerpt, $sourceContent );
        // A failed content batch stops the translation with the provider's message (A3, F3).
        if ( !empty( $GLOBALS['ptai_translation_error'] ) ) {
            ptai_create_translation_failed( $GLOBALS['ptai_translation_error'] );
        }
        // Unchanged content is a failure only when it had text to translate (pages like Cart have none).
        if ( !empty( $textFound ) && trim( $translatedContent ) === trim( $sourceContent ) ) {
            wp_send_json_error( __( 'Translation failed: The AI response did not contain a valid translation. Please try again.', 'polytranslate-ai' ), 500 );
        }
        // Translate title using JSON array format (single item array), or keep the original title when preserving is enabled
        $translatedTitle = $sourceTitle;
        if ( !$preserveOriginalTitles && !empty( $sourceTitle ) ) {
            $titleResult = ptai_call_translation_ai( [$sourceTitle], $targetLang, $sourceLang );
            if ( is_array( $titleResult ) && isset( $titleResult['success'] ) && $titleResult['success'] === false ) {
                ptai_create_translation_failed( $titleResult['error'] );
            }
            if ( is_array( $titleResult ) && isset( $titleResult[0] ) ) {
                $translatedTitle = $titleResult[0];
            }
        }
        // Translate excerpt using JSON array format (single item array)
        $translatedExcerpt = $sourceExcerpt;
        if ( !empty( $sourceExcerpt ) ) {
            $excerptResult = ptai_call_translation_ai( [$sourceExcerpt], $targetLang, $sourceLang );
            if ( is_array( $excerptResult ) && isset( $excerptResult['success'] ) && $excerptResult['success'] === false ) {
                ptai_create_translation_failed( $excerptResult['error'] );
            }
            if ( is_array( $excerptResult ) && isset( $excerptResult[0] ) ) {
                $translatedExcerpt = $excerptResult[0];
            }
        }
        // The translation is never more visible than its source: only a published source uses the setting.
        $postStatus = ptai_get_option( 'polytranslate_ai_options', 'post_status' );
        if ( $post->post_status === 'private' ) {
            $postStatus = 'private';
        } elseif ( $post->post_status !== 'publish' ) {
            $postStatus = 'draft';
        }
        // Parent: its translation in the target language, or top level if it has none yet (same as Polylang).
        $translatedParent = ( $post->post_parent && function_exists( 'pll_get_post' ) ? (int) pll_get_post( $post->post_parent, $targetLang ) : 0 );
        $originalPublishDate = ptai_get_option( 'polytranslate_ai_options', 'original_publish_date' );
        $originalPublishAuthor = ptai_get_option( 'polytranslate_ai_options', 'original_publish_author' );
        // Create a new post with the translated content
        $newPost = [
            'post_title'     => wp_slash( $translatedTitle ),
            'post_content'   => wp_slash( $translatedContent ),
            'post_excerpt'   => wp_slash( $translatedExcerpt ),
            'post_status'    => $postStatus,
            'post_password'  => $post->post_password,
            'post_parent'    => $translatedParent,
            'menu_order'     => (int) $post->menu_order,
            'comment_status' => $post->comment_status,
            'ping_status'    => $post->ping_status,
            'post_type'      => $postType,
            'post_author'    => get_current_user_id(),
        ];
        // Preserve original publish date and author if the option is enabled
        if ( $originalPublishDate ) {
            $newPost['post_date'] = $originalDate;
            $newPost['post_date_gmt'] = get_gmt_from_date( $originalDate );
        }
        // Preserve original author if the option is enabled
        if ( $originalPublishAuthor ) {
            $newPost['post_author'] = (int) $post->post_author;
        }
        // Pro option: the slug from the source; '' lets WordPress build it from the title.
        $slug = ptai_translation_slug( $post->post_name, $targetLang, $sourceLang );
        $newPost['post_name'] = $slug;
        ptai_check_run();
        $newPostId = wp_insert_post( $newPost, true );
        // Check if the post was created successfully
        if ( is_wp_error( $newPostId ) ) {
            /* translators: %s: WordPress error message. */
            wp_send_json_error( sprintf( __( 'Post creation failed: %s', 'polytranslate-ai' ), $newPostId->get_error_message() ), 500 );
        }
        $discard = static function () use($newPostId) {
            wp_delete_post( $newPostId, true );
        };
        // 1. Copy all custom fields (metabox data)
        $meta = get_post_meta( $id );
        if ( !empty( $meta ) ) {
            // Remove fields the user marked as "Don't copy" for this post type.
            // Note: in the plugin-copy context "default" resolves to "copy", so this
            // list still contains every key and the intersect below filters out
            // Don't copy fields rather than acting as a whitelist.
            $allowed_meta_keys = ptai_apply_meta_sync_choices( array_keys( $meta ), $post->post_type );
            // Keep only allowed keys; array_flip makes them usable as array keys.
            $meta = array_intersect_key( $meta, array_flip( $allowed_meta_keys ) );
            // Linked products point at their translations (B17).
            $product_refs = ( 'product' === $post->post_type ? ['_upsell_ids', '_crosssell_ids', '_children'] : [] );
            foreach ( $meta as $key => $values ) {
                // Skip fields already saved on insert, plus excluded Polylang and WordPress fields.
                // WooCommerce requires a unique SKU when PLLWC is unavailable.
                if ( isset( $newPost['meta_input'][$key] ) || ptai_should_skip_meta_key( $key ) || '_sku' === $key && 'product' === $post->post_type && !function_exists( 'PLLWC' ) ) {
                    continue;
                }
                foreach ( $values as $value ) {
                    $value = maybe_unserialize( $value );
                    if ( is_array( $value ) && in_array( $key, $product_refs, true ) ) {
                        // A linked product with no translation is left out.
                        $value = array_values( array_filter( array_map( static function ( $ref ) use($targetLang) {
                            return (int) pll_get_post( (int) $ref, $targetLang );
                        }, $value ) ) );
                    }
                    add_post_meta( $newPostId, $key, wp_slash( $value ) );
                }
            }
        }
        // A failed part (SEO, fields, Elementor) removes the new post: nothing half-translated is kept (A3).
        if ( !empty( $GLOBALS['ptai_translation_error'] ) ) {
            ptai_create_translation_failed( $GLOBALS['ptai_translation_error'], $discard );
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
            // WordPress numbered a taken slug before the language was known. Now Polylang Pro can share it;
            // otherwise the slug ends with the language, as Polylang does for terms.
            $savedSlug = get_post_field( 'post_name', $newPostId );
            $wantedSlug = ( $slug !== '' ? $slug : sanitize_title( $translatedTitle ) );
            if ( $savedSlug !== '' && $savedSlug !== $wantedSlug ) {
                $finalSlug = wp_unique_post_slug(
                    $wantedSlug,
                    $newPostId,
                    'publish',
                    $postType,
                    $translatedParent
                );
                if ( $finalSlug !== $wantedSlug ) {
                    $finalSlug = wp_unique_post_slug(
                        $wantedSlug . '-' . $targetLang,
                        $newPostId,
                        'publish',
                        $postType,
                        $translatedParent
                    );
                }
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Saves the slug chosen above as is; wp_update_post() would run the save hooks and slug filters again. The cache is cleared next.
                $wpdb->update( $wpdb->posts, [
                    'post_name' => $finalSlug,
                ], [
                    'ID' => $newPostId,
                ] );
                clean_post_cache( $newPostId );
            }
            // Get existing translations
            $translations = pll_get_post_translations( $id );
            // Add the new translation
            if ( !isset( $translations[$targetLang] ) ) {
                $translations[$targetLang] = $newPostId;
                // Save the updated translations
                pll_save_post_translations( $translations );
            }
            if ( function_exists( 'pll_get_post_translations' ) ) {
                $linkedTranslations = (array) pll_get_post_translations( $newPostId );
                if ( !isset( $linkedTranslations[$sourceLang] ) || (int) $linkedTranslations[$sourceLang] !== (int) $id ) {
                    $discard();
                    wp_send_json_error( __( 'The translated post was created but could not be linked to the source post, so it was removed. Please set a language for the source post and try again.', 'polytranslate-ai' ), 500 );
                }
            }
            // Terms of every taxonomy of the post type: a taxonomy Polylang translates gets the terms in the target language,
            // any other (WooCommerce product_visibility, a custom tag taxonomy) is copied as it is (B7).
            foreach ( array_diff( get_object_taxonomies( $postType ), ['language', 'post_translations'] ) as $tax ) {
                $terms = wp_get_object_terms( $id, $tax, [
                    'fields' => 'ids',
                    'lang'   => '',
                ] );
                if ( pll_is_translated_taxonomy( $tax ) ) {
                    $terms = array_filter( array_map( function ( $term ) use($targetLang) {
                        return (int) pll_get_term( $term, $targetLang );
                    }, $terms ) );
                }
                if ( !empty( $terms ) ) {
                    wp_set_object_terms( $newPostId, array_map( 'intval', $terms ), $tax );
                }
            }
            if ( $postType === 'product' && function_exists( 'wc_get_product' ) ) {
                $productError = ptai_set_product_type(
                    $id,
                    $newPostId,
                    $targetLang,
                    $sourceLang,
                    false,
                    $discard
                );
                if ( $productError !== '' ) {
                    ptai_create_translation_failed( $productError, $discard );
                }
            }
        }
        /**
         * For Terms Translation
         */
    } elseif ( isset( $_REQUEST['term_id'] ) ) {
        $termId = intval( $_REQUEST['term_id'] );
        $sourceTerm = get_term( $termId );
        if ( !$sourceTerm || is_wp_error( $sourceTerm ) ) {
            wp_send_json_error( __( 'Invalid term ID', 'polytranslate-ai' ), 400 );
        }
        if ( !ptai_user_can_translate( 'term', $termId ) ) {
            wp_send_json_error( __( 'Permission denied', 'polytranslate-ai' ), 403 );
        }
        $taxonomy = $sourceTerm->taxonomy;
        // From the source, not the request (E1).
        // Check for existing translation
        if ( function_exists( 'pll_get_term_translations' ) ) {
            $existingTranslations = pll_get_term_translations( $termId );
            if ( !empty( $existingTranslations[$targetLang] ) ) {
                wp_send_json_error( __( 'Translation for this language already exists', 'polytranslate-ai' ), 409 );
            }
        }
        $sourceTitle = $sourceTerm->name;
        $sourceContent = $sourceTerm->description;
        ptai_set_translation_context( $sourceTitle, '', $sourceContent );
        // Translate title (or keep the original term name when preserving is enabled)
        $translatedTitle = $sourceTitle;
        if ( !$preserveOriginalTitles ) {
            $titleResult = ptai_call_translation_ai( [$sourceTitle], $targetLang, $sourceLang );
            if ( is_array( $titleResult ) && isset( $titleResult['success'] ) && $titleResult['success'] === false ) {
                ptai_create_translation_failed( $titleResult['error'] );
            }
            $translatedTitle = ( is_array( $titleResult ) && isset( $titleResult[0] ) ? $titleResult[0] : $sourceTitle );
        }
        // Translate description
        $translatedContent = '';
        if ( !empty( $sourceContent ) ) {
            ptai_set_translation_context( '' );
            // The description is its own context.
            $contentResult = ptai_call_translation_ai( [$sourceContent], $targetLang, $sourceLang );
            ptai_set_translation_context( $sourceTitle, '', $sourceContent );
            if ( is_array( $contentResult ) && isset( $contentResult['success'] ) && $contentResult['success'] === false ) {
                ptai_create_translation_failed( $contentResult['error'] );
            }
            if ( !isset( $contentResult[0] ) || trim( $contentResult[0] ) === trim( $sourceContent ) ) {
                wp_send_json_error( __( 'Translation failed: The AI response did not contain a valid translation. Please try again.', 'polytranslate-ai' ), 500 );
            }
            $translatedContent = $contentResult[0];
        }
        // Create the translated term
        $parentCat = ptai_parent_category_relations( $termId, $targetLang );
        // Polylang saves the term in its language: a taken slug gets the language suffix, or Polylang Pro shares it.
        // An empty slug is built from the name.
        ptai_check_run();
        $newTerm = pll_insert_term(
            wp_slash( $translatedTitle ),
            $taxonomy,
            $targetLang,
            [
                'slug'        => ptai_translation_slug( $sourceTerm->slug, $targetLang, $sourceLang ),
                'description' => wp_slash( $translatedContent ),
                'parent'      => $parentCat,
            ]
        );
        if ( is_wp_error( $newTerm ) ) {
            /* translators: %s: WordPress error message. */
            wp_send_json_error( sprintf( __( 'Term creation failed: %s', 'polytranslate-ai' ), $newTerm->get_error_message() ), 500 );
        }
        if ( !isset( $newTerm['term_id'] ) ) {
            wp_send_json_error( __( 'Term ID not returned', 'polytranslate-ai' ), 500 );
        }
        $newTermId = $newTerm['term_id'];
        $discard = static function () use($newTermId, $taxonomy) {
            wp_delete_term( $newTermId, $taxonomy );
        };
        // Copy all term meta (taxonomy term data)
        $meta = get_term_meta( $termId );
        if ( !empty( $meta ) ) {
            // Remove fields the user marked as "Don't copy" for this taxonomy.
            // Same as the post branch: "default" resolves to "copy", so the
            // intersect below removes Don't copy fields rather than whitelisting.
            $allowed_meta_keys = ptai_apply_meta_sync_choices( array_keys( $meta ), $sourceTerm->taxonomy, true );
            // Keep only allowed keys; array_flip makes them usable as array keys.
            $meta = array_intersect_key( $meta, array_flip( $allowed_meta_keys ) );
            foreach ( $meta as $key => $values ) {
                if ( ptai_should_skip_meta_key( $key ) ) {
                    continue;
                }
                foreach ( $values as $value ) {
                    add_term_meta( $newTermId, $key, wp_slash( maybe_unserialize( $value ) ) );
                }
            }
        }
        // A failed part (SEO, fields) removes the new term: nothing half-translated is kept (A3).
        if ( !empty( $GLOBALS['ptai_translation_error'] ) ) {
            ptai_create_translation_failed( $GLOBALS['ptai_translation_error'], $discard );
        }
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
        if ( function_exists( 'pll_get_term_translations' ) ) {
            $linkedTermTranslations = (array) pll_get_term_translations( $newTermId );
            if ( !isset( $linkedTermTranslations[$sourceLang] ) || (int) $linkedTermTranslations[$sourceLang] !== (int) $termId ) {
                $discard();
                wp_send_json_error( __( 'The translated term was created but could not be linked to the source term, so it was removed. Please set a language for the source term.', 'polytranslate-ai' ), 500 );
            }
        }
    } else {
        wp_send_json_error( __( 'Missing required parameters', 'polytranslate-ai' ), 400 );
    }
    $links = ( isset( $newPostId ) ? ptai_result_links( 'post', $newPostId ) : ptai_result_links( 'term', $newTermId, $taxonomy ) );
    ptai_check_run( $discard );
    wp_send_json_success( [
        'message' => 'Translation created successfully',
    ] + $links );
}

add_action( 'wp_ajax_polytranslate_ai_translate_content', 'polytranslate_ai_translate_content_ajax_handler' );
add_action( 'wp_ajax_polytranslate_ai_stop', static function () {
    check_ajax_referer( 'ptai_nonce' );
    if ( !current_user_can( 'publish_posts' ) ) {
        wp_send_json_error( __( 'Permission denied', 'polytranslate-ai' ), 403 );
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- ptai_stop_key() unslashes and sanitizes.
    $key = ptai_stop_key( $_POST['run'] ?? '' );
    if ( $key === '' || !isset( $_SERVER['REQUEST_METHOD'] ) || $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
        wp_send_json_error( __( 'Missing required parameters', 'polytranslate-ai' ), 400 );
    }
    set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
    wp_send_json_success();
} );