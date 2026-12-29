<?php
/**
 * The app's endpoints, under /app/api/approvals/ on the same address as the app, so the site's own sign-in cookie
 * carries over (plan section 5). Runs before the app plugin's own /app/api/ router.
 *
 * GET  session        who is signed in, member plan, committee, the types they can send, a nonce for POSTs
 * POST submit         multipart: data = JSON {type, fields, source}, file = optional upload
 * GET  mine           the signed-in member's own submissions
 * GET  pending        committee: items in review and the latest decided
 * GET  item?id=       committee, or the item's own submitter
 * POST vote           committee: {id, vote: approve|reject, note}
 * POST link-push      {endpoint}: links this phone's app alerts to the signed-in account
 * POST agent          {type, text, fields}: fills answers for the member (agent.php)
 */

defined( 'ABSPATH' ) || exit;

function wpcg_appr_json( $data, $status = 200 ) {
	status_header( $status );
	nocache_headers();
	header( 'Cache-Control: no-store, max-age=0' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex' );
	echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}

function wpcg_appr_error( WP_Error $e ) {
	$d = (array) $e->get_error_data();
	wpcg_appr_json( array_filter( array( 'error' => $e->get_error_message(), 'fields' => $d['fields'] ?? null ) ), (int) ( $d['status'] ?? 400 ) );
}

/** The request path below the site's home path when it is /app/api/approvals/<x>; '' otherwise. */
function wpcg_appr_route_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$base = '/' . trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '/' !== $base && 0 === strpos( $path, $base ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	return preg_match( '#^/app/api/approvals/([a-z-]+)/?$#', $path, $m ) ? $m[1] : '';
}

function wpcg_appr_same_origin() {
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
	$home   = wp_parse_url( home_url( '/' ) );
	return '' === $origin || strtolower( $origin ) === strtolower( $home['scheme'] . '://' . $home['host'] );
}

function wpcg_appr_join_plans() {
	$out = array();
	foreach ( wpcg_appr_config( 'members.plans' ) as $id => $plan ) {
		$url = function_exists( 'ppress_plan_checkout_url' ) ? (string) ppress_plan_checkout_url( (int) $id ) : '';
		$out[] = array( 'id' => (int) $id, 'label' => $plan['label'], 'price' => $plan['price'], 'url' => $url ?: home_url( '/join-wpcg/' ) );
	}
	return $out;
}

/** Types as the app draws them: label, blurb, fields (no internal settings). */
function wpcg_appr_types_for( $user_id ) {
	$out = array();
	foreach ( wpcg_appr_types() as $key => $t ) {
		if ( ! wpcg_appr_can_submit( $user_id, $key ) ) {
			continue;
		}
		// Whose offer it is, is asked of the committee only: a member's own form is about the member (AC-A20).
		$fields = wpcg_appr_is_committee( $user_id ) ? $t['fields'] : array_values( array_filter( $t['fields'], static function ( $f ) { return empty( $f['for_others'] ); } ) );
		$out[]  = array( 'id' => $key, 'label' => $t['label'], 'blurb' => $t['blurb'], 'fields' => $fields );
	}
	return $out;
}

function wpcg_appr_body() {
	$raw  = (string) file_get_contents( 'php://input', false, null, 0, 65536 );
	$data = json_decode( $raw, true );
	return is_array( $data ) ? $data : array();
}

/** Stores an upload privately enough for a trial: an attachment of the draft, checked type and size. */
function wpcg_appr_take_file( $user_id ) {
	if ( empty( $_FILES['file'] ) || UPLOAD_ERR_NO_FILE === (int) ( $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
		return 0;
	}
	$file = $_FILES['file']; // phpcs:ignore
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'file', 'The file did not upload. Try a smaller one.', array( 'status' => 400 ) );
	}
	$max = (int) wpcg_appr_config( 'members.file_mb' ) * MB_IN_BYTES;
	if ( (int) $file['size'] > $max ) {
		return new WP_Error( 'file', 'Files can be up to ' . wpcg_appr_config( 'members.file_mb' ) . ' MB.', array( 'status' => 400 ) );
	}
	$allowed = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
		'gif'      => 'image/gif',
		'pdf'      => 'application/pdf',
		'doc'      => 'application/msword',
		'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'txt'      => 'text/plain',
	);
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed );
	if ( empty( $check['type'] ) ) {
		return new WP_Error( 'file', 'Send a picture, a PDF, a Word file or a text file.', array( 'status' => 400 ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload( 'file', 0, array( 'post_author' => (int) $user_id ), array( 'test_form' => false, 'mimes' => $allowed ) );
	return is_wp_error( $id ) ? new WP_Error( 'file', 'The file could not be stored.', array( 'status' => 400 ) ) : (int) $id;
}

function wpcg_appr_route( $route ) {
	wpcg_appr_install();
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	$uid    = get_current_user_id();
	if ( 'POST' === $method ) {
		$nonce = isset( $_SERVER['HTTP_X_WPCG_NONCE'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_WPCG_NONCE'] ) : '';
		if ( ! wpcg_appr_same_origin() || ! $uid || ! wp_verify_nonce( $nonce, 'wpcg_appr' ) ) {
			wpcg_appr_json( array( 'error' => 'Please sign in again.' ), 403 );
		}
	}
	// Another file or plugin can answer its own route here: a callable that ends in wpcg_appr_json().
	$own = apply_filters( 'wpcg_appr_api_routes', array() );
	if ( isset( $own[ $route ] ) && is_callable( $own[ $route ] ) ) {
		call_user_func( $own[ $route ], $method, $uid );
	}
	if ( in_array( $route, array( 'submit', 'mine', 'agent' ), true ) && ! wpcg_appr_door( 'members' ) ) {
		wpcg_appr_json( array( 'error' => 'Not found.' ), 404 );
	}
	switch ( $route ) {
		case 'session':
			$u = $uid ? wp_get_current_user() : null;
			wpcg_appr_json(
				array(
					'signedIn'  => (bool) $uid,
					'name'      => $u ? ( $u->first_name ?: $u->display_name ) : '',
					'committee' => $uid ? wpcg_appr_is_committee( $uid ) : false,
					'member'    => $uid ? wpcg_appr_member_plan( $uid ) : null,
					'types'     => $uid && wpcg_appr_door( 'members' ) ? wpcg_appr_types_for( $uid ) : array(),
					'nonce'     => $uid ? wp_create_nonce( 'wpcg_appr' ) : '',
					'loginUrl'  => wp_login_url( wpcg_appr_app_url( 'submit' ) ),
					'loginCommitteeUrl' => wp_login_url( wpcg_appr_app_url( 'approvals' ) ),
					'open'      => wpcg_appr_door( 'members' ) && 'members' === wpcg_appr_config( 'members.who' ),
					'plans'     => wpcg_appr_door( 'members' ) && 'members' === wpcg_appr_config( 'members.who' ) ? wpcg_appr_join_plans() : array(),
					'fileMaxMb' => (int) wpcg_appr_config( 'members.file_mb' ),
					'agent'     => wpcg_appr_door( 'members' ) && wpcg_appr_agent_available(),
					'staging'   => wpcg_appr_config( 'test.marked' ),
				)
			);
		case 'submit':
			if ( 'POST' !== $method ) {
				break;
			}
			$data = isset( $_POST['data'] ) ? json_decode( (string) wp_unslash( $_POST['data'] ), true ) : wpcg_appr_body(); // phpcs:ignore
			$type = (string) ( $data['type'] ?? '' );
			if ( ! wpcg_appr_can_submit( $uid, $type ) ) {
				wpcg_appr_json( array( 'error' => 'Only paid WPCG members can submit. Join to submit.' ), 403 );
			}
			$file = wpcg_appr_take_file( $uid );
			if ( is_wp_error( $file ) ) {
				wpcg_appr_error( $file );
			}
			$item = wpcg_appr_submit( $uid, $type, (array) ( $data['fields'] ?? array() ), array( 'source' => 'agent' === ( $data['source'] ?? '' ) ? 'agent' : 'form', 'file_id' => $file, 'is_test' => ! empty( $data['test'] ) && wpcg_appr_config( 'test.marked' ) ) );
			if ( is_wp_error( $item ) ) {
				if ( $file ) {
					wp_delete_attachment( $file, true );
				}
				wpcg_appr_error( $item );
			}
			wpcg_appr_json( array( 'ok' => true, 'item' => wpcg_appr_public( $item, $uid ) ) );
		case 'mine':
			if ( ! $uid ) {
				wpcg_appr_json( array( 'error' => 'Please sign in.' ), 401 );
			}
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcg_appr_table( 'items' ) . ' WHERE submitter_id = %d ORDER BY id DESC LIMIT 30', $uid ), ARRAY_A ); // phpcs:ignore
			$out  = array();
			foreach ( (array) $rows as $r ) {
				$p     = wpcg_appr_public( $r );
				$out[] = array_intersect_key( $p, array_flip( array( 'id', 'typeLabel', 'title', 'status', 'submitted', 'decided', 'link', 'test', 'held' ) ) );
			}
			wpcg_appr_json( array( 'items' => $out ) );
		case 'pending':
			if ( ! $uid || ! wpcg_appr_is_committee( $uid ) ) {
				wpcg_appr_json( array( 'error' => 'Committee members only.' ), $uid ? 403 : 401 );
			}
			global $wpdb;
			$t       = wpcg_appr_table( 'items' );
			$review  = $wpdb->get_results( "SELECT * FROM {$t} WHERE status = 'review' ORDER BY id ASC LIMIT 50", ARRAY_A ); // phpcs:ignore
			$decided = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('approved','rejected','taken_down') ORDER BY decided_at DESC LIMIT 20", ARRAY_A ); // phpcs:ignore
			$map     = static function ( $r ) use ( $uid ) {
				return wpcg_appr_public( $r, $uid );
			};
			wpcg_appr_json( array( 'review' => array_map( $map, (array) $review ), 'decided' => array_map( $map, (array) $decided ) ) );
		case 'item':
			$item = wpcg_appr_get( (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore
			if ( ! $uid ) {
				wpcg_appr_json( array( 'error' => 'Please sign in.' ), 401 );
			}
			if ( ! $item || ( ! wpcg_appr_is_committee( $uid ) && (int) $item['submitter_id'] !== $uid ) ) {
				wpcg_appr_json( array( 'error' => 'Not found.' ), 404 );
			}
			wpcg_appr_json( array( 'item' => wpcg_appr_public( $item, $uid ) ) );
		case 'vote':
			if ( 'POST' !== $method ) {
				break;
			}
			$b    = wpcg_appr_body();
			$item = wpcg_appr_vote( (int) ( $b['id'] ?? 0 ), $uid, (string) ( $b['vote'] ?? '' ), (string) ( $b['note'] ?? '' ) );
			if ( is_wp_error( $item ) ) {
				wpcg_appr_error( $item );
			}
			wpcg_appr_json( array( 'ok' => true, 'item' => wpcg_appr_public( $item, $uid ) ) );
		case 'link-push':
			if ( 'POST' !== $method ) {
				break;
			}
			$b   = wpcg_appr_body();
			$end = (string) ( $b['endpoint'] ?? '' );
			global $wpdb;
			$hash = sha1( $end );
			if ( ! function_exists( 'wpcg_notice_push_table' ) || ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . wpcg_notice_push_table() . ' WHERE endpoint_hash = %s', $hash ) ) ) { // phpcs:ignore
				wpcg_appr_json( array( 'error' => 'Turn on alerts for this phone first.' ), 404 );
			}
			$wpdb->replace( wpcg_appr_table( 'push' ), array( 'endpoint_hash' => $hash, 'user_id' => $uid, 'linked_at' => current_time( 'mysql' ) ) );
			wpcg_appr_json( array( 'ok' => true, 'sent' => (bool) wpcg_appr_push_hello( $hash ) ) );
		case 'agent':
			if ( 'POST' !== $method ) {
				break;
			}
			wpcg_appr_json( wpcg_appr_agent_fill( $uid, wpcg_appr_body() ) );
	}
	wpcg_appr_json( array( 'error' => 'Not found.' ), 'POST' === $method || 'GET' === $method ? 404 : 405 );
}

// Claimed before the app plugin's own /app/api/ router (init, priority 0) answers 404, but run at wp_loaded, once
// every post type and taxonomy (events, listings, offers) is registered. The address is set aside meanwhile so
// nothing else on init treats this request as the app.
add_action(
	'init',
	static function () {
		$route = wpcg_appr_route_path();
		if ( '' === $route ) {
			return;
		}
		$GLOBALS['wpcg_appr_route'] = $route;
		$_SERVER['REQUEST_URI']     = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . '/wpcg-approvals-api';
		add_action(
			'wp_loaded',
			static function () {
				wpcg_appr_route( $GLOBALS['wpcg_appr_route'] );
			},
			0
		);
	},
	-1
);
