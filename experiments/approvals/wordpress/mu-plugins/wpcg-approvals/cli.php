<?php
/**
 * WP-CLI: wp wpcg-appr <config|private|approvers|status|key|setup-test|seed-test|vote|undo>
 *
 * setup-test and seed-test refuse to run unless test.tools is on, so test members and test items never appear on the live site.
 */

defined( 'ABSPATH' ) || exit;

class WPCG_Appr_CLI {

	private function test_tools() {
		if ( ! wpcg_appr_config( 'test.tools' ) ) {
			WP_CLI::error( 'Test tools are off on this site (test.tools).' );
		}
	}

	private function user( $id ) {
		$u = get_userdata( (int) $id );
		if ( ! $u ) {
			WP_CLI::error( "No user {$id}." );
		}
		return $u;
	}

	/**
	 * Shows the committee, the rule, member plans of given users and the items.
	 *
	 * [--users=<ids>]
	 * : Comma separated user ids to show the plan for.
	 */
	public function status( $args, $assoc ) {
		wpcg_appr_install();
		$c = wpcg_appr_committee_ids();
		WP_CLI::log( 'Can vote: accounts ' . ( $c ? implode( ',', $c ) : '(none)' ) . '. ' . wpcg_appr_rule_says( wpcg_appr_config( 'voting.rule' ), wpcg_appr_config( 'voting.number' ), count( $c ) ) );
		foreach ( array_filter( explode( ',', (string) ( $assoc['users'] ?? '' ) ) ) as $uid ) {
			$p = wpcg_appr_member_plan( (int) $uid );
			WP_CLI::log( "User {$uid}: " . ( $p ? 'member, ' . $p['label'] : 'not a paid member' ) . ( wpcg_appr_is_committee( (int) $uid ) ? ', committee' : '' ) );
		}
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, type, status, is_test, submitter_id, post_id, title FROM ' . wpcg_appr_table( 'items' ) . ' ORDER BY id', ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			list( $a, $rj ) = wpcg_appr_counts( $r['id'] );
			$r['votes']     = "{$a}/{$rj}";
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'type', 'status', 'votes', 'is_test', 'submitter_id', 'post_id', 'title' ) );
		$u = wpcg_appr_ai_usage();
		WP_CLI::log( sprintf( 'Helper this month: %d model calls, $%.4f, %d rules fallbacks; key %s.', $u['calls'], $u['usd'], $u['fallbacks'], '' === wpcg_appr_ai_settings()['key'] ? 'not set' : 'set' ) );
	}

	/**
	 * Staging test setup: one committee member, and a free test membership for one submitter. Records what it made
	 * so undo removes exactly that.
	 *
	 * --committee=<id>
	 * : The only committee member.
	 *
	 * [--member=<id>]
	 * : Gets a free staging-only test membership (no payment).
	 *
	 * [--plan=<plan_id>]
	 * : ProfilePress plan for the test membership. Default 2 (Local Business).
	 *
	 * @subcommand setup-test
	 */
	public function setup_test( $args, $assoc ) {
		$this->test_tools();
		wpcg_appr_install();
		$made = get_option( 'wpcg_appr_test_setup', array() );
		$made = is_array( $made ) ? $made : array();
		$cid  = (int) $assoc['committee'];
		$cu   = $this->user( $cid );
		foreach ( wpcg_appr_committee_ids() as $other ) {
			if ( $other !== $cid ) {
				WP_CLI::error( "User {$other} already holds the committee role; refusing so the test committee stays one person." );
			}
		}
		if ( ! in_array( WPCG_APPR_ROLE, (array) $cu->roles, true ) ) {
			$cu->add_role( WPCG_APPR_ROLE );
			$made['committee'] = $cid;
		}
		WP_CLI::log( "Committee: user {$cid} only." );

		if ( ! empty( $assoc['member'] ) ) {
			global $wpdb;
			$mid  = (int) $assoc['member'];
			$plan = (int) ( $assoc['plan'] ?? 2 );
			$this->user( $mid );
			if ( wpcg_appr_member_plan( $mid ) ) {
				WP_CLI::log( "User {$mid} is already a member; no test membership made." );
			} else {
				$ct  = $wpdb->prefix . 'ppress_customers';
				$st  = $wpdb->prefix . 'ppress_subscriptions';
				$now = current_time( 'mysql', true );
				$cus = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ct} WHERE user_id = %d", $mid ) ); // phpcs:ignore
				if ( ! $cus ) {
					$wpdb->insert( $ct, array( 'user_id' => $mid, 'private_note' => 'WPCG approvals STAGING TEST customer, no payment', 'total_spend' => 0, 'purchase_count' => 0, 'date_created' => $now ) );
					$cus                = (int) $wpdb->insert_id;
					$made['customer_id'] = $cus;
				}
				$wpdb->insert(
					$st,
					array(
						'parent_order_id'    => 0,
						'plan_id'            => $plan,
						'customer_id'        => $cus,
						'billing_frequency'  => 'lifetime',
						'initial_amount'     => '0',
						'initial_tax_rate'   => '0',
						'initial_tax'        => '0',
						'recurring_amount'   => '0',
						'recurring_tax_rate' => '0',
						'recurring_tax'      => '0',
						'total_payments'     => 0,
						'trial_period'       => 'disabled',
						'profile_id'         => '',
						'status'             => 'active',
						'notes'              => 'WPCG approvals STAGING TEST membership, no payment. Remove with: wp wpcg-appr undo',
						'created_date'       => $now,
						'expiration_date'    => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ),
					)
				);
				$made['subscription_id'] = (int) $wpdb->insert_id;
				$made['member']          = $mid;
				$p                       = wpcg_appr_member_plan( $mid );
				WP_CLI::log( "Test membership for user {$mid}: " . ( $p ? $p['label'] : 'NOT RECOGNISED, check ProfilePress' ) );
			}
		}
		update_option( 'wpcg_appr_test_setup', $made, false );
		WP_CLI::success( 'Test setup recorded: ' . wp_json_encode( $made ) );
	}

	/**
	 * Sends one [TEST] item of every type through the real submit path (mail and push included).
	 *
	 * --as=<id>
	 * : The paid member who submits the member types.
	 *
	 * --committee=<id>
	 * : The committee member who raises the proposal.
	 *
	 * [--types=<types>]
	 * : Comma separated types. Default all.
	 *
	 * @subcommand seed-test
	 */
	public function seed_test( $args, $assoc ) {
		$this->test_tools();
		$sub   = (int) $assoc['as'];
		$com   = (int) $assoc['committee'];
		$day   = static function ( $n, $time = '' ) {
			$d = gmdate( 'Y-m-d', current_time( 'timestamp' ) + $n * DAY_IN_SECONDS );
			return $time ? $d . 'T' . $time : $d;
		};
		$items = array(
			'whats_on'   => array( 'title' => 'Foreshore picnic and kite afternoon', 'start' => $day( 14, '14:00' ), 'end' => $day( 14, '17:00' ), 'venue' => 'Wentworth Point foreshore park', 'description' => 'A relaxed picnic for neighbours. Bring a rug and a kite. This is a staging test item and will not be published on the live site.', 'organiser' => 'WPCG test submitter', 'link' => 'https://example.org/wpcg-test-event' ),
			'class'      => array( 'title' => 'Beginner sketching class', 'start' => $day( 21, '10:00' ), 'end' => $day( 21, '11:30' ), 'venue' => 'Wentworth Point library meeting room', 'description' => 'Four weekly sessions for adults who have never drawn. Materials provided. Staging test item.', 'organiser' => 'WPCG test submitter', 'cost' => '$10 a session' ),
			'guest_post' => array( 'title' => 'Five quiet walks around the peninsula', 'body' => "A short guest article listing five easy walks.\n\nThis is a staging test item. It goes live on staging only if the committee approves it.", 'author_line' => 'A Wentworth Point resident (test)', 'publish_on' => $day( 3 ) ),
			'listing'    => array( 'title' => 'Peninsula Bike Repairs (test)', 'category' => 'Bike repair', 'description' => 'Mobile bike servicing for local families. Staging test listing.', 'address' => 'Wentworth Point', 'website' => 'https://example.org/wpcg-test-business' ),
			'deal'       => array( 'business' => 'Peninsula Bike Repairs (test)', 'title' => 'Member service discount', 'discount' => '15% off', 'details' => 'Fifteen percent off a standard bike service for WPCG members. Staging test deal.', 'claim' => 'Show your WPCG membership in the app when you book.', 'starts' => $day( 1 ), 'ends' => $day( 60 ) ),
			'eoi'        => array( 'role' => 'Guest Author', 'title' => 'Test volunteer', 'why' => 'I would like to write occasional local stories. Staging test item: approving it gives no role.', 'experience' => 'Writes a neighbourhood newsletter.' ),
			'proposal'   => array( 'title' => 'Buy two event gazebos', 'motion' => 'That WPCG buys two 3x3 metre gazebos for community events. Staging test proposal: nothing is bought.', 'cost' => 'About $400' ),
		);
		$want = array_filter( explode( ',', (string) ( $assoc['types'] ?? '' ) ) ) ?: array_keys( $items );
		foreach ( $want as $type ) {
			if ( ! isset( $items[ $type ] ) ) {
				WP_CLI::warning( "Skipped unknown type {$type}." );
				continue;
			}
			$who = 'proposal' === $type ? $com : $sub;
			$res = wpcg_appr_submit( $who, $type, $items[ $type ], array( 'source' => 'seed', 'is_test' => true ) );
			if ( is_wp_error( $res ) ) {
				WP_CLI::warning( "{$type}: " . $res->get_error_message() . ' ' . wp_json_encode( $res->get_error_data() ) );
				continue;
			}
			WP_CLI::log( "{$type}: item {$res['id']}, draft post {$res['post_id']}" );
		}
		WP_CLI::success( 'Seeded.' );
	}

	/**
	 * Makes a named key on this server if there is none, and prints only its fingerprint (SHA-256 of the exact header
	 * value), which is what the other side needs. The key itself is never printed.
	 *
	 * <name>
	 * : For example booking or photos.
	 */
	public function key( $args ) {
		$name = sanitize_key( $args[0] );
		wpcg_appr_key( $name, true );
		WP_CLI::log( wpcg_appr_key_fingerprint( $name ) );
	}

	/**
	 * Shows the settings this site runs on, and what is wrong with them. A private value is only ever "there" or "not there".
	 * Ends with an error when something is wrong, so a deploy can put the old version back.
	 */
	public function config() {
		foreach ( wpcg_appr_config_file() ?? array() as $name => $v ) {
			$there = array();
			foreach ( in_array( wpcg_appr_schema()[ $name ]['type'] ?? '', array( 'private', 'privates' ), true ) ? array_filter( (array) $v ) : array() as $p ) {
				$there[] = $p . ( '' === wpcg_appr_private( $p ) ? ' (not there)' : ' (there)' );
			}
			WP_CLI::log( $name . ' = ' . ( $there ? implode( ', ', $there ) : wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
		}
		$wrong = wpcg_appr_config_state();
		if ( $wrong ) {
			WP_CLI::error( implode( "\n", $wrong ) );
		}
		wpcg_appr_config_noted();
		WP_CLI::success( 'The settings are right for this site.' );
	}

	/**
	 * Keeps the value behind a name such as @president on this server. The value is read from standard input, so it is in no
	 * command history, and it is never printed.
	 *
	 * <name>
	 * : The name in the file, without the @.
	 */
	public function private( $args ) {
		$name = ltrim( (string) $args[0], '@' );
		$v    = trim( (string) stream_get_contents( STDIN ) );
		if ( ! preg_match( '/^[a-z][a-z0-9_]{1,40}$/', $name ) || '' === $v || strlen( $v ) > 300 ) {
			WP_CLI::error( 'Give a name from the file, and its value on standard input.' );
		}
		$all          = (array) get_option( 'wpcg_appr_private', array() );
		$all[ $name ] = $v;
		update_option( 'wpcg_appr_private', $all, false );
		wpcg_appr_log( 0, 'config', "the value of @{$name} was set on the server" );
		WP_CLI::success( "@{$name} is kept on this server." );
	}

	/**
	 * Who can vote, as account numbers. Reads the committee sheet only when asked to.
	 *
	 * [--look]
	 * : Read the sheet and say who it would give the vote to. Changes nothing, whatever approvers.from says.
	 *
	 * [--now]
	 * : Read the sheet and use it now, instead of within the hour.
	 */
	public function approvers( $args, $assoc ) {
		if ( ! empty( $assoc['look'] ) ) {
			$read = wpcg_appr_sheet_ask();
			$got  = wpcg_appr_sheet_match( $read );
			WP_CLI::log( '' === $read['why'] ? 'Rows that may vote: ' . count( $read['emails'] ) . '. Accounts: ' . ( implode( ', ', array_keys( $got['ids'] ) ) ?: 'none' ) . ". No account here: {$got['no_account']}. Not marked by an administrator: {$got['not_marked']}. No address on the sheet: {$read['no_email']}." : 'Not usable: ' . $read['why'] . ( $read['no_email'] ? " ({$read['no_email']} without an address)" : '' ) . '.' );
			return;
		}
		if ( ! empty( $assoc['now'] ) ) {
			if ( 'sheet' !== wpcg_appr_config( 'approvers.from' ) ) {
				WP_CLI::error( 'This site does not take its approvers from the sheet (approvers.from).' );
			}
			$why = wpcg_appr_people_refresh();
			WP_CLI::log( '' === $why ? 'The sheet is in use.' : "Not used: {$why}. The last good list stays." );
		}
		$c = wpcg_appr_committee_ids();
		WP_CLI::log( 'From: ' . wpcg_appr_config( 'approvers.from' ) . '. Can vote: accounts ' . ( implode( ', ', $c ) ?: 'none' ) . '. ' . wpcg_appr_rule_says( wpcg_appr_config( 'voting.rule' ), wpcg_appr_config( 'voting.number' ), count( $c ) ) );
	}

	/**
	 * Casts a vote as a committee member (for tests; members vote in the app).
	 *
	 * <item>
	 * : Item id.
	 *
	 * <vote>
	 * : approve or reject.
	 *
	 * --as=<id>
	 * : Committee member.
	 */
	public function vote( $args, $assoc ) {
		$res = wpcg_appr_vote( (int) $args[0], (int) $assoc['as'], $args[1], 'CLI test vote' );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_message() );
		}
		WP_CLI::success( "Item {$res['id']} is {$res['status']}. {$res['outcome']}" );
	}

	/**
	 * Removes everything the approvals trial added: test items and their posts and files, the tables, settings, the
	 * wpDataTables view, the committee role and the staging test membership. Leave the plugin files to delete by hand.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 */
	public function undo( $args, $assoc ) {
		WP_CLI::confirm( 'Remove the approvals trial data from this site?', $assoc );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . wpcg_appr_table( 'offers' ) ); // phpcs:ignore
		foreach ( array( 'wpcg_offer_db', 'wpcg_offer_sponsors', 'wpcg_offer_booking', 'wpcg_offer_intake_keys', 'wpcg_appr_private', 'wpcg_appr_people', 'wpcg_appr_config_seen' ) as $opt ) {
			delete_option( $opt );
		}
		$posts = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wpcg_appr_test'" ); // phpcs:ignore
		$it    = wpcg_appr_table( 'items' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $it ) ) === $it ) {
			foreach ( $wpdb->get_results( "SELECT post_id, file_id FROM {$it} WHERE is_test = 1", ARRAY_A ) as $r ) { // phpcs:ignore
				$posts[] = $r['post_id'];
				if ( $r['file_id'] ) {
					wp_delete_attachment( (int) $r['file_id'], true );
				}
			}
		}
		foreach ( array_unique( array_filter( array_map( 'intval', $posts ) ) ) as $pid ) {
			wp_delete_post( $pid, true );
		}
		WP_CLI::log( 'Deleted test posts: ' . count( array_unique( array_filter( $posts ) ) ) );
		$made = get_option( 'wpcg_appr_test_setup', array() );
		if ( ! empty( $made['subscription_id'] ) ) {
			$wpdb->delete( $wpdb->prefix . 'ppress_subscriptions', array( 'id' => (int) $made['subscription_id'] ) );
		}
		if ( ! empty( $made['customer_id'] ) ) {
			$wpdb->delete( $wpdb->prefix . 'ppress_customers', array( 'id' => (int) $made['customer_id'] ) );
		}
		foreach ( get_users( array( 'role' => WPCG_APPR_ROLE ) ) as $u ) {
			$u->remove_role( WPCG_APPR_ROLE );
		}
		remove_role( WPCG_APPR_ROLE );
		$meta = $wpdb->prefix . 'wpdatatables';
		$wid  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$meta} WHERE title = %s", 'WPCG submissions and votes' ) ); // phpcs:ignore
		if ( $wid ) {
			$wpdb->delete( $wpdb->prefix . 'wpdatatables_columns', array( 'table_id' => $wid ) );
			$wpdb->delete( $meta, array( 'id' => $wid ) );
		}
		foreach ( array( 'items', 'votes', 'log', 'push' ) as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . wpcg_appr_table( $t ) ); // phpcs:ignore
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'wpcg\\_appr\\_%'" ); // phpcs:ignore
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'wpcg\\_appr\\_%'" ); // phpcs:ignore
		wp_clear_scheduled_hook( 'wpcg_appr_hourly' );
		wp_clear_scheduled_hook( 'wpcg_appr_mail_retry' );
		WP_CLI::success( 'Approvals trial data removed. To finish, delete mu-plugins/wpcg-approvals.php and mu-plugins/wpcg-approvals/.' );
	}
}

WP_CLI::add_command( 'wpcg-appr', 'WPCG_Appr_CLI' );
