<?php
/**
 * Read-only helpers any business's site uses. Nothing in this file writes to the database.
 *
 * An industry pack's own helpers (the sports-club pack's matches and ladder, for example) live in the pack's plugin
 * (DP-022 W7 slice 3b) and build on these.
 */

defined( 'ABSPATH' ) || exit;

/** Link to a page by its address, e.g. fx_theme_page_url( 'contact' ). */
function fx_theme_page_url( $path ) {
	$page = get_page_by_path( $path );
	return $page ? get_permalink( $page ) : home_url( '/' . trim( $path, '/' ) . '/' );
}

/** A business detail (the pack's details record), with a safe fallback when no pack supplies one. */
function fx_theme_detail( $key, $fallback = '' ) {
	return function_exists( 'fx_detail' ) ? fx_detail( $key, $fallback ) : $fallback;
}

/** Records of one of the site's content types, in display order. */
function fx_theme_items( $type, array $args = array() ) {
	if ( ! post_type_exists( $type ) ) {
		return array();
	}
	return get_posts(
		array_merge(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			),
			$args
		)
	);
}

function fx_theme_empty( $text ) {
	return '<p class="fx-empty">' . esc_html( $text ) . '</p>';
}

function fx_theme_meta( $post, $key ) {
	return (string) get_post_meta( is_object( $post ) ? $post->ID : $post, $key, true );
}
