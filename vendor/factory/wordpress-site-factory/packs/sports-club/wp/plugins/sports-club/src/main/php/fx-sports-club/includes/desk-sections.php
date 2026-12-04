<?php
/**
 * The sports-club pack's desk sections (pack.yaml desk_sections): the Match Desk, then the sections that are "a list
 * with a form", each a short config handed to FX_Desk_Collection. To add a section, add a config here.
 *
 * Sections for the club's own content types take their fields straight from FX Content's schema, so a field added
 * to the pack's schema appears here too. Moved here from the desk module by DP-022 W7.
 */

defined( 'ABSPATH' ) || exit;

function fx_sports_club_desk_sections( FX_Desk $desk ) {
	FX_Sports_Club_Match_Desk::register( $desk );

	$schema = function_exists( 'fx_content_schema' ) ? fx_content_schema() : array();
	$label  = static function ( $post, $key, $type ) use ( $schema ) {
		$value = (string) get_post_meta( $post->ID, $key, true );
		return isset( $schema[ $type ]['fields'][ $key ]['options'][ $value ] ) ? $schema[ $type ]['fields'][ $key ]['options'][ $value ] : $value;
	};

	$configs = array();

	if ( isset( $schema['fxsc_chapter'] ) ) {
		$configs[] = array(
			'id'          => 'chapters',
			'label'       => 'Sport chapters',
			'description' => 'Add a sport or change what a chapter says.',
			'intro'       => 'Each chapter gets its own page and appears in the Play menu.',
			'post_type'   => 'fxsc_chapter',
			'singular'    => 'sport chapter',
			'fields'      => $schema['fxsc_chapter']['fields'],
			'steps'       => array(
				'Choose the sport'       => array( 'fxsc_sport', 'title' ),
				'Say who it is for'      => array( 'fxsc_audience', 'fxsc_ages', 'content' ),
				'Set its status'         => array( 'fxsc_status', 'menu_order' ),
			),
			'summary'     => static function ( $post ) use ( $label ) {
				return implode( ' · ', array_filter( array( $label( $post, 'fxsc_status', 'fxsc_chapter' ), get_post_meta( $post->ID, 'fxsc_ages', true ) ) ) );
			},
		);
	}

	if ( isset( $schema['fxsc_session'] ) ) {
		$configs[] = array(
			'id'          => 'timetable',
			'label'       => 'Timetable',
			'description' => 'Weekly sessions: day, time, age group and venue.',
			'post_type'   => 'fxsc_session',
			'singular'    => 'session',
			'fields'      => $schema['fxsc_session']['fields'],
			'meta_order'  => array( 'fxsc_day', 'fxsc_start' ),
			'summary'     => static function ( $post ) use ( $label ) {
				$time = trim( get_post_meta( $post->ID, 'fxsc_start', true ) . '–' . get_post_meta( $post->ID, 'fxsc_end', true ), '–' );
				return implode( ' · ', array_filter( array( $label( $post, 'fxsc_day', 'fxsc_session' ), $time, get_post_meta( $post->ID, 'fxsc_ages', true ), get_post_meta( $post->ID, 'fxsc_venue', true ) ) ) );
			},
		);
	}

	if ( isset( $schema['fxsc_venue_space'] ) ) {
		$configs[] = array(
			'id'          => 'venues',
			'slug'        => 'venue-hire',
			'label'       => 'Venue hire',
			'description' => 'Spaces, capacity, prices and booking links.',
			'post_type'   => 'fxsc_venue_space',
			'singular'    => 'venue space',
			'fields'      => $schema['fxsc_venue_space']['fields'],
			'summary'     => static function ( $post ) {
				$rate = get_post_meta( $post->ID, 'fxsc_rate', true );
				$unit = get_post_meta( $post->ID, 'fxsc_rate_unit', true );
				return implode( ' · ', array_filter( array( get_post_meta( $post->ID, 'fxsc_capacity', true ), '' !== $rate ? '$' . $rate . ( $unit ? '/' . $unit : '' ) : '' ) ) );
			},
		);
	}

	if ( isset( $schema['fxsc_opportunity'] ) ) {
		$configs[] = array(
			'id'          => 'jobs',
			'slug'        => 'jobs-and-gigs',
			'label'       => 'Jobs & gigs',
			'description' => 'Post, edit and close volunteer roles and paid gigs.',
			'post_type'   => 'fxsc_opportunity',
			'singular'    => 'opportunity',
			'fields'      => $schema['fxsc_opportunity']['fields'],
			'summary'     => static function ( $post ) use ( $label ) {
				return implode( ' · ', array_filter( array( $label( $post, 'fxsc_kind', 'fxsc_opportunity' ), $label( $post, 'fxsc_open', 'fxsc_opportunity' ) ) ) );
			},
		);
	}

	// Committee and coaches live in WP Club Manager's staff records.
	if ( post_type_exists( 'wpcm_staff' ) ) {
		$configs[] = array(
			'id'          => 'people',
			'label'       => 'People',
			'description' => 'Committee members and coaches shown on the About page.',
			'post_type'   => 'wpcm_staff',
			'singular'    => 'person',
			'title_from'  => array( '_wpcm_firstname', '_wpcm_lastname' ),
			'fields'      => array(
				'_wpcm_firstname' => array( 'label' => 'First name', 'type' => 'text', 'required' => true ),
				'_wpcm_lastname'  => array( 'label' => 'Last name', 'type' => 'text', 'required' => true ),
				'wpcm_jobs'       => array( 'label' => 'Role', 'type' => 'term', 'taxonomy' => 'wpcm_jobs', 'store' => 'term:wpcm_jobs', 'help' => 'Roles are set up by the site owner under Club Manager → Staff → Jobs.' ),
				'content'         => array( 'label' => 'Short bio', 'type' => 'textarea', 'store' => 'content' ),
				'thumbnail'       => array( 'label' => 'Photo', 'type' => 'image', 'store' => 'thumbnail' ),
				'menu_order'      => array( 'label' => 'Position in the list', 'type' => 'number', 'store' => 'menu_order' ),
			),
			'summary'     => static function ( $post ) {
				$terms = wp_get_object_terms( $post->ID, 'wpcm_jobs', array( 'fields' => 'names' ) );
				return ( ! is_wp_error( $terms ) && $terms ) ? implode( ', ', $terms ) : '';
			},
		);
	}

	// Sponsors live in WP Club Manager's sponsor records; the home page logo strip reads them.
	if ( post_type_exists( 'wpcm_sponsor' ) ) {
		$configs[] = array(
			'id'          => 'sponsors',
			'label'       => 'Sponsors',
			'description' => 'Logos and links in the "Proudly supported by" strip.',
			'post_type'   => 'wpcm_sponsor',
			'singular'    => 'sponsor',
			'fields'      => array(
				'title'         => array( 'label' => 'Sponsor name', 'type' => 'text', 'store' => 'title', 'required' => true ),
				'wpcm_link_url' => array( 'label' => 'Website', 'type' => 'url' ),
				'thumbnail'     => array( 'label' => 'Logo', 'type' => 'image', 'store' => 'thumbnail' ),
				'menu_order'    => array( 'label' => 'Position in the strip', 'type' => 'number', 'store' => 'menu_order', 'help' => 'Lower numbers come first.' ),
			),
			'summary'     => static function ( $post ) {
				return (string) get_post_meta( $post->ID, 'wpcm_link_url', true );
			},
		);
	}

	foreach ( apply_filters( 'fx_sports_club_desk_sections', $configs ) as $config ) {
		( new FX_Desk_Collection( $config ) )->register( $desk );
	}
}
add_action( 'fx_desk_register_modules', 'fx_sports_club_desk_sections' );
