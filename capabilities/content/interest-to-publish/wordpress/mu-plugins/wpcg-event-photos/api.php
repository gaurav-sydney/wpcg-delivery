<?php
/**
 * Event photos: pages at /app/photos/... and the API at /app/api/photos/... (the WordPress adapter behind the same
 * screens the contract twin serves). Claimed on init before the app plugin's /app/ router, answered at wp_loaded,
 * the way the approvals engine does it.
 */

defined( 'ABSPATH' ) || exit;

function wpcg_photos_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( $home && 0 === strpos( $path, $home ) ) {
		$path = substr( $path, strlen( $home ) );
	}
	return '/' . trim( $path, '/' );
}

function wpcg_photos_json( $data, $status = 200 ) {
	status_header( $status );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	exit;
}

function wpcg_photos_fail( WP_Error $e ) {
	$d = $e->get_error_data();
	wpcg_photos_json( array( 'code' => $e->get_error_code(), 'message' => $e->get_error_message() ), is_array( $d ) && isset( $d['status'] ) ? (int) $d['status'] : 400 );
}

function wpcg_photos_role( $uid ) {
	if ( ! $uid ) {
		return 'visitor';
	}
	if ( function_exists( 'wpcg_appr_is_committee' ) && wpcg_appr_is_committee( $uid ) ) {
		return 'wpcg_admin';
	}
	return ( function_exists( 'wpcg_appr_member_plan' ) && wpcg_appr_member_plan( $uid ) ) ? 'wpcg_member' : 'wpcg_user';
}

function wpcg_photos_post_guard() {
	$nonce  = isset( $_SERVER['HTTP_X_WPCG_NONCE'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_WPCG_NONCE'] ) : '';
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
	$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! get_current_user_id() || ( $origin && wp_parse_url( $origin, PHP_URL_HOST ) !== $host ) || ! wp_verify_nonce( $nonce, 'wpcg_photos' ) ) {
		wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'Please sign in again.' ), 403 );
	}
}

/** The item ids the viewer may see photos of: the committee sees all, a sender their own. */
function wpcg_photos_may_see( $item_id, $uid ) {
	if ( function_exists( 'wpcg_appr_is_committee' ) && wpcg_appr_is_committee( $uid ) ) {
		return true;
	}
	$it = function_exists( 'wpcg_appr_get' ) ? wpcg_appr_get( (int) $item_id ) : null;
	return $it && (int) $it['submitter_id'] === (int) $uid && $uid;
}

function wpcg_photos_item_out( array $it ) {
	return array(
		'id'            => (int) $it['id'],
		'type'          => $it['type'],
		'title'         => $it['title'],
		'status'        => $it['status'],
		'submitted_by'  => (int) $it['submitter_id'],
		'submitter'     => ( $u = get_userdata( (int) $it['submitter_id'] ) ) ? $u->display_name : '',
		'plan'          => $it['plan'],
		'submitted_at'  => mysql2date( DATE_ATOM, $it['created_at'], false ),
		'votes_for'     => function_exists( 'wpcg_appr_counts' ) ? wpcg_appr_counts( $it['id'] )[0] : 0,
		'votes_against' => function_exists( 'wpcg_appr_counts' ) ? wpcg_appr_counts( $it['id'] )[1] : 0,
		'threshold'     => function_exists( 'wpcg_appr_threshold' ) ? wpcg_appr_threshold( count( wpcg_appr_committee_ids() ) ) : 1,
	);
}

function wpcg_photos_api( $route ) {
	global $wpdb;
	$uid    = get_current_user_id();
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	if ( 'POST' === $method ) {
		wpcg_photos_post_guard();
	}
	$parts = explode( '/', trim( $route, '/' ) );
	switch ( $parts[0] ) {
		case 'session':
			$u = $uid ? wp_get_current_user() : null;
			wpcg_photos_json(
				array(
					'role'     => wpcg_photos_role( $uid ),
					'name'     => $u ? ( $u->first_name ?: $u->display_name ) : '',
					'nonce'    => $uid ? wp_create_nonce( 'wpcg_photos' ) : '',
					'loginUrl' => wp_login_url( isset( $_GET['back'] ) ? esc_url_raw( home_url( (string) wp_unslash( $_GET['back'] ) ) ) : home_url( '/app/photos/committee' ) ), // phpcs:ignore
					'limits'   => wpcg_photos_limits(),
					'rule'     => (string) wpcg_photos_settings()['children_rule'],   // shown to the committee on each upload
				)
			);
			// no break: json exits
		case 'event':
			wpcg_photos_reconcile();
			$ev = wpcg_photos_event( (int) ( $parts[1] ?? 0 ) );
			if ( ! $ev ) {
				wpcg_photos_json( array( 'code' => 'not_found', 'message' => 'No such event.' ), 404 );
			}
			wpcg_photos_json( array( 'event' => $ev, 'photos_open' => $ev['open'], 'terms' => wpcg_photos_terms() + array( 'children_rule' => (string) wpcg_photos_settings()['children_rule'] ), 'site_open' => wpcg_photos_site_open(), 'photos' => wpcg_photos_rows( "event_id = %d AND status = 'published'", array( $ev['id'] ) ) ) );
		case 'check':      // the preview (contract: submit-photos without confirm); stores nothing
			if ( 'POST' !== $method ) {
				break;
			}
			$b  = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 65536 ), true ) ?: array();
			$ok = wpcg_photos_check( $uid, (int) ( $b['event_id'] ?? 0 ), (array) ( $b['photos'] ?? array() ), true === ( $b['accept_terms'] ?? null ) );
			if ( is_wp_error( $ok ) ) {
				wpcg_photos_fail( $ok );
			}
			wpcg_photos_json( array( 'saved' => false, 'preview' => true, 'changes' => array( array( 'field' => 'photos', 'from' => null, 'to' => count( (array) $b['photos'] ) ) ) ) );
		case 'submit':     // contract: submit-photos with confirm: true (multipart, photos[])
			if ( 'POST' !== $method ) {
				break;
			}
			$files = array();
			$in    = $_FILES['photos'] ?? null; // phpcs:ignore
			if ( $in && is_array( $in['name'] ) ) {
				foreach ( $in['name'] as $i => $name ) {
					if ( UPLOAD_ERR_OK !== (int) $in['error'][ $i ] ) {
						wpcg_photos_json( array( 'code' => 'invalid_input', 'message' => 'A photo did not upload (over 10 MB?).' ), 400 );
					}
					$files[] = array( 'name' => (string) $name, 'type' => (string) $in['type'][ $i ], 'size' => (int) $in['size'][ $i ], 'tmp_name' => (string) $in['tmp_name'][ $i ] );
				}
			}
			$key  = (string) ( $_SERVER['HTTP_X_WPCG_UPLOAD_KEY'] ?? ( $_POST['upload_key'] ?? '' ) ); // phpcs:ignore
			$item = wpcg_photos_submit( $uid, (int) ( $_POST['event_id'] ?? 0 ), $files, 'true' === ( $_POST['accept_terms'] ?? '' ), $key ); // phpcs:ignore
			if ( is_wp_error( $item ) ) {
				wpcg_photos_fail( $item );
			}
			wpcg_photos_json( array( 'saved' => true, 'preview' => false, 'record_id' => (int) $item['id'], 'item' => wpcg_photos_item_out( $item ) ) );
		case 'mine':
			if ( ! $uid ) {
				wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'Sign in.' ), 401 );
			}
			wpcg_photos_reconcile();
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcg_appr_table( 'items' ) . " WHERE submitter_id = %d AND type = 'event_photo' ORDER BY id", $uid ), ARRAY_A ); // phpcs:ignore
			wpcg_photos_json( array( 'items' => array_map( 'wpcg_photos_item_out', $rows ) ) );
		case 'list':       // contract: list-event-photos (committee or the sender)
			$sid = (int) ( $_GET['submission_id'] ?? 0 ); // phpcs:ignore
			if ( ! wpcg_photos_may_see( $sid, $uid ) ) {
				wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'Not yours to see.' ), 403 );
			}
			wpcg_photos_json( array( 'items' => wpcg_photos_rows( 'item_id = %d', array( $sid ), true ) ) );
		case 'gallery':    // contract: list-gallery (published only)
			wpcg_photos_reconcile();
			wpcg_photos_json( array( 'items' => wpcg_photos_rows( "event_id = %d AND status = 'published'", array( (int) ( $_GET['event_id'] ?? 0 ) ) ) ) ); // phpcs:ignore
		case 'pending':    // committee: list-pending, with the event-photo uploads first
			if ( ! wpcg_appr_is_committee( $uid ) ) {
				wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'Committee only.' ), 403 );
			}
			$rows = $wpdb->get_results( 'SELECT * FROM ' . wpcg_appr_table( 'items' ) . " WHERE status = 'review' ORDER BY id DESC LIMIT 50", ARRAY_A ); // phpcs:ignore
			wpcg_photos_json( array( 'items' => array_map( 'wpcg_photos_item_out', $rows ) ) );
		case 'vote':       // contract: vote, through the engine's own rule
			if ( 'POST' !== $method ) {
				break;
			}
			$b    = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 65536 ), true ) ?: array();
			$item = wpcg_appr_vote( (int) ( $b['id'] ?? 0 ), $uid, (string) ( $b['vote'] ?? '' ), (string) ( $b['note'] ?? '' ) );
			if ( is_wp_error( $item ) ) {
				wpcg_photos_fail( $item );
			}
			wpcg_photos_reconcile();
			wpcg_photos_json( array( 'saved' => true, 'record_id' => (int) $item['id'], 'item' => wpcg_photos_item_out( wpcg_appr_get( (int) $item['id'] ) ) ) );
		case 'remove':     // P3 #73: committee takes one photo off the gallery, with a reason
		case 'restore':    // ... or puts it back
		case 'report':     // anyone signed in asks for it to come down
			if ( 'POST' !== $method ) {
				break;
			}
			$b   = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 65536 ), true ) ?: array();
			$pid = (int) ( $b['photo_id'] ?? 0 );
			$out = 'report' === $parts[0] ? wpcg_photos_report( $pid, $uid, (string) ( $b['reason'] ?? '' ) ) : wpcg_photos_move( $pid, $parts[0], $uid, (string) ( $b['reason'] ?? '' ) );
			if ( is_wp_error( $out ) ) {
				wpcg_photos_fail( $out );
			}
			wpcg_photos_json( array( 'saved' => true, 'photo_id' => $pid, 'status' => is_array( $out ) ? $out['status'] : 'asked' ) );
		case 'test-login': // staging only: a one-time link from `wp wpcg-photos test-login`, for the test guest only
			if ( ! function_exists( 'wpcg_appr_staging' ) || ! wpcg_appr_staging() ) {
				break;
			}
			$k = 'wpcg_photos_tl_' . hash( 'sha256', (string) ( $_GET['t'] ?? '' ) ); // phpcs:ignore
			$v = get_transient( $k );
			delete_transient( $k );
			if ( ! is_array( $v ) || ! get_user_meta( (int) $v[0], '_wpcg_photos_test_user', true ) ) {
				wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'This link has expired.' ), 403 );
			}
			wp_set_auth_cookie( (int) $v[0], false, is_ssl() );
			wp_safe_redirect( home_url( '/' . ltrim( (string) $v[1], '/' ) ) );
			exit;
		case 'thumb':      // private previews for the committee and the sender only
			$pid = (int) ( $parts[1] ?? 0 );
			$p   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . ' WHERE id = %d', $pid ), ARRAY_A ); // phpcs:ignore
			if ( ! $p || ! wpcg_photos_may_see( (int) $p['item_id'], $uid ) ) {
				wpcg_photos_json( array( 'code' => 'forbidden', 'message' => 'Not yours to see.' ), 403 );
			}
			$file = wpcg_photos_store()->preview( $p['store_key'], (string) ( $_GET['size'] ?? '' ) ); // phpcs:ignore
			if ( ! $file ) {
				wpcg_photos_json( array( 'code' => 'not_found', 'message' => 'No preview.' ), 404 );
			}
			status_header( 200 );
			header( 'Content-Type: image/jpeg' );
			header( 'Cache-Control: private, no-store, max-age=0' );   // never kept by a shared cache (AC-Q6)
			header( 'X-Content-Type-Options: nosniff' );
			readfile( $file ); // phpcs:ignore
			exit;
	}
	wpcg_photos_json( array( 'code' => 'not_found', 'message' => 'No such route.' ), 404 );
}

/** The screens: one page (kit + WPCG tokens, inlined at build) with the WordPress adapter's settings. */
function wpcg_photos_page( $screen, $event_id ) {
	$html = (string) file_get_contents( WPCG_PHOTOS_DIR . 'page.html' ); // phpcs:ignore
	$cfg  = array( 'api' => home_url( '/app/api/photos' ), 'pages' => home_url( '/app/photos' ), 'screen' => $screen, 'event' => (int) $event_id );
	$html = str_replace( '<!--WPCG_PHOTOS_CONFIG-->', '<script>window.__WP__ = ' . wp_json_encode( $cfg ) . ';</script>', $html );
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $html; // phpcs:ignore
	exit;
}

add_action(
	'init',
	static function () {
		$path = wpcg_photos_path();
		if ( preg_match( '#^/app/api/photos/(.+)$#', $path, $m ) ) {
			$GLOBALS['wpcg_photos_route'] = $m[1];
			$cb                            = static function () {
				wpcg_photos_api( $GLOBALS['wpcg_photos_route'] );
			};
		} elseif ( preg_match( '#^/app/photos/(?:e/(\d+)(/gallery)?|(committee))$#', $path, $m ) ) {
			$GLOBALS['wpcg_photos_page'] = array( ! empty( $m[3] ) ? 'committee' : ( ! empty( $m[2] ) ? 'gallery' : 'photos' ), (int) ( $m[1] ?? 0 ) );
			$cb                           = static function () {
				wpcg_photos_page( $GLOBALS['wpcg_photos_page'][0], $GLOBALS['wpcg_photos_page'][1] );
			};
		} else {
			return;
		}
		$_SERVER['REQUEST_URI'] = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . '/wpcg-photos-api';
		add_action( 'wp_loaded', $cb, 0 );
	},
	-2
);
