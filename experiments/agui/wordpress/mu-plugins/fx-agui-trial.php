<?php
/**
 * Plugin Name: WPCG agent trial (AG-UI, staging only)
 * Description: Experiment. One agent that runs in the visitor's browser with their own AI key and talks AG-UI events,
 * drawn by one chat surface in two places: an "Agent trial" tab in the website assistant and the app's Ask screen.
 * Read-only on the server: one GET route that hands both surfaces their settings. Does nothing on any other host.
 * Version: 0.1.2
 * Author: FRACTEDGE
 *
 * Source: gaurav-sydney/wpcg-delivery, experiments/agui/ (branch wpcg/agui-trial). P-WPCG-7.
 * Experimental (Gaurav, 18 Dec 2026): staging only, not in the PRD or feature register.
 * Undo: delete this file and the fx-agui-trial/ folder next to it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FX_AGUI_TRIAL_VERSION', '0.1.2' );
define( 'FX_AGUI_TRIAL_HOST', 'darkorchid-swallow-433462.hostingersite.com' );

/** Staging only: on any other host this plugin adds nothing. */
function fx_agui_trial_on_staging() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) && strtolower( $host ) === FX_AGUI_TRIAL_HOST;
}

if ( ! fx_agui_trial_on_staging() ) {
	return;
}

function fx_agui_trial_url( $path = '' ) {
	return WPMU_PLUGIN_URL . '/fx-agui-trial/' . ltrim( $path, '/' );
}

/**
 * This deploy's id, from the files themselves. Hosting caches the files for a week, so every address carries it and a
 * new deploy is fetched fresh.
 */
function fx_agui_trial_build() {
	$dir = WPMU_PLUGIN_DIR . '/fx-agui-trial/';
	$sum = '';
	foreach ( array( 'site-mount.js', 'chat.js', 'chat.css' ) as $file ) {
		$sum .= is_readable( $dir . $file ) ? md5_file( $dir . $file ) : '';
	}
	return FX_AGUI_TRIAL_VERSION . '-' . substr( md5( $sum ), 0, 10 );
}

/** What both surfaces need: where the chatbot's modules and index live, its forms, and today's date. */
function fx_agui_trial_config( WP_REST_Request $request ) {
	$surface = 'app' === $request->get_param( 'surface' ) ? 'app' : 'site';
	if ( ! defined( 'FX_AGENTIC_WPCG_URL' ) || ! class_exists( 'FX_Agentic_WPCG_Index' ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'message' => 'The website assistant plugin is not active.' ), 503 );
	}
	$content = 'app' === $surface ? home_url( '/app/api/index' ) : FX_Agentic_WPCG_Index::file_url();
	$last    = get_option( FX_Agentic_WPCG_Index::OPTION_LAST );
	if ( 'site' === $surface && is_array( $last ) && ! empty( $last['built_at'] ) ) {
		$content = add_query_arg( 'v', rawurlencode( $last['built_at'] ), $content );
	}
	$config = array(
		'ok'           => true,
		'surface'      => $surface,
		'trialVersion' => fx_agui_trial_build(),
		'trialUrl'     => fx_agui_trial_url(),
		'chatUrl'      => add_query_arg( 'v', fx_agui_trial_build(), fx_agui_trial_url( 'chat.js' ) ),
		'pluginUrl'    => FX_AGENTIC_WPCG_URL . 'assistant/',
		'version'      => defined( 'FX_AGENTIC_WPCG_VERSION' ) ? FX_AGENTIC_WPCG_VERSION : '',
		'contentUrl'   => $content,
		'today'        => wp_date( 'Y-m-d' ),
		'leadUrl'      => class_exists( 'FX_Agentic_WPCG_Leads' ) ? FX_Agentic_WPCG_Leads::url() : '',
		'formUrl'      => rest_url( 'fx-agentic-wpcg/v1/form/' ),
		'subscribeUrl' => rest_url( 'fx-agentic-wpcg/v1/subscribe' ),
		'forms'        => class_exists( 'FX_Agentic_WPCG_Forms' ) ? FX_Agentic_WPCG_Forms::public_definitions() : (object) array(),
	);
	$response = new WP_REST_Response( $config, 200 );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'fx-agui-trial/v1',
			'/config',
			array(
				'methods'             => 'GET',
				'callback'            => 'fx_agui_trial_config',
				'permission_callback' => '__return_true',
				'args'                => array( 'surface' => array( 'type' => 'string', 'enum' => array( 'site', 'app' ) ) ),
			)
		);
	}
);

/* ---------- Website surface: the chatbot on every public page, with an "Agent trial" tab. ---------- */

/** On staging the chatbot mounts on every public page (live: front page only), so the agent can see the page you have open. */
add_filter(
	'fx_agentic_wpcg_should_mount',
	function ( $mount ) {
		return $mount || is_singular() || is_archive() || is_home() || is_search();
	}
);

/** The page the visitor has open, as shared state for the agent: title, address and what kind of thing it is. */
function fx_agui_trial_focus() {
	if ( ! is_singular() ) {
		return null;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post || is_front_page() ) {
		return null;
	}
	$kinds = array(
		'tribe_events'       => 'event',
		'eventbrite_events'  => 'event',
		'at_biz_dir'         => 'business',
		'wpcg_partner_offer' => 'deal',
		'post'               => 'news',
		'page'               => 'page',
	);
	$focus = array(
		'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'url'   => get_permalink( $post ),
		'kind'  => isset( $kinds[ $post->post_type ] ) ? $kinds[ $post->post_type ] : 'page',
	);
	if ( 'tribe_events' === $post->post_type && function_exists( 'tribe_get_start_date' ) ) {
		$focus['when'] = tribe_get_start_date( $post, true, 'Y-m-d H:i' );
	}
	return $focus;
}

add_action(
	'wp_footer',
	function () {
		if ( ! class_exists( 'FX_Agentic_WPCG_Mount' ) || ! FX_Agentic_WPCG_Mount::should_mount() ) {
			return;
		}
		$trial = array(
			'configUrl' => rest_url( 'fx-agui-trial/v1/config' ) . '?surface=site',
			'focus'     => fx_agui_trial_focus(),
		);
		$src = add_query_arg( 'v', fx_agui_trial_build(), fx_agui_trial_url( 'site-mount.js' ) );
		echo '<script>window.FX_AGUI_TRIAL = ' . wp_json_encode( $trial, JSON_UNESCAPED_SLASHES ) . ';</script>' . "\n";
		echo '<script type="module" src="' . esc_url( $src ) . '"></script>' . "\n";
	},
	60
);
