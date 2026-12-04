<?php
/**
 * Plugin Name: FX Desk
 * Description: A front-end desk for the people who keep a site's records up to date, so they never need wp-admin. Each section is a screen onto data that lives in WordPress or the owning plugin; the desk stores no content of its own. Sections come from the industry pack.
 * Version: 0.3.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: FRACTEDGE
 * Text Domain: fx-desk
 */

defined( 'ABSPATH' ) || exit;

define( 'FX_DESK_VERSION', '0.3.0' );
define( 'FX_DESK_FILE', __FILE__ );
define( 'FX_DESK_DIR', plugin_dir_path( __FILE__ ) );
define( 'FX_DESK_URL', plugin_dir_url( __FILE__ ) );

require_once FX_DESK_DIR . 'includes/class-fx-desk-roles.php';
require_once FX_DESK_DIR . 'includes/class-fx-desk.php';
require_once FX_DESK_DIR . 'includes/class-fx-desk-collection.php';
require_once FX_DESK_DIR . 'includes/class-fx-desk-details.php';

register_activation_hook( __FILE__, array( 'FX_Desk', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		FX_Desk_Roles::hooks();
		FX_Desk::instance();
	}
);

// Sections register on init, after WordPress and other plugins have registered their content types.
add_action(
	'init',
	static function () {
		$desk = FX_Desk::instance();

		/**
		 * The industry pack (or any plugin) adds its desk sections here: FX_Desk::register_module() for a custom
		 * screen, or ( new FX_Desk_Collection( $config ) )->register( $desk ) for a list with a form.
		 *
		 * @param FX_Desk $desk The desk.
		 */
		do_action( 'fx_desk_register_modules', $desk );

		// The details record, when FX Content has one: always the last section.
		FX_Desk_Details::register( $desk );

		// First run, or after an update: refresh roles and make sure every section has its page.
		$desk->maybe_upgrade();
	},
	15
);
