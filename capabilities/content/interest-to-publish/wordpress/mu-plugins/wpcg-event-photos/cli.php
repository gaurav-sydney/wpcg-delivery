<?php
/**
 * wp wpcg-photos status|key|setup-test|send-test|test-login|reconcile|undo   (staging tools for event photos)
 *
 * setup-test, send-test and test-login refuse to run unless the staging guard is active. test-login works only for the
 * test guest this plugin created (user meta _wpcg_photos_test_user), never for a real account.
 */

defined( 'ABSPATH' ) || exit;

class WPCG_Photos_CLI {
	private function staging_only() {
		if ( ! function_exists( 'wpcg_appr_staging' ) || ! wpcg_appr_staging() ) {
			WP_CLI::error( 'Staging only: the staging guard is not active on this site.' );
		}
	}

	/** Shows the photos, their Drive state and the last Drive error. */
	public function status() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, item_id, event_id, title, status, drive_status, attachment_id FROM ' . wpcg_photos_table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'item_id', 'event_id', 'title', 'status', 'drive_status', 'attachment_id' ) );
		WP_CLI::log( 'private store: ' . wpcg_photos_store()->root() );
		WP_CLI::log( 'drive key set: ' . ( ( function_exists( 'wpcg_appr_key' ) && wpcg_appr_key( 'photos' ) ) ? 'yes (engine key photos)' : ( get_option( 'wpcg_photos_n8n_key' ) ? 'yes (plugin option)' : 'no' ) ) . '; last drive error: ' . (string) get_option( 'wpcg_photos_drive_last_error', '-' ) );
	}

	/**
	 * Makes the n8n webhook key here (32 random bytes, hex) if none is set, keeps it in WordPress only, and prints only
	 * the SHA-256 of the header value, for n8n to check against.
	 *
	 * [--rotate]
	 * : Replace an existing key.
	 */
	public function key( $args, $assoc ) {
		$key = (string) get_option( 'wpcg_photos_n8n_key', '' );
		if ( ! $key || ! empty( $assoc['rotate'] ) ) {
			$key = bin2hex( random_bytes( 32 ) );
			update_option( 'wpcg_photos_n8n_key', $key, false );
		}
		WP_CLI::log( 'sha256(X-WPCG-Key): ' . hash( 'sha256', $key ) );
	}

	/**
	 * Makes a [TEST] event (open for photos) and a free test guest (no paid plan). Prints their ids.
	 *
	 * @subcommand setup-test
	 */
	public function setup_test() {
		$this->staging_only();
		$ev = (int) get_option( 'wpcg_photos_test_event' );
		if ( ! $ev || ! get_post( $ev ) ) {
			if ( ! function_exists( 'tribe_create_event' ) ) {
				WP_CLI::error( 'The Events Calendar is not active.' );
			}
			$ev = (int) tribe_create_event(
				array(
					'post_title'       => '[TEST] Carols by the bay',
					'post_content'     => 'A staging test event for event photos (#39). Not a real event.',
					'post_status'      => 'publish',
					'EventStartDate'   => '2026-12-20',
					'EventEndDate'     => '2026-12-20',
					'EventStartHour'   => '06',
					'EventStartMinute' => '30',
					'EventStartMeridian' => 'pm',
					'EventEndHour'     => '08',
					'EventEndMinute'   => '30',
					'EventEndMeridian' => 'pm',
				)
			);
			update_option( 'wpcg_photos_test_event', $ev, false );
		}
		$closed = (int) get_option( 'wpcg_photos_test_event_closed' );
		if ( ! $closed || ! get_post( $closed ) ) {
			$closed = (int) tribe_create_event(
				array(
					'post_title'     => '[TEST] Spring fair (photos closed)',
					'post_content'   => 'A staging test event more than 7 days past (#39). Not a real event.',
					'post_status'    => 'publish',
					'EventStartDate' => '2026-10-10',
					'EventEndDate'   => '2026-10-10',
					'EventAllDay'    => 'yes',
				)
			);
			update_option( 'wpcg_photos_test_event_closed', $closed, false );
		}
		$u = get_user_by( 'login', 'wpcg-photo-guest' );
		if ( ! $u ) {
			$id = wp_insert_user(
				array(
					'user_login'   => 'wpcg-photo-guest',
					'user_email'   => 'wpcg-photo-guest@example.invalid',
					'user_pass'    => wp_generate_password( 32 ),
					'display_name' => 'Sam (test guest)',
					'first_name'   => 'Sam',
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id->get_error_message() );
			}
			update_user_meta( $id, '_wpcg_photos_test_user', 1 );
			$u = get_user_by( 'id', $id );
		}
		WP_CLI::success( "test event {$ev} (open), test event {$closed} (closed), test guest {$u->ID} (free account)" );
	}

	/**
	 * Sends test photos as a user through the same code path as the app (files are generated, no real people).
	 *
	 * --as=<id>
	 * --event=<id>
	 * [--count=<n>]
	 * [--no-terms]
	 */
	public function send_test( $args, $assoc ) {
		$this->staging_only();
		$n     = max( 1, (int) ( $assoc['count'] ?? 3 ) );
		$files = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$tmp = wp_tempnam( 'wpcg-photo' );
			$img = imagecreatetruecolor( 1200, 900 );
			$top = array( array( 27, 42, 74 ), array( 42, 27, 61 ), array( 15, 58, 58 ), array( 58, 36, 16 ) )[ $i % 4 ];
			for ( $y = 0; $y < 900; $y++ ) {
				$c = imagecolorallocate( $img, min( 255, $top[0] + (int) ( $y / 12 ) ), min( 255, $top[1] + (int) ( $y / 14 ) ), min( 255, $top[2] + (int) ( $y / 8 ) ) );
				imageline( $img, 0, $y, 1199, $y, $c );
			}
			$gold = imagecolorallocate( $img, 255, 233, 168 );
			mt_srand( $i * 7 );
			for ( $k = 0; $k < 60; $k++ ) {
				imagefilledellipse( $img, mt_rand( 0, 1199 ), mt_rand( 0, 540 ), $s = mt_rand( 4, 16 ), $s, $gold );
			}
			$ink = imagecolorallocate( $img, 11, 15, 30 );
			for ( $x = 60 + $i * 9; $x < 1200; $x += 150 ) {
				imagefilledellipse( $img, $x, 680, 70, 70, $ink );
				imagefilledrectangle( $img, $x - 45, 720, $x + 45, 899, $ink );
			}
			imagejpeg( $img, $tmp, 85 );
			imagedestroy( $img );
			$files[] = array( 'name' => "test-photo-{$i}.jpg", 'type' => 'image/jpeg', 'size' => filesize( $tmp ), 'tmp_name' => $tmp );
		}
		$item = wpcg_photos_submit( (int) $assoc['as'], (int) $assoc['event'], $files, (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'terms', true ) ); // WP-CLI turns --no-terms into terms=false
		if ( is_wp_error( $item ) ) {
			WP_CLI::error( $item->get_error_code() . ': ' . $item->get_error_message() );
		}
		WP_CLI::success( "item {$item['id']} in {$item['status']}: {$item['title']}" );
	}

	/**
	 * Prints a one-time sign-in link (10 minutes) for the test guest, for screenshots on staging. Refused for any user
	 * this plugin did not create.
	 *
	 * --as=<id>
	 * [--to=<path>]
	 *
	 * @subcommand test-login
	 */
	public function test_login( $args, $assoc ) {
		$this->staging_only();
		$uid = (int) $assoc['as'];
		if ( ! get_user_meta( $uid, '_wpcg_photos_test_user', true ) ) {
			WP_CLI::error( 'Only the test guest made by setup-test can get a test sign-in link.' );
		}
		$token = wp_generate_password( 40, false );
		set_transient( 'wpcg_photos_tl_' . hash( 'sha256', $token ), array( $uid, (string) ( $assoc['to'] ?? '/app/photos/committee' ) ), 10 * MINUTE_IN_SECONDS );
		WP_CLI::log( home_url( '/app/api/photos/test-login?t=' . $token ) );
	}

	/** Runs the gallery-publish job now. */
	public function reconcile() {
		WP_CLI::success( wpcg_photos_reconcile() . ' photo(s) handled' );
	}

	/**
	 * Removes everything this plugin made: its table, options, test events and guest, web copies, the private store,
	 * and its submissions in the approvals tables. Drive files are left as they are (deleting them needs Gaurav's word).
	 *
	 * [--yes]
	 */
	public function undo( $args, $assoc ) {
		global $wpdb;
		WP_CLI::confirm( 'Remove event photos data from this site?', $assoc );
		foreach ( $wpdb->get_col( 'SELECT attachment_id FROM ' . wpcg_photos_table() . ' WHERE attachment_id > 0' ) as $a ) { // phpcs:ignore
			wp_delete_attachment( (int) $a, true );
		}
		$ids = $wpdb->get_col( 'SELECT id FROM ' . wpcg_appr_table( 'items' ) . " WHERE type = 'event_photo'" ); // phpcs:ignore
		foreach ( $ids as $id ) {
			foreach ( array( 'votes', 'log' ) as $t ) {
				$wpdb->delete( wpcg_appr_table( $t ), array( 'item_id' => (int) $id ) );
			}
			$wpdb->delete( wpcg_appr_table( 'items' ), array( 'id' => (int) $id ) );
		}
		$wpdb->query( 'DROP TABLE IF EXISTS ' . wpcg_photos_table() ); // phpcs:ignore
		foreach ( array( 'wpcg_photos_test_event', 'wpcg_photos_test_event_closed' ) as $o ) {
			if ( get_option( $o ) ) {
				wp_delete_post( (int) get_option( $o ), true );
			}
		}
		$u = get_user_by( 'login', 'wpcg-photo-guest' );
		if ( $u && get_user_meta( $u->ID, '_wpcg_photos_test_user', true ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $u->ID );
		}
		$root = wpcg_photos_store()->root();
		if ( $root && false !== strpos( $root, 'wpcg-private/event-photos' ) && is_dir( $root ) ) {
			WP_CLI::launch( 'rm -rf ' . escapeshellarg( $root ) );
		}
		foreach ( array( 'wpcg_photos_db', 'wpcg_photos_test_event', 'wpcg_photos_test_event_closed', 'wpcg_photos_drive_last_error', 'wpcg_photos_n8n_key', 'wpcg_photos_n8n_url', 'wpcg_photos_private_root' ) as $o ) {
			delete_option( $o );
		}
		wp_clear_scheduled_hook( 'wpcg_photos_reconcile' );
		WP_CLI::success( 'Event photos removed. Drive files, if any, are untouched.' );
	}
}
WP_CLI::add_command( 'wpcg-photos', 'WPCG_Photos_CLI' );
