<?php
/**
 * One sport chapter. Every chapter uses this same layout.
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) {
	the_post();
	$running  = 'running' === get_post_meta( get_the_ID(), 'fxsc_status', true );
	$ages     = get_post_meta( get_the_ID(), 'fxsc_ages', true );
	$audience = get_post_meta( get_the_ID(), 'fxsc_audience', true );
	echo '<div class="fx-page">';
	echo fx_theme_page_hero( 'Sports chapter', get_the_title(), $audience ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_page_hero.
	echo '<section class="fx-sec"><div class="fxsc-chapter">';
	echo '<div class="fxsc-chapter__meta"><span class="fxsc-tag' . ( $running ? ' is-on' : '' ) . '">' . esc_html( $running ? 'Running' : 'Not running yet' ) . '</span>';
	if ( $ages ) {
		echo '<span class="fxsc-big fxsc-o">' . esc_html( $ages ) . '</span>';
	}
	echo '</div><div class="fxsc-prose">';
	the_content();
	echo '</div><div class="fxsc-btns">';
	if ( $running ) {
		echo '<a class="fx-btn is-orange" href="' . esc_url( fx_theme_page_url( 'schedules' ) ) . '">View timetable →</a>';
		echo '<a class="fx-btn is-outline" href="' . esc_url( fx_theme_page_url( 'competition' ) ) . '">Match centre →</a>';
	} else {
		echo '<a class="fx-btn is-orange" href="' . esc_url( fx_theme_page_url( 'contact' ) ) . '">Register interest →</a>';
	}
	echo '</div></div></section></div>';
}
get_footer();
