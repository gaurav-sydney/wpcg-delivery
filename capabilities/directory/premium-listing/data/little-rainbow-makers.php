<?php
/**
 * Premium settings for the Little Rainbow Makers listing (post 1653): the demo listing for the premium offer.
 * Run on STAGING only: wp eval-file little-rainbow-makers.php   (refuses to run anywhere else)
 *
 * Where each fact comes from (SOURCES.md in this folder has the full list):
 * - Description, tagline, phone, email, Instagram, category, location: the business's own directory listing (post 1653).
 * - Community Day sessions, 12 Sep 2026: WPCG newsletter "Community Day | 12 September" (21 Aug 2026), event 1774,
 *   and WPCG's recap post 2074.
 * Not used: class ages, length and group size from a private email; the booking link (it was for the 12 Sep class);
 * the street address (it is WPCG's own postal address, so the page shows the suburb only until the business confirms).
 */

if ( false === strpos( home_url(), 'hostingersite.com' ) ) {
	WP_CLI::error( 'Staging only: this site is ' . home_url() );
}

$id = 1653;
if ( 'Little Rainbow Makers' !== get_the_title( $id ) ) {
	WP_CLI::error( "Post {$id} is not Little Rainbow Makers." );
}

$copy = <<<'HTML'
<p>Little Rainbow Makers runs art and craft classes for children in Wentworth Point. It is a local creative business that brings colour, imagination and fun to little ones through hands-on experiences, with a focus on creativity and play.</p>
<h3>Making, exploring and creating</h3>
<p>The classes give children joyful opportunities to explore, make and express themselves, guided by the same idea that runs through the business: creativity and play come first.</p>
<h3>Part of the Wentworth Point community</h3>
<p>Little Rainbow Makers is a featured business in the Wentworth Point Community Group directory. On Saturday 12 September 2026 it ran free kids art sessions at the WPCG Community Day at Wentworth Point Sports Park and Community Hub, alongside come-and-try hockey with the Raptors, a free community workout with BFT Wentworth Point, and a community BBQ with music.</p>
<h3>Class times and bookings</h3>
<p>Class times, ages and prices are not listed here yet. To ask about the next class, message Little Rainbow Makers on Instagram at @thelittlerainbowmakers, call 0480 147 972 or email thelittlerainbowmakers@gmail.com.</p>
HTML;

$faqs = "Q: What does Little Rainbow Makers offer?\n"
	. "A: Art and craft classes for children in Wentworth Point, with a focus on creativity and play.\n\n"
	. "Q: Where can I find class times and prices?\n"
	. "A: They are not listed on this page yet. Message Little Rainbow Makers on Instagram or call 0480 147 972 to ask about the next class.\n\n"
	. "Q: Has Little Rainbow Makers run classes with WPCG before?\n"
	. "A: Yes. It ran free kids art sessions at the WPCG Community Day on Saturday 12 September 2026.";

$meta = array(
	'_wpcg_premium'             => '1',
	'_wpcg_premium_demo'        => '1',
	'_wpcg_premium_hide_street' => '1',
	'_wpcg_premium_copy'        => $copy,
	'_wpcg_premium_copy_status' => 'draft',
	'_wpcg_premium_faqs'        => $faqs,
	'_wpcg_premium_organizer'   => '1778',
);
foreach ( $meta as $k => $v ) {
	update_post_meta( $id, $k, wp_slash( $v ) );
}
// Nothing else on the listing changes: its title, description, contact fields and featured flag stay as they are.
if ( function_exists( 'litespeed_purge_url' ) ) {
	litespeed_purge_url( get_permalink( $id ) );
}
do_action( 'litespeed_purge_post', $id );
WP_CLI::success( 'Premium on for ' . get_permalink( $id ) );
