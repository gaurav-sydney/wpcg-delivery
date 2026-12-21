<?php
/**
 * Plugin Name: WPCG app (experimental)
 * Description: Read-only phone app at /app/: events, local businesses, member deals, news and Ask, from the website assistant's public index. Every 15 minutes it writes a filtered copy of that index (no email addresses or phone numbers, only listed fields); the app builds its screens from it. Changes no data and no public page.
 * Version: 0.1.0
 * Author: FRACTEDGE
 *
 * Source: gaurav-sydney/wpcg-delivery, experiments/pwa/app/wordpress/ (branch wpcg/pwa-experiment, draft PR 2).
 * Experimental (Gaurav, 17 Dec 2026): not in the PRD until it works, is tested and he verifies it. P-WPCG-2.
 * Hosting (Gaurav, 18 Dec 2026): on the WPCG WordPress site at Hostinger, not a Cloudflare Worker.
 * Alerts (Gaurav, 18 Dec 2026): notify.php keeps one notifications list (table wp_wpcg_app_notices, shown in
 * wpDataTables as "WPCG app notifications") and sends it as Web Push to phones that turn alerts on (wp_wpcg_app_push).
 * Undo: delete this file, the wpcg-app/ folder next to it and wp-content/uploads/wpcg-app/; for alerts also drop the
 * two tables, delete the wpDataTables entry and the options wpcg_app_notices_* and wpcg_app_vapid (README has the
 * commands).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_APP_VERSION', '0.2.0' );
define( 'WPCG_APP_DIR', __DIR__ . '/wpcg-app/' );
define( 'WPCG_APP_BUILD', WPCG_APP_DIR . 'app/' );
define( 'WPCG_APP_OPTION', 'wpcg_app_last_build' );
define( 'WPCG_APP_CRON', 'wpcg_app_refresh' );
define( 'WPCG_APP_STALE', 15 * MINUTE_IN_SECONDS );

require_once WPCG_APP_DIR . 'filter.php';
require_once WPCG_APP_DIR . 'home.php';
require_once WPCG_APP_DIR . 'webpush.php';
require_once WPCG_APP_DIR . 'notify.php';
require_once WPCG_APP_DIR . 'promo.php';
require_once WPCG_APP_DIR . 'brands.php';
require_once WPCG_APP_DIR . 'pnc.php';
require_once WPCG_APP_DIR . 'pnc-site.php';

/* ---------- The 15-minute job: read the assistant's index, filter it, write one file. ---------- */

function wpcg_app_data_dir() {
	$uploads = wp_upload_dir( null, false );
	return trailingslashit( $uploads['basedir'] ) . 'wpcg-app/';
}

function wpcg_app_source_path() {
	if ( class_exists( 'FX_Agentic_WPCG_Index' ) ) {
		return FX_Agentic_WPCG_Index::file_path();
	}
	$uploads = wp_upload_dir( null, false );
	return trailingslashit( $uploads['basedir'] ) . 'fx-agentic-wpcg/site-content.json';
}

/** The partner index (agentify), read inside WordPress with no web request. Null when it is not there. */
function wpcg_app_partner() {
	if ( ! function_exists( 'rest_do_request' ) ) {
		return null;
	}
	$res = rest_do_request( new WP_REST_Request( 'GET', '/agentify/v1/index' ) );
	if ( $res->is_error() || 200 !== $res->get_status() ) {
		return null;
	}
	// Through JSON, so objects become arrays the same way as the site index.
	return json_decode( wp_json_encode( $res->get_data() ), true );
}

/**
 * Builds the filtered index. Writes the file only when it changed, so its ETag (the revision) stays the same and
 * phones get "unchanged". Returns the build summary.
 */
function wpcg_app_build() {
	if ( get_transient( 'wpcg_app_building' ) ) {
		return get_option( WPCG_APP_OPTION );
	}
	set_transient( 'wpcg_app_building', 1, MINUTE_IN_SECONDS );
	$last   = get_option( WPCG_APP_OPTION );
	$source = wpcg_app_source_path();
	$raw    = is_readable( $source ) ? json_decode( (string) file_get_contents( $source ), true ) : null;
	if ( ! wpcg_app_index_ok( $raw ) ) {
		delete_transient( 'wpcg_app_building' );
		$summary = array( 'ok' => false, 'error' => 'The assistant index is missing or has no pages and records.', 'checked_at' => gmdate( 'c' ) );
		update_option( WPCG_APP_OPTION, is_array( $last ) ? array_merge( $last, array( 'last_error' => $summary ) ) : $summary, false );
		return $summary;
	}
	$partner = wpcg_app_partner();
	$dir     = wpcg_app_data_dir();
	$file    = $dir . 'index.json';
	// The last served home block, kept for any list whose plugin is not there during this build (see wpcg_app_home).
	$served  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
	$json    = wpcg_app_served_json( $raw, $partner, wpcg_app_home( is_array( $served ) ? ( $served['home'] ?? null ) : null ) );
	$rev     = substr( sha1( $json ), 0, 16 );
	$written = false;
	if ( ! is_array( $last ) || ( $last['rev'] ?? '' ) !== $rev || ! is_readable( $file ) ) {
		wp_mkdir_p( $dir );
		$tmp = $file . '.tmp';
		file_put_contents( $tmp, $json );
		rename( $tmp, $file );
		$written = true;
	}
	$counts = array( 'pages' => count( $raw['pages'] ) );
	foreach ( $raw['records'] as $k => $rows ) {
		$counts[ $k ] = is_array( $rows ) ? count( $rows ) : 0;
	}
	$counts['partner_news'] = is_array( $partner['collections']['news'] ?? null ) ? count( $partner['collections']['news'] ) : 0;
	$summary                = array(
		'ok'            => true,
		'rev'           => $rev,
		'built_at'      => ( $written || empty( $last['built_at'] ) ) ? gmdate( 'c' ) : $last['built_at'],
		'checked_at'    => gmdate( 'c' ),
		'source_built'  => $raw['fetchedAt'] ?? '',
		'source_mtime'  => (int) @filemtime( $source ),
		'partner_built' => $partner['generated'] ?? '',
		'bytes'         => strlen( $json ),
		'counts'        => $counts,
		'shape'         => WPCG_APP_VERSION,
	);
	update_option( WPCG_APP_OPTION, $summary, false );
	// The brand apps (P&C, 21 Dec 2026): the same served index, cut down to each brand's own items.
	wpcg_brand_build_all( json_decode( (string) file_get_contents( $file ), true ) );
	delete_transient( 'wpcg_app_building' );
	return $summary;
}

add_filter(
	'cron_schedules',
	static function ( $schedules ) {
		$schedules['wpcg_app_15min'] = array( 'interval' => WPCG_APP_STALE, 'display' => 'Every 15 minutes (WPCG app)' );
		return $schedules;
	}
);
add_action( WPCG_APP_CRON, 'wpcg_app_build' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( WPCG_APP_CRON ) ) {
			wp_schedule_event( time() + 60, 'wpcg_app_15min', WPCG_APP_CRON );
		}
	}
);

/** The filtered index, built first if there is none, it is over 15 minutes old or the assistant rebuilt its index. */
function wpcg_app_current() {
	$last   = get_option( WPCG_APP_OPTION );
	$file   = wpcg_app_data_dir() . 'index.json';
	$source = (int) @filemtime( wpcg_app_source_path() );
	$fresh  = is_array( $last ) && ! empty( $last['ok'] ) && is_readable( $file )
		&& ( time() - strtotime( $last['checked_at'] ?? '1970-01-01' ) ) < WPCG_APP_STALE
		&& (int) ( $last['source_mtime'] ?? 0 ) === $source
		&& wpcg_brand_files_ready();
	if ( ! $fresh ) {
		$last = wpcg_app_build();
	}
	return array( is_array( $last ) ? $last : array(), $file );
}

/* ---------- Serving the apps ---------- */

/**
 * Where each app is served (21 Dec 2026, Gaurav: "white label that same app, put it on a new subdomain, and also
 * WPCG app in a dedicated subdomain"). Every app is the same code with its own pack, built into its own folder:
 * - wpcg:        /app/ on the site, as before (kept working; the website's "Get the WPCG app" bar links here).
 * - wpcg-root:   app.<site domain>, the WPCG app at the root of its own subdomain.
 * - pnc:         pnc.<site domain>/app/, the Wentworth Point Public School P&C app (white label, P&C items only).
 *   The rest of pnc.<site domain> is the P&C site (pnc-site.php, 21 Dec 2026: "a live site, exactly a replica of
 *   WPCG, but with PNC branding, only PNC data"), the way the WPCG site has its app at /app/.
 * - pnc-preview: /pnc-app/ on a site that hides itself from search engines (staging), to try the P&C app where the
 *   subdomain does not exist. Live never answers /pnc-app/.
 * A subdomain points at this same WordPress folder, so the app, its data and its alerts stay one install.
 */
function wpcg_app_instances() {
	// The stored address, not home_url(): on the P&C site home_url() is filtered to the pnc. host (pnc-site.php).
	$host = strtolower( preg_replace( '#^www\.#i', '', (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ) );
	$list = array(
		'wpcg'      => array( 'brand' => 'wpcg', 'dir' => 'app/', 'host' => '', 'path' => '/app/' ),
		'wpcg-root' => array( 'brand' => 'wpcg', 'dir' => 'app-root/', 'host' => 'app.' . $host, 'path' => '/' ),
		'pnc'       => array( 'brand' => 'pnc', 'dir' => 'pnc/', 'host' => 'pnc.' . $host, 'path' => '/app/' ),
	);
	if ( '0' === (string) get_option( 'blog_public' ) ) {
		$list['pnc-preview'] = array( 'brand' => 'pnc', 'dir' => 'pnc-app/', 'host' => '', 'path' => '/pnc-app/' );
	}
	return $list;
}

/** The host this request came to, lower case, without www. or a port. */
function wpcg_app_request_host() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	return preg_replace( array( '#:\d+$#', '#^www\.#' ), '', $host );
}

/** The request path below the site's home path, for example "/app/" or "/app/sw.js". */
function wpcg_app_request_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$base = '/' . trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '/' !== $base && 0 === strpos( $path, $base ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return '' === $path ? '/' : $path;
}

/**
 * The app this request is for: array( id, settings, path below the app's folder ), or null when it is a page of the
 * website. On an app's own subdomain every path belongs to the app.
 */
function wpcg_app_match() {
	static $match = false;
	if ( false !== $match ) {
		return $match;
	}
	$match = null;
	$host  = wpcg_app_request_host();
	$path  = wpcg_app_request_path();
	foreach ( wpcg_app_instances() as $id => $app ) {
		$folder = rtrim( $app['path'], '/' );
		if ( '' !== $app['host'] && $host === $app['host'] && ( '' === $folder || preg_match( '#^' . preg_quote( $folder, '#' ) . '(/.*)?$#', $path ) ) ) {
			$match = array( $id, $app, $path );
			return $match;
		}
	}
	foreach ( wpcg_app_instances() as $id => $app ) {
		$folder = rtrim( $app['path'], '/' );
		if ( '' === $app['host'] && preg_match( '#^' . preg_quote( $folder, '#' ) . '(/.*)?$#', $path ) ) {
			$match = array( $id, $app, $path );
			return $match;
		}
	}
	return $match;
}

/** The current app's settings (the one this request is for), or the WPCG app at /app/ outside a request. */
function wpcg_app_current_instance() {
	$m = wpcg_app_match();
	return $m ? $m[1] + array( 'id' => $m[0] ) : wpcg_app_instances()['wpcg'] + array( 'id' => 'wpcg' );
}

/** The request path below the site's home path when it is the WPCG app at /app/; '' otherwise (kept for promo.php). */
function wpcg_app_path() {
	$m = wpcg_app_match();
	return $m && '' === $m[1]['host'] ? $m[2] : '';
}

/** The address of a path in the current app: its subdomain, or its folder on the site. */
function wpcg_app_url( $rel = '' ) {
	$app = wpcg_app_current_instance();
	if ( '' !== $app['host'] ) {
		return 'https://' . $app['host'] . $app['path'] . ltrim( $rel, '/' );
	}
	return home_url( $app['path'] . ltrim( $rel, '/' ) );
}

function wpcg_app_no_cache() {
	nocache_headers();
	header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex, nofollow' );
}

function wpcg_app_types() {
	return array(
		'js'          => 'application/javascript; charset=utf-8',
		'mjs'         => 'application/javascript; charset=utf-8',
		'json'        => 'application/json; charset=utf-8',
		'txt'         => 'text/plain; charset=utf-8',
		'css'         => 'text/css; charset=utf-8',
		'html'        => 'text/html; charset=utf-8',
		'webmanifest' => 'application/manifest+json; charset=utf-8',
		'png'         => 'image/png',
		'svg'         => 'image/svg+xml',
		'woff2'       => 'font/woff2',
	);
}

/** A file from the current app's built folder, only from inside that folder and only of a known type. */
function wpcg_app_file( $rel ) {
	$app  = wpcg_app_current_instance();
	$dir  = WPCG_APP_DIR . $app['dir'];
	$full = false;
	// A brand's app icons are drawn on the site from the brand's logo (brands.php), when it has one.
	$icon = wpcg_brand_icon_file( $app['brand'], $rel );
	if ( $icon ) {
		$full = $icon;
		$root = dirname( $icon );
	} else {
		$root = realpath( $dir );
		$full = $root ? realpath( $dir . $rel ) : false;
	}
	$ext  = strtolower( pathinfo( (string) $full, PATHINFO_EXTENSION ) );
	$type = wpcg_app_types()[ $ext ] ?? '';
	if ( ! $full || '' === $type || 0 !== strpos( $full, $root . DIRECTORY_SEPARATOR ) || ! is_file( $full ) ) {
		status_header( 404 );
		wpcg_app_no_cache();
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . $type );
	header( 'X-Content-Type-Options: nosniff' );
	if ( 0 === strpos( $rel, '_astro/' ) ) {
		header( 'Cache-Control: public, max-age=31536000, immutable' ); // hashed names
	} elseif ( in_array( $rel, array( 'sw.js', 'sw-badge.js', 'pwa-config.js', 'manifest.webmanifest', 'index.html' ), true ) || 0 === strpos( $rel, 'agent/' ) ) {
		// The agent's files keep their names between versions, so the browser checks them each time.
		wpcg_app_no_cache();
		if ( 'sw.js' === $rel ) {
			header( 'Service-Worker-Allowed: ' . $app['path'] );
		}
	} else {
		header( 'Cache-Control: public, max-age=3600' );
	}
	readfile( $full );
	exit;
}

function wpcg_app_send_json( $body, $status = 200 ) {
	status_header( $status );
	wpcg_app_no_cache();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON built by wpcg_app_json.
	exit;
}

/** The filtered index for the app's screens and Ask. ETag is its revision; a matching If-None-Match gets 304. */
function wpcg_app_serve_index() {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) && 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		header( 'Allow: GET' );
		wpcg_app_send_json( '{"error":"This app is read-only."}', 405 );
	}
	list( $last, $file ) = wpcg_app_current();
	$brand = wpcg_app_current_instance()['brand'];
	if ( 'wpcg' !== $brand ) {
		list( $last, $file ) = wpcg_brand_current( $brand );
	}
	if ( empty( $last['rev'] ) || ! is_readable( $file ) ) {
		wpcg_app_send_json( '{"error":"The site index is not ready yet."}', 503 );
	}
	$etag = '"' . $last['rev'] . '"';
	$have = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
	wpcg_app_no_cache();
	header( 'ETag: ' . $etag );
	if ( '' !== $have && in_array( $etag, array_map( 'trim', explode( ',', str_replace( 'W/', '', $have ) ) ), true ) ) {
		status_header( 304 );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $file );
	exit;
}

function wpcg_app_serve_health() {
	list( $last ) = wpcg_app_current();
	$brand        = wpcg_app_current_instance()['brand'];
	if ( 'wpcg' !== $brand ) {
		list( $last ) = wpcg_brand_current( $brand );
	}
	$keep = array( 'ok', 'rev', 'built_at', 'checked_at', 'source_built', 'partner_built', 'bytes', 'counts', 'shape', 'last_error', 'brand', 'rule' );
	wpcg_app_send_json( wpcg_app_json( array_intersect_key( (array) $last, array_flip( $keep ) ) ) );
}

add_action(
	'init',
	static function () {
		$match = wpcg_app_match();
		if ( ! $match ) {
			return;
		}
		list( , $app, $path ) = $match;
		$folder = rtrim( $app['path'], '/' );
		if ( '' !== $folder && $folder === $path ) {
			wp_redirect( wpcg_app_url( '' ), 301 ); // phpcs:ignore WordPress.Security.SafeRedirect -- the app's own address.
			exit;
		}
		$rel = substr( $path, strlen( $app['path'] ) );
		if ( '' !== $app['host'] && '' === $folder && ( 0 === strpos( $rel, 'wp-' ) || false !== strpos( $rel, '.php' ) ) ) {
			// An app's subdomain is only the app: the website and its admin stay on the website's own address.
			wp_redirect( home_url( '/' . $rel ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- same site.
			exit;
		}
		if ( 'api/index' === $rel ) {
			wpcg_app_serve_index();
		}
		if ( 'api/health' === $rel ) {
			wpcg_app_serve_health();
		}
		if ( 'api/alerts' === $rel || 0 === strpos( $rel, 'api/push/' ) ) {
			wpcg_notice_route( $rel );
		}
		if ( 0 === strpos( $rel, 'api/' ) ) {
			wpcg_app_send_json( '{"error":"Not found."}', 404 );
		}
		// The app's tabs (/app/, /app/events, /app/find ...) are one page; anything with a dot is a file.
		if ( '' === $rel || preg_match( '#^[a-z-]+/?$#', $rel ) ) {
			wpcg_app_file( 'index.html' );
		}
		wpcg_app_file( $rel );
	},
	0
);
