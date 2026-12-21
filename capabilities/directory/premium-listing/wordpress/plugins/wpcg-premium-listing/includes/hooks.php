<?php
/**
 * Front-end hooks: swap the template for premium listings, replace the directory's schema with a corrected graph,
 * set the meta description, and load the page's CSS and JS.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data for the current request's premium listing, built once.
 *
 * @return array|null
 */
function wpcg_pl_current() {
	static $data = false;
	if ( false === $data ) {
		$data = null;
		if ( is_singular( 'at_biz_dir' ) && wpcg_pl_is_premium( get_queried_object_id() ) ) {
			$data = wpcg_pl_listing_data( get_queried_object_id() );
		}
	}
	return $data;
}

// After the directory's own template choice (999); its lock for restricted listings runs later (PHP_INT_MAX) and still wins.
add_filter(
	'template_include',
	function ( $template ) {
		if ( is_singular( 'at_biz_dir' ) && ! is_embed() && wpcg_pl_is_premium( get_queried_object_id() ) ) {
			return WPCG_PL_DIR . 'templates/single-premium.php';
		}
		return $template;
	},
	1000
);

add_action(
	'template_redirect',
	function () {
		if ( ! wpcg_pl_current() ) {
			return;
		}
		// The directory prints its own LocalBusiness block in the footer; ours replaces it so there is one, correct one.
		remove_action( 'wp_footer', array( 'Directorist\Schema', 'print_schema' ) );
	}
);

add_action(
	'wp_head',
	function () {
		$d = wpcg_pl_current();
		if ( ! $d ) {
			return;
		}
		// All in One SEO already prints a BreadcrumbList for every page; add ours only when it is not there.
		if ( function_exists( 'aioseo' ) ) {
			$d['breadcrumbs'] = array();
		}
		echo "\n<script type=\"application/ld+json\" class=\"wpcg-premium-schema\">" . wp_json_encode( wpcg_pl_schema( $d ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	},
	30
);

// One meta description, from the tagline and suburb, through All in One SEO when it is active.
add_filter(
	'aioseo_description',
	function ( $desc ) {
		$d = wpcg_pl_current();
		if ( ! $d ) {
			return $desc;
		}
		return wpcg_pl_meta_description( $d );
	}
);
// The directory prints a second description tag of its own; on a premium page All in One SEO's is the one.
add_filter(
	'atbdp_seo_meta_description',
	function ( $desc ) {
		return wpcg_pl_current() ? '' : $desc;
	}
);
add_filter(
	'aioseo_title',
	function ( $title ) {
		$d = wpcg_pl_current();
		if ( ! $d ) {
			return $title;
		}
		$what = $d['tagline'] ?: ( $d['category'] ? $d['category'][0] : '' );
		return $d['name'] . ( $what ? ' | ' . $what : '' ) . ' | WPCG';
	}
);

/**
 * Meta description, at most 155 characters.
 *
 * @param array $d Listing data.
 * @return string
 */
function wpcg_pl_meta_description( $d ) {
	$lead = $d['tagline'] ? rtrim( $d['tagline'], '.' ) . '.' : '';
	$text = trim( $d['name'] . ': ' . $lead . ' ' . $d['summary'] );
	if ( strlen( $text ) > 155 ) {
		$text = rtrim( substr( $text, 0, 152 ), " ,.;:" ) . '...';
	}
	return $text;
}

add_filter(
	'body_class',
	function ( $classes ) {
		if ( wpcg_pl_current() ) {
			$classes[] = 'wpcg-premium-listing';
		}
		return $classes;
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! wpcg_pl_current() ) {
			return;
		}
		wp_enqueue_style( 'wpcg-premium', WPCG_PL_URL . 'assets/premium.css', array(), WPCG_PL_VERSION );
		wp_enqueue_script( 'wpcg-premium-qr', WPCG_PL_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'wpcg-premium', WPCG_PL_URL . 'assets/premium.js', array( 'wpcg-premium-qr' ), WPCG_PL_VERSION, true );
	}
);
