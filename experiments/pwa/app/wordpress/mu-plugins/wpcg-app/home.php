<?php
/**
 * WPCG app: what the website's home page features, read from WordPress (read only) so the app's Now screen shows the
 * same selection: the home page's total tiles, upcoming events and classes, the member deals, the featured
 * businesses, the latest news with pictures and the newsletter card. It uses the site's own plugins where they are
 * there (portal stats, featured businesses), so the counts match the home page. Nothing is written to the site.
 * Every value then goes through wpcg_app_public_home() in filter.php, which keeps only listed fields.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WPCG_APP_HOME_LIMITS = array(
	'events'   => 6, // Gaurav, 18 Dec: "limit events to last six only" (upcoming first, then the latest past ones).
	'classes'  => 4, // [wpcg_event_cards_v2 limit="4" category="class,Workshop"].
	'deals'    => 4, // [wpcg_partner_offers limit="4"].
	'featured' => 24, // Every featured business (Find local shows featured only); Now shows the first six, as the home page.
	'news'     => 3,
);

/** A picture's address at a phone-friendly size, or "". */
function wpcg_app_home_image( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 ) {
		return '';
	}
	$url = wp_get_attachment_image_url( $attachment_id, 'medium_large' );
	return $url ? (string) $url : '';
}

function wpcg_app_home_text( $value ) {
	return trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * A post's words for the app's detail screen: plain text with its paragraphs, "## " headings and "- " list lines,
 * shortcodes and markup removed, cut at a paragraph near $max characters. The app draws it as text, never as HTML.
 */
function wpcg_app_home_body( $html, $max = 1800 ) {
	$html = strip_shortcodes( (string) $html );
	$html = preg_replace( '#<(script|style|iframe|form)[^>]*>.*?</\1>#is', '', $html );
	$html = preg_replace( '#<h[1-6][^>]*>(.*?)</h[1-6]>#is', "\n\n## $1\n\n", $html );
	$html = preg_replace( '#<li[^>]*>#i', "\n- ", $html );
	$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
	$html = preg_replace( '#</(p|div|ul|ol|li|blockquote|figure|section)>#i', "\n\n", $html );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
	$text = preg_replace( "/ *\n */", "\n", $text );
	$text = trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max );
	$end = mb_strrpos( $cut, "\n\n" );
	return rtrim( $end && $end > $max / 2 ? mb_substr( $cut, 0, $end ) : $cut ) . '…';
}

/** The home page's four total tiles, from the site's portal stats plugin. Empty when that plugin is not there. */
function wpcg_app_home_stats() {
	if ( ! function_exists( 'wpcg_portal_stats_collect' ) ) {
		return array();
	}
	$labels = array(
		'events'     => array( 'Upcoming events', '/events/' ),
		'classes'    => array( 'Classes & activities', '/events/' ),
		'deals'      => array( 'Local deals', '/local-deals/' ),
		'businesses' => array( 'Featured businesses', '/all-listings/' ),
	);
	$out = array();
	foreach ( wpcg_portal_stats_collect() as $id => $card ) {
		if ( ! isset( $labels[ $id ] ) || empty( $card['available'] ) || ! is_numeric( $card['count'] ?? null ) ) {
			continue;
		}
		$out[] = array(
			'id'    => $id,
			'label' => $labels[ $id ][0],
			'count' => (int) $card['count'],
			'note'  => wpcg_app_home_text( $card['subtext'] ?? '' ),
			'url'   => home_url( $labels[ $id ][1] ),
		);
	}
	return $out;
}

/** The venue's street address on one line ("5 Burroway Road, Wentworth Point, NSW 2127"), or "". */
function wpcg_app_home_event_address( $event_id ) {
	$street = function_exists( 'tribe_get_address' ) ? wpcg_app_home_text( tribe_get_address( $event_id ) ) : '';
	$city   = function_exists( 'tribe_get_city' ) ? wpcg_app_home_text( tribe_get_city( $event_id ) ) : '';
	$state  = function_exists( 'tribe_get_stateprovince' ) ? wpcg_app_home_text( tribe_get_stateprovince( $event_id ) ) : '';
	$zip    = function_exists( 'tribe_get_zip' ) ? wpcg_app_home_text( tribe_get_zip( $event_id ) ) : '';
	// Some venues keep the whole address in the street line; the rest is then not repeated.
	if ( '' !== $street && ( ( '' !== $zip && false !== strpos( $street, $zip ) ) || ( '' !== $city && false !== stripos( $street, $city ) ) ) ) {
		return $street;
	}
	return implode( ', ', array_filter( array( $street, $city, trim( $state . ' ' . $zip ) ) ) );
}

/**
 * Events from The Events Calendar, with or without the class and workshop categories: upcoming ones first, soonest
 * first; with $fill_past, the latest past ones fill the rest, newest first, so there are $limit in all.
 */
function wpcg_app_home_events( $classes, $limit, $fill_past = false ) {
	if ( ! function_exists( 'tribe_get_events' ) ) {
		return array();
	}
	$out   = array();
	$pulls = array( array( 'ends_after' => 'now', 'order' => 'ASC' ) );
	if ( $fill_past ) {
		$pulls[] = array( 'ends_before' => 'now', 'order' => 'DESC' );
	}
	foreach ( $pulls as $pull ) {
		$rows = tribe_get_events( $pull + array( 'posts_per_page' => 40, 'post_status' => 'publish' ) );
		foreach ( (array) $rows as $event ) {
			if ( count( $out ) >= $limit ) {
				break 2;
			}
			$cats     = wp_get_post_terms( $event->ID, 'tribe_events_cat', array( 'fields' => 'slugs' ) );
			$cats     = is_array( $cats ) ? $cats : array();
			$is_class = (bool) array_intersect( $cats, array( 'class', 'classes', 'workshop', 'workshops' ) );
			if ( $is_class !== $classes ) {
				continue;
			}
			$out[] = array(
				'id'    => (string) $event->ID,
				'name'  => wpcg_app_home_text( get_the_title( $event ) ),
				'url'   => (string) get_permalink( $event ),
				'start' => function_exists( 'tribe_get_start_date' ) ? (string) tribe_get_start_date( $event, false, 'Y-m-d H:i:s' ) : '',
				'end'   => function_exists( 'tribe_get_end_date' ) ? (string) tribe_get_end_date( $event, false, 'Y-m-d H:i:s' ) : '',
				'venue' => function_exists( 'tribe_get_venue' ) ? wpcg_app_home_text( tribe_get_venue( $event->ID ) ) : '',
				'cost'  => function_exists( 'tribe_get_cost' ) ? wpcg_app_home_text( tribe_get_cost( $event->ID, true ) ) : '',
				'image' => wpcg_app_home_image( get_post_thumbnail_id( $event ) ),
				'address' => wpcg_app_home_event_address( $event->ID ),
				'body'  => wpcg_app_home_body( $event->post_content ),
			);
		}
	}
	return $out;
}

/** The current member deals, chosen the way the home page's deal tiles and its Local deals count choose them. */
function wpcg_app_home_deals( $limit ) {
	if ( ! post_type_exists( 'wpcg_partner_offer' ) ) {
		return array();
	}
	if ( function_exists( 'wpcg_cpo_homepage_offer_query_args' ) ) {
		$args = wpcg_cpo_homepage_offer_query_args( array(), $limit );
	} elseif ( function_exists( 'wpcg_portal_stats_partner_offer_query_args' ) ) {
		$args = wpcg_portal_stats_partner_offer_query_args();
	} else {
		$args = array( 'post_type' => 'wpcg_partner_offer', 'post_status' => 'publish', 'fields' => 'ids' );
	}
	$args['posts_per_page'] = $limit;
	$args['fields']         = 'ids';
	$query                  = new WP_Query( $args );
	$out                    = array();
	foreach ( $query->posts as $id ) {
		$id     = (int) $id;
		$images = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $id, '_wpcg_cpo_image_urls', true ) ) ) );
		$image  = wpcg_app_home_image( get_post_thumbnail_id( $id ) );
		if ( '' === $image ) {
			$image = $images ? (string) reset( $images ) : (string) get_post_meta( $id, '_wpcg_cpo_logo_url', true );
		}
		// The offer code is for members on the website only: wherever the words repeat it, it is taken out.
		$code  = trim( (string) get_post_meta( $id, '_wpcg_cpo_offer_code', true ) );
		$words = static function ( $key ) use ( $id, $code ) {
			$text = wpcg_app_home_body( (string) get_post_meta( $id, $key, true ), 900 );
			return '' !== $code ? str_ireplace( $code, '(on the website)', $text ) : $text;
		};
		$out[] = array(
			'id'       => (string) $id,
			'title'    => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_offer_title', true ) ?: get_the_title( $id ) ),
			'category' => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_business_category', true ) ),
			'body'     => trim( $words( '_wpcg_cpo_offer_details' ) . "\n\n" . $words( '_wpcg_cpo_business_summary' ) ),
			'claim'    => $words( '_wpcg_cpo_claim_instructions' ),
			'website'  => (string) get_post_meta( $id, '_wpcg_cpo_offer_url', true ),
			'business' => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_business_name', true ) ),
			'discount' => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_discount_label', true ) ),
			'ends'     => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_end_date', true ) ),
			'url'      => (string) get_permalink( $id ),
			'image'    => $image,
		);
	}
	return $out;
}

/** The featured businesses the home page shows: Directorist's featured listings, newest first, one per business. */
function wpcg_app_home_featured( $limit ) {
	$type = defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir';
	if ( ! post_type_exists( $type ) ) {
		return array();
	}
	$args = array(
		'post_type'      => $type,
		'post_status'    => 'publish',
		'posts_per_page' => $limit * 6,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'meta_query'     => array(
			array(
				'key'     => '_featured',
				'value'   => array( '1', 'yes', 'true', 'on' ),
				'compare' => 'IN',
			),
		),
	);
	// The home page lists the business directory only (its member-deal classifieds are a second directory type).
	if ( taxonomy_exists( 'atbdp_listing_types' ) && term_exists( 'business', 'atbdp_listing_types' ) ) {
		$args['tax_query'] = array(
			array(
				'taxonomy' => 'atbdp_listing_types',
				'field'    => 'slug',
				'terms'    => 'business',
			),
		);
	}
	$query = new WP_Query( $args );
	$posts = function_exists( 'wpcg_featured_businesses_unique_listings' )
		? wpcg_featured_businesses_unique_listings( $query->posts, $limit )
		: array_slice( $query->posts, 0, $limit );
	$out   = array();
	foreach ( $posts as $post ) {
		$cats  = wp_get_post_terms( $post->ID, 'at_biz_dir-category', array( 'fields' => 'names' ) );
		$image = get_post_meta( $post->ID, '_listing_prv_img', true ) ?: get_post_thumbnail_id( $post );
		$out[] = array(
			'id'       => (string) $post->ID,
			'name'     => wpcg_app_home_text( get_the_title( $post ) ),
			'url'      => (string) get_permalink( $post ),
			'category' => is_array( $cats ) && $cats ? wpcg_app_home_text( $cats[0] ) : '',
			'image'    => wpcg_app_home_image( $image ),
			'address'  => wpcg_app_home_text( get_post_meta( $post->ID, '_address', true ) ),
			'website'  => (string) get_post_meta( $post->ID, '_website', true ),
			'body'     => wpcg_app_home_body( $post->post_content ),
		);
	}
	return $out;
}

/** The latest news posts, with their pictures, as in the home page's Community news block. */
function wpcg_app_home_news( $limit ) {
	$args = array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => $limit,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( term_exists( 'community-news', 'category' ) ) {
		$args['category_name'] = 'community-news';
	}
	$out = array();
	foreach ( get_posts( $args ) as $post ) {
		$out[] = array(
			'title' => wpcg_app_home_text( get_the_title( $post ) ),
			'url'   => (string) get_permalink( $post ),
			'date'  => get_the_date( 'Y-m-d', $post ),
			'image' => wpcg_app_home_image( get_post_thumbnail_id( $post ) ),
			'body'  => wpcg_app_home_body( $post->post_content ),
		);
	}
	return $out;
}

/**
 * The newsletter card on the home page: its cover picture, the latest issue and the archive. The home page writes
 * this block by hand, so it is read from the front page's own content (the block with class "newsletter").
 */
function wpcg_app_home_newsletter() {
	$front   = (int) get_option( 'page_on_front' );
	$content = $front ? (string) get_post_field( 'post_content', $front ) : '';
	$at      = stripos( $content, 'newsletter' );
	$archive = get_page_by_path( 'newsletters' );
	if ( false === $at && ! $archive ) {
		return null;
	}
	$block = false === $at ? '' : substr( $content, $at, 4000 );
	$issue = preg_match( '/href="([^"]+\.pdf)"/i', $block, $m ) ? $m[1] : '';
	$cover = preg_match( '/<img[^>]+src="([^"]+)"/i', $block, $m ) ? $m[1] : '';
	$title = preg_match( '/<img[^>]+alt="([^"]+)"/i', $block, $m ) ? wpcg_app_home_text( $m[1] ) : 'Community newsletter';
	return array(
		'title'   => $title,
		'url'     => $issue,
		'image'   => $cover,
		'archive' => $archive ? (string) get_permalink( $archive ) : '',
	);
}

/** Everything above, or null when WordPress cannot give it (the app then draws Now from the index alone). */
function wpcg_app_home() {
	try {
		return array(
			'stats'      => wpcg_app_home_stats(),
			'events'     => wpcg_app_home_events( false, WPCG_APP_HOME_LIMITS['events'], true ),
			'classes'    => wpcg_app_home_events( true, WPCG_APP_HOME_LIMITS['classes'] ),
			'deals'      => wpcg_app_home_deals( WPCG_APP_HOME_LIMITS['deals'] ),
			'featured'   => wpcg_app_home_featured( WPCG_APP_HOME_LIMITS['featured'] ),
			'news'       => wpcg_app_home_news( WPCG_APP_HOME_LIMITS['news'] ),
			'newsletter' => wpcg_app_home_newsletter(),
		);
	} catch ( Throwable $e ) {
		return null;
	}
}
