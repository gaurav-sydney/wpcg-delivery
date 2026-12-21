<?php
/**
 * Plugin Name: WPCG Premium Listing
 * Description: A premium page layout for chosen business listings in the WPCG directory. Reads the listing's own
 *              details; empty sections hide. Turn it off and every listing goes back to the directory's own layout.
 * Version:     0.1.2
 * Author:      FRACTEDGE for WPCG
 * Requires PHP: 7.4
 *
 * Feature F-33, tracker P-WPCG-10 (wpcg-delivery). Staging only until the committee approves it for live.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_PL_VERSION', '0.1.2' );
define( 'WPCG_PL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPCG_PL_URL', plugin_dir_url( __FILE__ ) );

require WPCG_PL_DIR . 'includes/core.php';
require WPCG_PL_DIR . 'includes/data.php';
require WPCG_PL_DIR . 'includes/hooks.php';
if ( is_admin() ) {
	require WPCG_PL_DIR . 'includes/admin.php';
}
