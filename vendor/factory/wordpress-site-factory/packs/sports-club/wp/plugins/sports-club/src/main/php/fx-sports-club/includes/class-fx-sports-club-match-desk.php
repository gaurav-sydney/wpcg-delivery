<?php
/**
 * Match Desk: enter results and add fixtures without wp-admin.
 *
 * Everything is written to WP Club Manager's own match records, using the
 * same field names its edit screen uses (checked against WP Club Manager 2.4.0:
 * class-wpcm-meta-box-match-fixture.php, -details.php and -result.php).
 * The ladder is calculated by WP Club Manager when a page loads, so nothing
 * here stores totals.
 */

defined( 'ABSPATH' ) || exit;

class FX_Sports_Club_Match_Desk {

	const ID  = 'matches';
	const CAP = 'fx_desk_matches';
	// The live competition and season. The theme 0.1.3 worked example reads these option names; they become the
	// pack's own with the theme's separation (DP-022 W7, slice 3).
	const OPTION_COMP   = 'fxsc_desk_live_comp';
	const OPTION_SEASON = 'fxsc_desk_live_season';

	public static function register( FX_Desk $desk ) {
		$desk->register_module(
			self::ID,
			array(
				'label'       => __( 'Match Desk', 'fx-sports-club' ),
				'description' => __( 'Enter results and add fixtures.', 'fx-sports-club' ),
				'slug'        => 'match-desk',
				'cap'         => self::CAP,
				'render'      => array( __CLASS__, 'render' ),
				'save'        => array( __CLASS__, 'save' ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	private static function ready() {
		return post_type_exists( 'wpcm_match' ) && post_type_exists( 'wpcm_club' );
	}

	private static function live_comp() {
		return (int) get_option( self::OPTION_COMP, 0 );
	}

	private static function live_season() {
		return (int) get_option( self::OPTION_SEASON, 0 );
	}

	private static function tax_query() {
		$query = array();
		if ( self::live_comp() ) {
			$query[] = array(
				'taxonomy' => 'wpcm_comp',
				'field'    => 'term_id',
				'terms'    => self::live_comp(),
			);
		}
		if ( self::live_season() ) {
			$query[] = array(
				'taxonomy' => 'wpcm_season',
				'field'    => 'term_id',
				'terms'    => self::live_season(),
			);
		}
		return $query;
	}

	/** Matches still waiting for a result, oldest first. */
	private static function open_matches() {
		return get_posts(
			array(
				'post_type'      => 'wpcm_match',
				'post_status'    => array( 'publish', 'future' ),
				'posts_per_page' => 60,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'tax_query'      => self::tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'     => 'wpcm_played',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'wpcm_played',
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);
	}

	/** Latest results, newest first. */
	private static function recent_results() {
		return get_posts(
			array(
				'post_type'      => 'wpcm_match',
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'tax_query'      => self::tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_key'       => 'wpcm_played', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	private static function clubs() {
		return get_posts(
			array(
				'post_type'      => 'wpcm_club',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	private static function get_match( $id ) {
		$post = get_post( (int) $id );
		return ( $post && 'wpcm_match' === $post->post_type && 'trash' !== $post->post_status ) ? $post : null;
	}

	private static function club_name( $club_id ) {
		$name = $club_id ? get_the_title( (int) $club_id ) : '';
		return $name ? $name : __( 'To be confirmed', 'fx-sports-club' );
	}

	private static function sides( $match_id ) {
		return array(
			'home' => (int) get_post_meta( $match_id, 'wpcm_home_club', true ),
			'away' => (int) get_post_meta( $match_id, 'wpcm_away_club', true ),
		);
	}

	private static function has_started( WP_Post $match ) {
		return $match->post_date_gmt <= gmdate( 'Y-m-d H:i:s' );
	}

	private static function when( WP_Post $match ) {
		return wp_date( 'D j M · g:i a', strtotime( $match->post_date_gmt . ' UTC' ) );
	}

	/** Title in the format WP Club Manager is set to use. */
	private static function match_title( $home_id, $away_id ) {
		$separator = get_option( 'wpcm_match_clubs_separator', 'v' );
		$separator = '' === trim( (string) $separator ) ? 'v' : $separator;
		$home      = get_the_title( $home_id );
		$away      = get_the_title( $away_id );
		if ( '%away% vs %home%' === get_option( 'wpcm_match_title_format' ) ) {
			return $away . ' ' . $separator . ' ' . $home;
		}
		return $home . ' ' . $separator . ' ' . $away;
	}

	private static function log( $match_id, $what ) {
		update_post_meta(
			$match_id,
			'_fx_desk_last_edit',
			array(
				'user' => get_current_user_id(),
				'time' => current_time( 'mysql' ),
				'what' => $what,
			)
		);
	}

	private static function fail( $message, $redirect = '' ) {
		$result = array(
			'type'    => 'error',
			'message' => $message,
		);
		if ( $redirect ) {
			$result['redirect'] = $redirect;
		}
		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Display
	 * ------------------------------------------------------------------- */

	public static function render( FX_Desk $desk ) {
		if ( ! self::ready() ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'WP Club Manager needs to be active for the Match Desk to work.', 'fx-sports-club' ) . '</p></div>';
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view switches.
		$view     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$match_id = isset( $_GET['match'] ) ? absint( $_GET['match'] ) : 0;
		// phpcs:enable

		if ( 'result' === $view && $match_id ) {
			self::render_result_form( $desk, $match_id );
		} elseif ( 'fixture' === $view ) {
			self::render_fixture_form( $desk, $match_id );
		} elseif ( 'setup' === $view && current_user_can( FX_Desk_Roles::CAP_MANAGE ) ) {
			self::render_setup_form( $desk );
		} else {
			self::render_list( $desk );
		}
	}

	private static function render_list( FX_Desk $desk ) {
		$comp   = self::live_comp() ? get_term( self::live_comp(), 'wpcm_comp' ) : null;
		$season = self::live_season() ? get_term( self::live_season(), 'wpcm_season' ) : null;
		$label  = array();
		if ( $comp && ! is_wp_error( $comp ) ) {
			$label[] = $comp->name;
		}
		if ( $season && ! is_wp_error( $season ) ) {
			$label[] = $season->name;
		}

		echo '<div class="fx-desk__head">';
		echo '<div><h2 class="fx-desk__title">' . esc_html__( 'Match Desk', 'fx-sports-club' ) . '</h2>';
		echo '<p class="fx-desk__sub">' . esc_html( $label ? implode( ' · ', $label ) : __( 'All competitions', 'fx-sports-club' ) );
		if ( current_user_can( FX_Desk_Roles::CAP_MANAGE ) ) {
			echo ' · <a href="' . esc_url( $desk->url( self::ID, array( 'view' => 'setup' ) ) ) . '">' . esc_html__( 'Change', 'fx-sports-club' ) . '</a>';
		}
		echo '</p></div>';
		echo '<a class="fx-desk__btn" href="' . esc_url( $desk->url( self::ID, array( 'view' => 'fixture' ) ) ) . '">' . esc_html__( '+ Add fixture', 'fx-sports-club' ) . '</a>';
		echo '</div>';

		$waiting = array();
		$coming  = array();
		foreach ( self::open_matches() as $match ) {
			if ( self::has_started( $match ) ) {
				$waiting[] = $match;
			} else {
				$coming[] = $match;
			}
		}

		self::render_group( $desk, __( 'Waiting for a result', 'fx-sports-club' ), $waiting, 'result', __( 'Nothing is waiting for a result.', 'fx-sports-club' ) );
		self::render_group( $desk, __( 'Coming up', 'fx-sports-club' ), $coming, 'fixture', __( 'No upcoming fixtures. Add one to get started.', 'fx-sports-club' ) );
		self::render_group( $desk, __( 'Recent results', 'fx-sports-club' ), self::recent_results(), 'edit', __( 'No results yet.', 'fx-sports-club' ) );
	}

	private static function render_group( FX_Desk $desk, $heading, array $matches, $mode, $empty ) {
		echo '<section class="fx-desk__group"><h3>' . esc_html( $heading ) . '</h3>';
		if ( ! $matches ) {
			echo '<p class="fx-desk__empty">' . esc_html( $empty ) . '</p></section>';
			return;
		}
		echo '<ul class="fx-desk__list">';
		foreach ( $matches as $match ) {
			$sides     = self::sides( $match->ID );
			$postponed = (bool) get_post_meta( $match->ID, '_wpcm_postponed', true );
			echo '<li class="fx-desk__row">';
			echo '<div class="fx-desk__match">';
			echo '<span class="fx-desk__when">' . esc_html( self::when( $match ) ) . ( $postponed ? ' · ' . esc_html__( 'Postponed', 'fx-sports-club' ) : '' ) . '</span>';
			if ( 'edit' === $mode ) {
				echo '<strong>' . esc_html( self::club_name( $sides['home'] ) ) . ' <span class="fx-desk__score">'
					. esc_html( get_post_meta( $match->ID, 'wpcm_home_goals', true ) ) . ' – ' . esc_html( get_post_meta( $match->ID, 'wpcm_away_goals', true ) )
					. '</span> ' . esc_html( self::club_name( $sides['away'] ) ) . '</strong>';
				$edit = get_post_meta( $match->ID, '_fx_desk_last_edit', true );
				if ( is_array( $edit ) && ! empty( $edit['user'] ) ) {
					$editor = get_userdata( (int) $edit['user'] );
					if ( $editor ) {
						/* translators: %s: person's name */
						echo '<span class="fx-desk__when">' . esc_html( sprintf( __( 'Entered by %s', 'fx-sports-club' ), $editor->display_name ) ) . '</span>';
					}
				}
			} else {
				echo '<strong>' . esc_html( self::club_name( $sides['home'] ) ) . ' <span class="fx-desk__v">v</span> ' . esc_html( self::club_name( $sides['away'] ) ) . '</strong>';
			}
			echo '</div><div class="fx-desk__actions">';
			if ( 'fixture' === $mode ) {
				echo '<a class="fx-desk__btn is-quiet" href="' . esc_url( $desk->url( self::ID, array( 'view' => 'fixture', 'match' => $match->ID ) ) ) . '">' . esc_html__( 'Edit fixture', 'fx-sports-club' ) . '</a>';
			} else {
				$text = 'edit' === $mode ? __( 'Correct', 'fx-sports-club' ) : __( 'Enter result', 'fx-sports-club' );
				echo '<a class="fx-desk__btn' . ( 'edit' === $mode ? ' is-quiet' : '' ) . '" href="' . esc_url( $desk->url( self::ID, array( 'view' => 'result', 'match' => $match->ID ) ) ) . '">' . esc_html( $text ) . '</a>';
			}
			echo '</div></li>';
		}
		echo '</ul></section>';
	}

	private static function back_link( FX_Desk $desk ) {
		echo '<p><a class="fx-desk__back" href="' . esc_url( $desk->url( self::ID ) ) . '">← ' . esc_html__( 'Back to Match Desk', 'fx-sports-club' ) . '</a></p>';
	}

	private static function render_result_form( FX_Desk $desk, $match_id ) {
		$match = self::get_match( $match_id );
		self::back_link( $desk );
		if ( ! $match ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'That match could not be found.', 'fx-sports-club' ) . '</p></div>';
			return;
		}

		$sides     = self::sides( $match->ID );
		$played    = (bool) get_post_meta( $match->ID, 'wpcm_played', true );
		$postponed = (bool) get_post_meta( $match->ID, '_wpcm_postponed', true );
		$walkover  = (string) get_post_meta( $match->ID, '_wpcm_walkover', true );
		$home      = $played ? get_post_meta( $match->ID, 'wpcm_home_goals', true ) : '';
		$away      = $played ? get_post_meta( $match->ID, 'wpcm_away_goals', true ) : '';

		$status = 'played';
		if ( $postponed ) {
			$status = in_array( $walkover, array( 'home_win', 'away_win' ), true ) ? $walkover : 'postponed';
		}

		echo '<form class="fx-desk__card" method="post" action="' . esc_url( $desk->url( self::ID ) ) . '">';
		echo $desk->form_fields( self::ID, 'save_result' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<input type="hidden" name="match_id" value="' . esc_attr( $match->ID ) . '">';
		echo '<span class="fx-desk__when">' . esc_html( self::when( $match ) ) . '</span>';
		echo '<h2 class="fx-desk__title">' . esc_html__( 'Enter result', 'fx-sports-club' ) . '</h2>';

		if ( ! self::has_started( $match ) ) {
			echo '<div class="fx-desk__notice is-error">' . esc_html__( 'This match has not started yet. You can mark it postponed, but a score can only be saved after kick-off.', 'fx-sports-club' ) . '</div>';
		}

		echo '<div class="fx-desk__scores">';
		echo '<label><span>' . esc_html( self::club_name( $sides['home'] ) ) . '</span><input type="number" name="home_goals" inputmode="numeric" min="0" max="99" step="1" value="' . esc_attr( $home ) . '"></label>';
		echo '<span class="fx-desk__dash">–</span>';
		echo '<label><span>' . esc_html( self::club_name( $sides['away'] ) ) . '</span><input type="number" name="away_goals" inputmode="numeric" min="0" max="99" step="1" value="' . esc_attr( $away ) . '"></label>';
		echo '</div>';

		$options = array(
			'played'    => __( 'Played: save this score', 'fx-sports-club' ),
			'postponed' => __( 'Postponed: to be rescheduled', 'fx-sports-club' ),
			/* translators: %s: club name */
			'home_win'  => sprintf( __( 'Walkover: %s win', 'fx-sports-club' ), self::club_name( $sides['home'] ) ),
			/* translators: %s: club name */
			'away_win'  => sprintf( __( 'Walkover: %s win', 'fx-sports-club' ), self::club_name( $sides['away'] ) ),
		);
		if ( $played || $postponed ) {
			$options['clear'] = __( 'Clear: remove the result', 'fx-sports-club' );
		}
		echo '<fieldset class="fx-desk__choices"><legend>' . esc_html__( 'What happened?', 'fx-sports-club' ) . '</legend>';
		foreach ( $options as $value => $text ) {
			echo '<label><input type="radio" name="status" value="' . esc_attr( $value ) . '"' . checked( $status, $value, false ) . '> ' . esc_html( $text ) . '</label>';
		}
		echo '</fieldset>';

		echo '<button class="fx-desk__btn is-wide" type="submit">' . esc_html__( 'Save result', 'fx-sports-club' ) . '</button>';
		echo '</form>';
	}

	private static function render_fixture_form( FX_Desk $desk, $match_id ) {
		$match = $match_id ? self::get_match( $match_id ) : null;
		self::back_link( $desk );
		if ( $match_id && ! $match ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'That match could not be found.', 'fx-sports-club' ) . '</p></div>';
			return;
		}

		$sides = $match ? self::sides( $match->ID ) : array( 'home' => 0, 'away' => 0 );
		$date  = $match ? mysql2date( 'Y-m-d', $match->post_date ) : '';
		$time  = $match ? mysql2date( 'H:i', $match->post_date ) : '10:00';
		$venue = 0;
		if ( $match ) {
			$terms = wp_get_object_terms( $match->ID, 'wpcm_venue', array( 'fields' => 'ids' ) );
			$venue = ( ! is_wp_error( $terms ) && $terms ) ? (int) $terms[0] : 0;
		}
		$clubs  = self::clubs();
		$venues = get_terms(
			array(
				'taxonomy'   => 'wpcm_venue',
				'hide_empty' => false,
			)
		);

		echo '<form class="fx-desk__card" method="post" action="' . esc_url( $desk->url( self::ID ) ) . '">';
		echo $desk->form_fields( self::ID, 'save_fixture' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<input type="hidden" name="match_id" value="' . esc_attr( $match ? $match->ID : 0 ) . '">';
		echo '<h2 class="fx-desk__title">' . esc_html( $match ? __( 'Edit fixture', 'fx-sports-club' ) : __( 'Add fixture', 'fx-sports-club' ) ) . '</h2>';

		if ( ! $clubs ) {
			echo '<div class="fx-desk__notice is-error">' . esc_html__( 'No clubs have been set up yet. A club admin needs to add clubs first.', 'fx-sports-club' ) . '</div>';
		}

		echo '<div class="fx-desk__grid">';
		echo '<label><span>' . esc_html__( 'Date', 'fx-sports-club' ) . '</span><input type="date" name="date" required value="' . esc_attr( $date ) . '"></label>';
		echo '<label><span>' . esc_html__( 'Kick-off', 'fx-sports-club' ) . '</span><input type="time" name="time" required value="' . esc_attr( $time ) . '"></label>';
		foreach ( array( 'home' => __( 'Home team', 'fx-sports-club' ), 'away' => __( 'Away team', 'fx-sports-club' ) ) as $side => $text ) {
			echo '<label><span>' . esc_html( $text ) . '</span><select name="' . esc_attr( $side ) . '_club" required>';
			echo '<option value="">' . esc_html__( 'Choose…', 'fx-sports-club' ) . '</option>';
			foreach ( $clubs as $club ) {
				echo '<option value="' . esc_attr( $club->ID ) . '"' . selected( $sides[ $side ], $club->ID, false ) . '>' . esc_html( $club->post_title ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<label class="is-full"><span>' . esc_html__( 'Venue (optional)', 'fx-sports-club' ) . '</span><select name="venue">';
		echo '<option value="0">' . esc_html__( 'Not set', 'fx-sports-club' ) . '</option>';
		if ( ! is_wp_error( $venues ) ) {
			foreach ( $venues as $term ) {
				echo '<option value="' . esc_attr( $term->term_id ) . '"' . selected( $venue, $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
			}
		}
		echo '</select></label>';
		echo '</div>';

		echo '<button class="fx-desk__btn is-wide" type="submit">' . esc_html__( 'Save fixture', 'fx-sports-club' ) . '</button>';
		echo '</form>';
	}

	private static function render_setup_form( FX_Desk $desk ) {
		self::back_link( $desk );
		echo '<form class="fx-desk__card" method="post" action="' . esc_url( $desk->url( self::ID ) ) . '">';
		echo $desk->form_fields( self::ID, 'save_setup' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<h2 class="fx-desk__title">' . esc_html__( 'Live competition', 'fx-sports-club' ) . '</h2>';
		echo '<p class="fx-desk__sub">' . esc_html__( 'The Match Desk shows fixtures for this competition and season, and files new fixtures under them.', 'fx-sports-club' ) . '</p>';
		echo '<div class="fx-desk__grid">';
		$fields = array(
			'comp'   => array( 'wpcm_comp', __( 'Competition', 'fx-sports-club' ), self::live_comp() ),
			'season' => array( 'wpcm_season', __( 'Season', 'fx-sports-club' ), self::live_season() ),
		);
		foreach ( $fields as $name => $field ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $field[0],
					'hide_empty' => false,
				)
			);
			echo '<label><span>' . esc_html( $field[1] ) . '</span><select name="' . esc_attr( $name ) . '">';
			echo '<option value="0">' . esc_html__( 'All', 'fx-sports-club' ) . '</option>';
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					echo '<option value="' . esc_attr( $term->term_id ) . '"' . selected( $field[2], $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
				}
			}
			echo '</select></label>';
		}
		echo '</div>';
		echo '<button class="fx-desk__btn is-wide" type="submit">' . esc_html__( 'Save', 'fx-sports-club' ) . '</button>';
		echo '</form>';
	}

	/* ---------------------------------------------------------------------
	 * Saving. Login, permission and nonce are already checked by FX_Desk.
	 * ------------------------------------------------------------------- */

	public static function save( array $post, FX_Desk $desk ) {
		if ( ! self::ready() ) {
			return self::fail( __( 'WP Club Manager is not active.', 'fx-sports-club' ) );
		}
		$action = isset( $post['fx_desk_action'] ) ? sanitize_key( $post['fx_desk_action'] ) : '';

		switch ( $action ) {
			case 'save_result':
				return self::save_result( $post, $desk );
			case 'save_fixture':
				return self::save_fixture( $post, $desk );
			case 'save_setup':
				if ( ! current_user_can( FX_Desk_Roles::CAP_MANAGE ) ) {
					return self::fail( __( 'Only a club admin can change the live competition.', 'fx-sports-club' ) );
				}
				$comp   = isset( $post['comp'] ) ? absint( $post['comp'] ) : 0;
				$season = isset( $post['season'] ) ? absint( $post['season'] ) : 0;
				update_option( self::OPTION_COMP, ( $comp && term_exists( $comp, 'wpcm_comp' ) ) ? $comp : 0, false );
				update_option( self::OPTION_SEASON, ( $season && term_exists( $season, 'wpcm_season' ) ) ? $season : 0, false );
				return array( 'message' => __( 'Live competition updated.', 'fx-sports-club' ) );
		}
		return self::fail( __( 'Nothing was saved.', 'fx-sports-club' ) );
	}

	private static function save_result( array $post, FX_Desk $desk ) {
		$match = self::get_match( isset( $post['match_id'] ) ? absint( $post['match_id'] ) : 0 );
		if ( ! $match ) {
			return self::fail( __( 'That match could not be found.', 'fx-sports-club' ) );
		}
		$back   = $desk->url( self::ID, array( 'view' => 'result', 'match' => $match->ID ) );
		$status = isset( $post['status'] ) ? sanitize_key( $post['status'] ) : 'played';
		if ( ! in_array( $status, array( 'played', 'postponed', 'home_win', 'away_win', 'clear' ), true ) ) {
			return self::fail( __( 'Please choose what happened.', 'fx-sports-club' ), $back );
		}

		$id    = $match->ID;
		$sides = self::sides( $id );
		$title = self::club_name( $sides['home'] ) . ' v ' . self::club_name( $sides['away'] );

		if ( 'played' === $status ) {
			$home = isset( $post['home_goals'] ) ? trim( (string) $post['home_goals'] ) : '';
			$away = isset( $post['away_goals'] ) ? trim( (string) $post['away_goals'] ) : '';
			if ( ! ctype_digit( $home ) || ! ctype_digit( $away ) || (int) $home > 99 || (int) $away > 99 ) {
				return self::fail( __( 'Enter both scores as whole numbers.', 'fx-sports-club' ), $back );
			}
			if ( ! self::has_started( $match ) ) {
				return self::fail( __( 'This match has not started yet, so a score cannot be saved.', 'fx-sports-club' ), $back );
			}
			$home = (string) (int) $home;
			$away = (string) (int) $away;

			// Same shape WP Club Manager saves: per-period rows are kept, the total is replaced.
			$goals = maybe_unserialize( get_post_meta( $id, 'wpcm_goals', true ) );
			$goals = is_array( $goals ) ? $goals : array();
			$goals['total'] = array(
				'home' => $home,
				'away' => $away,
			);
			update_post_meta( $id, 'wpcm_goals', maybe_serialize( $goals ) );
			update_post_meta( $id, 'wpcm_home_goals', $home );
			update_post_meta( $id, 'wpcm_away_goals', $away );
			update_post_meta( $id, 'wpcm_played', '1' );
			update_post_meta( $id, '_wpcm_postponed', '' );
			update_post_meta( $id, '_wpcm_walkover', '' );
			/* translators: 1: match, 2: home score, 3: away score */
			$message = sprintf( __( 'Saved: %1$s, %2$s–%3$s. The ladder has been updated.', 'fx-sports-club' ), $title, $home, $away );
		} elseif ( 'clear' === $status ) {
			update_post_meta( $id, 'wpcm_played', '' );
			update_post_meta( $id, '_wpcm_postponed', '' );
			update_post_meta( $id, '_wpcm_walkover', '' );
			delete_post_meta( $id, 'wpcm_goals' );
			delete_post_meta( $id, 'wpcm_home_goals' );
			delete_post_meta( $id, 'wpcm_away_goals' );
			/* translators: %s: match */
			$message = sprintf( __( 'Result removed for %s.', 'fx-sports-club' ), $title );
		} else {
			// Postponed, with or without a walkover. WP Club Manager leaves these out of the ladder.
			update_post_meta( $id, 'wpcm_played', '' );
			update_post_meta( $id, '_wpcm_postponed', '1' );
			update_post_meta( $id, '_wpcm_walkover', 'postponed' === $status ? '' : $status );
			/* translators: %s: match */
			$message = 'postponed' === $status ? sprintf( __( '%s marked as postponed.', 'fx-sports-club' ), $title ) : sprintf( __( 'Walkover recorded for %s.', 'fx-sports-club' ), $title );
		}

		self::log( $id, $status );
		clean_post_cache( $id );
		do_action( 'delete_plugin_transients' ); // WP Club Manager's own cache reset.

		return array( 'message' => $message );
	}

	private static function save_fixture( array $post, FX_Desk $desk ) {
		$match_id = isset( $post['match_id'] ) ? absint( $post['match_id'] ) : 0;
		$match    = $match_id ? self::get_match( $match_id ) : null;
		if ( $match_id && ! $match ) {
			return self::fail( __( 'That match could not be found.', 'fx-sports-club' ) );
		}
		$back = $desk->url( self::ID, array_filter( array( 'view' => 'fixture', 'match' => $match_id ) ) );

		$home = isset( $post['home_club'] ) ? absint( $post['home_club'] ) : 0;
		$away = isset( $post['away_club'] ) ? absint( $post['away_club'] ) : 0;
		if ( ! $home || ! $away || 'wpcm_club' !== get_post_type( $home ) || 'wpcm_club' !== get_post_type( $away ) ) {
			return self::fail( __( 'Choose a home team and an away team.', 'fx-sports-club' ), $back );
		}
		if ( $home === $away ) {
			return self::fail( __( 'The home and away teams must be different.', 'fx-sports-club' ), $back );
		}

		$date     = isset( $post['date'] ) ? sanitize_text_field( $post['date'] ) : '';
		$time     = isset( $post['time'] ) ? substr( sanitize_text_field( $post['time'] ), 0, 5 ) : '';
		$datetime = $date . ' ' . $time . ':00';
		$parsed   = DateTime::createFromFormat( 'Y-m-d H:i:s', $datetime, wp_timezone() );
		if ( ! $parsed || $parsed->format( 'Y-m-d H:i:s' ) !== $datetime ) {
			return self::fail( __( 'Enter a valid date and kick-off time.', 'fx-sports-club' ), $back );
		}
		$datetime_gmt = get_gmt_from_date( $datetime );
		$in_future    = $datetime_gmt > gmdate( 'Y-m-d H:i:59' );

		if ( $match && $in_future && get_post_meta( $match->ID, 'wpcm_played', true ) ) {
			return self::fail( __( 'This match already has a result, so it cannot be moved to a future date. Clear the result first.', 'fx-sports-club' ), $back );
		}

		$data = array(
			'post_type'     => 'wpcm_match',
			'post_title'    => self::match_title( $home, $away ),
			'post_status'   => $in_future ? 'future' : 'publish',
			'post_date'     => $datetime,
			'post_date_gmt' => $datetime_gmt,
			'edit_date'     => true,
		);
		if ( $match ) {
			$data['ID'] = $match->ID;
			$id         = wp_update_post( wp_slash( $data ), true );
		} else {
			$data['post_author'] = get_current_user_id();
			$id                  = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			return self::fail( __( 'The fixture could not be saved. Please try again.', 'fx-sports-club' ), $back );
		}

		update_post_meta( $id, 'wpcm_home_club', $home );
		update_post_meta( $id, 'wpcm_away_club', $away );
		update_post_meta( $id, '_wpcm_match_datetime', $datetime );
		if ( ! $match ) {
			update_post_meta( $id, 'wpcm_played', '' );
			update_post_meta( $id, '_wpcm_postponed', '' );
			update_post_meta( $id, 'wpcm_friendly', '' );
		}

		// New fixtures are filed under the live competition and season. Existing ones keep theirs.
		$comp   = self::live_comp();
		$season = self::live_season();
		if ( ! $match ) {
			if ( $comp ) {
				wp_set_object_terms( $id, array( $comp ), 'wpcm_comp' );
			}
			if ( $season ) {
				wp_set_object_terms( $id, array( $season ), 'wpcm_season' );
			}
		}
		// WP Club Manager also tags both clubs with the competition and season, so they appear in the ladder.
		foreach ( array( $home, $away ) as $club_id ) {
			if ( $comp ) {
				wp_set_object_terms( $club_id, array( $comp ), 'wpcm_comp', true );
			}
			if ( $season ) {
				wp_set_object_terms( $club_id, array( $season ), 'wpcm_season', true );
			}
		}

		$venue = isset( $post['venue'] ) ? absint( $post['venue'] ) : 0;
		wp_set_object_terms( $id, ( $venue && term_exists( $venue, 'wpcm_venue' ) ) ? array( $venue ) : array(), 'wpcm_venue' );

		self::log( $id, $match ? 'fixture_edited' : 'fixture_added' );
		clean_post_cache( $id );
		do_action( 'delete_plugin_transients' );
		do_action( 'wpclubmanager_after_admin_match_save', $id );

		/* translators: 1: match, 2: date and time */
		$message = sprintf( __( 'Fixture saved: %1$s, %2$s.', 'fx-sports-club' ), self::club_name( $home ) . ' v ' . self::club_name( $away ), wp_date( 'D j M · g:i a', $parsed->getTimestamp() ) );
		return array( 'message' => $message );
	}
}
