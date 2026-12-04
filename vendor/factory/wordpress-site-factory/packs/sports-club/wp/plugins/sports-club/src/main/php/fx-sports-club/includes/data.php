<?php
/**
 * The sports-club pack's read-only helpers (DP-022 W7 slice 3b: moved here from the kit theme). Nothing in this file
 * writes to the database. They build on the kit theme's helpers (fx_theme_items, in inc/data.php there).
 *
 * Match data comes from WP Club Manager's own records and its own ladder
 * calculation; this file only fetches and arranges it for display.
 */

defined( 'ABSPATH' ) || exit;

function fxsc_chapters() {
	return fx_theme_items( 'fxsc_chapter' );
}

/* -------------------------------------------------------------------------
 * Matches
 * ----------------------------------------------------------------------- */

/** The competition and season the Match Desk is set to. */
function fxsc_live_terms() {
	return array(
		'comp'   => (int) get_option( 'fxsc_desk_live_comp', 0 ),
		'season' => (int) get_option( 'fxsc_desk_live_season', 0 ),
	);
}

function fxsc_match_tax_query() {
	$live  = fxsc_live_terms();
	$query = array();
	if ( $live['comp'] ) {
		$query[] = array( 'taxonomy' => 'wpcm_comp', 'field' => 'term_id', 'terms' => $live['comp'] );
	}
	if ( $live['season'] ) {
		$query[] = array( 'taxonomy' => 'wpcm_season', 'field' => 'term_id', 'terms' => $live['season'] );
	}
	return $query;
}

function fxsc_live_label() {
	$live  = fxsc_live_terms();
	$names = array();
	foreach ( array( 'comp' => 'wpcm_comp', 'season' => 'wpcm_season' ) as $key => $taxonomy ) {
		$term = $live[ $key ] ? get_term( $live[ $key ], $taxonomy ) : null;
		if ( $term && ! is_wp_error( $term ) ) {
			$names[ $key ] = $term->name;
		}
	}
	return $names;
}

/** Fixtures still to be played, soonest first. */
function fxsc_upcoming_matches( $count = 10 ) {
	if ( ! post_type_exists( 'wpcm_match' ) ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'      => 'wpcm_match',
			'post_status'    => array( 'future', 'publish' ),
			'posts_per_page' => $count,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'date_query'     => array( array( 'after' => current_time( 'mysql' ), 'inclusive' => true ) ),
			'tax_query'      => fxsc_match_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

/** Played matches, newest first. */
function fxsc_results( $count = 12 ) {
	if ( ! post_type_exists( 'wpcm_match' ) ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'      => 'wpcm_match',
			'post_status'    => 'publish',
			'posts_per_page' => $count,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'tax_query'      => fxsc_match_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_key'       => 'wpcm_played', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

function fxsc_match_sides( $match_id ) {
	$home = (int) get_post_meta( $match_id, 'wpcm_home_club', true );
	$away = (int) get_post_meta( $match_id, 'wpcm_away_club', true );
	return array(
		'home_id'   => $home,
		'away_id'   => $away,
		'home'      => $home ? get_the_title( $home ) : 'TBC',
		'away'      => $away ? get_the_title( $away ) : 'TBC',
		'home_goals' => get_post_meta( $match_id, 'wpcm_home_goals', true ),
		'away_goals' => get_post_meta( $match_id, 'wpcm_away_goals', true ),
	);
}

/** Two-letter badge for a club: its abbreviation, or its initials. */
function fxsc_club_badge( $club_id ) {
	$abbr = (string) get_post_meta( $club_id, '_wpcm_club_abbr', true );
	if ( '' === $abbr ) {
		$words = preg_split( '/\s+/', trim( get_the_title( $club_id ) ) );
		$abbr  = '';
		foreach ( array_slice( $words, 0, 2 ) as $word ) {
			$abbr .= mb_substr( $word, 0, 1 );
		}
	}
	return mb_strtoupper( mb_substr( $abbr, 0, 3 ) );
}

function fxsc_match_venue( $match_id ) {
	$terms = wp_get_object_terms( $match_id, 'wpcm_venue', array( 'fields' => 'names' ) );
	return ( ! is_wp_error( $terms ) && $terms ) ? $terms[0] : '';
}

function fxsc_match_when( $match, $format = 'D, j M · g:i A' ) {
	return wp_date( $format, strtotime( $match->post_date_gmt . ' UTC' ) );
}

/* -------------------------------------------------------------------------
 * Ladder: WP Club Manager's own numbers and its own sort order
 * ----------------------------------------------------------------------- */

/** The league table record that matches the live competition, or the newest one. */
function fxsc_table_id() {
	if ( ! post_type_exists( 'wpcm_table' ) ) {
		return 0;
	}
	$tables = get_posts(
		array(
			'post_type'      => 'wpcm_table',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'tax_query'      => fxsc_match_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	if ( ! $tables ) {
		$tables = get_posts( array( 'post_type' => 'wpcm_table', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids' ) );
	}
	return $tables ? (int) $tables[0] : 0;
}

/**
 * Ladder rows, in WP Club Manager's order. Each row: place, id, name, badge,
 * stats (p, w, d, l, f, a, gd, pts).
 */
function fxsc_ladder( $limit = 0 ) {
	$table = fxsc_table_id();
	if ( ! $table || ! function_exists( 'get_wpcm_club_auto_stats' ) || ! function_exists( 'wpcm_sort_table_clubs' ) ) {
		return array();
	}
	$cached = wp_cache_get( 'fxsc_ladder_' . $table, 'fxsc' );
	if ( false === $cached ) {
		$live     = fxsc_live_terms();
		$comps    = get_the_terms( $table, 'wpcm_comp' );
		$seasons  = get_the_terms( $table, 'wpcm_season' );
		$comp     = is_array( $comps ) ? $comps[0]->term_id : ( $live['comp'] ? $live['comp'] : null );
		$season   = is_array( $seasons ) ? $seasons[0]->term_id : ( $live['season'] ? $live['season'] : null );
		$manual   = (array) maybe_unserialize( get_post_meta( $table, '_wpcm_table_stats', true ) );
		$selected = array_filter( array_map( 'absint', (array) maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) ) );
		if ( ! $selected ) {
			return array();
		}
		$clubs = get_posts( array( 'post_type' => 'wpcm_club', 'posts_per_page' => -1, 'post__in' => $selected ) );
		foreach ( $clubs as $club ) {
			$club->wpcm_stats = get_wpcm_club_auto_stats( $club->ID, $comp, $season );
			if ( array_key_exists( $club->ID, $manual ) && function_exists( 'get_wpcm_table_total_stats' ) ) {
				$club->wpcm_stats = get_wpcm_table_total_stats( $club->ID, $comp, $season, $manual[ $club->ID ] );
			}
		}
		if ( function_exists( 'wpcm_set_h2h_context' ) ) {
			wpcm_set_h2h_context( $comp, $season );
		}
		usort( $clubs, 'wpcm_sort_table_clubs' );
		if ( function_exists( 'wpcm_clear_h2h_context' ) ) {
			wpcm_clear_h2h_context();
		}
		if ( 'ASC' === get_option( 'wpcm_standings_order' ) ) {
			$clubs = array_reverse( $clubs );
		}
		$cached = array();
		foreach ( $clubs as $index => $club ) {
			$cached[] = array(
				'place' => $index + 1,
				'id'    => $club->ID,
				'name'  => $club->post_title,
				'badge' => fxsc_club_badge( $club->ID ),
				'stats' => (array) $club->wpcm_stats,
			);
		}
		wp_cache_set( 'fxsc_ladder_' . $table, $cached, 'fxsc', 60 );
	}
	return $limit ? array_slice( $cached, 0, (int) $limit ) : $cached;
}

/** A club's last five results in the live competition, oldest first: W, D or L. */
function fxsc_club_form( $club_id ) {
	$matches = get_posts(
		array(
			'post_type'      => 'wpcm_match',
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'tax_query'      => fxsc_match_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => 'wpcm_played', 'value' => '1' ),
				array(
					'relation' => 'OR',
					array( 'key' => 'wpcm_home_club', 'value' => (string) $club_id ),
					array( 'key' => 'wpcm_away_club', 'value' => (string) $club_id ),
				),
			),
		)
	);
	$form = array();
	foreach ( array_reverse( $matches ) as $match ) {
		$s    = fxsc_match_sides( $match->ID );
		$mine = $s['home_id'] === (int) $club_id ? (int) $s['home_goals'] : (int) $s['away_goals'];
		$them = $s['home_id'] === (int) $club_id ? (int) $s['away_goals'] : (int) $s['home_goals'];
		$form[] = $mine > $them ? 'W' : ( $mine < $them ? 'L' : 'D' );
	}
	return $form;
}

/** Headline numbers for the live competition. All counted, none stored. */
function fxsc_competition_totals() {
	$played = fxsc_results( 500 );
	$goals  = 0;
	foreach ( $played as $match ) {
		$goals += (int) get_post_meta( $match->ID, 'wpcm_home_goals', true ) + (int) get_post_meta( $match->ID, 'wpcm_away_goals', true );
	}
	return array(
		'clubs'    => count( fxsc_ladder() ),
		'matches'  => count( $played ),
		'goals'    => $goals,
		'programs' => count( fx_theme_items( 'fxsc_program' ) ),
	);
}
