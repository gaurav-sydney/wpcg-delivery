<?php
/**
 * The engine: items, votes, the rule, the activity log, membership and committee checks. Nothing WPCG-specific here
 * except the plan ids, so it can be harvested into the factory later (plan section 3.7).
 */

defined( 'ABSPATH' ) || exit;

const WPCG_APPR_ROLE = 'wpcg_committee';

function wpcg_appr_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'wpcg_appr_' . $name;
}

/** Settings with safe trial defaults; open questions in plan section 9 change these, not the code. */
function wpcg_appr_settings() {
	$defaults = array(
		'member_plans'          => array( 1 => 'General Member', 2 => 'Local Business' ), // ProfilePress plan ids
		'plans_submit_all'      => true,  // open question: can both plans submit every type
		'lapsed_carries_on'     => true,  // open question: an item in review carries on if the membership lapses
		'committee_quiet_hours' => false, // open question 3: committee pushes wait out 9 PM - 8 AM
		'reminder_hours'        => 48,    // open question 1
		'per_member_per_day'    => 10,    // submissions a member can send in a day
		'file_max_mb'           => 5,
		'from_name'             => 'WPCG',
		'reply_to'              => '',    // an address someone reads; until there is one, no mail asks for a reply (AC-K11)
	);
	$saved = get_option( 'wpcg_appr_settings', array() );
	return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
}

/**
 * The engine's doors: 'email' (offers by mail), 'form' (the public form), 'members' (submissions from the app), 'views'
 * (reporting tables) and 'announce' (app alerts to everyone when something is published). Staging has them all. Anywhere
 * else only the mail door is open until the setting 'doors' names another (#60, AC-L1). Pure.
 */
function wpcg_appr_door_open( $door, $staging, array $opened ) {
	return $staging || 'email' === $door || in_array( $door, $opened, true );
}

function wpcg_appr_door( $door ) {
	return wpcg_appr_door_open( $door, wpcg_appr_staging(), (array) ( wpcg_appr_settings()['doors'] ?? array() ) );
}

/* ---------- Install ---------- */

function wpcg_appr_install() {
	if ( WPCG_APPR_DB === get_option( 'wpcg_appr_db' ) ) {
		return;
	}
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	$i = wpcg_appr_table( 'items' );
	$v = wpcg_appr_table( 'votes' );
	$l = wpcg_appr_table( 'log' );
	$p = wpcg_appr_table( 'push' );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$i} (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		type varchar(30) NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'review',
		title varchar(255) NOT NULL DEFAULT '',
		summary varchar(255) NOT NULL DEFAULT '',
		fields longtext NOT NULL,
		submitter_id bigint(20) NOT NULL DEFAULT 0,
		plan varchar(40) NOT NULL DEFAULT '',
		file_id bigint(20) NOT NULL DEFAULT 0,
		post_id bigint(20) NOT NULL DEFAULT 0,
		source varchar(20) NOT NULL DEFAULT 'form',
		is_test tinyint(1) NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		decided_at datetime DEFAULT NULL,
		outcome varchar(255) NOT NULL DEFAULT '',
		reminded_at datetime DEFAULT NULL,
		PRIMARY KEY (id),
		KEY status (status),
		KEY submitter (submitter_id)
	) {$c}" );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$v} (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		item_id bigint(20) NOT NULL,
		user_id bigint(20) NOT NULL,
		vote varchar(10) NOT NULL,
		note varchar(500) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY one_vote (item_id, user_id)
	) {$c}" );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$l} (
		id bigint(20) NOT NULL AUTO_INCREMENT,
		item_id bigint(20) NOT NULL DEFAULT 0,
		user_id bigint(20) NOT NULL DEFAULT 0,
		action varchar(30) NOT NULL,
		detail varchar(500) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY (id),
		KEY item (item_id)
	) {$c}" );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$p} (
		endpoint_hash char(40) NOT NULL,
		user_id bigint(20) NOT NULL,
		linked_at datetime NOT NULL,
		PRIMARY KEY (endpoint_hash),
		KEY user_id (user_id)
	) {$c}" );
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $l ) ) !== $l ) {
		return;
	}
	if ( ! get_role( WPCG_APPR_ROLE ) ) {
		// Votes only: no editing, no publishing, no wp-admin pages beyond the profile.
		add_role( WPCG_APPR_ROLE, 'Committee Member', array( 'read' => true, 'wpcg_vote' => true ) );
	}
	wpcg_appr_register_wpdatatables();
	update_option( 'wpcg_appr_db', WPCG_APPR_DB, false );
}
add_action( 'init', 'wpcg_appr_install', 5 );

/**
 * A committee view in wpDataTables (view and report only: the workflow writes the tables). SQL table type over a
 * read-only query, so editing there can't change a vote. Made once per title; returns its id, or 0 without the plugin.
 * $cols: query column => array( heading, type: int|string|datetime|date ).
 */
function wpcg_appr_register_view( $title, $sql, array $cols, $id_column, $about ) {
	if ( ! wpcg_appr_door( 'views' ) ) {
		return 0;
	}
	global $wpdb;
	$meta = $wpdb->prefix . 'wpdatatables';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta ) ) !== $meta ) {
		return 0;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$meta} WHERE title = %s LIMIT 1", $title ) );
	if ( $id ) {
		return $id;
	}
	$wpdb->insert(
		$meta,
		array(
			'title'             => $title,
			'show_title'        => 1,
			'table_type'        => 'mysql',
			'connection'        => '',
			'content'           => $sql,
			'filtering'         => 1,
			'sorting'           => 1,
			'tools'             => 1,
			'server_side'       => 0,
			'editable'          => 0,
			'mysql_table_name'  => '',
			'display_length'    => 25,
			'tabletools_config' => serialize( array( 'print' => 1, 'copy' => 1, 'excel' => 1, 'csv' => 1, 'pdf' => 0 ) ),
			'advanced_settings' => wp_json_encode( array( 'show_table_description' => false, 'table_description' => $about ) ),
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return 0;
	}
	$pos = 0;
	foreach ( $cols as $name => $c ) {
		$wpdb->insert( $wpdb->prefix . 'wpdatatables_columns', array( 'table_id' => $id, 'orig_header' => $name, 'display_header' => $c[0], 'filter_type' => 'text', 'column_type' => $c[1], 'input_type' => 'none', 'visible' => 1, 'pos' => $pos++, 'id_column' => $id_column === $name ? 1 : 0 ) );
	}
	return $id;
}

function wpcg_appr_register_wpdatatables() {
	$i   = wpcg_appr_table( 'items' );
	$v   = wpcg_appr_table( 'votes' );
	$sql = "SELECT i.id AS item, i.type, i.title, i.status, i.created_at AS submitted, i.decided_at AS decided, "
		. "SUM(v.vote = 'approve') AS approvals, SUM(v.vote = 'reject') AS rejections, "
		. "DATEDIFF(COALESCE(i.decided_at, NOW()), i.created_at) AS days_waiting, i.is_test AS test "
		. "FROM {$i} i LEFT JOIN {$v} v ON v.item_id = i.id GROUP BY i.id ORDER BY i.id DESC";
	return wpcg_appr_register_view(
		'WPCG submissions and votes',
		$sql,
		array(
			'item'         => array( 'Item', 'int' ),
			'type'         => array( 'Type', 'string' ),
			'title'        => array( 'Title', 'string' ),
			'status'       => array( 'Status', 'string' ),
			'submitted'    => array( 'Submitted', 'datetime' ),
			'decided'      => array( 'Decided', 'datetime' ),
			'approvals'    => array( 'Approvals', 'int' ),
			'rejections'   => array( 'Rejections', 'int' ),
			'days_waiting' => array( 'Days waiting', 'int' ),
			'test'         => array( 'Test', 'int' ),
		),
		'item',
		'Written by WPCG approvals (mu-plugins/wpcg-approvals). View only.'
	);
}

/* ---------- Who is who ---------- */

/** The committee: users holding the committee role. */
function wpcg_appr_committee_ids() {
	return array_map( 'intval', get_users( array( 'role' => WPCG_APPR_ROLE, 'fields' => 'ID' ) ) );
}

function wpcg_appr_is_committee( $user_id ) {
	$u = get_userdata( (int) $user_id );
	return $u && in_array( WPCG_APPR_ROLE, (array) $u->roles, true );
}

/**
 * The paid plan the user holds, from ProfilePress's own customer record: array( id, label ) or null. Expired,
 * pending and refunded subscriptions don't count (ProfilePress decides what is active).
 */
function wpcg_appr_member_plan( $user_id ) {
	if ( ! $user_id || ! class_exists( '\ProfilePress\Core\Membership\Models\Customer\CustomerFactory' ) ) {
		return null;
	}
	$customer = \ProfilePress\Core\Membership\Models\Customer\CustomerFactory::fromUserId( (int) $user_id );
	if ( ! $customer || ! method_exists( $customer, 'has_active_subscription' ) || empty( $customer->id ) ) {
		return null;
	}
	foreach ( wpcg_appr_settings()['member_plans'] as $id => $label ) {
		if ( $customer->has_active_subscription( (int) $id ) ) {
			return array( 'id' => (int) $id, 'label' => $label );
		}
	}
	return null;
}

/** Whether this user may send this type. */
function wpcg_appr_can_submit( $user_id, $type ) {
	$def = wpcg_appr_types()[ $type ] ?? null;
	if ( ! $def || ! $user_id ) {
		return false;
	}
	return wpcg_appr_may_submit( (string) $def['who'], wpcg_appr_is_committee( $user_id ), null !== wpcg_appr_member_plan( $user_id ) );
}

/**
 * Who may send a type, from its 'who' row and what the signed-in user is. Pure. R-S1: a paid member or a committee
 * member; 'signed_in' is any signed-in user. A 'who' this engine does not know opens nothing (#49: unknown means no).
 */
function wpcg_appr_may_submit( $who, $committee, $member ) {
	switch ( $who ) {
		case 'committee':
			return (bool) $committee;
		case 'members':
			return $member || $committee;
		case 'signed_in':
			return true;
	}
	return false;
}

/* ---------- Named keys for calls between this site and a connector ---------- */

/** One key by name, made on the server the first time it is asked for with $make. Never printed, logged or returned to a page. */
function wpcg_appr_key( $name, $make = false ) {
	$keys = get_option( 'wpcg_appr_keys', array() );
	$keys = is_array( $keys ) ? $keys : array();
	if ( empty( $keys[ $name ] ) && $make ) {
		$keys[ $name ] = bin2hex( random_bytes( 32 ) );
		update_option( 'wpcg_appr_keys', $keys, false );
	}
	return (string) ( $keys[ $name ] ?? '' );
}

/** What the other side compares against: SHA-256 of the exact header value. Safe to show. */
function wpcg_appr_key_fingerprint( $name ) {
	$k = wpcg_appr_key( $name );
	return '' === $k ? '' : hash( 'sha256', $k );
}

/* ---------- The rule (decided: more than half of the committee) ---------- */

/** Votes needed to decide: FLOOR(n/2)+1 of all committee members, as in the Content Approvals sheet. */
function wpcg_appr_threshold( $committee_size ) {
	return (int) floor( max( 0, (int) $committee_size ) / 2 ) + 1;
}

/** 'approved', 'rejected' or 'review' for these counts. Pure, so tests can check it without WordPress. */
function wpcg_appr_outcome( $approvals, $rejections, $committee_size ) {
	if ( $committee_size < 1 ) {
		return 'review';
	}
	$need = wpcg_appr_threshold( $committee_size );
	if ( $approvals >= $need ) {
		return 'approved';
	}
	if ( $rejections >= $need ) {
		return 'rejected';
	}
	return 'review';
}

/* ---------- Items ---------- */

function wpcg_appr_log( $item_id, $action, $detail = '', $user_id = null ) {
	global $wpdb;
	$wpdb->insert(
		wpcg_appr_table( 'log' ),
		array(
			'item_id'    => (int) $item_id,
			'user_id'    => null === $user_id ? get_current_user_id() : (int) $user_id,
			'action'     => substr( $action, 0, 30 ),
			'detail'     => mb_substr( (string) $detail, 0, 500 ),
			'created_at' => current_time( 'mysql' ),
		)
	);
}

function wpcg_appr_get( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_appr_table( 'items' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
}

function wpcg_appr_counts( $item_id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(vote = 'approve') a, SUM(vote = 'reject') r FROM " . wpcg_appr_table( 'votes' ) . ' WHERE item_id = %d', (int) $item_id ), ARRAY_A ); // phpcs:ignore
	return array( (int) ( $row['a'] ?? 0 ), (int) ( $row['r'] ?? 0 ) );
}

/**
 * Creates a submission: checks the member, cleans the answers, stores the row, makes the draft post and tells the
 * submitter and the committee. Returns the item array or WP_Error.
 * $opts: source (form|agent|seed), is_test, file_id.
 */
function wpcg_appr_submit( $user_id, $type, array $answers, array $opts = array() ) {
	global $wpdb;
	wpcg_appr_install();
	$types = wpcg_appr_types();
	if ( ! isset( $types[ $type ] ) ) {
		return new WP_Error( 'type', 'Unknown submission type.', array( 'status' => 400 ) );
	}
	if ( ! wpcg_appr_can_submit( $user_id, $type ) ) {
		return new WP_Error( 'member', 'committee' === $types[ $type ]['who'] ? 'Only committee members can raise a proposal.' : 'Only paid WPCG members can submit. Join to submit.', array( 'status' => 403 ) );
	}
	$day = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wpcg_appr_table( 'items' ) . ' WHERE submitter_id = %d AND created_at > %s', (int) $user_id, gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - DAY_IN_SECONDS ) ) ); // phpcs:ignore
	if ( $day >= (int) wpcg_appr_settings()['per_member_per_day'] ) {
		return new WP_Error( 'limit', 'You have sent a lot today. Try again tomorrow.', array( 'status' => 429 ) );
	}
	list( $f, $errors ) = wpcg_appr_clean_fields( $type, $answers );
	if ( $errors ) {
		return new WP_Error( 'fields', 'Some answers need a look.', array( 'status' => 400, 'fields' => $errors ) );
	}
	$plan = wpcg_appr_member_plan( $user_id );
	$row  = array(
		'type'         => $type,
		'status'       => 'review',
		'title'        => mb_substr( 'deal' === $type ? ( $f['business'] . ': ' . $f['title'] ) : ( $f['title'] ?? $types[ $type ]['label'] ), 0, 255 ),
		'summary'      => mb_substr( wpcg_appr_summary( $type, $f ), 0, 255 ),
		'fields'       => wp_json_encode( $f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		'submitter_id' => (int) $user_id,
		'plan'         => $plan ? $plan['label'] : ( wpcg_appr_is_committee( $user_id ) ? 'Committee' : '' ),
		'file_id'      => (int) ( $opts['file_id'] ?? 0 ),
		'source'       => in_array( $opts['source'] ?? 'form', array( 'form', 'agent', 'seed' ), true ) ? $opts['source'] : 'form',
		'is_test'      => empty( $opts['is_test'] ) ? 0 : 1,
		'created_at'   => current_time( 'mysql' ),
	);
	if ( ! $wpdb->insert( wpcg_appr_table( 'items' ), $row ) ) {
		return new WP_Error( 'db', 'Could not save the submission.', array( 'status' => 500 ) );
	}
	$row['id']      = (int) $wpdb->insert_id;
	$row['post_id'] = 0;
	$post_id        = wpcg_appr_make_draft( $row, $f, $row['file_id'] );
	if ( $post_id ) {
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'post_id' => $post_id ), array( 'id' => $row['id'] ) );
		$row['post_id'] = $post_id;
	}
	if ( $row['file_id'] ) {
		wp_update_post( array( 'ID' => $row['file_id'], 'post_parent' => $post_id ) );
	}
	wpcg_appr_log( $row['id'], 'submitted', $type . ' via ' . $row['source'] . ( $post_id ? ', draft post ' . $post_id : '' ), $user_id );
	$item = wpcg_appr_get( $row['id'] );
	wpcg_appr_notify_submitted( $item );
	do_action( 'wpcg_appr_submitted', $item );
	return $item;
}

/** Records a vote and decides the item when the rule is met. Returns the item or WP_Error. */
function wpcg_appr_vote( $item_id, $user_id, $vote, $note = '' ) {
	global $wpdb;
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can vote.', array( 'status' => 403 ) );
	}
	if ( ! in_array( $vote, array( 'approve', 'reject' ), true ) ) {
		return new WP_Error( 'vote', 'Vote approve or reject.', array( 'status' => 400 ) );
	}
	$item = wpcg_appr_get( $item_id );
	if ( ! $item ) {
		return new WP_Error( 'item', 'No such item.', array( 'status' => 404 ) );
	}
	if ( 'needs_details' === $item['status'] ) {
		return new WP_Error( 'details', 'This still has details to settle before the vote.', array( 'status' => 409 ) );
	}
	if ( 'review' !== $item['status'] ) {
		return new WP_Error( 'decided', 'This item is already decided.', array( 'status' => 409 ) );
	}
	// A type can say why an item can't be approved any more, such as a day that has passed (AC-K4). Rejecting stays open.
	$stop = 'approve' === $vote ? (string) apply_filters( 'wpcg_appr_stop', '', $item, 'approve' ) : '';
	if ( '' !== $stop ) {
		return new WP_Error( 'stop', $stop, array( 'status' => 409 ) );
	}
	$now = current_time( 'mysql' );
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . wpcg_appr_table( 'votes' ) . ' (item_id, user_id, vote, note, created_at, updated_at) VALUES (%d,%d,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE vote = VALUES(vote), note = VALUES(note), updated_at = VALUES(updated_at)', (int) $item_id, (int) $user_id, $vote, mb_substr( sanitize_textarea_field( $note ), 0, 500 ), $now, $now ) ); // phpcs:ignore
	wpcg_appr_log( $item_id, 'vote', $vote . ( $note ? ': ' . $note : '' ), $user_id );
	return wpcg_appr_check( (int) $item_id );
}

/** Applies the rule to an item in review; on a decision runs its action and tells everyone. */
function wpcg_appr_check( $item_id ) {
	global $wpdb;
	$item = wpcg_appr_get( $item_id );
	if ( ! $item || 'review' !== $item['status'] ) {
		return $item;
	}
	list( $a, $r ) = wpcg_appr_counts( $item_id );
	$outcome       = wpcg_appr_outcome( $a, $r, count( wpcg_appr_committee_ids() ) );
	if ( 'review' === $outcome ) {
		return $item;
	}
	// Claim the decision first, so two votes landing together can't run it twice.
	$claimed = $wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => $outcome, 'decided_at' => current_time( 'mysql' ) ), array( 'id' => (int) $item_id, 'status' => 'review' ) );
	if ( ! $claimed ) {
		return wpcg_appr_get( $item_id );
	}
	$item['status'] = $outcome;
	// An approved item may have to wait for something from outside before it is published (a booking link). Whoever
	// holds it says why, and publishes it later with wpcg_appr_on_approve().
	$hold = 'approved' === $outcome ? (string) apply_filters( 'wpcg_appr_hold_publish', '', $item ) : '';
	$done = '' !== $hold ? $hold : ( 'approved' === $outcome ? wpcg_appr_on_approve( $item ) : wpcg_appr_on_reject( $item ) );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'outcome' => mb_substr( $done, 0, 255 ) ), array( 'id' => (int) $item_id ) );
	wpcg_appr_log( $item_id, $outcome, $done . " ({$a} approve, {$r} reject, committee of " . count( wpcg_appr_committee_ids() ) . ')', 0 );
	$item = wpcg_appr_get( $item_id );
	wpcg_appr_notify_decided( $item );
	// The one place a decision is announced, whatever screen or tool the last vote came from.
	do_action( 'wpcg_appr_decided', $item );
	return $item;
}

/**
 * A committee member takes something published, or waiting for its day, off the site, or puts it back (F-113). $to:
 * 'take_down' needs a reason and makes the page a draft; 'put_back' publishes the same page again, and a page keeps its
 * date, so WordPress schedules it when its day is still to come. Votes and answers stay. Returns the item or WP_Error.
 */
function wpcg_appr_move( $id, $to, $user_id, $reason = '' ) {
	global $wpdb;
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	$item = wpcg_appr_get( $id );
	if ( ! $item ) {
		return new WP_Error( 'item', 'No such item.', array( 'status' => 404 ) );
	}
	$down   = 'take_down' === $to;
	$reason = $down ? mb_substr( trim( sanitize_textarea_field( $reason ) ), 0, 500 ) : '';
	if ( $down && '' === $reason ) {
		return new WP_Error( 'reason', 'Say why it is coming off the site.', array( 'status' => 422 ) );
	}
	$stop = $down ? '' : (string) apply_filters( 'wpcg_appr_stop', '', $item, 'put_back' );
	if ( '' !== $stop ) {
		return new WP_Error( 'stop', $stop, array( 'status' => 409 ) );
	}
	list( $from, $status, $page, $new_page ) = $down ? array( 'approved', 'taken_down', array( 'publish', 'future' ), 'draft' ) : array( 'taken_down', 'approved', array( 'draft' ), 'publish' );
	// The claim comes first, as in wpcg_appr_check(), so two taps landing together can't do it twice.
	if ( ! $item['post_id'] || ! in_array( get_post_status( (int) $item['post_id'] ), $page, true ) || ! $wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => $status ), array( 'id' => (int) $id, 'status' => $from ) ) ) {
		return new WP_Error( 'moved', $down ? 'This is not on the site.' : 'This has moved on. Open it again.', array( 'status' => 409 ) );
	}
	$done = wpcg_appr_page_status( (int) $item['post_id'], $new_page );
	if ( is_wp_error( $done ) ) {
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => $from ), array( 'id' => (int) $id ) );
		return new WP_Error( 'page', 'The page could not be changed. Try again.', array( 'status' => 500 ) );
	}
	if ( ! $down ) {
		wpcg_appr_sync_event( (int) $item['post_id'] );
	}
	wpcg_appr_log( $id, $down ? 'taken down' : 'put back', $reason, $user_id );
	return wpcg_appr_get( $id );
}

/** Changes a page's status and nothing else: WordPress would also filter its words by what the person asking may write. */
function wpcg_appr_page_status( $post_id, $status ) {
	kses_remove_filters();
	$done = wp_update_post( array( 'ID' => (int) $post_id, 'post_status' => $status ), true );
	kses_init();
	return $done;
}

/** Who took an item off the site, when and why, from the activity log. */
function wpcg_appr_taken_down( $item_id ) {
	global $wpdb;
	$l = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, detail, created_at FROM ' . wpcg_appr_table( 'log' ) . " WHERE item_id = %d AND action = 'taken down' ORDER BY id DESC LIMIT 1", (int) $item_id ), ARRAY_A ); // phpcs:ignore
	$u = $l ? get_userdata( (int) $l['user_id'] ) : null;
	return array( 'by' => $u ? $u->display_name : '', 'at' => (string) ( $l['created_at'] ?? '' ), 'reason' => (string) ( $l['detail'] ?? '' ) );
}

/** The item as the app shows it. $for_committee adds votes so far and the viewer's own vote. */
function wpcg_appr_public( array $item, $viewer = 0 ) {
	$def           = wpcg_appr_types()[ $item['type'] ] ?? array( 'label' => $item['type'], 'fields' => array() );
	list( $a, $r ) = wpcg_appr_counts( $item['id'] );
	$n             = count( wpcg_appr_committee_ids() );
	$f             = json_decode( (string) $item['fields'], true ) ?: array();
	$rows          = array();
	foreach ( $def['fields'] as $fd ) {
		if ( 'file' !== $fd['kind'] && isset( $f[ $fd['key'] ] ) && '' !== $f[ $fd['key'] ] ) {
			$val    = 'datetime' === $fd['kind'] ? wpcg_appr_when( $f[ $fd['key'] ] ) : $f[ $fd['key'] ];
			$rows[] = array( 'label' => preg_replace( '/ \(optional\)$/', '', $fd['label'] ), 'value' => $val );
		}
	}
	$sub  = get_userdata( (int) $item['submitter_id'] );
	$mine = 0;
	if ( $viewer ) {
		global $wpdb;
		$mine = $wpdb->get_var( $wpdb->prepare( 'SELECT vote FROM ' . wpcg_appr_table( 'votes' ) . ' WHERE item_id = %d AND user_id = %d', (int) $item['id'], (int) $viewer ) ); // phpcs:ignore
	}
	$file = (int) $item['file_id'];
	$out = array(
		'id'         => (int) $item['id'],
		'type'       => $item['type'],
		'source'     => $item['source'],
		'typeLabel'  => $def['label'],
		'status'     => $item['status'],
		'title'      => $item['title'],
		'summary'    => $item['summary'],
		'fields'     => $rows,
		'image'      => $file && wp_attachment_is_image( $file ) ? (string) wp_get_attachment_image_url( $file, 'medium_large' ) : '',
		'fileUrl'    => $file && ! wp_attachment_is_image( $file ) ? (string) wp_get_attachment_url( $file ) : '',
		'from'       => $sub ? $sub->display_name : '',
		'plan'       => $item['plan'],
		'test'       => (bool) $item['is_test'],
		'submitted'  => $item['created_at'],
		'decided'    => $item['decided_at'],
		'outcome'    => $item['outcome'],
		'approvals'  => $a,
		'rejections' => $r,
		'committee'  => $n,
		'needed'     => wpcg_appr_threshold( $n ),
		'myVote'     => $mine ? (string) $mine : '',
		'link'       => $item['post_id'] && 'publish' === get_post_status( (int) $item['post_id'] ) ? (string) get_permalink( (int) $item['post_id'] ) : '',
		'scheduled'  => 'approved' === $item['status'] && $item['post_id'] && 'future' === get_post_status( (int) $item['post_id'] ) ? (string) get_post_time( 'Y-m-d', false, (int) $item['post_id'] ) : '',
	);
	// The member who sent it sees that it is off the site; who did it and why is the committee's.
	if ( 'taken_down' === $item['status'] && $viewer && wpcg_appr_is_committee( $viewer ) ) {
		$out['takenDown'] = wpcg_appr_taken_down( $item['id'] );
	}
	return apply_filters( 'wpcg_appr_public', $out, $item, $viewer );
}

/* ---------- Reminders (hourly): items still in review past the reminder time get one nudge. ---------- */

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'wpcg_appr_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'wpcg_appr_hourly' );
		}
	}
);
add_action(
	'wpcg_appr_hourly',
	static function () {
		global $wpdb;
		if ( WPCG_APPR_DB !== get_option( 'wpcg_appr_db' ) ) {
			return;
		}
		$hours = (int) wpcg_appr_settings()['reminder_hours'];
		$cut   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $hours * HOUR_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcg_appr_table( 'items' ) . " WHERE status = 'review' AND reminded_at IS NULL AND " . wpcg_appr_since( "'submitted','ready'" ) . ' < %s LIMIT 20', $cut ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $item ) {
			$wpdb->update( wpcg_appr_table( 'items' ), array( 'reminded_at' => current_time( 'mysql' ) ), array( 'id' => (int) $item['id'] ) );
			wpcg_appr_notify_reminder( $item );
		}
	}
);

/** SQL: when an item last did one of these things, or came in. A wait counts from there, not from the day it came in (AC-K3). */
function wpcg_appr_since( $actions ) {
	$i = wpcg_appr_table( 'items' );
	return "COALESCE((SELECT MAX(l.created_at) FROM " . wpcg_appr_table( 'log' ) . " l WHERE l.item_id = {$i}.id AND l.action IN ({$actions})), {$i}.created_at)";
}

/** The host says it will never take mail from this site (staging's temporary address), so trying again only repeats it. */
function wpcg_appr_mail_refused_for_good( $error ) {
	return (bool) preg_match( '/temporary domain|connect your own domain/i', (string) $error );
}
