<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
add_action(
    'restrict_manage_posts',
    'ptai_render_translation_status_filter',
    10,
    2
);
add_action( 'pre_get_posts', 'ptai_filter_translation_status_query' );
/**
 * Returns [slug => name] for every language except the default one.
 */
function ptai_get_target_languages() {
    if ( !function_exists( 'pll_languages_list' ) ) {
        return [];
    }
    $languages = array_combine( pll_languages_list(), pll_languages_list( [
        'fields' => 'name',
    ] ) );
    unset($languages[pll_default_language()]);
    return $languages;
}

function ptai_render_translation_status_filter(  $post_type, $which  ) {
    if ( 'top' !== $which || !function_exists( 'pll_is_translated_post_type' ) || !pll_is_translated_post_type( $post_type ) ) {
        return;
    }
    $current = ( isset( $_GET['ptai_tr_filter'] ) ? sanitize_key( wp_unslash( $_GET['ptai_tr_filter'] ) ) : '' );
    echo '<label for="ptai_tr_filter" class="screen-reader-text">' . esc_html__( 'Filter by translation status', 'polytranslate-ai' ) . '</label>';
    echo '<select name="ptai_tr_filter" id="ptai_tr_filter">';
    echo '<option value="">' . esc_html__( 'All translation statuses', 'polytranslate-ai' ) . '</option>';
    foreach ( ptai_get_target_languages() as $slug => $name ) {
        printf(
            '<option value="%s"%s>%s</option>',
            esc_attr( 'missing_' . $slug ),
            selected( $current, 'missing_' . $slug, false ),
            /* translators: %s: language name. */
            esc_html( sprintf( __( 'Untranslated in %s', 'polytranslate-ai' ), $name ) )
        );
    }
    echo '</select>';
}

function ptai_filter_translation_status_query(  $query  ) {
    global $pagenow;
    if ( !is_admin() || 'edit.php' !== $pagenow || !$query->is_main_query() || empty( $_GET['ptai_tr_filter'] ) ) {
        return;
    }
    $filter = sanitize_key( wp_unslash( $_GET['ptai_tr_filter'] ) );
    $tax_query = ( $query->get( 'tax_query' ) ?: [] );
    if ( 'outdated' === $filter ) {
    } elseif ( 0 === strpos( $filter, 'missing_' ) ) {
        $slug = substr( $filter, strlen( 'missing_' ) );
        if ( !isset( ptai_get_target_languages()[$slug] ) ) {
            return;
        }
        // Groups that already contain a translation in $slug.
        $tax_query[] = [
            'taxonomy' => 'post_translations',
            'field'    => 'term_id',
            'terms'    => get_terms( [
                'taxonomy'          => 'post_translations',
                'fields'            => 'ids',
                'hide_empty'        => false,
                'description__like' => '"' . $slug . '";',
            ] ),
            'operator' => 'NOT IN',
        ];
        // Posts that are themselves in $slug but have no group term yet.
        $tax_query[] = [
            'taxonomy' => 'language',
            'field'    => 'slug',
            'terms'    => $slug,
            'operator' => 'NOT IN',
        ];
    } else {
        return;
    }
    $query->set( 'tax_query', $tax_query );
}
