<?php
/**
 * Plugin Name: FX Sports Club Pack
 * Description: The community sports club industry pack: its content types and details record for FX Content; its desk sections (the Match Desk and the list-and-form sections), roles and name for FX Desk; and its site sections, helpers and chapter and opportunity pages for the kit theme. Stores no content of its own.
 * Version: 0.4.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: fx-content
 * Author: FRACTEDGE
 * Text Domain: fx-sports-club
 */

defined( 'ABSPATH' ) || exit;

define( 'FX_SPORTS_CLUB_VERSION', '0.4.0' );

/**
 * The pack's content types (DP-022 W7: moved here from the content module, which is now the engine only).
 *
 * The post type, meta, role and option names carry the pack's own prefix, `fxsc_` (0.4.0, DP-022 W7 slice 3d; the
 * worked example used WPSC's own prefix). WordPress caps a post type name at 20 characters, hence the short prefix.
 */
function fx_sports_club_schema() {
	$sports = array(
		'soccer'     => 'Soccer',
		'footy'      => 'AFL',
		'cricket'    => 'Cricket',
		'basketball' => 'Basketball',
		'hockey'     => 'Hockey',
	);
	$days   = array(
		'1' => 'Monday',
		'2' => 'Tuesday',
		'3' => 'Wednesday',
		'4' => 'Thursday',
		'5' => 'Friday',
		'6' => 'Saturday',
		'7' => 'Sunday',
	);

	return array(
		'fxsc_chapter'     => array(
			'singular' => 'Sport chapter',
			'plural'   => 'Sport chapters',
			'public'   => true,
			'slug'     => 'sport',
			'icon'     => 'dashicons-awards',
			'fields'   => array(
				'title'         => array( 'label' => 'Chapter name', 'type' => 'text', 'store' => 'title', 'required' => true, 'help' => 'Usually the sport, for example "Soccer".' ),
				'fxsc_sport'    => array( 'label' => 'Sport', 'type' => 'select', 'options' => $sports, 'required' => true ),
				'fxsc_audience' => array( 'label' => 'Who is it for?', 'type' => 'textarea', 'help' => 'One sentence, shown on the Sports page.' ),
				'fxsc_ages'     => array( 'label' => 'Age range', 'type' => 'text', 'help' => 'For example "U6–U16".' ),
				'fxsc_status'   => array( 'label' => 'Status', 'type' => 'select', 'options' => array( 'not_running' => 'Not running yet', 'running' => 'Running' ), 'required' => true ),
				'content'       => array( 'label' => 'About this chapter', 'type' => 'textarea', 'store' => 'content', 'help' => 'Optional. Shown on the chapter\'s own page.' ),
				'menu_order'    => array( 'label' => 'Position in the list', 'type' => 'number', 'store' => 'menu_order', 'help' => 'Lower numbers come first.' ),
			),
		),
		'fxsc_program'     => array(
			'singular' => 'Program',
			'plural'   => 'Programs',
			'public'   => false,
			'icon'     => 'dashicons-groups',
			'fields'   => array(
				'title'          => array( 'label' => 'Program name', 'type' => 'text', 'store' => 'title', 'required' => true, 'help' => 'For example "Start playing".' ),
				'fxsc_ages'      => array( 'label' => 'Age range', 'type' => 'text', 'required' => true, 'help' => 'For example "U6–U8".' ),
				'fxsc_stage'     => array( 'label' => 'Stage label', 'type' => 'text', 'help' => 'For example "First session".' ),
				'excerpt'        => array( 'label' => 'Summary', 'type' => 'textarea', 'store' => 'excerpt' ),
				'fxsc_cta_label' => array( 'label' => 'Button text', 'type' => 'text', 'help' => 'For example "Register interest".' ),
				'fxsc_cta_url'   => array( 'label' => 'Button link', 'type' => 'url' ),
				'menu_order'     => array( 'label' => 'Position in the list', 'type' => 'number', 'store' => 'menu_order' ),
			),
		),
		'fxsc_session'     => array(
			'singular' => 'Session',
			'plural'   => 'Timetable',
			'public'   => false,
			'icon'     => 'dashicons-calendar-alt',
			'fields'   => array(
				'title'       => array( 'label' => 'Program', 'type' => 'text', 'store' => 'title', 'required' => true, 'help' => 'For example "Junior soccer".' ),
				'fxsc_day'    => array( 'label' => 'Day', 'type' => 'select', 'options' => $days, 'required' => true ),
				'fxsc_start'  => array( 'label' => 'Starts', 'type' => 'time', 'required' => true ),
				'fxsc_end'    => array( 'label' => 'Ends', 'type' => 'time', 'required' => true ),
				'fxsc_ages'   => array( 'label' => 'Age group', 'type' => 'text' ),
				'fxsc_venue'  => array( 'label' => 'Venue', 'type' => 'text' ),
			),
		),
		'fxsc_venue_space' => array(
			'singular' => 'Venue space',
			'plural'   => 'Venue hire',
			'public'   => false,
			'icon'     => 'dashicons-location',
			'fields'   => array(
				'title'            => array( 'label' => 'Space name', 'type' => 'text', 'store' => 'title', 'required' => true ),
				'content'          => array( 'label' => 'Description', 'type' => 'textarea', 'store' => 'content' ),
				'fxsc_capacity'    => array( 'label' => 'Capacity', 'type' => 'text', 'help' => 'For example "40 seated".' ),
				'fxsc_rate'        => array( 'label' => 'Price', 'type' => 'number', 'help' => 'Dollars, numbers only.' ),
				'fxsc_rate_unit'   => array( 'label' => 'Price is per', 'type' => 'select', 'options' => array( 'hour' => 'hour', 'session' => 'session', 'day' => 'day' ) ),
				'fxsc_booking_url' => array( 'label' => 'Booking link', 'type' => 'url', 'help' => 'Leave empty to send people to the Contact page.' ),
				'thumbnail'        => array( 'label' => 'Photo', 'type' => 'image', 'store' => 'thumbnail' ),
				'menu_order'       => array( 'label' => 'Position in the list', 'type' => 'number', 'store' => 'menu_order' ),
			),
		),
		'fxsc_opportunity' => array(
			'singular' => 'Opportunity',
			'plural'   => 'Jobs & gigs',
			'public'   => true,
			'slug'     => 'get-involved',
			'icon'     => 'dashicons-megaphone',
			'fields'   => array(
				'title'             => array( 'label' => 'Role title', 'type' => 'text', 'store' => 'title', 'required' => true, 'help' => 'For example "Junior soccer coach".' ),
				'fxsc_kind'         => array( 'label' => 'Type', 'type' => 'select', 'options' => array( 'volunteer' => 'Volunteer', 'coach' => 'Coach', 'ground' => 'Ground & match day', 'gig' => 'Paid gig' ), 'required' => true ),
				'excerpt'           => array( 'label' => 'One-line summary', 'type' => 'textarea', 'store' => 'excerpt', 'help' => 'Shown on the card in the list.' ),
				'content'           => array( 'label' => 'What is involved', 'type' => 'textarea', 'store' => 'content', 'help' => 'Shown on the role\'s own page. A few sentences on what the person will do.' ),
				'fxsc_commitment'   => array( 'label' => 'Time commitment', 'type' => 'text', 'help' => 'For example "2 hours a week during term".' ),
				'fxsc_pay'          => array( 'label' => 'Pay', 'type' => 'text', 'help' => 'For example "Volunteer" or "$35 an hour".' ),
				'fxsc_requirements' => array( 'label' => 'What you need', 'type' => 'textarea', 'help' => 'One requirement per line, for example "Working With Children Check".' ),
				'fxsc_open'         => array( 'label' => 'Status', 'type' => 'select', 'options' => array( 'open' => 'Open', 'closed' => 'Closed' ), 'required' => true ),
				'fxsc_link'         => array( 'label' => 'Apply link', 'type' => 'url', 'help' => 'Leave empty to send people to the Contact page.' ),
				'menu_order'        => array( 'label' => 'Position in the list', 'type' => 'number', 'store' => 'menu_order' ),
			),
		),
	);
}

/** The club details record's fields: content type club_details (single-record) in pack.yaml. */
function fx_sports_club_details_fields() {
	return array(
		'email'          => array( 'label' => 'Email', 'type' => 'email' ),
		'phone'          => array( 'label' => 'Phone', 'type' => 'text' ),
		'address'        => array( 'label' => 'Location', 'type' => 'text' ),
		'hours'          => array( 'label' => 'Opening hours', 'type' => 'text' ),
		'tagline'        => array( 'label' => 'Top bar message', 'type' => 'text' ),
		'register_label' => array( 'label' => 'Register button text', 'type' => 'text' ),
		'register_url'   => array( 'label' => 'Register button link', 'type' => 'url' ),
		'facebook'       => array( 'label' => 'Facebook link', 'type' => 'url' ),
		'instagram'      => array( 'label' => 'Instagram link', 'type' => 'url' ),
	);
}

add_filter(
	'fx_content_schema',
	static function ( $schema ) {
		return array_merge( (array) $schema, fx_sports_club_schema() );
	}
);
add_filter(
	'fx_details_fields',
	static function ( $fields ) {
		return array_merge( (array) $fields, fx_sports_club_details_fields() );
	}
);
add_filter(
	'fx_details_option',
	static function () {
		return 'fxsc_club_details';
	}
);
add_filter(
	'fx_details_label',
	static function () {
		return 'Club details';
	}
);

// The desk (FX Desk): the pack's sections, roles and name (pack.yaml desk_sections and roles).
require_once __DIR__ . '/includes/class-fx-sports-club-match-desk.php';
require_once __DIR__ . '/includes/desk-sections.php';

add_filter(
	'fx_desk_title',
	static function () {
		return 'Club Desk';
	}
);
add_filter(
	'fx_desk_roles',
	static function () {
		return array(
			'fxsc_match_admin' => array(
				'label' => 'Match Admin',
				'caps'  => array( FX_Sports_Club_Match_Desk::CAP ),
			),
			'fxsc_club_admin'  => array(
				'label' => 'Club Admin',
				'caps'  => array( FX_Sports_Club_Match_Desk::CAP, 'fx_desk_manage' ),
			),
		);
	}
);

/*
 * The site (DP-022 W7 slice 3b, moved here from the kit theme): the pack's read-only helpers, its sections (pack.yaml
 * `sections`), the pages of its two public content types, and the sport chapters in the main menu. They draw with
 * the kit theme's helpers and layout classes, so they show only under the kit theme.
 */
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/sections.php';

// WP Club Manager's templates follow the active theme (pack.yaml capability_sheet theme_support_flag).
add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'wpclubmanager' );
	},
	20
);

add_filter(
	'template_include',
	static function ( $template ) {
		foreach ( array( 'fxsc_chapter', 'fxsc_opportunity' ) as $type ) {
			if ( is_singular( $type ) && function_exists( 'fx_theme_page_hero' ) && ! locate_template( "single-$type.php" ) ) {
				return __DIR__ . "/templates/single-$type.php";
			}
		}
		return $template;
	}
);

// The sections' styles (0.4.0; they shipped in the theme's stylesheet before). They need the theme's roles and
// layout classes, so they load after its stylesheet and only when it is there.
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( wp_style_is( 'fx-theme', 'enqueued' ) ) {
			wp_enqueue_style( 'fx-sports-club', plugins_url( 'assets/sections.css', __FILE__ ), array( 'fx-theme' ), FX_SPORTS_CLUB_VERSION );
		}
	},
	31
);

// The kit theme gives these pages its full-width layout.
add_filter(
	'fx_theme_full_width',
	static function ( $full ) {
		return $full || is_singular( array( 'fxsc_chapter', 'fxsc_opportunity' ) );
	}
);

/**
 * Sport chapters appear in the menu automatically, as a submenu of the menu
 * item that links to the Sports page. Add a chapter and it shows up; no menu
 * editing needed.
 */
add_filter(
	'wp_nav_menu_objects',
	static function ( $items, $args ) {
		if ( empty( $args->theme_location ) || 'fx_theme_primary' !== $args->theme_location || ! post_type_exists( 'fxsc_chapter' ) || ! function_exists( 'fx_theme_items' ) ) {
			return $items;
		}
		$out = array();
		foreach ( $items as $item ) {
			if ( 'sports' !== trim( (string) wp_parse_url( $item->url, PHP_URL_PATH ), '/' ) ) {
				$out[] = $item;
				continue;
			}
			$chapters = fxsc_chapters();
			if ( $chapters ) {
				$item->classes[] = 'menu-item-has-children';
			}
			$out[] = $item;
			foreach ( $chapters as $chapter ) {
				$extra                   = clone $item;
				$extra->ID               = -1 * $chapter->ID;
				$extra->db_id            = -1 * $chapter->ID;
				$extra->object_id        = $chapter->ID;
				$extra->object           = 'fxsc_chapter';
				$extra->type             = 'post_type';
				$extra->title            = $chapter->post_title;
				$extra->url              = get_permalink( $chapter );
				$extra->classes          = array( 'menu-item', 'fxsc-chapter-item' );
				$extra->current          = is_singular( 'fxsc_chapter' ) && get_queried_object_id() === $chapter->ID;
				$extra->menu_item_parent = $item->db_id;
				$out[]                   = $extra;
			}
		}
		return $out;
	},
	10,
	2
);
