<?php
/**
 * Plugin Name: Private copy stubs (tests only, never deployed)
 * Description: For the private WordPress copy that event-photo tests run on. Registers a stand-in for The Events
 * Calendar's post type, answers the Drive webhook with a fake that records each call, and records mail instead of
 * sending it. Lives in tests/; tools/wp_private_copy.sh copies it into the private copy only.
 */

add_action(
	'init',
	static function () {
		if ( ! post_type_exists( 'tribe_events' ) ) {
			register_post_type( 'tribe_events', array( 'public' => true, 'label' => 'Events', 'rewrite' => array( 'slug' => 'event' ) ) );
		}
	},
	0
);

/** Every call to the photo-store webhook is recorded in option pc_drive_calls and answered like n8n does. */
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( false === strpos( (string) $url, '/webhook/wpcg-staging-photo-store' ) ) {
			return $pre;
		}
		$body  = json_decode( (string) $args['body'], true ) ?: array();
		$calls = get_option( 'pc_drive_calls', array() );
		$key   = (string) ( $args['headers']['X-WPCG-Key'] ?? '' );
		$calls[] = array( 'action' => $body['action'] ?? '', 'photo_id' => $body['photo_id'] ?? 0, 'file_id' => $body['file_id'] ?? '', 'keyed' => '' !== $key );
		update_option( 'pc_drive_calls', $calls, false );
		if ( get_option( 'pc_drive_down' ) ) {
			return array( 'response' => array( 'code' => 503, 'message' => 'down' ), 'body' => '{}', 'headers' => array(), 'cookies' => array() );
		}
		$out = 'store' === ( $body['action'] ?? '' )
			? array( 'file_id' => 'fake-' . (int) $body['photo_id'], 'size' => strlen( base64_decode( (string) $body['data_base64'] ) ), 'md5' => md5( base64_decode( (string) $body['data_base64'] ) ), 'folder' => 'pending' )
			: array( 'file_id' => (string) ( $body['file_id'] ?? '' ), 'size' => 0, 'md5' => '', 'folder' => 'approved' );
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => wp_json_encode( $out ), 'headers' => array(), 'cookies' => array() );
	},
	10,
	3
);

/** Mail is recorded in option pc_mail, never sent. */
add_filter(
	'pre_wp_mail',
	static function ( $null, $atts ) {
		$m   = get_option( 'pc_mail', array() );
		$m[] = array( 'to' => (array) $atts['to'], 'subject' => (string) $atts['subject'] );
		update_option( 'pc_mail', $m, false );
		return true;
	},
	10,
	2
);

/** Option pc_staging makes the private copy act as staging (test items, [TEST] mail); pc_live as live. */
if ( get_option( 'pc_staging' ) && ! function_exists( 'fx_staging_guard_active' ) ) {
	function fx_staging_guard_active() {
		return true;
	}
}
add_filter( 'wpcg_photos_is_live', static fn( $live ) => get_option( 'pc_live' ) ? true : $live );
