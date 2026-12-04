<?php
/**
 * One role: what is involved, the time it takes, what you need, how to apply.
 * Edited in Club Desk → Jobs & gigs.
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) {
	the_post();
	$id     = get_the_ID();
	$kinds  = fxsc_opportunity_kinds();
	$kind   = fx_theme_meta( $id, 'fxsc_kind' );
	$closed = 'closed' === fx_theme_meta( $id, 'fxsc_open' );
	$needs  = array_filter( array_map( 'trim', explode( "\n", fx_theme_meta( $id, 'fxsc_requirements' ) ) ) );
	$link   = fx_theme_meta( $id, 'fxsc_link' );
	$facts  = array_filter(
		array(
			'Type'            => isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : '',
			'Time commitment' => fx_theme_meta( $id, 'fxsc_commitment' ),
			'Pay'             => fx_theme_meta( $id, 'fxsc_pay' ),
		)
	);

	echo '<div class="fx-page">';
	echo fx_theme_page_hero( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'Get involved', get_the_title(), get_post_field( 'post_excerpt', $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_page_hero.
	echo '<section class="fx-sec"><div class="fxsc-role">';

	echo '<div class="fxsc-role__main"><span class="fxsc-tag' . ( $closed ? '' : ' is-on' ) . '">' . ( $closed ? 'Closed' : 'Open now' ) . '</span>';
	echo '<h2 class="fx-d">What is involved</h2><div class="fxsc-prose">';
	the_content();
	echo '</div>';
	if ( $needs ) {
		echo '<h2 class="fx-d">What you need</h2><ul class="fxsc-checks">';
		foreach ( $needs as $need ) {
			echo '<li>' . esc_html( $need ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';

	echo '<aside class="fxsc-role__side">';
	foreach ( $facts as $label => $value ) {
		echo '<div class="fxsc-venue__fact"><span class="fxsc-cap">' . esc_html( $label ) . '</span><b>' . esc_html( $value ) . '</b></div>';
	}
	if ( ! $closed ) {
		echo '<a class="fx-btn is-orange" href="' . esc_url( $link ? $link : fx_theme_page_url( 'contact' ) ) . '">Register interest →</a>';
	}
	echo '<a class="fx-link" href="' . esc_url( fx_theme_page_url( 'volunteer' ) ) . '">← All roles</a></aside>';

	echo '</div></section></div>';
}
get_footer();
