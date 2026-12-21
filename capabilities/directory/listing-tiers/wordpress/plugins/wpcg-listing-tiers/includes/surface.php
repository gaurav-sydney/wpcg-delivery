<?php
/**
 * One operation list, two surfaces (AC-D25, AC-D26): each operation is a REST route under wpcg/v1 and a registered
 * ability (category wpcg-listings) shown to the site's MCP server. Both call the same function with the same
 * permission check, so they can't drift.
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Roles that may manage tiers. Configured in config/listing-tiers.yaml (manager_roles). */
function wpcg_lt_manager_roles() {
	$roles = get_option( 'wpcg_lt_manager_roles', array( 'administrator', 'wpcg_committee', 'fx_agent_role' ) );
	return apply_filters( 'wpcg_lt_manager_roles', is_array( $roles ) ? $roles : array() );
}

/** Grant the manage capability by role at run time, so turning the plugin off removes it (no stored capability). */
function wpcg_lt_grant_cap( $allcaps, $caps, $args, $user ) {
	if ( in_array( WPCG_LT_CAP, (array) $caps, true ) && $user instanceof WP_User && array_intersect( (array) $user->roles, wpcg_lt_manager_roles() ) ) {
		$allcaps[ WPCG_LT_CAP ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'wpcg_lt_grant_cap', 10, 4 );

/** Permission: manager. */
function wpcg_lt_perm_manage() {
	return current_user_can( WPCG_LT_CAP );
}

/** Permission: manager, or the listing's own owner. */
function wpcg_lt_perm_owner( $listing_id ) {
	if ( wpcg_lt_perm_manage() ) {
		return true;
	}
	$p = get_post( absint( $listing_id ) );
	return $p && 'at_biz_dir' === $p->post_type && is_user_logged_in() && (int) $p->post_author === get_current_user_id();
}

/** Premium details a business supplies (F-33 fields), by input name. */
const WPCG_LT_DETAIL_KEYS = array( 'tagline', 'copy', 'copy_status', 'book_url', 'book_label', 'hours', 'faqs', 'demo', 'hide_street', 'schema_type' );

/** Set premium page details: only the named fields, never the directory's own fields (UC-D18). */
function wpcg_lt_set_details( $listing_id, array $in ) {
	$p = wpcg_lt_listing( $listing_id );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( ! defined( 'WPCG_PL_VERSION' ) ) {
		return new WP_Error( 'wpcg_lt_no_premium_page', 'The premium page plugin is not active.', array( 'status' => 503 ) );
	}
	$done = array();
	foreach ( WPCG_LT_DETAIL_KEYS as $k ) {
		if ( ! array_key_exists( $k, $in ) ) {
			continue;
		}
		$v = $in[ $k ];
		switch ( $k ) {
			case 'copy':
				$v = wp_kses_post( (string) $v );
				break;
			case 'copy_status':
				$v = 'approved' === $v ? 'approved' : 'draft';
				break;
			case 'book_url':
				$v = esc_url_raw( (string) $v );
				break;
			case 'hours':
				$v = wp_json_encode( array_map( 'sanitize_text_field', (array) $v ) );
				break;
			case 'faqs':
				$v = sanitize_textarea_field( (string) $v );
				break;
			case 'demo':
			case 'hide_street':
				$v = $v ? '1' : '0';
				break;
			default:
				$v = sanitize_text_field( (string) $v );
		}
		update_post_meta( $p->ID, WPCG_PL_META[ $k ], wp_slash( $v ) );
		$done[] = $k;
	}
	do_action( 'litespeed_purge_post', $p->ID );
	return array( 'listing_id' => $p->ID, 'updated' => $done );
}

/** The operations. */
function wpcg_lt_operations() {
	$id    = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Directory listing id.' );
	$tier  = array( 'type' => 'object', 'description' => 'The listing tier: state, layout, featured, premium, subscription, log.' );
	$owner = function ( $a ) {
		return wpcg_lt_perm_owner( isset( $a['id'] ) ? $a['id'] : 0 );
	};
	return array(
		'tier-get'               => array(
			'label' => 'Get a listing\'s tier', 'desc' => 'Journey state (basic, featured, premium pending, premium active, expired, premium manual), flags, linked premium plan and change log.',
			'route' => '/listings/(?P<id>\d+)/tier', 'method' => 'GET', 'perm' => $owner, 'readonly' => true,
			'in' => array( 'id' => $id ), 'out' => $tier,
			'run' => function ( $a ) { return wpcg_lt_tier( $a['id'] ); },
		),
		'featured-set'           => array(
			'label' => 'Turn featured on or off', 'desc' => 'Sets only the directory\'s featured flag (the $99 tier), through the directory\'s own API. Premium is not touched.',
			'route' => '/listings/(?P<id>\d+)/tier/featured', 'method' => 'POST', 'perm' => 'wpcg_lt_perm_manage', 'idempotent' => true,
			'in' => array( 'id' => $id, 'featured' => array( 'type' => 'boolean', 'description' => 'true to feature the listing.' ) ), 'required' => array( 'id', 'featured' ), 'out' => $tier,
			'run' => function ( $a ) { return wpcg_lt_run( $a['id'], ! empty( $a['featured'] ) ? 'feature_on' : 'feature_off' ); },
		),
		'premium-request'        => array(
			'label' => 'Request the Premium Business Page', 'desc' => 'Creates one pending order on the Premium Business Page membership plan for the listing\'s owner and links it to the listing. Asking again returns the same pending order.',
			'route' => '/listings/(?P<id>\d+)/tier/premium/request', 'method' => 'POST', 'perm' => $owner, 'idempotent' => true,
			'in' => array( 'id' => $id ), 'out' => $tier,
			'run' => function ( $a ) { return wpcg_lt_run( $a['id'], 'premium_request' ); },
		),
		'premium-record-payment' => array(
			'label' => 'Record a test payment for premium', 'desc' => 'Staging only: marks the pending premium order paid with an offline test payment. The plan turns active and the premium page switches on. Refuses on any other site.',
			'route' => '/listings/(?P<id>\d+)/tier/premium/payment', 'method' => 'POST', 'perm' => 'wpcg_lt_perm_manage',
			'in' => array( 'id' => $id, 'reference' => array( 'type' => 'string', 'description' => 'Test payment reference.' ) ), 'out' => $tier,
			'run' => function ( $a ) { return wpcg_lt_run( $a['id'], 'payment_recorded', array( 'reference' => isset( $a['reference'] ) ? $a['reference'] : '' ) ); },
		),
		'premium-cancel'         => array(
			'label' => 'Cancel premium', 'desc' => 'Cancels the linked premium plan so it will not renew. A paid plan keeps the premium page until its year ends (the membership plugin\'s rule); an unpaid one ends now. Premium details stay for a renewal.', 'destructive' => true,
			'route' => '/listings/(?P<id>\d+)/tier/premium/cancel', 'method' => 'POST', 'perm' => 'wpcg_lt_perm_manage',
			'in' => array( 'id' => $id ), 'out' => $tier,
			'run' => function ( $a ) { return wpcg_lt_run( $a['id'], 'subscription_cancelled' ); },
		),
		'premium-details-set'    => array(
			'label' => 'Set premium page details', 'desc' => 'Sets the premium page\'s own details (tagline, long description and its approval, hours, FAQs, booking link, demo mode, suburb only). Never changes the directory\'s fields.',
			'route' => '/listings/(?P<id>\d+)/premium-details', 'method' => 'POST', 'perm' => $owner, 'idempotent' => true,
			'in' => array(
				'id' => $id, 'tagline' => array( 'type' => 'string' ), 'copy' => array( 'type' => 'string', 'description' => 'Long description, HTML.' ),
				'copy_status' => array( 'type' => 'string', 'enum' => array( 'draft', 'approved' ) ), 'book_url' => array( 'type' => 'string' ), 'book_label' => array( 'type' => 'string' ),
				'hours' => array( 'type' => 'object', 'description' => 'day => "09:00-17:00" or "closed".' ), 'faqs' => array( 'type' => 'string', 'description' => '"Q: ... A: ..." blocks.' ),
				'demo' => array( 'type' => 'boolean' ), 'hide_street' => array( 'type' => 'boolean' ), 'schema_type' => array( 'type' => 'string' ),
			),
			'out' => array( 'type' => 'object' ),
			'run' => function ( $a ) { return wpcg_lt_set_details( $a['id'], $a ); },
		),
		'seo-score'              => array(
			'label' => 'Score a listing page\'s on-page SEO', 'desc' => 'Fetches the listing page, scores it out of 100 from named checks and saves it under the page\'s current layout.', 'idempotent' => true,
			'route' => '/listings/(?P<id>\d+)/seo-score', 'method' => 'POST', 'perm' => 'wpcg_lt_perm_manage',
			'in' => array( 'id' => $id ), 'out' => array( 'type' => 'object' ),
			'run' => function ( $a ) { return wpcg_lt_seo_refresh( $a['id'] ); },
		),
		'seo-score-get'          => array(
			'label' => 'Get a listing\'s saved SEO scores', 'desc' => 'Saved scores for each layout the page has been scored in (basic, featured, premium), with every check.',
			'route' => '/listings/(?P<id>\d+)/seo-score', 'method' => 'GET', 'perm' => $owner, 'readonly' => true,
			'in' => array( 'id' => $id ), 'out' => array( 'type' => 'object' ),
			'run' => function ( $a ) { return wpcg_lt_seo_get( $a['id'] ); },
		),
		'seo-report'             => array(
			'label' => 'SEO score report', 'desc' => 'Every scored listing with its basic, featured and premium scores.',
			'route' => '/listings/seo-report', 'method' => 'GET', 'perm' => 'wpcg_lt_perm_manage', 'readonly' => true,
			'in' => array(), 'out' => array( 'type' => 'array' ),
			'run' => function () { return wpcg_lt_seo_report(); },
		),
	);
}

/** REST routes under wpcg/v1. */
function wpcg_lt_register_routes() {
	foreach ( wpcg_lt_operations() as $name => $op ) {
		$args = array();
		foreach ( $op['in'] as $k => $schema ) {
			$args[ $k ] = $schema + array( 'required' => in_array( $k, isset( $op['required'] ) ? $op['required'] : array( 'id' ), true ) && 'id' !== $k );
		}
		register_rest_route(
			'wpcg/v1',
			$op['route'],
			array(
				'methods'             => $op['method'],
				'args'                => $args,
				'permission_callback' => function ( WP_REST_Request $r ) use ( $op ) {
					return (bool) call_user_func( $op['perm'], $r->get_params() );
				},
				'callback'            => function ( WP_REST_Request $r ) use ( $op ) {
					$out = call_user_func( $op['run'], $r->get_params() );
					return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
				},
			)
		);
	}
}
add_action( 'rest_api_init', 'wpcg_lt_register_routes' );

/** Abilities (MCP public). */
function wpcg_lt_register_category() {
	wp_register_ability_category( 'wpcg-listings', array( 'label' => 'WPCG listings', 'description' => 'Directory listing tiers and on-page SEO for the WPCG directory.' ) );
}
function wpcg_lt_register_abilities() {
	foreach ( wpcg_lt_operations() as $name => $op ) {
		$props = $op['in'];
		$input = $props ? array( 'type' => 'object', 'properties' => $props, 'required' => isset( $op['required'] ) ? $op['required'] : array( 'id' ), 'additionalProperties' => false ) : null;
		$def   = array(
			'label'               => $op['label'],
			'description'         => $op['desc'],
			'category'            => 'wpcg-listings',
			'output_schema'       => $op['out'],
			'execute_callback'    => function ( $in = null ) use ( $op ) {
				return call_user_func( $op['run'], is_array( $in ) ? $in : array() );
			},
			'permission_callback' => function ( $in = null ) use ( $op ) {
				return (bool) call_user_func( $op['perm'], is_array( $in ) ? $in : array() );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => ! empty( $op['readonly'] ),
					'destructive' => ! empty( $op['destructive'] ),
					'idempotent'  => ! empty( $op['idempotent'] ) || ! empty( $op['readonly'] ),
				),
			),
		);
		if ( $input ) {
			$def['input_schema'] = $input;
		}
		wp_register_ability( 'wpcg-listings/' . $name, $def );
	}
}
if ( function_exists( 'wp_register_ability' ) ) {
	add_action( 'wp_abilities_api_categories_init', 'wpcg_lt_register_category' );
	add_action( 'wp_abilities_api_init', 'wpcg_lt_register_abilities' );
}
