<?php
/**
 * "Get the WPCG app" on the WPCG website (Gaurav, 18 Dec 2026): a small bar and a footer link, added by the
 * browser from promo/promo.js and promo/promo.css. The site's pages, theme and settings are not changed; deleting
 * the app's plugin removes this too. Not on the app's own pages, the admin, the login page or feeds.
 *
 * @package wpcg-app
 */

defined( 'ABSPATH' ) || exit;

const WPCG_APP_PROMO_VERSION = '2';

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_admin() || is_feed() || '' !== wpcg_app_path() ) {
			return;
		}
		$url = content_url( 'mu-plugins/wpcg-app/promo/' );
		wp_enqueue_style( 'wpcg-app-promo', $url . 'promo.css', array(), WPCG_APP_PROMO_VERSION );
		wp_enqueue_script( 'wpcg-app-promo', $url . 'promo.js', array(), WPCG_APP_PROMO_VERSION, true );
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$cfg  = array(
			'app'     => home_url( '/app/' ),
			'install' => home_url( '/app/?install=1' ),
			'icon'    => home_url( '/app/icon-192.png' ),
			'base'    => '/' === $base ? '' : rtrim( $base, '/' ) . '/',
		);
		// The P&C site (pnc-site.php) names its own app; home_url() already points at its own /app/ there.
		$cfg  = apply_filters( 'wpcg_app_promo_config', $cfg );
		wp_add_inline_script( 'wpcg-app-promo', 'window.wpcgAppPromoConfig=' . wp_json_encode( $cfg ) . ';', 'before' );
	}
);
