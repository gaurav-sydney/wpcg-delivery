<?php
/**
 * Alerts for the WPCG app (Gaurav, 18 Dec 2026): one list of notifications in the site's database, shown in the
 * admin with wpDataTables ("Use wpData table"), sent as Web Push and shown in the app's bell.
 *
 * Two kinds of trigger fill the list:
 * - Additions (a new event, deal, business, news post or newsletter): every sync compares what is published now
 *   with what was published at the last sync, so imports and edits by other tools are caught too. Saving a post
 *   asks for a sync a minute later, so additions don't wait for the 15-minute job.
 * - Dates (an event's day, a deal's end date): each sync works out the rows those dates call for. A row's key holds
 *   the date, so a moved event gets new rows and its old pending ones are cancelled.
 *
 * Rows are only ever added or have their status changed by this code; their wording and send time are left as an
 * admin edits them in wpDataTables. Status "cancelled" there stops a row. Nothing sends 9 PM to 8 AM Sydney time.
 * The app's data stays read-only: this reads posts and writes only its own two tables and options.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCG_APP_TEST' ) ) {
	exit;
}

define( 'WPCG_NOTICE_DB', '1' );
define( 'WPCG_NOTICE_TZ', 'Australia/Sydney' );
define( 'WPCG_NOTICE_TICK', 'wpcg_app_notices_tick' );

/** What can be sent, and the switch in the app that each kind sits under. */
function wpcg_notice_kinds() {
	return array(
		'event_new'       => 'events',
		'event_reminder'  => 'events',
		'event_changed'   => 'events',
		'event_cancelled' => 'events',
		'event_today'     => 'event_day',
		'deal_new'        => 'deals',
		'deal_ending'     => 'deals',
		'business_new'    => 'businesses',
		'news_new'        => 'news',
		'newsletter_new'  => 'news',
	);
}

/** The switches, and which are on for a new phone. The morning-of reminder is off unless someone turns it on. */
function wpcg_notice_groups() {
	return array( 'events' => true, 'event_day' => false, 'deals' => true, 'businesses' => true, 'news' => true );
}

/* ---------- Times (pure, tested in the evals) ---------- */

function wpcg_notice_zone() {
	return new DateTimeZone( WPCG_NOTICE_TZ );
}

/** "Y-m-d H:i:s" in Sydney time, or null. */
function wpcg_notice_time( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return null;
	}
	$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', strlen( $text ) === 10 ? $text . ' 00:00:00' : $text, wpcg_notice_zone() );
	return $d ?: null;
}

/** Quiet from 9 PM to 8 AM. */
function wpcg_notice_quiet( DateTimeImmutable $now ) {
	$h = (int) $now->format( 'G' );
	return $h >= 21 || $h < 8;
}

/** 6 PM the day before the event starts; it stops being worth sending once the event starts. */
function wpcg_notice_reminder_at( DateTimeImmutable $start ) {
	return $start->modify( '-1 day' )->setTime( 18, 0 );
}

/** 8 AM on the day, or an hour before the start when the event starts earlier than 9 AM. */
function wpcg_notice_today_at( DateTimeImmutable $start ) {
	$eight = $start->setTime( 8, 0 );
	$hour  = $start->modify( '-1 hour' );
	return $hour < $eight ? $hour : $eight;
}

/** 9 AM three days before the deal's last day (28 Dec for a deal that ends on 31 Dec). */
function wpcg_notice_deal_ending_at( DateTimeImmutable $end_day ) {
	return $end_day->modify( '-3 days' )->setTime( 9, 0 );
}

function wpcg_notice_when( DateTimeImmutable $d ) {
	$time = (int) $d->format( 'i' ) ? $d->format( 'g:i A' ) : $d->format( 'g A' );
	return $d->format( 'D j M' ) . ', ' . $time;
}

/**
 * The rows an upcoming event calls for (pure). $e: id, title, url, start, end (Sydney "Y-m-d H:i:s"), venue.
 * Each key holds the start, so a new date makes new keys.
 */
function wpcg_notice_event_rows( array $e ) {
	$start = wpcg_notice_time( $e['start'] ?? '' );
	if ( ! $start ) {
		return array();
	}
	$stamp = $start->format( 'YmdHi' );
	$where = trim( (string) ( $e['venue'] ?? '' ) );
	$at    = $start->format( (int) $start->format( 'i' ) ? 'g:i A' : 'g A' ) . ( '' !== $where ? ' at ' . $where : '' );
	$base  = array( 'item_id' => (int) $e['id'], 'link' => (string) $e['url'], 'expires_at' => $start->format( 'Y-m-d H:i:s' ) );
	return array(
		$base + array(
			'notice_key' => 'event_reminder:' . $e['id'] . ':' . $stamp,
			'kind'       => 'event_reminder',
			'title'      => 'Tomorrow: ' . $e['title'],
			'message'    => $start->format( 'D j M' ) . ', ' . $at,
			'send_at'    => wpcg_notice_reminder_at( $start )->format( 'Y-m-d H:i:s' ),
		),
		$base + array(
			'notice_key' => 'event_today:' . $e['id'] . ':' . $stamp,
			'kind'       => 'event_today',
			'title'      => 'Today: ' . $e['title'],
			'message'    => ucfirst( $at ),
			'send_at'    => wpcg_notice_today_at( $start )->format( 'Y-m-d H:i:s' ),
		),
	);
}

/** The row a deal's end date calls for (pure). $d: id, title, url, ends ("Y-m-d"), discount. Null without a date. */
function wpcg_notice_deal_ending_row( array $d ) {
	$end = wpcg_notice_time( $d['ends'] ?? '' );
	if ( ! $end ) {
		return null;
	}
	return array(
		'notice_key' => 'deal_ending:' . $d['id'] . ':' . $end->format( 'Ymd' ),
		'kind'       => 'deal_ending',
		'item_id'    => (int) $d['id'],
		'title'      => 'Ends ' . $end->format( 'D j M' ) . ': ' . $d['title'],
		'message'    => '' !== trim( (string) ( $d['discount'] ?? '' ) ) ? $d['discount'] . ' for WPCG members.' : 'A WPCG member deal.',
		'link'       => (string) $d['url'],
		'send_at'    => wpcg_notice_deal_ending_at( $end )->format( 'Y-m-d H:i:s' ),
		'expires_at' => $end->setTime( 23, 59, 59 )->format( 'Y-m-d H:i:s' ),
	);
}

/** The title an event reminder goes out with: "Tomorrow" becomes "Today" when it is sent on the day (quiet hours). */
function wpcg_notice_title_now( array $row, DateTimeImmutable $now ) {
	$title = (string) $row['title'];
	if ( 'event_reminder' === $row['kind'] && 0 === strpos( $title, 'Tomorrow: ' ) ) {
		$start = wpcg_notice_time( $row['expires_at'] ?? '' );
		if ( $start && $start->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
			$title = 'Today: ' . substr( $title, strlen( 'Tomorrow: ' ) );
		}
	}
	return $title;
}

/* ---------- Tables ---------- */

function wpcg_notice_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcg_app_notices';
}

function wpcg_notice_push_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcg_app_push';
}

/** The notices table in the shape of a wpDataTables "manual" table (wdt_ columns), so wpDataTables can show and edit it. */
function wpcg_notice_columns() {
	return array(
		'notice_key' => array( 'Key', 'string', 'varchar(190) NOT NULL' ),
		'kind'       => array( 'Kind', 'string', 'varchar(40) NOT NULL' ),
		'item_id'    => array( 'Item', 'int', 'bigint(20) DEFAULT NULL' ),
		'title'      => array( 'Title', 'string', 'varchar(255) DEFAULT NULL' ),
		'message'    => array( 'Message', 'string', 'varchar(500) DEFAULT NULL' ),
		'link'       => array( 'Link', 'string', 'varchar(500) DEFAULT NULL' ),
		'send_at'    => array( 'Send at (Sydney)', 'datetime', 'datetime DEFAULT NULL' ),
		'expires_at' => array( 'Too late after', 'datetime', 'datetime DEFAULT NULL' ),
		'status'     => array( 'Status', 'string', "varchar(20) NOT NULL DEFAULT 'pending'" ),
		'sent_at'    => array( 'Sent at (Sydney)', 'datetime', 'datetime DEFAULT NULL' ),
		'devices'    => array( 'Phones', 'int', 'int(11) DEFAULT NULL' ),
	);
}

/** Creates the two tables once, registers the list with wpDataTables when it is there, and marks the start. */
function wpcg_notice_install() {
	if ( WPCG_NOTICE_DB === get_option( 'wpcg_app_notices_db' ) ) {
		return;
	}
	global $wpdb;
	$charset = $wpdb->get_charset_collate();
	$cols    = '';
	foreach ( wpcg_notice_columns() as $name => $c ) {
		$cols .= "{$name} {$c[2]},\n";
	}
	$t = wpcg_notice_table();
	$wpdb->query(
		"CREATE TABLE IF NOT EXISTS {$t} (
			wdt_ID int(11) NOT NULL AUTO_INCREMENT,
			wdt_created_by varchar(100) DEFAULT NULL,
			wdt_created_at datetime DEFAULT NULL,
			wdt_last_edited_by varchar(100) DEFAULT NULL,
			wdt_last_edited_at datetime DEFAULT NULL,
			{$cols}
			PRIMARY KEY (wdt_ID),
			UNIQUE KEY notice_key (notice_key),
			KEY due (status, send_at)
		) {$charset}"
	);
	$p = wpcg_notice_push_table();
	$wpdb->query(
		"CREATE TABLE IF NOT EXISTS {$p} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			endpoint_hash char(40) NOT NULL,
			endpoint varchar(1000) NOT NULL,
			p256dh varchar(120) NOT NULL,
			auth varchar(40) NOT NULL,
			alert_groups varchar(200) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			seen_at datetime NOT NULL,
			fails int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY endpoint_hash (endpoint_hash)
		) {$charset}"
	);
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
		return; // try again on the next request
	}
	if ( ! get_option( 'wpcg_app_notices_since' ) ) {
		update_option( 'wpcg_app_notices_since', gmdate( 'c' ), false );
	}
	wpcg_notice_register_wpdatatables();
	update_option( 'wpcg_app_notices_db', WPCG_NOTICE_DB, false );
}

/**
 * Lists the notices table in wpDataTables (wpDataTables > WPCG app notifications), the same way its own "create a
 * table manually" does, minus creating the table. Only when wpDataTables is installed and has no entry for it yet.
 */
function wpcg_notice_register_wpdatatables() {
	global $wpdb;
	$meta = $wpdb->prefix . 'wpdatatables';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta ) ) !== $meta ) {
		return 0;
	}
	$t  = wpcg_notice_table();
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$meta} WHERE mysql_table_name = %s LIMIT 1", $t ) );
	if ( $id ) {
		return $id;
	}
	$wpdb->insert(
		$meta,
		array(
			'title'             => 'WPCG app notifications',
			'show_title'        => 1,
			'table_type'        => 'manual',
			'connection'        => '',
			'content'           => "SELECT \n                              * FROM " . $t,
			'filtering'         => 1,
			'sorting'           => 1,
			'tools'             => 1,
			'server_side'       => 1,
			'editable'          => 1,
			'mysql_table_name'  => $t,
			'display_length'    => 25,
			'tabletools_config' => serialize( array( 'print' => 1, 'copy' => 1, 'excel' => 1, 'csv' => 1, 'pdf' => 0 ) ),
			'advanced_settings' => wp_json_encode(
				array(
					'show_table_description'     => false,
					'table_description'          => 'Written by the WPCG app (mu-plugins/wpcg-app). Change a message or a send time before it goes, or set Status to cancelled to stop it. Times are Sydney time.',
					'fixed_columns'              => false,
					'fixed_left_columns_number'  => 0,
					'fixed_right_columns_number' => 0,
					'fixed_header'               => false,
				)
			),
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return 0;
	}
	$cols = $wpdb->prefix . 'wpdatatables_columns';
	$pos  = 0;
	$meta_cols = array(
		'wdt_ID'             => array( 'int', null, 1 ),
		'wdt_created_by'     => array( 'string', null, 0 ),
		'wdt_created_at'     => array( 'datetime', 'datetime', 0 ),
		'wdt_last_edited_by' => array( 'string', null, 0 ),
		'wdt_last_edited_at' => array( 'datetime', 'datetime', 0 ),
	);
	foreach ( $meta_cols as $name => $c ) {
		$wpdb->insert( $cols, array( 'table_id' => $id, 'orig_header' => $name, 'display_header' => $name, 'filter_type' => 'none', 'column_type' => $c[0], 'input_type' => $c[1], 'visible' => 0, 'pos' => $pos++, 'id_column' => $c[2] ) );
	}
	foreach ( wpcg_notice_columns() as $name => $c ) {
		$wpdb->insert(
			$cols,
			array(
				'table_id'       => $id,
				'orig_header'    => $name,
				'display_header' => $c[0],
				'filter_type'    => 'datetime' === $c[1] ? 'datetime-range' : ( 'int' === $c[1] ? 'number' : 'text' ),
				'column_type'    => $c[1],
				'input_type'     => 'datetime' === $c[1] ? 'datetime' : 'text',
				'visible'        => in_array( $name, array( 'notice_key', 'item_id', 'expires_at' ), true ) ? 0 : 1,
				'pos'            => $pos++,
				'id_column'      => 0,
			)
		);
	}
	return $id;
}

/** Adds a row unless its key is there already (an admin's edits to an existing row are kept). */
function wpcg_notice_add( array $row, $status = 'pending' ) {
	global $wpdb;
	$now   = new DateTimeImmutable( 'now', wpcg_notice_zone() );
	$valid = array_intersect_key( $row, wpcg_notice_columns() );
	$valid['title']   = mb_substr( (string) ( $valid['title'] ?? '' ), 0, 250 );
	$valid['message'] = mb_substr( (string) ( $valid['message'] ?? '' ), 0, 490 );
	$valid += array( 'status' => $status );
	$valid['wdt_created_by'] = 'WPCG app';
	$valid['wdt_created_at'] = $now->format( 'Y-m-d H:i:s' );
	$fields = array_keys( $valid );
	$sql    = 'INSERT IGNORE INTO ' . wpcg_notice_table() . ' (' . implode( ',', $fields ) . ') VALUES (' . implode( ',', array_fill( 0, count( $fields ), '%s' ) ) . ')';
	return (int) $wpdb->query( $wpdb->prepare( $sql, array_values( $valid ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
}

/** Pending rows of an item's kinds, except the keys given, become cancelled. */
function wpcg_notice_cancel( $item_id, array $kinds, array $keep = array() ) {
	global $wpdb;
	$t   = wpcg_notice_table();
	$in  = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
	$ids = $wpdb->get_results( $wpdb->prepare( "SELECT wdt_ID, notice_key FROM {$t} WHERE item_id = %d AND status = 'pending' AND kind IN ({$in})", array_merge( array( (int) $item_id ), $kinds ) ), ARRAY_A ); // phpcs:ignore
	foreach ( (array) $ids as $r ) {
		if ( ! in_array( $r['notice_key'], $keep, true ) ) {
			$wpdb->update( $t, array( 'status' => 'cancelled', 'wdt_last_edited_by' => 'WPCG app', 'wdt_last_edited_at' => current_time( 'mysql' ) ), array( 'wdt_ID' => (int) $r['wdt_ID'] ) );
		}
	}
}

/* ---------- What is published ---------- */

/** Published ids by type, the same lists the app shows. */
function wpcg_notice_published() {
	$out  = array( 'event' => array(), 'deal' => array(), 'business' => array(), 'news' => array() );
	$ids  = static function ( $args ) {
		return array_map( 'intval', get_posts( $args + array( 'post_status' => 'publish', 'posts_per_page' => 500, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'suppress_filters' => true ) ) );
	};
	if ( post_type_exists( 'tribe_events' ) ) {
		$out['event'] = $ids( array( 'post_type' => 'tribe_events' ) );
	}
	if ( post_type_exists( 'wpcg_partner_offer' ) ) {
		$out['deal'] = $ids( array( 'post_type' => 'wpcg_partner_offer' ) );
	}
	$biz = defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir';
	if ( post_type_exists( $biz ) ) {
		$args = array( 'post_type' => $biz );
		if ( taxonomy_exists( 'atbdp_listing_types' ) && term_exists( 'business', 'atbdp_listing_types' ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'atbdp_listing_types', 'field' => 'slug', 'terms' => 'business' ) );
		}
		$out['business'] = $ids( $args );
	}
	$news = array( 'post_type' => 'post', 'posts_per_page' => 100 );
	if ( term_exists( 'community-news', 'category' ) ) {
		$news['category_name'] = 'community-news';
	}
	$out['news'] = $ids( $news );
	return $out;
}

function wpcg_notice_event( $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return null;
	}
	return array(
		'id'     => (int) $id,
		'title'  => wpcg_app_home_text( get_the_title( $post ) ),
		'url'    => (string) get_permalink( $post ),
		'start'  => function_exists( 'tribe_get_start_date' ) ? (string) tribe_get_start_date( $post, false, 'Y-m-d H:i:s' ) : (string) get_post_meta( $id, '_EventStartDate', true ),
		'end'    => function_exists( 'tribe_get_end_date' ) ? (string) tribe_get_end_date( $post, false, 'Y-m-d H:i:s' ) : (string) get_post_meta( $id, '_EventEndDate', true ),
		'venue'  => function_exists( 'tribe_get_venue' ) ? wpcg_app_home_text( tribe_get_venue( $id ) ) : '',
		'status' => strtolower( (string) get_post_meta( $id, '_tribe_events_status', true ) ),
	);
}

function wpcg_notice_deal( $id ) {
	return array(
		'id'       => (int) $id,
		'title'    => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_offer_title', true ) ?: get_the_title( $id ) ),
		'business' => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_business_name', true ) ),
		'discount' => wpcg_app_home_text( get_post_meta( $id, '_wpcg_cpo_discount_label', true ) ),
		'ends'     => trim( (string) get_post_meta( $id, '_wpcg_cpo_end_date', true ) ),
		'url'      => (string) get_permalink( $id ),
	);
}

/* ---------- The sync ---------- */

/** Brings the list up to date with what is published. Returns counts of what it added and cancelled. */
function wpcg_notice_sync() {
	wpcg_notice_install();
	if ( WPCG_NOTICE_DB !== get_option( 'wpcg_app_notices_db' ) ) {
		return array( 'ok' => false );
	}
	global $wpdb;
	$t     = wpcg_notice_table();
	$now   = new DateTimeImmutable( 'now', wpcg_notice_zone() );
	$stamp = $now->format( 'Y-m-d H:i:s' );
	$pub   = wpcg_notice_published();
	$known = get_option( 'wpcg_app_notices_known' );
	$first = ! is_array( $known );
	$added = 0;
	$fresh = $now->modify( '-14 days' );

	// Additions: published now and not at the last sync. The first sync only records what is there.
	foreach ( $pub as $type => $ids ) {
		$new = $first ? array() : array_diff( $ids, array_map( 'intval', (array) ( $known[ $type ] ?? array() ) ) );
		foreach ( $new as $id ) {
			$post = get_post( $id );
			if ( ! $post || get_post_time( 'U', true, $post ) < $fresh->getTimestamp() ) {
				continue; // an old item put back, not news
			}
			$row = null;
			if ( 'event' === $type ) {
				$e     = wpcg_notice_event( $id );
				$start = $e ? wpcg_notice_time( $e['start'] ) : null;
				if ( ! $start || $start < $now || 'canceled' === $e['status'] ) {
					continue;
				}
				$row = array( 'kind' => 'event_new', 'title' => 'New event: ' . $e['title'], 'message' => wpcg_notice_when( $start ) . ( '' !== $e['venue'] ? ' at ' . $e['venue'] : '' ), 'link' => $e['url'], 'expires_at' => $start->format( 'Y-m-d H:i:s' ) );
			} elseif ( 'deal' === $type ) {
				$d   = wpcg_notice_deal( $id );
				$end = wpcg_notice_time( $d['ends'] );
				if ( $end && $end->setTime( 23, 59, 59 ) < $now ) {
					continue;
				}
				$row = array( 'kind' => 'deal_new', 'title' => 'New member deal: ' . ( '' !== $d['business'] ? $d['business'] : $d['title'] ), 'message' => trim( ( '' !== $d['discount'] ? $d['discount'] . '. ' : '' ) . ( $end ? 'Until ' . $end->format( 'j M' ) . '.' : '' ) ), 'link' => $d['url'] );
			} elseif ( 'business' === $type ) {
				$cats = wp_get_post_terms( $id, 'at_biz_dir-category', array( 'fields' => 'names' ) );
				$row  = array( 'kind' => 'business_new', 'title' => 'New in Find local: ' . wpcg_app_home_text( get_the_title( $post ) ), 'message' => is_array( $cats ) && $cats ? wpcg_app_home_text( $cats[0] ) : 'A new local business listing.', 'link' => (string) get_permalink( $post ) );
			} else {
				$row = array( 'kind' => 'news_new', 'title' => 'News: ' . wpcg_app_home_text( get_the_title( $post ) ), 'message' => mb_substr( wpcg_app_home_text( wp_strip_all_tags( get_the_excerpt( $post ) ) ), 0, 140 ), 'link' => (string) get_permalink( $post ) );
			}
			$row += array( 'expires_at' => $now->modify( '+3 days' )->format( 'Y-m-d H:i:s' ) );
			$added += wpcg_notice_add( $row + array( 'notice_key' => $row['kind'] . ':' . $id, 'item_id' => $id, 'send_at' => $stamp ) );
		}
	}

	// Events: the day-before and morning-of rows for each upcoming one; moved and cancelled ones tell people.
	foreach ( $pub['event'] as $id ) {
		$e     = wpcg_notice_event( $id );
		$start = $e ? wpcg_notice_time( $e['start'] ) : null;
		if ( ! $start || $start < $now ) {
			continue;
		}
		$rows = wpcg_notice_event_rows( $e );
		$keys = array_column( $rows, 'notice_key' );
		$had  = $wpdb->get_col( $wpdb->prepare( "SELECT notice_key FROM {$t} WHERE item_id = %d AND kind = 'event_reminder' AND status IN ('pending','sent')", $id ) ); // phpcs:ignore
		$moved = array_diff( (array) $had, $keys );
		if ( 'canceled' === $e['status'] || 'postponed' === $e['status'] ) {
			wpcg_notice_cancel( $id, array( 'event_reminder', 'event_today', 'event_new', 'event_changed' ) );
			if ( $had ) {
				$added += wpcg_notice_add( array( 'notice_key' => 'event_cancelled:' . $id, 'kind' => 'event_cancelled', 'item_id' => $id, 'title' => ( 'canceled' === $e['status'] ? 'Cancelled: ' : 'Postponed: ' ) . $e['title'], 'message' => wpcg_notice_when( $start ) . ' is off.', 'link' => $e['url'], 'send_at' => $stamp, 'expires_at' => $start->format( 'Y-m-d H:i:s' ) ) );
			}
			continue;
		}
		wpcg_notice_cancel( $id, array( 'event_reminder', 'event_today' ), $keys );
		if ( $moved ) {
			wpcg_notice_cancel( $id, array( 'event_changed' ) );
			$added += wpcg_notice_add( array( 'notice_key' => 'event_changed:' . $id . ':' . $start->format( 'YmdHi' ), 'kind' => 'event_changed', 'item_id' => $id, 'title' => 'New date: ' . $e['title'], 'message' => 'Now ' . wpcg_notice_when( $start ) . ( '' !== $e['venue'] ? ' at ' . $e['venue'] : '' ) . '.', 'link' => $e['url'], 'send_at' => $stamp, 'expires_at' => $start->format( 'Y-m-d H:i:s' ) ) );
		}
		foreach ( $rows as $row ) {
			$added += wpcg_notice_add( $row );
		}
	}

	// Deals: three days before the end date.
	foreach ( $pub['deal'] as $id ) {
		$row = wpcg_notice_deal_ending_row( wpcg_notice_deal( $id ) );
		if ( $row && wpcg_notice_time( $row['expires_at'] ) > $now ) {
			wpcg_notice_cancel( $id, array( 'deal_ending' ), array( $row['notice_key'] ) );
			$added += wpcg_notice_add( $row );
		}
	}

	// Items no longer published: their pending rows stop.
	if ( ! $first ) {
		$kinds = array( 'event' => array( 'event_new', 'event_reminder', 'event_today', 'event_changed', 'event_cancelled' ), 'deal' => array( 'deal_new', 'deal_ending' ), 'business' => array( 'business_new' ), 'news' => array( 'news_new' ) );
		foreach ( $kinds as $type => $list ) {
			foreach ( array_diff( array_map( 'intval', (array) ( $known[ $type ] ?? array() ) ), $pub[ $type ] ) as $gone ) {
				wpcg_notice_cancel( $gone, $list );
			}
		}
	}

	// The newsletter: a new issue on the home page.
	$letter = function_exists( 'wpcg_app_home_newsletter' ) ? wpcg_app_home_newsletter() : null;
	$issue  = is_array( $letter ) ? trim( (string) ( $letter['url'] ?: $letter['title'] ) ) : '';
	if ( '' !== $issue ) {
		$seen = get_option( 'wpcg_app_notices_newsletter' );
		if ( false !== $seen && $seen !== $issue ) {
			$added += wpcg_notice_add( array( 'notice_key' => 'newsletter_new:' . substr( sha1( $issue ), 0, 16 ), 'kind' => 'newsletter_new', 'title' => 'New newsletter: ' . $letter['title'], 'message' => 'The latest community newsletter is out.', 'link' => (string) ( $letter['url'] ?: $letter['archive'] ), 'send_at' => $stamp, 'expires_at' => $now->modify( '+3 days' )->format( 'Y-m-d H:i:s' ) ) );
		}
		update_option( 'wpcg_app_notices_newsletter', $issue, false );
	}

	update_option( 'wpcg_app_notices_known', $pub, false );
	$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'expired' WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < %s", $stamp ) ); // phpcs:ignore
	return array( 'ok' => true, 'added' => $added, 'first' => $first );
}

/* ---------- Sending ---------- */

/** The site's push keys, made on first use and kept in an option (never in the code). */
function wpcg_notice_vapid() {
	$keys = get_option( 'wpcg_app_vapid' );
	if ( ! is_array( $keys ) || empty( $keys['private'] ) || empty( $keys['public'] ) ) {
		$keys = wpcg_push_new_keys();
		if ( ! $keys ) {
			return null;
		}
		add_option( 'wpcg_app_vapid', $keys, '', false );
		$keys = get_option( 'wpcg_app_vapid' );
	}
	return array( 'private' => $keys['private'], 'public' => $keys['public'], 'subject' => home_url( '/app/' ) );
}

/**
 * The in-app address a tap opens: the item's detail screen in the app, or the app's front for anything else.
 * $app is the app the phone signed up in (wpcg_notice_sub_app): its own subdomain, or /app/ on the site.
 */
function wpcg_notice_app_link( $link, $app = 'wpcg' ) {
	$apps = function_exists( 'wpcg_app_instances' ) ? wpcg_app_instances() : array();
	$base = ! empty( $apps[ $app ]['host'] )
		? 'https://' . $apps[ $app ]['host'] . $apps[ $app ]['path']
		: rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . ( $apps[ $app ]['path'] ?? '/app/' );
	$link = (string) $link;
	if ( preg_match( '#^https?://#i', $link ) && ! preg_match( '#\.pdf(\?|$)#i', $link ) ) {
		return $base . 'view?u=' . rawurlencode( $link );
	}
	return $base . ( 0 === strpos( $link, 'alerts' ) ? 'alerts' : '' );
}

function wpcg_notice_payload( array $row, DateTimeImmutable $now, $app = 'wpcg' ) {
	return wp_json_encode(
		array(
			'title' => wpcg_notice_title_now( $row, $now ),
			'body'  => (string) $row['message'],
			'url'   => wpcg_notice_app_link( $row['link'], $app ),
			'tag'   => 'wpcg-' . $row['kind'] . '-' . (int) $row['item_id'],
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
}

/** Sends one payload to one phone; drops the phone when the push service says it is gone. */
function wpcg_notice_push_one( array $sub, $payload, $vapid ) {
	global $wpdb;
	$status = wpcg_push_send( $sub, $payload, $vapid );
	if ( 404 === $status || 410 === $status ) {
		$wpdb->delete( wpcg_notice_push_table(), array( 'id' => (int) $sub['id'] ) );
	} elseif ( $status < 200 || $status >= 300 ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . wpcg_notice_push_table() . ' SET fails = fails + 1 WHERE id = %d', (int) $sub['id'] ) ); // phpcs:ignore
	}
	return $status >= 200 && $status < 300;
}

/** Sends what is due, outside quiet hours. Rows go out to the phones whose switch for that kind is on. */
function wpcg_notice_send_due() {
	global $wpdb;
	$now = new DateTimeImmutable( 'now', wpcg_notice_zone() );
	if ( wpcg_notice_quiet( $now ) || get_transient( 'wpcg_app_notices_sending' ) ) {
		return 0;
	}
	set_transient( 'wpcg_app_notices_sending', 1, 5 * MINUTE_IN_SECONDS );
	$t     = wpcg_notice_table();
	$stamp = $now->format( 'Y-m-d H:i:s' );
	$due   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'pending' AND send_at IS NOT NULL AND send_at <= %s AND ( expires_at IS NULL OR expires_at > %s ) ORDER BY send_at ASC LIMIT 20", $stamp, $stamp ), ARRAY_A ); // phpcs:ignore
	$vapid = $due ? wpcg_notice_vapid() : null;
	$subs  = $due ? $wpdb->get_results( 'SELECT * FROM ' . wpcg_notice_push_table() . ' WHERE fails < 5 ORDER BY id ASC LIMIT 3000', ARRAY_A ) : array(); // phpcs:ignore
	$kinds = wpcg_notice_kinds();
	$done  = 0;
	foreach ( (array) $due as $row ) {
		// Marked first, so a slow push service can't make a second run send it again.
		$claimed = $wpdb->update( $t, array( 'status' => 'sending' ), array( 'wdt_ID' => (int) $row['wdt_ID'], 'status' => 'pending' ) );
		if ( ! $claimed ) {
			continue;
		}
		$group    = $kinds[ $row['kind'] ] ?? '';
		$payloads = array();
		$sent     = 0;
		foreach ( (array) $subs as $sub ) {
			// A phone in a brand app (the P&C app) gets only that brand's items (wpcg_notice_for_app).
			$app = wpcg_notice_sub_app( $sub );
			if ( ! $vapid || ! in_array( $group, explode( ',', (string) $sub['alert_groups'] ), true ) || ! wpcg_notice_for_app( $row, $app ) ) {
				continue;
			}
			$payloads[ $app ] = $payloads[ $app ] ?? wpcg_notice_payload( $row, $now, $app );
			if ( wpcg_notice_push_one( $sub, $payloads[ $app ], $vapid ) ) {
				++$sent;
			}
		}
		$wpdb->update( $t, array( 'status' => 'sent', 'sent_at' => current_time( 'mysql' ), 'devices' => $sent ), array( 'wdt_ID' => (int) $row['wdt_ID'] ) );
		++$done;
	}
	delete_transient( 'wpcg_app_notices_sending' );
	return $done;
}

function wpcg_notice_tick() {
	if ( get_transient( 'wpcg_app_notices_syncing' ) ) {
		return;
	}
	set_transient( 'wpcg_app_notices_syncing', 1, 2 * MINUTE_IN_SECONDS );
	wpcg_notice_sync();
	delete_transient( 'wpcg_app_notices_syncing' );
	wpcg_notice_send_due();
}

/* ---------- Hooks ---------- */

add_action( WPCG_NOTICE_TICK, 'wpcg_notice_tick' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( WPCG_NOTICE_TICK ) ) {
			wp_schedule_event( time() + 120, 'wpcg_app_15min', WPCG_NOTICE_TICK );
		}
	}
);

// A publish, an edit of a published item or an unpublish asks for a sync a minute later.
add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		$types = array( 'tribe_events', 'wpcg_partner_offer', defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir', 'post', 'page' );
		if ( ( 'publish' === $new || 'publish' === $old ) && in_array( $post->post_type, $types, true ) && ! wp_next_scheduled( WPCG_NOTICE_TICK, array( 'soon' ) ) ) {
			wp_schedule_single_event( time() + 60, WPCG_NOTICE_TICK, array( 'soon' ) );
		}
	},
	10,
	3
);

/* ---------- The app's endpoints ---------- */

/** A small JSON body from the app, or null. */
function wpcg_notice_body() {
	$raw = (string) file_get_contents( 'php://input', false, null, 0, 4096 );
	$data = json_decode( $raw, true );
	return is_array( $data ) ? $data : null;
}

/** Only the app's own pages may change subscriptions (a browser sends Origin on these requests). */
function wpcg_notice_same_origin() {
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
	$home   = wp_parse_url( home_url( '/' ) );
	$ok     = array( strtolower( $home['scheme'] . '://' . $home['host'] ) );
	foreach ( function_exists( 'wpcg_app_instances' ) ? wpcg_app_instances() : array() as $app ) {
		if ( '' !== $app['host'] ) {
			$ok[] = 'https://' . $app['host']; // the app's own subdomain
		}
	}
	return '' === $origin || in_array( strtolower( $origin ), $ok, true );
}

function wpcg_notice_clean_groups( $list ) {
	$all = array_keys( wpcg_notice_groups() );
	return implode( ',', array_values( array_intersect( $all, array_map( 'strval', (array) $list ) ) ) );
}

/*
 * Brand apps (21 Dec 2026). A phone that turns alerts on in an app other than /app/ (its own subdomain, or the P&C
 * app) is marked with "app:<id>" after its switches in alert_groups, so the table needs no new column and phones
 * that signed up at /app/ are unchanged. A brand app's phones get only alerts about that brand's own items.
 */

/** The app a phone signed up in: "wpcg" (/app/) unless its switches carry an "app:<id>" mark. */
function wpcg_notice_sub_app( array $sub ) {
	foreach ( explode( ',', (string) ( $sub['alert_groups'] ?? '' ) ) as $g ) {
		if ( 0 === strpos( $g, 'app:' ) ) {
			return substr( $g, 4 );
		}
	}
	return 'wpcg';
}

/** The brand of an app id ("pnc" for the P&C app), "wpcg" otherwise. */
function wpcg_notice_app_brand( $app ) {
	$apps = function_exists( 'wpcg_app_instances' ) ? wpcg_app_instances() : array();
	return $apps[ $app ]['brand'] ?? 'wpcg';
}

/** Whether an alert row goes to phones in this app: every row in a WPCG app, only the brand's items in a brand app. */
function wpcg_notice_for_app( array $row, $app ) {
	static $owned = array();
	$brand = wpcg_notice_app_brand( $app );
	if ( 'wpcg' === $brand ) {
		return true;
	}
	if ( ! isset( $owned[ $brand ] ) ) {
		$fn              = function_exists( 'wpcg_brands' ) ? ( wpcg_brands()[ $brand ]['owned'] ?? '' ) : '';
		$owned[ $brand ] = $fn ? array_flip( call_user_func( $fn )['ids'] ) : array();
	}
	return ! empty( $row['item_id'] ) && isset( $owned[ $brand ][ (string) (int) $row['item_id'] ] );
}

/** The app this request came from, as an id: the subdomain or folder it was served at. */
function wpcg_notice_request_app() {
	return function_exists( 'wpcg_app_current_instance' ) ? wpcg_app_current_instance()['id'] : 'wpcg';
}

/** /app/api/alerts (GET): the latest sent alerts, for the bell. /app/api/push/* (POST): the phone's switches. */
function wpcg_notice_route( $rel ) {
	global $wpdb;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	if ( 'api/alerts' === $rel ) {
		wpcg_notice_install();
		$rows = WPCG_NOTICE_DB === get_option( 'wpcg_app_notices_db' )
			? $wpdb->get_results( 'SELECT wdt_ID, kind, item_id, title, message, link, sent_at FROM ' . wpcg_notice_table() . " WHERE status = 'sent' ORDER BY sent_at DESC, wdt_ID DESC LIMIT 30", ARRAY_A ) // phpcs:ignore
			: array();
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( ! wpcg_notice_for_app( array( 'item_id' => $r['item_id'] ?? 0 ), wpcg_notice_request_app() ) ) {
				continue;
			}
			$out[] = array( 'id' => (int) $r['wdt_ID'], 'kind' => $r['kind'], 'group' => wpcg_notice_kinds()[ $r['kind'] ] ?? '', 'title' => $r['title'], 'message' => $r['message'], 'url' => preg_match( '#^https?://#i', (string) $r['link'] ) ? $r['link'] : '', 'at' => $r['sent_at'] );
		}
		wpcg_app_send_json( wpcg_app_json( array( 'alerts' => $out, 'groups' => wpcg_notice_groups() ) ) );
	}
	if ( 'api/push/key' === $rel ) {
		$vapid = wpcg_notice_vapid();
		wpcg_app_send_json( wpcg_app_json( array( 'key' => $vapid ? $vapid['public'] : '' ) ) );
	}
	if ( 'POST' !== $method || ! wpcg_notice_same_origin() ) {
		wpcg_app_send_json( '{"error":"Not allowed."}', 405 );
	}
	wpcg_notice_install();
	$body = wpcg_notice_body();
	$end  = is_array( $body['subscription'] ?? null ) ? (string) ( $body['subscription']['endpoint'] ?? '' ) : (string) ( $body['endpoint'] ?? '' );
	if ( ! wpcg_push_endpoint_ok( $end ) ) {
		wpcg_app_send_json( '{"error":"That is not a push service address."}', 400 );
	}
	$table = wpcg_notice_push_table();
	$hash  = sha1( $end );
	$now   = current_time( 'mysql' );
	if ( 'api/push/subscribe' === $rel ) {
		$keys = $body['subscription']['keys'] ?? array();
		$p256 = (string) ( $keys['p256dh'] ?? '' );
		$auth = (string) ( $keys['auth'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{80,120}$/', $p256 ) || ! preg_match( '/^[A-Za-z0-9_-]{16,40}$/', $auth ) ) {
			wpcg_app_send_json( '{"error":"The phone sent incomplete keys."}', 400 );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$limit = 'wpcg_app_sub_' . md5( $ip );
		$count = (int) get_transient( $limit );
		$exist = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE endpoint_hash = %s", $hash ) ); // phpcs:ignore
		if ( ! $exist && ( $count >= 20 || (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) >= 5000 ) ) { // phpcs:ignore
			wpcg_app_send_json( '{"error":"Too many sign-ups. Try again later."}', 429 );
		}
		set_transient( $limit, $count + 1, HOUR_IN_SECONDS );
		$groups = wpcg_notice_clean_groups( $body['groups'] ?? array_keys( array_filter( wpcg_notice_groups() ) ) );
		$app    = wpcg_notice_request_app();
		$stored = 'wpcg' === $app ? $groups : trim( $groups . ',app:' . $app, ',' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (endpoint_hash, endpoint, p256dh, auth, alert_groups, created_at, seen_at, fails) VALUES (%s,%s,%s,%s,%s,%s,%s,0) ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth), alert_groups = VALUES(alert_groups), seen_at = VALUES(seen_at), fails = 0", $hash, $end, $p256, $auth, $stored, $now, $now ) ); // phpcs:ignore
		wpcg_app_send_json( wpcg_app_json( array( 'ok' => true, 'groups' => '' === $groups ? array() : explode( ',', $groups ) ) ) );
	}
	if ( 'api/push/unsubscribe' === $rel ) {
		$wpdb->delete( $table, array( 'endpoint_hash' => $hash ) );
		wpcg_app_send_json( '{"ok":true}' );
	}
	if ( 'api/push/test' === $rel ) {
		$sub = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE endpoint_hash = %s", $hash ), ARRAY_A ); // phpcs:ignore
		if ( ! $sub ) {
			wpcg_app_send_json( '{"error":"Alerts are not on for this phone."}', 404 );
		}
		if ( get_transient( 'wpcg_app_test_' . $hash ) ) {
			wpcg_app_send_json( '{"error":"A test was sent a moment ago."}', 429 );
		}
		set_transient( 'wpcg_app_test_' . $hash, 1, 30 );
		$vapid   = wpcg_notice_vapid();
		$app     = wpcg_notice_sub_app( $sub );
		$name    = 'pnc' === wpcg_notice_app_brand( $app ) ? 'P&C' : 'WPCG';
		$payload = wp_json_encode( array( 'title' => $name . ' test alert', 'body' => 'Alerts are on for this phone.', 'url' => wpcg_notice_app_link( 'alerts', $app ), 'tag' => 'wpcg-test' ), JSON_UNESCAPED_SLASHES );
		$ok      = $vapid && wpcg_notice_push_one( $sub, $payload, $vapid );
		wpcg_app_send_json( $ok ? '{"ok":true}' : '{"error":"The push service did not take the test."}', $ok ? 200 : 502 );
	}
	wpcg_app_send_json( '{"error":"Not found."}', 404 );
}
