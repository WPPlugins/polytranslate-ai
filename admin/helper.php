<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/meta-exclusions.php';
/** Identify bracket prose in the shortcode split. */
function ptai_is_bracket_text(  $segment  ) {
    return preg_match( '/\\A\\[([a-zA-Z_][a-zA-Z0-9_-]*)\\s+([^\\[\\]]*)\\]\\z/', $segment, $matches ) && trim( $matches[2] ) !== '' && !str_contains( $matches[2], '=' ) && !shortcode_exists( $matches[1] );
}

/** Rejoin bracket prose with neighbouring text between split delimiters. */
function ptai_merge_bracket_text_segments(  $segments, $delimiter_pattern  ) {
    if ( $segments === false ) {
        return $segments;
    }
    $merged = array();
    $previous_text = false;
    $previous_bracket = false;
    foreach ( $segments as $segment ) {
        $bracket = ptai_is_bracket_text( $segment );
        $text = $bracket || !preg_match( $delimiter_pattern, $segment );
        if ( $text && $previous_text && ($bracket || $previous_bracket) ) {
            $merged[count( $merged ) - 1] .= $segment;
        } else {
            $merged[] = $segment;
        }
        $previous_text = $text;
        $previous_bracket = $bracket;
    }
    return $merged;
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

/** Default value of every plugin option, by option group. */
function ptai_default_options() {
    return [
        'polytranslate_ai_options'          => [
            'post_status'                       => 'draft',
            'translate_seo_meta_descriptions'   => 1,
            'translate_seo_meta_titles'         => 1,
            'enable_bulk_translation'           => 1,
            'bulk_translate_polylang_strings'   => 1,
            'automatic_retranslation_detection' => 1,
            'slug_mode'                         => 'title',
            'translate_categories'              => 1,
            'translate_tags'                    => 1,
            'translate_custom_taxonomies'       => 1,
            'translate_link_targets'            => 1,
            'original_publish_date'             => 0,
            'original_publish_author'           => 0,
            'preserve_original_titles'          => 0,
            'delete_data_on_uninstall'          => 0,
        ],
        'polytranslate_ai_api_options'      => [
            'api_engine'         => 'GoogleFree',
            'openrouter_api_key' => '',
            'openrouter_model'   => 'google/gemini-3.5-flash-lite',
            'openai_api_key'     => '',
            'openai_model'       => 'gpt-4.1-mini',
            'aistudio_api_key'   => '',
            'aistudio_model'     => 'gemini-3.5-flash-lite',
            'deepl_api_key'      => '',
            'google_api_key'     => '',
            'custom_prompt'      => '',
        ],
        'polytranslate_ai_advanced_options' => [
            'meta_field_behavior_post_types' => [],
            'meta_field_behavior_taxonomies' => [],
            'show_meta_fields'               => 0,
            'items_to_scan'                  => 100,
        ],
        'polytranslate_ai_strings'          => [
            'translatable_strings'     => [],
            'default_lang_replacement' => 0,
        ],
    ];
}

// Get a setting from the plugin options
function ptai_get_option(  $optionName, $key  ) {
    $options = get_option( $optionName, array() );
    return ( isset( $options[$key] ) ? $options[$key] : ptai_default_options()[$optionName][$key] ?? '' );
}

function ptai_slug_mode() {
    return ptai_default_options()['polytranslate_ai_options']['slug_mode'];
}

/**
 * The slug of a new translation, or '' to let WordPress build it from the translated title.
 * The request carries the post's title as context, like every request after the content.
 */
function ptai_translation_slug(  $slug, $targetLang, $sourceLang  ) {
    if ( $slug === '' || ptai_slug_mode() === 'title' ) {
        return '';
    }
    if ( ptai_slug_mode() === 'keep' ) {
        return $slug;
    }
    // "summer-sale" is sent as "summer sale"; a non-Latin slug is stored percent-encoded.
    $result = ptai_call_translation_ai( [str_replace( '-', ' ', urldecode( $slug ) )], $targetLang, $sourceLang );
    return sanitize_title( $result[0] ?? '' );
}

/**
 * A provider's error message with the reply's HTTP status code (A32). With no message, the engine's own "Engine: HTTP n" text.
 */
function ptai_provider_error(  $message, $response, $engine  ) {
    $code = wp_remote_retrieve_response_code( $response );
    return ( $message !== null && $message !== '' ? $message . ' (HTTP ' . $code . ')' : $engine . ': HTTP ' . $code );
}

/**
 * Whether the engine is an AI chat engine (system prompt, JSON array of texts).
 */
function ptai_is_ai_engine(  $engine  ) {
    return in_array( $engine, ['OpenRouter', 'OpenAI', 'AIStudio'], true );
}

/** Whether Elementor can regenerate post_content from the saved document. */
function ptai_elementor_rebuilds_content(  $post_id  ) {
    if ( !class_exists( '\\Elementor\\Plugin' ) || get_post_meta( $post_id, '_elementor_edit_mode', true ) !== 'builder' ) {
        return false;
    }
    $data = get_post_meta( $post_id, '_elementor_data', true );
    return is_string( $data ) && is_array( json_decode( $data, true ) );
}

// Each modal owns one short-lived stop flag, scoped to its logged-in user.
function ptai_stop_key(  $run  ) {
    $run = ( is_string( $run ) ? sanitize_key( wp_unslash( $run ) ) : '' );
    return ( $run === '' ? '' : 'ptai_stop_' . get_current_user_id() . '_' . $run );
}

function ptai_run_stopped() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read-only check of the current user's stop flag; ptai_stop_key() unslashes and sanitizes.
    $key = ( isset( $_REQUEST['run'] ) ? ptai_stop_key( $_REQUEST['run'] ) : '' );
    if ( $key === '' ) {
        return false;
    }
    // Another AJAX request sets the transient. Bypass this worker's cached miss.
    if ( wp_using_ext_object_cache() ) {
        return (bool) wp_cache_get( $key, 'transient', true );
    }
    wp_cache_delete( 'notoptions', 'options' );
    return (bool) get_transient( $key );
}

function ptai_check_run(  $discard = null  ) {
    if ( ptai_run_stopped() ) {
        if ( $discard ) {
            $discard();
        }
        wp_send_json_error( __( 'Translation stopped', 'polytranslate-ai' ), 409 );
    }
}

function ptai_start_translation_job(
    $action,
    $kind,
    $id,
    $lang,
    $start
) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Both callers check the nonce first.
    $run = ( isset( $_REQUEST['run'] ) && is_string( $_REQUEST['run'] ) ? sanitize_key( wp_unslash( $_REQUEST['run'] ) ) : '' );
    if ( $run === '' ) {
        return;
    }
    $key = 'ptai_job_' . md5( wp_json_encode( [
        get_current_user_id(),
        $run,
        $action,
        $kind,
        $id,
        $lang
    ] ) );
    $saved = get_transient( $key );
    // Consume the cache now. Every terminal path leaves it gone; only a yield writes it back.
    if ( $saved !== false ) {
        delete_transient( $key );
    }
    $GLOBALS['ptai_translation_job'] = [
        'key'     => $key,
        'cache'   => ( is_array( $saved ) ? $saved['cache'] ?? [] : [] ),
        'browser' => [],
        'start'   => $start,
        'budget'  => apply_filters( 'ptai_step_seconds', 20 ),
    ];
    // Google Translate (free): the browser's translations of the texts the last step sent (ptai_google_free_translation()).
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Both callers check the nonce first. Translated HTML is checked like any provider reply (ptai_guard_html()).
    $texts = ( isset( $_POST['ptai_texts'] ) && is_string( $_POST['ptai_texts'] ) ? json_decode( wp_unslash( $_POST['ptai_texts'] ), true ) : null );
    $pending = ( is_array( $saved ) ? $saved['pending']['texts'] ?? [] : [] );
    // A wrong count is reported by ptai_call_translation_ai() like any provider's.
    if ( $pending && is_array( $texts ) && count( array_filter( $texts, 'is_string' ) ) === count( $texts ) ) {
        $GLOBALS['ptai_translation_job']['browser'][md5( wp_json_encode( $pending ) )] = array_values( $texts );
    }
    // Or why the browser could not translate them: it fails this step like a provider error (A3).
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both callers check the nonce first.
    $error = ( isset( $_POST['ptai_browser_error'] ) && is_string( $_POST['ptai_browser_error'] ) ? sanitize_text_field( wp_unslash( $_POST['ptai_browser_error'] ) ) : '' );
    if ( $pending && $error !== '' ) {
        $GLOBALS['ptai_translation_job']['browser_error'] = $error;
    }
}

function ptai_yield_translation_job() {
    if ( !empty( $GLOBALS['ptai_translation_yielded'] ) ) {
        ptai_check_run();
        $job = $GLOBALS['ptai_translation_job'];
        set_transient( $job['key'], [
            'cache'   => $job['cache'],
            'pending' => $job['pending'] ?? null,
        ], HOUR_IN_SECONDS );
        wp_send_json_success( [
            'continue' => true,
        ] + (( isset( $job['pending'] ) ? [
            'browser' => $job['pending'],
        ] : [] )) );
    }
}

/** Links and saved title for the editor box and translation dialog. */
function ptai_result_links(  $type, $id, $taxonomy = ''  ) {
    $id = (int) $id;
    if ( $type === 'term' ) {
        $term = get_term( $id, $taxonomy );
        $title = ( $term instanceof WP_Term ? $term->name : '' );
        $edit_link = get_edit_term_link( $id, $taxonomy );
        $view_link = get_term_link( $id, $taxonomy );
        $view_link = ( is_wp_error( $view_link ) ? '' : $view_link );
        $preview = false;
    } else {
        $title = ( $id ? get_the_title( $id ) : '' );
        $edit_link = get_edit_post_link( $id, 'raw' );
        $preview = !in_array( get_post_status( $id ), ['publish', 'private'], true );
        $view_link = ( $preview ? get_preview_post_link( $id ) : get_permalink( $id ) );
    }
    return [
        'id'        => $id,
        'title'     => html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ),
        'edit_link' => ( $edit_link ?: '' ),
        'view_link' => ( $view_link ?: '' ),
        'preview'   => $preview,
    ];
}

/**
 * Whether the current user may translate this post or term: publish_posts, and for a term also the taxonomy's edit_terms.
 * The post type or taxonomy comes from the source itself, never from the request; $target_id is kept for callers.
 */
function ptai_user_can_translate(  $kind, $source_id, $target_id = 0  ) {
    if ( $kind === 'term' ) {
        $term = get_term( $source_id );
        $ok = $term instanceof WP_Term && function_exists( 'pll_is_translated_taxonomy' ) && pll_is_translated_taxonomy( $term->taxonomy ) && current_user_can( get_taxonomy( $term->taxonomy )->cap->edit_terms );
    } else {
        $ok = function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( (string) get_post_type( $source_id ) );
    }
    return $ok && current_user_can( 'publish_posts' );
}

/**
 * Get the saved behavior choice for a meta field.
 *
 * A protected field without an explicit choice inherits the choice of its
 * non-protected sibling (for example ACF's _field inherits field). When the
 * sibling uses Translate, the protected field is returned as Copy once so its
 * structural value (for example ACF's field_... reference) is never sent to
 * the AI translator.
 */
function ptai_get_field_choice(  $meta_key, $object_type, $is_term = false  ) {
    return ptai_resolve_field_choice( $meta_key, ptai_get_field_choices( $object_type, $is_term ) );
}

/**
 * Read the stored behavior map for one object type.
 * Product variations use the product choices. WooCommerce's own product data
 * is left to WooCommerce and Polylang for WooCommerce, so choices on it are ignored.
 *
 * Callers that resolve several keys for the same object type should read the
 * map once and reuse it, because this runs inside Polylang's meta write path.
 */
function ptai_get_field_choices(  $object_type, $is_term = false  ) {
    if ( empty( $object_type ) ) {
        return [];
    }
    if ( !$is_term && 'product_variation' === $object_type ) {
        $object_type = 'product';
    }
    $option_key = ( $is_term ? 'meta_field_behavior_taxonomies' : 'meta_field_behavior_post_types' );
    $all_choices = ptai_get_option( 'polytranslate_ai_advanced_options', $option_key );
    $choices = ( is_array( $all_choices ) && isset( $all_choices[$object_type] ) && is_array( $all_choices[$object_type] ) ? $all_choices[$object_type] : [] );
    if ( !$is_term && 'product' === $object_type ) {
        $choices = array_diff_key( $choices, array_flip( ptai_get_wc_product_data_keys() ) );
    }
    return $choices;
}

/**
 * Resolve a choice from an already-read behavior map.
 */
function ptai_resolve_field_choice(  $meta_key, $choices  ) {
    $allowed = [
        'sync',
        'copy_once',
        'dont_copy',
        'translate'
    ];
    if ( isset( $choices[$meta_key] ) && in_array( $choices[$meta_key], $allowed, true ) ) {
        return $choices[$meta_key];
    }
    if ( 0 === strpos( $meta_key, '_' ) ) {
        $sibling = substr( $meta_key, 1 );
        if ( '' !== $sibling && isset( $choices[$sibling] ) && in_array( $choices[$sibling], $allowed, true ) ) {
            // Translate only needs a one-time copy of the protected sibling. Sending
            // its structural value (for example ACF's field_... reference) to the AI
            // translator would corrupt the reference. Other choices, including
            // Don't copy, are inherited as-is.
            return ( 'translate' === $choices[$sibling] ? 'copy_once' : $choices[$sibling] );
        }
    }
    return 'default';
}

/**
 * Backward-compatible check for an AI-translatable field.
 *
 * @deprecated Use ptai_get_ai_translatable_fields() for lists or
 *             ptai_get_field_choice() for a single field.
 */
function ptai_is_ai_translatable_field(  $meta_key, $object_type, $is_term = false  ) {
    return 'translate' === ptai_get_field_choice( $meta_key, $object_type, $is_term );
}

/**
 * Get the meta keys that are explicitly marked as Translate for an object type.
 *
 * This is the single source for the AI translatable list; the legacy
 * translatable_meta_* option keys are migrated into the behavior maps.
 */
function ptai_get_ai_translatable_fields(  $object_type, $is_term = false  ) {
    if ( empty( $object_type ) ) {
        return [];
    }
    $choices = ptai_get_field_choices( $object_type, $is_term );
    $fields = [];
    foreach ( $choices as $meta_key => $behavior ) {
        if ( 'translate' === $behavior ) {
            $fields[] = $meta_key;
        }
    }
    return $fields;
}

/**
 * Get the effective runtime behavior for a field.
 *
 * Translate needs the AI pass plus a one-time copy, so it is mapped to Copy
 * once. All other choices (including protected-field inheritance) are used as
 * stored.
 */
function ptai_get_field_behavior(  $meta_key, $object_type, $is_term = false  ) {
    return ptai_resolve_field_behavior( $meta_key, ptai_get_field_choices( $object_type, $is_term ) );
}

/**
 * Map a resolved choice to its effective runtime behavior.
 */
function ptai_resolve_field_behavior(  $meta_key, $choices  ) {
    $choice = ptai_resolve_field_choice( $meta_key, $choices );
    return ( 'translate' === $choice ? 'copy_once' : $choice );
}

/**
 * Resolve a behavior into an action for a copy context.
 */
function ptai_get_behavior_action(  $behavior, $context  ) {
    $matrix = [
        'plugin_copy'     => [
            'default'   => 'copy',
            'sync'      => 'copy',
            'copy_once' => 'copy',
            'dont_copy' => 'skip',
        ],
        'polylang_create' => [
            'default'   => 'keep',
            'sync'      => 'add',
            'copy_once' => 'add',
            'dont_copy' => 'remove',
        ],
        'polylang_sync'   => [
            'default'   => 'keep',
            'sync'      => 'add',
            'copy_once' => 'remove',
            'dont_copy' => 'remove',
        ],
    ];
    return ( isset( $matrix[$context][$behavior] ) ? $matrix[$context][$behavior] : 'keep' );
}

/**
 * Apply the user's per-field behavior choices to a list of meta keys.
 */
function ptai_apply_meta_sync_choices(
    $meta_keys,
    $object_type,
    $is_term = false,
    $for_polylang = false,
    $sync = false
) {
    if ( !is_array( $meta_keys ) || empty( $object_type ) ) {
        return $meta_keys;
    }
    $context = ( $for_polylang ? ( $sync ? 'polylang_sync' : 'polylang_create' ) : 'plugin_copy' );
    $original = array_flip( $meta_keys );
    $result = [];
    // Read the behavior map once: this runs inside Polylang's meta write path,
    // so re-reading the option per candidate key would be wasteful.
    $choices = ptai_get_field_choices( $object_type, $is_term );
    if ( $for_polylang ) {
        // Start from the keys Polylang already offers, then add every stored
        // behavior key (and its protected sibling) so an explicit Sync/Copy once
        // choice can add a key that Polylang did not include.
        $candidates = $meta_keys;
        foreach ( array_keys( $choices ) as $key ) {
            $candidates[] = $key;
            if ( 0 !== strpos( $key, '_' ) ) {
                $candidates[] = '_' . $key;
            }
        }
        $candidates = array_values( array_unique( $candidates ) );
    } else {
        $candidates = $meta_keys;
    }
    foreach ( $candidates as $meta_key ) {
        $behavior = ptai_resolve_field_behavior( $meta_key, $choices );
        $action = ptai_get_behavior_action( $behavior, $context );
        if ( 'keep' === $action ) {
            if ( isset( $original[$meta_key] ) ) {
                $result[] = $meta_key;
            }
            continue;
        }
        if ( 'remove' === $action || 'skip' === $action ) {
            continue;
        }
        if ( 'add' === $action && ptai_should_skip_meta_key( $meta_key ) ) {
            continue;
        }
        $result[] = $meta_key;
    }
    return array_values( array_unique( $result ) );
}

// Set product type and variations for WooCommerce products
function ptai_set_product_type(
    $productId,
    $newProductId,
    $targetLang,
    $sourceLang,
    $update = false,
    $discard = null
) {
    $source_product = wc_get_product( $productId );
    if ( !$source_product ) {
        return '';
    }
    if ( !$source_product instanceof WC_Product_Variable ) {
        if ( !$update ) {
            wp_set_object_terms( $newProductId, $source_product->get_type(), 'product_type' );
        }
        return '';
    }
    $target_product = new WC_Product_Variable($newProductId);
    $attributes = $source_product->get_attributes( 'edit' );
    $translated_taxonomies = [];
    foreach ( $attributes as $key => $attribute ) {
        if ( $attribute->is_taxonomy() && pll_is_translated_taxonomy( $attribute->get_name() ) ) {
            $translated_taxonomies[$key] = $attribute->get_name();
            $attribute = clone $attribute;
            $attribute->set_options( array_values( array_filter( array_map( static function ( $term_id ) use($targetLang) {
                return (int) pll_get_term( $term_id, $targetLang );
            }, $attribute->get_options() ) ) ) );
            $attributes[$key] = $attribute;
        }
    }
    $slugs = [];
    $translate_slug = static function ( $key, $slug ) use(
        &$slugs,
        $translated_taxonomies,
        $sourceLang,
        $targetLang
    ) {
        if ( $slug === '' || !isset( $translated_taxonomies[$key] ) ) {
            return $slug;
        }
        if ( !array_key_exists( $slug, $slugs[$key] ?? [] ) ) {
            $taxonomy = $translated_taxonomies[$key];
            $terms = get_terms( [
                'taxonomy'   => $taxonomy,
                'slug'       => $slug,
                'lang'       => $sourceLang,
                'hide_empty' => false,
                'number'     => 1,
            ] );
            $term_id = ( !is_wp_error( $terms ) && $terms ? pll_get_term( $terms[0]->term_id, $targetLang ) : 0 );
            $term = ( $term_id ? get_term( $term_id, $taxonomy ) : null );
            $slugs[$key][$slug] = ( $term instanceof WP_Term ? $term->slug : null );
        }
        return $slugs[$key][$slug];
    };
    $defaults = $source_product->get_default_attributes( 'edit' );
    foreach ( $defaults as $key => $slug ) {
        $translated = $translate_slug( $key, $slug );
        if ( $translated === null ) {
            unset($defaults[$key]);
        } else {
            $defaults[$key] = $translated;
        }
    }
    $target_product->set_attributes( $attributes );
    $target_product->set_default_attributes( $defaults );
    $pllwc_products = ( function_exists( 'PLLWC' ) ? PLLWC()->products ?? null : null );
    global $wc_deferred_product_sync;
    // Polylang can otherwise copy the target parent's attributes, stock or SKU back to the source.
    $skip_parent_sync = static function ( $items, $sync, $from ) use($newProductId) {
        return ( $sync && (int) $from === (int) $newProductId ? [] : $items );
    };
    $save_product = $copy_product = false;
    try {
        if ( !$pllwc_products ) {
            $attribute_key = static function ( $values ) {
                ksort( $values );
                return serialize( $values );
            };
            $by_source = [];
            $by_attributes = [];
            if ( $update ) {
                foreach ( $target_product->get_children() as $target_id ) {
                    $variation = wc_get_product( $target_id );
                    if ( !$variation instanceof WC_Product_Variation ) {
                        continue;
                    }
                    $source_id = (int) $variation->get_meta( '_ptai_source_variation', true, 'edit' );
                    if ( $source_id ) {
                        $by_source[$source_id] = $variation;
                    } else {
                        $by_attributes[$attribute_key( $variation->get_attributes( 'edit' ) )][] = $variation;
                    }
                }
            }
            $sources = [];
            $attribute_counts = [];
            foreach ( $source_product->get_children() as $source_id ) {
                $variation = wc_get_product( $source_id );
                if ( !$variation instanceof WC_Product_Variation ) {
                    continue;
                }
                $values = $variation->get_attributes( 'edit' );
                foreach ( $values as $key => $slug ) {
                    // Keep an unresolved slug specific so it cannot become an "Any" variation.
                    $values[$key] = $translate_slug( $key, $slug ) ?? $slug;
                }
                $key = $attribute_key( $values );
                $attribute_counts[$key] = ($attribute_counts[$key] ?? 0) + 1;
                $sources[] = [$variation, $values, $key];
            }
            $props = [
                'status',
                'menu_order',
                'regular_price',
                'sale_price',
                'date_on_sale_from',
                'date_on_sale_to',
                'manage_stock',
                'stock_quantity',
                'stock_status',
                'backorders',
                'low_stock_amount',
                'weight',
                'length',
                'width',
                'height',
                'tax_class',
                'virtual',
                'downloadable',
                'image_id'
            ];
            $variations = [];
            $texts = [];
            $description_targets = [];
            foreach ( $sources as [$source, $values, $key] ) {
                $source_id = $source->get_id();
                $target = $by_source[$source_id] ?? null;
                if ( !$target && isset( $by_attributes[$key] ) ) {
                    // A legacy variation can only be adopted if the match is unambiguous on both sides.
                    if ( count( $by_attributes[$key] ) !== 1 || $attribute_counts[$key] !== 1 ) {
                        continue;
                    }
                    $target = $by_attributes[$key][0];
                }
                $target = $target ?? new WC_Product_Variation();
                $target->set_parent_id( $newProductId );
                $target->set_attributes( $values );
                $target->set_sku( '' );
                foreach ( $props as $prop ) {
                    $target->{"set_{$prop}"}( $source->{"get_{$prop}"}( 'edit' ) );
                }
                $shipping_class = $source->get_shipping_class_id( 'edit' );
                if ( $shipping_class && pll_is_translated_taxonomy( 'product_shipping_class' ) ) {
                    $shipping_class = (int) pll_get_term( $shipping_class, $targetLang );
                }
                $target->set_shipping_class_id( $shipping_class );
                $target->update_meta_data( '_ptai_source_variation', $source_id );
                $description = $source->get_description( 'edit' );
                $description_hash = hash( 'sha256', $description );
                if ( $description_hash !== $target->get_meta( '_ptai_source_variation_description_hash', true, 'edit' ) ) {
                    if ( $description !== '' ) {
                        $texts[] = $description;
                        $description_targets[] = $target;
                    } else {
                        $target->set_description( '' );
                    }
                    $target->update_meta_data( '_ptai_source_variation_description_hash', $description_hash );
                }
                $variations[] = $target;
            }
            if ( $texts ) {
                $result = ptai_call_translation_ai( $texts, $targetLang, $sourceLang );
                if ( is_array( $result ) && isset( $result['success'] ) && $result['success'] === false ) {
                    return $result['error'];
                }
                foreach ( $description_targets as $index => $target ) {
                    $target->set_description( ( is_array( $result ) && isset( $result[$index] ) ? $result[$index] : $texts[$index] ) );
                }
            }
            $target_product->set_sku( '' );
        }
        // With PLLWC, the descriptions of the variations it creates are translated here in one request (B15).
        // Synchronized products (Polylang Pro) keep the same text in every language, so they are left alone.
        $descriptions = $hashes = [];
        if ( $pllwc_products && !PLLWC_Products::should_copy_texts( $productId, $newProductId, true ) ) {
            foreach ( $source_product->get_children() as $source_id ) {
                $description = (string) get_post_meta( $source_id, '_variation_description', true );
                $hash = hash( 'sha256', $description );
                $target_id = ( $update ? (int) pll_get_post( $source_id, $targetLang ) : 0 );
                if ( !$target_id || $hash !== get_post_meta( $target_id, '_ptai_source_variation_description_hash', true ) ) {
                    $descriptions[$source_id] = $description;
                    $hashes[$source_id] = $hash;
                }
            }
            $texts = array_values( array_filter( $descriptions, 'strlen' ) );
            if ( $texts ) {
                $result = ptai_call_translation_ai( $texts, $targetLang, $sourceLang );
                if ( is_array( $result ) && isset( $result['success'] ) && $result['success'] === false ) {
                    return $result['error'];
                }
                $index = 0;
                foreach ( $descriptions as $source_id => $description ) {
                    if ( $description !== '' ) {
                        $descriptions[$source_id] = ( is_array( $result ) && isset( $result[$index] ) ? $result[$index] : $description );
                        $index++;
                    }
                }
            }
        }
        // Resolve provider requests before writing variations so failure or yield is safe to retry.
        ptai_check_run( $discard );
        add_filter(
            'pll_copy_post_metas',
            $skip_parent_sync,
            PHP_INT_MAX,
            3
        );
        add_filter(
            'pll_copy_taxonomies',
            $skip_parent_sync,
            PHP_INT_MAX,
            3
        );
        if ( $pllwc_products ) {
            $save_product = remove_action( 'woocommerce_update_product', [$pllwc_products, 'save_product'] );
            $copy_product = remove_action( 'woocommerce_after_product_object_save', [$pllwc_products, 'copy_product'] );
        }
        $target_product->save();
        $error = '';
        if ( $pllwc_products ) {
            $pllwc_products->copy_variations( $productId, $newProductId, $targetLang );
            foreach ( $descriptions as $source_id => $description ) {
                $target_id = (int) pll_get_post( $source_id, $targetLang );
                if ( $target_id && wp_get_post_parent_id( $target_id ) === (int) $newProductId ) {
                    update_post_meta( $target_id, '_variation_description', wp_slash( $description ) );
                    update_post_meta( $target_id, '_ptai_source_variation_description_hash', $hashes[$source_id] );
                }
            }
        } else {
            foreach ( $variations as $variation ) {
                if ( !$variation->save() ) {
                    $error = __( 'Could not insert post into the database.', 'polytranslate-ai' );
                    break;
                }
            }
        }
        WC_Product_Variable::sync( $newProductId );
        // The variation saves queued the same parent for shutdown. It was just synced under the guard above.
        if ( !empty( $wc_deferred_product_sync ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global.
            $wc_deferred_product_sync = array_diff( $wc_deferred_product_sync, [$newProductId] );
        }
        return $error;
    } finally {
        remove_filter( 'pll_copy_post_metas', $skip_parent_sync, PHP_INT_MAX );
        remove_filter( 'pll_copy_taxonomies', $skip_parent_sync, PHP_INT_MAX );
        if ( $save_product ) {
            add_action( 'woocommerce_update_product', [$pllwc_products, 'save_product'] );
        }
        if ( $copy_product ) {
            add_action( 'woocommerce_after_product_object_save', [$pllwc_products, 'copy_product'] );
        }
    }
}

/**
 * Check whether a value is the protected ACF reference for a meta key.
 *
 * ACF stores a field's key in `_field_name`. Those rows only point to the
 * field definition and must not appear in the Advanced table; the public
 * `field_name` row is the one users edit.
 */
function ptai_is_acf_protected_meta_key(  $meta_key, $meta_value  ) {
    if ( !function_exists( 'acf_get_field' ) || 0 !== strpos( $meta_key, '_' ) || !is_string( $meta_value ) ) {
        return false;
    }
    $field = acf_get_field( $meta_value );
    return $field && isset( $field['name'] ) && $field['name'] === substr( $meta_key, 1 );
}

/**
 * ACF field type behind a meta key (A16): ACF stores the field key in the protected `_<name>` meta.
 * '' when the reference is not a known ACF field key.
 */
function ptai_acf_field_type(  $reference  ) {
    if ( !function_exists( 'acf_get_field' ) || !is_string( $reference ) || 0 !== strpos( $reference, 'field_' ) ) {
        return '';
    }
    $field = acf_get_field( $reference );
    return ( is_array( $field ) && isset( $field['type'] ) ? (string) $field['type'] : '' );
}

/**
 * Collect meta keys for posts and custom post types
 */
function ptai_get_meta_keys_for_cpt(  $post_type, $limit = 50  ) {
    if ( in_array( $post_type, ptai_get_meta_exclusions()['hidden_post_types'], true ) ) {
        return [];
    }
    $posts = get_posts( [
        'post_type'      => $post_type,
        'posts_per_page' => $limit,
        'fields'         => 'ids',
    ] );
    // One query for the meta of all scanned posts; get_post_meta() below reads it from the cache (C6).
    update_meta_cache( 'post', $posts );
    $keys = [];
    $acf_protected = [];
    foreach ( $posts as $post_id ) {
        $meta = get_post_meta( $post_id );
        $keys = array_merge( $keys, array_keys( $meta ) );
        foreach ( $meta as $key => $values ) {
            if ( 0 === strpos( $key, '_' ) ) {
                $acf_protected[$key] = ($acf_protected[$key] ?? true) && !array_filter( $values, function ( $value ) use($key) {
                    return !ptai_is_acf_protected_meta_key( $key, $value );
                } );
            }
        }
    }
    $keys = array_unique( $keys );
    // Drop ACF's protected `_field_name` references; the public row remains.
    $keys = array_diff( $keys, array_keys( array_filter( $acf_protected ) ) );
    if ( 'product' === $post_type ) {
        // WooCommerce's own product data is left to WooCommerce.
        $keys = array_diff( $keys, ptai_get_wc_product_data_keys() );
    }
    return array_filter( $keys, function ( $key ) {
        return !ptai_is_hidden_meta_key( $key, 'post' );
    } );
}

/**
 * Collect meta keys for taxonomies
 */
function ptai_get_meta_keys_for_taxonomy(  $taxonomy, $limit = 50  ) {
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
    $acf_protected = [];
    foreach ( $terms as $term_id ) {
        $meta = get_term_meta( $term_id );
        $keys = array_merge( $keys, array_keys( $meta ) );
        foreach ( $meta as $key => $values ) {
            if ( 0 === strpos( $key, '_' ) ) {
                $acf_protected[$key] = ($acf_protected[$key] ?? true) && !array_filter( $values, function ( $value ) use($key) {
                    return !ptai_is_acf_protected_meta_key( $key, $value );
                } );
            }
        }
    }
    $keys = array_unique( $keys );
    // Drop ACF's protected `_field_name` references; the public row remains.
    $keys = array_diff( $keys, array_keys( array_filter( $acf_protected ) ) );
    return array_filter( $keys, function ( $key ) {
        return !ptai_is_hidden_meta_key( $key, 'term' );
    } );
}

/**
 * Google Translate (free) test on the API tab: the site's languages, in the website translator's codes.
 */
function ptai_google_free_languages() {
    if ( !function_exists( 'PLL' ) ) {
        return [];
    }
    return array_map( fn( $lang ) => [ptai_lang_code( $lang->slug, 'GoogleFree' ), $lang->name], PLL()->model->get_languages_list() );
}

/**
 * Text with tags from outside the editor (browser answers, the strings page) for users who may not post
 * unfiltered HTML passes WordPress's post filter, as their own content does. Plain texts and other users'
 * texts are left alone, so "&" stays "&" (E6, E4).
 */
function ptai_filter_html_for_user(  $text  ) {
    return ( is_string( $text ) && !current_user_can( 'unfiltered_html' ) && preg_match( '/<[a-z\\/!]/i', $text ) ? wp_kses_post( $text ) : $text );
}
