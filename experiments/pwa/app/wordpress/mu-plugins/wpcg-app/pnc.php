<?php
/**
 * The P&C brand (Gaurav, 21 Dec 2026): which WPCG items belong to the Wentworth Point Public School P&C.
 *
 * The rule is the one Muse's P&C hub prototype (draft post 2295 on the WPCG site) applies by hand, which Gaurav
 * confirmed "already applies the filtering accurately":
 * - events whose organiser is the school's P&C Association, or whose venue is Wentworth Point Public School;
 * - news posts whose title names Wentworth Point Public School or the P&C;
 * - anything an editor has ticked "P&C hub" under App owner (brands.php), for items the two lines above miss.
 * Read only. Published items only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WPCG_PNC_SCHOOL = 'Wentworth Point Public School';

/** Ids of The Events Calendar organisers and venues by title. */
function wpcg_pnc_ids_by_title( $type, $match ) {
	if ( ! post_type_exists( $type ) ) {
		return array();
	}
	$ids = array();
	foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 500, 'no_found_rows' => true ) ) as $p ) {
		if ( $match( html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) ) ) {
			$ids[] = (int) $p->ID;
		}
	}
	return $ids;
}

/** The P&C's items: array( 'ids' => ..., 'urls' => ..., 'rule' => the rule in words, 'by' => ids per reason ). */
function wpcg_pnc_owned() {
	global $wpdb;
	$school     = WPCG_PNC_SCHOOL;
	$organisers = wpcg_pnc_ids_by_title(
		'tribe_organizer',
		static function ( $t ) use ( $school ) {
			return false !== stripos( $t, $school ) && preg_match( '/P\s*&\s*C|Parents and Citizens/i', $t );
		}
	);
	$venues     = wpcg_pnc_ids_by_title(
		'tribe_venue',
		static function ( $t ) use ( $school ) {
			return 0 === strcasecmp( trim( $t ), $school );
		}
	);
	$by = array( 'events' => array(), 'posts' => array(), 'tagged' => array() );
	if ( post_type_exists( 'tribe_events' ) && ( $organisers || $venues ) ) {
		$or = array( 'relation' => 'OR' );
		if ( $organisers ) {
			$or[] = array( 'key' => '_EventOrganizerID', 'value' => array_map( 'strval', $organisers ), 'compare' => 'IN' );
		}
		if ( $venues ) {
			$or[] = array( 'key' => '_EventVenueID', 'value' => array_map( 'strval', $venues ), 'compare' => 'IN' );
		}
		$by['events'] = get_posts( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'numberposts' => 300, 'fields' => 'ids', 'meta_query' => $or, 'no_found_rows' => true, 'tribe_suppress_query_filters' => true, 'suppress_filters' => true ) );
	}
	// Titles are stored with & or &amp;, so both spellings of P&C.
	$by['posts'] = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND ( post_title LIKE %s OR post_title LIKE %s OR post_title LIKE %s ) ORDER BY post_date DESC LIMIT 300",
			'%' . $wpdb->esc_like( $school ) . '%',
			'%' . $wpdb->esc_like( 'P&C' ) . '%',
			'%' . $wpdb->esc_like( 'P&amp;C' ) . '%'
		)
	);
	if ( taxonomy_exists( 'wpcg_owner' ) ) {
		$by['tagged'] = get_posts(
			array(
				'post_type'     => 'any',
				'post_status'   => 'publish',
				'numberposts'   => 300,
				'fields'        => 'ids',
				'no_found_rows' => true,
				'tax_query'     => array( array( 'taxonomy' => 'wpcg_owner', 'field' => 'slug', 'terms' => 'pnc' ) ),
			)
		);
	}
	$ids  = array_values( array_unique( array_map( 'intval', array_merge( $by['events'], $by['posts'], $by['tagged'] ) ) ) );
	$urls = array();
	foreach ( $ids as $id ) {
		$urls[] = (string) get_permalink( $id );
	}
	return array(
		'ids'  => array_map( 'strval', $ids ),
		'urls' => array_values( array_filter( $urls ) ),
		'by'   => array_map( static function ( $l ) { return array_map( 'intval', $l ); }, $by ),
		'rule' => 'Events organised by the ' . WPCG_PNC_SCHOOL . ' P&C or held at the school; news posts whose title names the school or the P&C; items tagged P&C hub.',
	);
}

/**
 * The P&C app's own home lists. The WPCG home block keeps only six events in all, so P&C events would mostly be
 * missing from it; here the P&C's own events are listed the same way (upcoming soonest first, then the latest
 * past ones), and its latest news posts. Deals and businesses come from the WPCG home block, cut to the P&C's.
 */
function wpcg_pnc_home( array $owned ) {
	$events = array();
	$news   = array();
	foreach ( $owned['ids'] as $id ) {
		$post = get_post( (int) $id );
		// A staging check's "[TEST]" post never takes a place among the latest (brand-cut.php).
		if ( ! $post || 'publish' !== $post->post_status || wpcg_brand_is_test( $post->post_title ) ) {
			continue;
		}
		if ( 'tribe_events' === $post->post_type ) {
			$events[] = $post;
		} elseif ( 'post' === $post->post_type ) {
			$news[] = $post;
		}
	}
	$now  = current_time( 'Y-m-d H:i:s' );
	$end  = static function ( $p ) {
		return (string) get_post_meta( $p->ID, '_EventEndDate', true );
	};
	$up   = array_filter( $events, static function ( $p ) use ( $end, $now ) { return $end( $p ) >= $now; } );
	$past = array_filter( $events, static function ( $p ) use ( $end, $now ) { return $end( $p ) < $now; } );
	usort( $up, static function ( $a, $b ) { return strcmp( (string) get_post_meta( $a->ID, '_EventStartDate', true ), (string) get_post_meta( $b->ID, '_EventStartDate', true ) ); } );
	usort( $past, static function ( $a, $b ) { return strcmp( (string) get_post_meta( $b->ID, '_EventStartDate', true ), (string) get_post_meta( $a->ID, '_EventStartDate', true ) ); } );
	usort( $news, static function ( $a, $b ) { return strcmp( $b->post_date, $a->post_date ); } );
	$limits = WPCG_APP_HOME_LIMITS;
	return array(
		'events'  => array_map( 'wpcg_app_home_event_row', array_slice( array_merge( $up, $past ), 0, $limits['events'] ) ),
		'classes' => array(),
		'news'    => array_map( 'wpcg_pnc_news_row', array_slice( $news, 0, $limits['news'] ) ),
	);
}

/** A news row as WPCG's, with the post's first picture when it has no featured image (the P&C's posts have none). */
function wpcg_pnc_news_row( $post ) {
	$row = wpcg_app_home_news_row( $post );
	if ( '' === $row['image'] && preg_match( '/wp-image-(\d+)/', (string) $post->post_content, $m ) ) {
		$row['image'] = wpcg_app_home_image( (int) $m[1] );
	}
	return $row;
}

/**
 * The P&C's own plans for its app (issue #35): the two P&C Donation plans (capabilities/engagement/pnc-donation
 * keeps their ids in the option wpcg_pnc_donation_plan_ids), active ones only, in the index's plan shape so the
 * app's Join list shows them as it shows WPCG's. None when ProfilePress or the plans are missing.
 */
function wpcg_pnc_plans() {
	$repo = 'ProfilePress\\Core\\Membership\\Repositories\\PlanRepository';
	if ( ! class_exists( $repo ) ) {
		return array();
	}
	$periods = array( '1_year' => 'year', '6_month' => '6 months', '3_month' => '3 months', 'monthly' => 'month', 'weekly' => 'week', 'lifetime' => '' );
	$out     = array();
	foreach ( (array) get_option( 'wpcg_pnc_donation_plan_ids', array() ) as $id ) {
		$plan = $repo::init()->retrieve( (int) $id );
		if ( ! $plan || ! $plan->is_active() ) {
			continue;
		}
		$price = (float) $plan->get_price();
		$out[] = array(
			'id'           => (string) (int) $id,
			'name'         => html_entity_decode( (string) $plan->get_name(), ENT_QUOTES, 'UTF-8' ),
			'price'        => number_format( $price, 2, '.', '' ),
			'price_label'  => $price > 0 ? '$' . ( floor( $price ) == $price ? number_format( $price, 0 ) : number_format( $price, 2 ) ) : 'Free',
			'period'       => $periods[ $plan->get_billing_frequency() ] ?? '',
			'checkout_url' => esc_url_raw( $plan->get_checkout_url() ),
			'url'          => '',
		);
	}
	return $out;
}
