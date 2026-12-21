<?php
/**
 * Plugin Name: WPCG Listing Tiers
 * Description: Featured and Premium Business Page tiers for directory listings, as one journey over REST (wpcg/v1)
 *              and abilities (MCP). Premium is paid through its own membership plan and reverts when the plan ends.
 *              Also scores each listing page's on-page SEO. Turn it off and nothing on a listing changes.
 * Version:     0.1.0
 * Author:      FRACTEDGE for WPCG
 * Requires PHP: 7.4
 *
 * Features F-34 and F-35, trackers P-WPCG-15 and P-WPCG-16, GitHub issues #10 and #11 (wpcg-delivery).
 * STAGING ONLY: it drives ProfilePress (licensed) and records test payments.
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_LT_VERSION', '0.1.0' );
define( 'WPCG_LT_DIR', plugin_dir_path( __FILE__ ) );

require WPCG_LT_DIR . 'includes/core.php';
require WPCG_LT_DIR . 'includes/seo.php';
require WPCG_LT_DIR . 'includes/journey.php';
require WPCG_LT_DIR . 'includes/seo-wp.php';
require WPCG_LT_DIR . 'includes/surface.php';

// A tier change shows on the next page load.
add_action(
	'wpcg_lt_changed',
	function ( $id ) {
		do_action( 'litespeed_purge_post', $id );
	}
);
