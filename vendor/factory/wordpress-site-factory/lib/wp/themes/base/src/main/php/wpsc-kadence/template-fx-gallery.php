<?php
/**
 * Template Name: Component gallery
 * Template Post Type: page
 *
 * A test page: every dynamic section and every building block on one screen,
 * each labelled with the shortcode or class that produces it and where its
 * data is edited. Check this page first after any change; if a component is
 * right here, it is right everywhere it is used. Not for visitors.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'wp_robots', 'wp_robots_no_robots' );
get_header();

$components = array(
	array( 'Sponsors strip', '[fxsc_sponsors]', 'Club Desk → Sponsors', '' ),
	array( 'Next match card', '[fxsc_next_match]', 'Match Desk → Add fixture', 'is-mist' ),
	array( 'Ladder, short with form guide', '[fxsc_ladder limit="4"]', 'WP Club Manager league table; results from Match Desk', 'is-mist' ),
	array( 'Ladder, full', '[fxsc_ladder]', 'Same data, all clubs', '' ),
	array( 'Upcoming fixtures', '[fxsc_fixtures type="upcoming" count="5"]', 'Match Desk → Add fixture', 'is-mist' ),
	array( 'Results', '[fxsc_fixtures type="results" count="5"]', 'Match Desk → Enter result', 'is-mist' ),
	array( 'Club stats', '[fxsc_stats set="club"]', 'Counted from matches and programs', '' ),
	array( 'Competition stats', '[fxsc_stats set="competition"]', 'Counted from matches', '' ),
	array( 'Programs', '[fxsc_programs]', 'wp-admin → Programs', '' ),
	array( 'News', '[fx_theme_news count="3"]', 'wp-admin → Posts', 'is-mist' ),
	array( 'Sport chapters', '[fxsc_chapters]', 'Club Desk → Sport chapters', '' ),
	array( 'Timetable', '[fxsc_timetable]', 'Club Desk → Timetable', '' ),
	array( 'Venue hire', '[fxsc_venues]', 'Club Desk → Venue hire', '' ),
	array( 'People', '[fxsc_people]', 'Club Desk → People', 'is-mist' ),
	array( 'Opportunities', '[fxsc_opportunities]', 'Club Desk → Jobs & gigs', '' ),
	array( 'Contact details', '[fx_theme_contact_list]', 'Club Desk → Club details', '' ),
	array( 'Contact form', '[fx_theme_contact_form]', 'Sends to the Club details email', '' ),
	array( 'Register button', '[fx_theme_register_button label="Membership form"]', 'Club Desk → Club details → Register link', '' ),
);

echo '<div class="fx-page fx-gallery">';
echo fx_theme_page_hero( 'Test page', 'Component gallery', 'Every section of the site in one place. Check at phone, tablet and desktop widths.' ); // phpcs:ignore WordPress.Security.EscapeOutput

echo '<section class="fx-sec"><div class="fx-gallery__label"><b>Type and buttons</b><code>building blocks</code></div>';
echo '<p class="fx-eyebrow">Eyebrow label</p><h1>Heading one</h1><h2>Heading two</h2><h3>Heading three</h3><p class="fx-lead">Lead paragraph. Inclusive sport, confident kids and a club where every family can find their place.</p><p>Body paragraph. WPSC programs are designed to help players find the right first step.</p>';
echo '<div class="fxsc-btns"><a class="fx-btn is-orange" href="#">Primary →</a><a class="fx-btn is-outline" href="#">Outline →</a><a class="fx-btn is-orange is-small" href="#">Small →</a><a class="fx-link" href="#">Text link →</a><span class="fxsc-tag is-on">Running</span><span class="fxsc-tag">Not running yet</span></div>';
echo fx_theme_empty( 'Empty-state message, shown when a section has no data yet.' ); // phpcs:ignore WordPress.Security.EscapeOutput
echo '</section>';

foreach ( $components as $c ) {
	$html = do_shortcode( $c[1] );
	echo '<section class="fx-sec ' . esc_attr( $c[3] ) . '"><div class="fx-gallery__label"><b>' . esc_html( $c[0] ) . '</b><code>' . esc_html( $c[1] ) . '</code><span>' . esc_html( $c[2] ) . '</span>' . ( '' === trim( $html ) ? '<em>renders nothing (no data)</em>' : '' ) . '</div>';
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- shortcode output is escaped at source.
	echo '</section>';
}
echo '</div>';
get_footer();
