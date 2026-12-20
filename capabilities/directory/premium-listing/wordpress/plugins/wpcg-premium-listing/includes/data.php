<?php
/**
 * Read one listing into the data array the template and schema use. Reads only; never writes the directory's data.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Premium meta keys. All live on the listing post; none touch the directory plugin's own fields.
 */
const WPCG_PL_META = array(
	'enabled'     => '_wpcg_premium',              // "1" = render the premium layout.
	'demo'        => '_wpcg_premium_demo',         // "1" = show empty sections as labelled samples (sales demos).
	'hide_street' => '_wpcg_premium_hide_street',  // "1" = suburb only (service-area rule F-25).
	'tagline'     => '_wpcg_premium_tagline',
	'copy'        => '_wpcg_premium_copy',         // Long description (HTML) written by WPCG.
	'copy_status' => '_wpcg_premium_copy_status',  // "approved" or "draft".
	'book_url'    => '_wpcg_premium_book_url',
	'book_label'  => '_wpcg_premium_book_label',
	'hours'       => '_wpcg_premium_hours',        // JSON day => "09:00-17:00" | "closed".
	'gallery'     => '_wpcg_premium_gallery',      // Comma-separated attachment IDs.
	'faqs'        => '_wpcg_premium_faqs',         // "Q: ... / A: ..." blocks.
	'gbp_review'  => '_wpcg_premium_gbp_review_url',
	'gbp_maps'    => '_wpcg_premium_gbp_maps_url',
	'organizer'   => '_wpcg_premium_organizer',    // The Events Calendar organiser ID for this business.
	'related'     => '_wpcg_premium_related',      // Comma-separated post IDs (news, Local Guide).
	'schema_type' => '_wpcg_premium_schema_type',  // schema.org type, default LocalBusiness.
);

/**
 * Is premium on for this listing?
 *
 * @param int $post_id Listing ID.
 * @return bool
 */
function wpcg_pl_is_premium( $post_id ) {
	return 'at_biz_dir' === get_post_type( $post_id ) && '1' === (string) get_post_meta( $post_id, WPCG_PL_META['enabled'], true );
}

/**
 * Comma list of IDs to ints.
 *
 * @param string $csv IDs.
 * @return int[]
 */
function wpcg_pl_ids( $csv ) {
	return array_values( array_filter( array_map( 'absint', explode( ',', (string) $csv ) ) ) );
}

/**
 * Gather everything the page shows.
 *
 * @param int $post_id Listing ID.
 * @return array
 */
function wpcg_pl_listing_data( $post_id ) {
	$m    = function ( $key ) use ( $post_id ) {
		return get_post_meta( $post_id, WPCG_PL_META[ $key ], true );
	};
	$post = get_post( $post_id );
	$name = html_entity_decode( get_the_title( $post ), ENT_QUOTES );

	$cats = get_the_terms( $post_id, 'at_biz_dir-category' );
	$locs = get_the_terms( $post_id, 'at_biz_dir-location' );
	$cat  = ( $cats && ! is_wp_error( $cats ) ) ? $cats[0] : null;
	$loc  = ( $locs && ! is_wp_error( $locs ) ) ? $locs[0] : null;

	$addr     = wpcg_pl_address( get_post_meta( $post_id, '_address', true ), $loc ? html_entity_decode( $loc->name ) : '' );
	$locality = trim( $addr['suburb'] . ' NSW ' . $addr['postcode'] );

	$website   = (string) get_post_meta( $post_id, '_website', true );
	$instagram = wpcg_pl_instagram_handle( $website );
	$same_as   = array();
	foreach ( array( '_website', '_facebook', '_instagram', '_linkedin', '_youtube' ) as $k ) {
		$u = esc_url_raw( (string) get_post_meta( $post_id, $k, true ) );
		if ( $u ) {
			$same_as[ $u ] = $u;
		}
	}
	$socials = get_post_meta( $post_id, '_social', true );
	if ( is_array( $socials ) ) {
		foreach ( $socials as $s ) {
			if ( ! empty( $s['url'] ) ) {
				$u             = esc_url_raw( $s['url'] );
				$same_as[ $u ] = $u;
			}
		}
	}

	$hide_street = '1' === (string) $m( 'hide_street' );
	$lat         = get_post_meta( $post_id, '_manual_lat', true );
	$lng         = get_post_meta( $post_id, '_manual_lng', true );

	// Gallery: the directory's own gallery field first, then premium photos. The logo is not a gallery photo.
	$gallery = array_merge( wpcg_pl_ids( implode( ',', (array) get_post_meta( $post_id, '_listing_img', true ) ) ), wpcg_pl_ids( $m( 'gallery' ) ) );
	$gallery = array_values( array_unique( array_filter( $gallery, 'wp_attachment_is_image' ) ) );

	$copy_status = 'approved' === $m( 'copy_status' ) ? 'approved' : 'draft';
	$copy        = (string) $m( 'copy' );
	$demo        = '1' === (string) $m( 'demo' );

	$d = array(
		'id'               => $post_id,
		'name'             => $name,
		'url'              => get_permalink( $post ),
		'summary'          => wp_strip_all_tags( wpcg_pl_listing_text( $post ) ),
		'description_html' => wpcg_pl_listing_html( $post ),
		'tagline'          => (string) ( $m( 'tagline' ) ?: trim( (string) get_post_meta( $post_id, '_custom-textarea', true ) ) ),
		'copy'             => $copy,
		'copy_status'      => $copy_status,
		'show_copy'        => '' !== trim( $copy ) && ( 'approved' === $copy_status || $demo ),
		'category'         => $cat ? array( html_entity_decode( $cat->name ), get_term_link( $cat ) ) : null,
		'location'         => $loc ? array( html_entity_decode( $loc->name ), get_term_link( $loc ) ) : null,
		'logo'             => get_post_thumbnail_id( $post_id ),
		'image'            => get_the_post_thumbnail_url( $post_id, 'full' ) ?: '',
		'street'           => $addr['street'],
		'suburb'           => $addr['suburb'],
		'postcode'         => $addr['postcode'],
		'locality'         => $locality,
		'hide_street'      => $hide_street,
		'geo'              => ( $lat && $lng ) ? array( $lat, $lng ) : null,
		'phone'            => wpcg_pl_phone( get_post_meta( $post_id, '_phone', true ) ),
		'email'            => sanitize_email( (string) get_post_meta( $post_id, '_email', true ) ),
		'website'          => $instagram ? '' : esc_url_raw( $website ),
		'instagram'        => $instagram ? 'https://www.instagram.com/' . $instagram . '/' : '',
		'instagram_handle' => $instagram,
		'same_as'          => $same_as,
		'book_url'         => esc_url_raw( (string) $m( 'book_url' ) ),
		'book_label'       => (string) $m( 'book_label' ),
		'hours'            => wpcg_pl_hours( json_decode( (string) $m( 'hours' ), true ) ),
		'gallery'          => $gallery,
		'gbp_review_url'   => esc_url_raw( (string) $m( 'gbp_review' ) ),
		'gbp_maps_url'     => esc_url_raw( (string) $m( 'gbp_maps' ) ),
		'demo'             => $demo,
		'schema_type'      => preg_replace( '/[^A-Za-z]/', '', (string) $m( 'schema_type' ) ),
		'jobs'             => apply_filters( 'wpcg_premium_listing_jobs', array(), $post_id ),
	);

	$d['directions_url'] = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $hide_street || ! $d['street'] ? $name . ' ' . $locality : $d['street'] . ' ' . $locality );
	$d['map_query']      = $hide_street || ! $d['street'] ? $locality : $d['street'] . ', ' . $locality;

	list( $d['events_upcoming'], $d['events_past'] ) = wpcg_pl_events( absint( $m( 'organizer' ) ) );

	$d['faqs']    = array_merge( wpcg_pl_fact_faqs( $d ), wpcg_pl_parse_faqs( $m( 'faqs' ) ) );
	$d['related'] = wpcg_pl_related( $post_id, $name, wpcg_pl_ids( $m( 'related' ) ) );
	$d['nearby']  = wpcg_pl_nearby( $post_id, $cat, $loc );

	$directory_url     = get_permalink( (int) get_directorist_option_safe( 'all_listing_page', 0 ) ) ?: home_url( '/all-listings/' );
	$d['breadcrumbs']  = array_filter(
		array(
			array( 'Home', home_url( '/' ) ),
			array( 'Find Local', $directory_url ),
			$d['category'] && ! is_wp_error( $d['category'][1] ) ? $d['category'] : null,
			array( $name, $d['url'] ),
		)
	);
	return $d;
}

/**
 * Directorist option without a hard dependency.
 *
 * @param string $key     Option key.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_directorist_option_safe( $key, $default = '' ) {
	return function_exists( 'get_directorist_option' ) ? get_directorist_option( $key, $default ) : $default;
}

/**
 * Listing description as plain text, for the schema and meta.
 *
 * @param WP_Post $post Listing.
 * @return string
 */
function wpcg_pl_listing_text( $post ) {
	$text = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
	$text = preg_replace( '/\s+/', ' ', $text );
	return trim( $text );
}

/**
 * Listing description as safe HTML (no the_content filter: the directory hooks it to print its own layout).
 *
 * @param WP_Post $post Listing.
 * @return string
 */
function wpcg_pl_listing_html( $post ) {
	return wpautop( wp_kses_post( do_shortcode( $post->post_content ) ) );
}

/**
 * Events run by this business's organiser record: up to 3 upcoming, else up to 3 past.
 *
 * @param int $organizer_id Organiser post ID.
 * @return array [upcoming, past], each a list of [title, url, start "Y-m-d H:i:s"]
 */
function wpcg_pl_events( $organizer_id ) {
	if ( ! $organizer_id || ! post_type_exists( 'tribe_events' ) ) {
		return array( array(), array() );
	}
	$now  = current_time( 'mysql' );
	$base = array(
		'post_type'      => 'tribe_events',
		'post_status'    => 'publish',
		'posts_per_page' => 3,
		'meta_key'       => '_EventStartDate',
		'orderby'        => 'meta_value',
		'no_found_rows'  => true,
		'suppress_filters' => true,
	);
	$org  = array(
		'key'   => '_EventOrganizerID',
		'value' => (string) $organizer_id,
	);
	$rows = function ( $q ) {
		$out = array();
		foreach ( get_posts( $q ) as $e ) {
			$out[] = array( html_entity_decode( get_the_title( $e ), ENT_QUOTES ), get_permalink( $e ), get_post_meta( $e->ID, '_EventStartDate', true ) );
		}
		return $out;
	};
	$up   = $rows( $base + array( 'order' => 'ASC', 'meta_query' => array( $org, array( 'key' => '_EventEndDate', 'value' => $now, 'compare' => '>=', 'type' => 'DATETIME' ) ) ) );
	$past = $up ? array() : $rows( $base + array( 'order' => 'DESC', 'meta_query' => array( $org, array( 'key' => '_EventEndDate', 'value' => $now, 'compare' => '<', 'type' => 'DATETIME' ) ) ) );
	return array( $up, $past );
}

/**
 * Related reading: posts named on the listing, then published news that mention the business by name.
 *
 * @param int    $post_id Listing ID.
 * @param string $name    Business name.
 * @param int[]  $ids     Chosen post IDs.
 * @return array list of [title, url, kind]
 */
function wpcg_pl_related( $post_id, $name, $ids ) {
	$seen = array();
	$out  = array();
	$add  = function ( $p ) use ( &$seen, &$out ) {
		if ( ! $p || 'publish' !== $p->post_status || isset( $seen[ $p->ID ] ) || count( $out ) >= 4 ) {
			return;
		}
		$seen[ $p->ID ] = true;
		$kind           = 'post' === $p->post_type ? ( has_category( 'local-guide', $p ) ? 'Local Guide' : 'News' ) : 'Page';
		$out[]          = array( html_entity_decode( get_the_title( $p ), ENT_QUOTES ), get_permalink( $p ), $kind );
	};
	foreach ( $ids as $id ) {
		$add( get_post( $id ) );
	}
	$mentions = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => 'publish',
			's'                => '"' . $name . '"',
			'posts_per_page'   => 4,
			'suppress_filters' => true,
		)
	);
	foreach ( $mentions as $p ) {
		if ( false !== stripos( $p->post_content . ' ' . $p->post_title, $name ) ) {
			$add( $p );
		}
	}
	return $out;
}

/**
 * Other published listings in the same location: same category first, then featured ones. Test items and drafts are left out.
 *
 * @param int          $post_id Listing ID.
 * @param WP_Term|null $cat     Category.
 * @param WP_Term|null $loc     Location.
 * @return array list of [title, url, category]
 */
function wpcg_pl_nearby( $post_id, $cat, $loc ) {
	if ( ! $loc ) {
		return array();
	}
	$q     = array(
		'post_type'        => 'at_biz_dir',
		'post_status'      => 'publish',
		'posts_per_page'   => 12,
		'post__not_in'     => array( $post_id ),
		'tax_query'        => array(
			array(
				'taxonomy' => 'at_biz_dir-location',
				'terms'    => $loc->term_id,
			),
		),
		'suppress_filters' => true,
	);
	$rows  = array();
	foreach ( get_posts( $q ) as $p ) {
		$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES );
		if ( preg_match( '/\[test\]|\(test\)/i', $title ) ) {
			continue;
		}
		$pc     = get_the_terms( $p->ID, 'at_biz_dir-category' );
		$pcname = ( $pc && ! is_wp_error( $pc ) ) ? html_entity_decode( $pc[0]->name ) : '';
		$same   = $cat && $pc && ! is_wp_error( $pc ) && (int) $pc[0]->term_id === (int) $cat->term_id;
		$featured = '1' === (string) get_post_meta( $p->ID, '_featured', true );
		$rows[]   = array( ( $same ? 0 : 2 ) + ( $featured ? 0 : 1 ), $title, get_permalink( $p ), $pcname );
	}
	usort(
		$rows,
		function ( $a, $b ) {
			return $a[0] <=> $b[0] ?: strcmp( $a[1], $b[1] );
		}
	);
	return array_map(
		function ( $r ) {
			return array( $r[1], $r[2], $r[3] );
		},
		array_slice( $rows, 0, 3 )
	);
}
