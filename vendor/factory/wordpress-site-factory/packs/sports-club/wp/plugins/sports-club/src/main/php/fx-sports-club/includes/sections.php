<?php
/**
 * The sports-club pack's sections (pack.yaml `sections`; DP-022 W7 slice 3b: moved here from the kit theme). One
 * shortcode per dynamic section. Pages place these with a Shortcode block; the headings and text around them are
 * ordinary editable blocks. They draw with the kit theme's helpers (fx_theme_items, fx_theme_meta, fx_theme_empty, fx_theme_page_url)
 * and its layout classes; the kit's own sections (news, contact list, register button) stay in the theme.
 *
 * Every shortcode only reads data and returns escaped HTML.
 *
 *   [fxsc_sponsors]            logo strip            (Club Desk → Sponsors)
 *   [fxsc_next_match]          next fixture card     (Match Desk)
 *   [fxsc_ladder limit="4"]    ladder                (WP Club Manager)
 *   [fxsc_fixtures type="results|upcoming" count="12"]
 *   [fxsc_stats set="club|competition"]
 *   [fxsc_programs]            programs by age       (wp-admin → Programs)
 *   [fxsc_chapters]            sport chapters        (Club Desk → Sport chapters)
 *   [fxsc_timetable]           weekly sessions       (Club Desk → Timetable)
 *   [fxsc_venues]              venue hire            (Club Desk → Venue hire)
 *   [fxsc_people]              committee and coaches (Club Desk → People)
 *   [fxsc_opportunities]       jobs and gigs         (Club Desk → Jobs & gigs)
 */

defined( 'ABSPATH' ) || exit;

add_shortcode(
	'fxsc_sponsors',
	static function () {
		$sponsors = fx_theme_items( 'wpcm_sponsor' );
		if ( ! $sponsors ) {
			return '';
		}
		$html = '<section class="fxsc-partners"><span class="fxsc-cap">Proudly supported by</span>';
		foreach ( $sponsors as $sponsor ) {
			$logo = get_the_post_thumbnail( $sponsor, 'medium', array( 'alt' => $sponsor->post_title ) );
			$logo = $logo ? $logo : '<b>' . esc_html( $sponsor->post_title ) . '</b>';
			$url  = fx_theme_meta( $sponsor, 'wpcm_link_url' );
			$html .= $url ? '<a href="' . esc_url( $url ) . '" rel="noopener">' . $logo . '</a>' : '<span>' . $logo . '</span>';
		}
		return $html . '</section>';
	}
);

add_shortcode(
	'fxsc_next_match',
	static function () {
		$next = fxsc_upcoming_matches( 1 );
		$html = '<div class="fxsc-nm"><div><span class="fx-eyebrow is-light">Next match</span>';
		if ( ! $next ) {
			return $html . '<span class="fx-d fxsc-w fxsc-nm__date">To be announced</span></div><a class="fx-link is-light" href="' . esc_url( fx_theme_page_url( 'competition' ) ) . '">Fixtures &amp; ladder →</a></div>';
		}
		$match = $next[0];
		$s     = fxsc_match_sides( $match->ID );
		$venue = fxsc_match_venue( $match->ID );
		$label = fxsc_live_label();
		$html .= '<span class="fx-d fxsc-w fxsc-nm__date">' . esc_html( fxsc_match_when( $match, 'D, j M' ) ) . '</span>';
		$html .= '<span class="fxsc-nm__info">' . esc_html( fxsc_match_when( $match, 'g:i A' ) . ( $venue ? ' · ' . $venue : '' ) ) . '</span></div>';
		$html .= '<div class="fxsc-teams"><div class="fxsc-team"><span class="fxsc-badge is-orange">' . esc_html( fxsc_club_badge( $s['home_id'] ) ) . '</span>' . esc_html( $s['home'] ) . '</div><span class="fxsc-teams__v">V</span>';
		$html .= '<div class="fxsc-team"><span class="fxsc-badge is-white">' . esc_html( fxsc_club_badge( $s['away_id'] ) ) . '</span>' . esc_html( $s['away'] ) . '</div></div>';
		$html .= '<div class="fxsc-nm__foot"><span>' . esc_html( isset( $label['comp'] ) ? $label['comp'] : '' ) . '</span><a class="fx-link is-light" href="' . esc_url( get_permalink( $match ) ) . '">Match details →</a></div></div>';
		return $html;
	}
);

add_shortcode(
	'fxsc_ladder',
	static function ( $atts ) {
		$atts = shortcode_atts( array( 'limit' => 0, 'form' => 'yes' ), $atts, 'fxsc_ladder' );
		$rows = fxsc_ladder( (int) $atts['limit'] );
		if ( ! $rows ) {
			return fx_theme_empty( 'The ladder will appear here once the competition is set up.' );
		}
		$form = 'yes' === $atts['form'];
		$html = '<div class="fxsc-tbl fxsc-ladder' . ( $form ? ' has-form' : '' ) . '" role="table"><div class="fxsc-th" role="row"><span>#</span><span>Club</span><span>P</span><span>W</span><span>D</span><span>L</span><span>GD</span><span>Pts</span>' . ( $form ? '<span class="fxsc-formguide">Form</span>' : '' ) . '</div>';
		foreach ( $rows as $row ) {
			$st    = $row['stats'];
			$get   = static function ( $key ) use ( $st ) {
				return isset( $st[ $key ] ) ? $st[ $key ] : 0;
			};
			$gd    = (int) $get( 'gd' );
			$html .= '<div class="fxsc-tr" role="row"><span class="fxsc-pos' . ( 1 === $row['place'] ? ' fxsc-o' : '' ) . '">' . (int) $row['place'] . '</span>';
			$html .= '<b><span class="fxsc-badge is-small' . ( 1 === $row['place'] ? ' is-orange' : '' ) . '">' . esc_html( $row['badge'] ) . '</span><a href="' . esc_url( get_permalink( $row['id'] ) ) . '">' . esc_html( $row['name'] ) . '</a></b>';
			foreach ( array( 'p', 'w', 'd', 'l' ) as $key ) {
				$html .= '<span>' . esc_html( $get( $key ) ) . '</span>';
			}
			$html .= '<span>' . esc_html( ( $gd > 0 ? '+' : '' ) . $gd ) . '</span><span class="fxsc-pts">' . esc_html( $get( 'pts' ) ) . '</span>';
			if ( $form ) {
				$html .= '<span class="fxsc-formguide">';
				foreach ( fxsc_club_form( $row['id'] ) as $result ) {
					$html .= '<i class="fxsc-chip is-' . esc_attr( $result ) . '">' . esc_html( $result ) . '</i>';
				}
				$html .= '</span>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_fixtures',
	static function ( $atts ) {
		$atts    = shortcode_atts( array( 'type' => 'results', 'count' => 12 ), $atts, 'fxsc_fixtures' );
		$results = 'results' === $atts['type'];
		$matches = $results ? fxsc_results( (int) $atts['count'] ) : fxsc_upcoming_matches( (int) $atts['count'] );
		if ( ! $matches ) {
			return fx_theme_empty( $results ? 'No results yet.' : 'No upcoming fixtures.' );
		}
		$html = '<div class="fxsc-tbl fxsc-fixtures">';
		foreach ( $matches as $match ) {
			$s     = fxsc_match_sides( $match->ID );
			$html .= '<div class="fxsc-tr"><span class="fxsc-fx__when">' . esc_html( fxsc_match_when( $match ) ) . '</span>';
			$html .= '<span class="fxsc-final">' . ( $results ? 'FINAL' : esc_html( fxsc_match_venue( $match->ID ) ) ) . '</span>';
			$html .= '<b class="fxsc-fx__home">' . esc_html( $s['home'] ) . '</b>';
			$html .= '<span class="fxsc-score">' . ( $results ? esc_html( $s['home_goals'] . ' — ' . $s['away_goals'] ) : 'v' ) . '</span>';
			$html .= '<b class="fxsc-fx__away">' . esc_html( $s['away'] ) . '</b>';
			$html .= '<a class="fx-link" href="' . esc_url( get_permalink( $match ) ) . '">View match →</a></div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_stats',
	static function ( $atts ) {
		$atts = shortcode_atts( array( 'set' => 'club' ), $atts, 'fxsc_stats' );
		$t    = fxsc_competition_totals();
		$set  = 'competition' === $atts['set']
			? array( 'Clubs' => $t['clubs'], 'Matches' => $t['matches'], 'Goals recorded' => $t['goals'] )
			: array( 'Teams' => $t['clubs'], 'Matches' => $t['matches'], 'Goals' => $t['goals'], 'Club programs' => $t['programs'] );
		$html = '<div class="fxsc-stats is-' . esc_attr( $atts['set'] ) . '">';
		foreach ( $set as $label => $number ) {
			$html .= '<div class="fxsc-stat"><span class="fx-d' . ( false !== strpos( $label, 'Goals' ) ? ' fxsc-o' : '' ) . '">' . (int) $number . '</span><span class="fxsc-cap">' . esc_html( $label ) . '</span></div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_programs',
	static function () {
		$programs = fx_theme_items( 'fxsc_program' );
		if ( ! $programs ) {
			return fx_theme_empty( 'Programs will be listed here soon.' );
		}
		$html = '<div class="fxsc-cols">';
		foreach ( $programs as $index => $program ) {
			$dark  = 1 === $index % 3;
			$url   = fx_theme_meta( $program, 'fxsc_cta_url' );
			$url   = $url ? $url : fx_theme_page_url( 'contact' );
			$label = fx_theme_meta( $program, 'fxsc_cta_label' );
			$html .= '<div class="fxsc-col' . ( $dark ? ' is-dark' : '' ) . '">';
			if ( fx_theme_meta( $program, 'fxsc_stage' ) ) {
				$html .= '<span class="fxsc-cap">' . esc_html( fx_theme_meta( $program, 'fxsc_stage' ) ) . '</span>';
			}
			$html .= '<span class="fx-d fxsc-xl' . ( $dark ? ' fxsc-o' : '' ) . '">' . esc_html( fx_theme_meta( $program, 'fxsc_ages' ) ) . '</span>';
			$html .= '<h3 class="fx-d">' . esc_html( $program->post_title ) . '</h3><p>' . esc_html( $program->post_excerpt ) . '</p>';
			$html .= '<a class="fx-link' . ( $dark ? ' is-light' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ? $label : 'Register interest' ) . ' →</a></div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_chapters',
	static function () {
		$chapters = fxsc_chapters();
		if ( ! $chapters ) {
			return fx_theme_empty( 'Sport chapters will be listed here soon.' );
		}
		$html = '<div class="fxsc-chaps">';
		foreach ( $chapters as $chapter ) {
			$running = 'running' === fx_theme_meta( $chapter, 'fxsc_status' );
			$html   .= '<a class="fxsc-chap' . ( $running ? ' is-on' : '' ) . '" href="' . esc_url( get_permalink( $chapter ) ) . '"><h2 class="fx-d">' . esc_html( $chapter->post_title ) . '</h2>';
			$html   .= $running
				? '<span class="fx-d fxsc-o fxsc-chap__mid">' . esc_html( fx_theme_meta( $chapter, 'fxsc_ages' ) ) . '</span>'
				: '<p class="fxsc-chap__mid">' . esc_html( fx_theme_meta( $chapter, 'fxsc_audience' ) ) . '</p>';
			$html   .= '<span class="fxsc-tag' . ( $running ? ' is-on' : '' ) . '">' . ( $running ? 'Running' : 'Not running yet' ) . '</span><span class="fx-link' . ( $running ? ' is-light' : '' ) . '">Open chapter →</span></a>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_timetable',
	static function () {
		$sessions = fx_theme_items( 'fxsc_session' );
		if ( ! $sessions ) {
			return fx_theme_empty( 'Session times will be listed here soon.' );
		}
		usort(
			$sessions,
			static function ( $a, $b ) {
				return strcmp( fx_theme_meta( $a, 'fxsc_day' ) . fx_theme_meta( $a, 'fxsc_start' ), fx_theme_meta( $b, 'fxsc_day' ) . fx_theme_meta( $b, 'fxsc_start' ) );
			}
		);
		$days = array( '1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday' );
		$time = static function ( $value ) {
			$stamp = strtotime( '2000-01-01 ' . $value );
			return $stamp ? gmdate( 'g:i', $stamp ) : $value;
		};
		$html = '<div class="fxsc-tbl fxsc-timetable"><div class="fxsc-th"><span>Day</span><span>Time</span><span>Program</span><span>Age group</span><span>Venue</span></div>';
		foreach ( $sessions as $session ) {
			$day   = fx_theme_meta( $session, 'fxsc_day' );
			$end   = strtotime( '2000-01-01 ' . fx_theme_meta( $session, 'fxsc_end' ) );
			$html .= '<div class="fxsc-tr"><span class="fx-d">' . esc_html( isset( $days[ $day ] ) ? $days[ $day ] : '' ) . '</span>';
			$html .= '<b>' . esc_html( $time( fx_theme_meta( $session, 'fxsc_start' ) ) . '–' . $time( fx_theme_meta( $session, 'fxsc_end' ) ) . ( $end ? ' ' . gmdate( 'a', $end ) : '' ) ) . '</b>';
			$html .= '<span>' . esc_html( $session->post_title ) . '</span><span class="fxsc-ages">' . esc_html( fx_theme_meta( $session, 'fxsc_ages' ) ) . '</span><span class="fx-muted">' . esc_html( fx_theme_meta( $session, 'fxsc_venue' ) ) . '</span></div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_venues',
	static function () {
		$spaces = fx_theme_items( 'fxsc_venue_space' );
		if ( ! $spaces ) {
			return fx_theme_empty( 'Venue hire details will be listed here soon.' );
		}
		$html = '<div class="fxsc-venues">';
		foreach ( $spaces as $space ) {
			$url   = fx_theme_meta( $space, 'fxsc_booking_url' );
			$rate  = fx_theme_meta( $space, 'fxsc_rate' );
			$unit  = fx_theme_meta( $space, 'fxsc_rate_unit' );
			$html .= '<div class="fxsc-venue">' . get_the_post_thumbnail( $space, 'fx-card', array( 'class' => 'fx-ph' ) );
			$html .= '<div class="fxsc-venue__text"><span class="fx-eyebrow">Venue</span><h2 class="fx-d">' . esc_html( $space->post_title ) . '</h2><p>' . esc_html( wp_strip_all_tags( $space->post_content ) ) . '</p></div>';
			$html .= '<div class="fxsc-venue__fact"><span class="fxsc-cap">Capacity</span><b>' . esc_html( fx_theme_meta( $space, 'fxsc_capacity' ) ) . '</b></div>';
			$html .= '<div class="fxsc-venue__fact"><span class="fxsc-cap">Rate</span><span class="fx-d fxsc-rate">' . ( '' !== $rate ? '$' . esc_html( $rate ) . '<small>/' . esc_html( $unit ? $unit : 'hour' ) . '</small>' : 'On request' ) . '</span></div>';
			$html .= '<a class="fx-btn is-orange is-small" href="' . esc_url( $url ? $url : fx_theme_page_url( 'contact' ) ) . '">Request a booking →</a></div>';
		}
		return $html . '</div>';
	}
);

add_shortcode(
	'fxsc_people',
	static function () {
		$people = fx_theme_items( 'wpcm_staff' );
		if ( ! $people ) {
			return '';
		}
		$html = '<div class="fxsc-people">';
		foreach ( $people as $person ) {
			$jobs  = wp_get_object_terms( $person->ID, 'wpcm_jobs', array( 'fields' => 'names' ) );
			$html .= '<div class="fxsc-person">' . get_the_post_thumbnail( $person, 'fx-card', array( 'class' => 'fx-ph' ) );
			$html .= '<span class="fx-eyebrow">' . esc_html( ( ! is_wp_error( $jobs ) && $jobs ) ? $jobs[0] : 'Club' ) . '</span><h3 class="fx-d">' . esc_html( $person->post_title ) . '</h3><p>' . esc_html( wp_strip_all_tags( $person->post_content ) ) . '</p></div>';
		}
		return $html . '</div>';
	}
);

function fxsc_opportunity_kinds() {
	return array( 'volunteer' => 'Volunteer', 'coach' => 'Coach', 'ground' => 'Ground & match day', 'gig' => 'Paid gig' );
}

add_shortcode(
	'fxsc_opportunities',
	static function () {
		$open = array_filter(
			fx_theme_items( 'fxsc_opportunity' ),
			static function ( $item ) {
				return 'closed' !== fx_theme_meta( $item, 'fxsc_open' );
			}
		);
		if ( ! $open ) {
			return fx_theme_empty( 'There are no open roles right now. Get in touch and we will keep you in mind.' );
		}
		$kinds  = fxsc_opportunity_kinds();
		$html   = '<div class="fxsc-cards is-roles">';
		$number = 0;
		foreach ( $open as $item ) {
			$kind    = fx_theme_meta( $item, 'fxsc_kind' );
			$summary = $item->post_excerpt ? $item->post_excerpt : wp_trim_words( wp_strip_all_tags( $item->post_content ), 28 );
			$facts   = array_filter( array( fx_theme_meta( $item, 'fxsc_commitment' ), fx_theme_meta( $item, 'fxsc_pay' ) ) );
			$html   .= '<a class="fx-card" href="' . esc_url( get_permalink( $item ) ) . '"><span class="fx-d fxsc-o fxsc-num">' . esc_html( sprintf( '%02d', ++$number ) ) . '</span><span class="fx-eyebrow">' . esc_html( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'Opportunity' ) . '</span>';
			$html   .= '<h3 class="fx-d">' . esc_html( $item->post_title ) . '</h3><p>' . esc_html( $summary ) . '</p>';
			if ( $facts ) {
				$html .= '<span class="fxsc-cap">' . esc_html( implode( ' · ', $facts ) ) . '</span>';
			}
			$html .= '<span class="fx-link">See what is involved →</span></a>';
		}
		return $html . '</div>';
	}
);
