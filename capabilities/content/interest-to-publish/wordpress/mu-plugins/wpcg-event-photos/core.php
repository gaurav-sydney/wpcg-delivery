<?php
/**
 * Event photos: the entry point's rules (entry-points.yaml, event_photo), its table, submit and the decision reconcile.
 */

defined( 'ABSPATH' ) || exit;

const WPCG_PHOTOS_MAX       = 10;
const WPCG_PHOTOS_MAX_BYTES = 10485760;            // 10 MB
const WPCG_PHOTOS_TYPES     = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic' );
const WPCG_PHOTOS_OPEN_DAYS = 7;                   // R-M4: open until 7 days after the event ends

function wpcg_photos_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcg_photos';
}

function wpcg_photos_install() {
	if ( get_option( 'wpcg_photos_db' ) === WPCG_PHOTOS_VERSION ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . wpcg_photos_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			title varchar(190) NOT NULL DEFAULT '',
			mime varchar(40) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			store_key varchar(190) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'private',
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			drive_file_id varchar(190) NOT NULL DEFAULT '',
			drive_status varchar(20) NOT NULL DEFAULT '',
			uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY item_id (item_id),
			KEY event_status (event_id, status)
		) $c;"
	);
	update_option( 'wpcg_photos_db', WPCG_PHOTOS_VERSION, false );
}
add_action( 'init', 'wpcg_photos_install', 6 );

/** The entry point, added to the engine's type registry by configuration (the engine's own filter). */
add_filter(
	'wpcg_appr_types',
	static function ( $types ) {
		$types['event_photo'] = array(
			'label'   => 'Event photos',
			'blurb'   => 'Photos from a WPCG event, for its gallery.',
			'who'     => 'signed_in',      // entry-points.yaml; engine 0.2.0 knows it (any signed-in user)
			'publish' => 'gallery',        // engine 0.2.0 calls wpcg_appr_publish_gallery / wpcg_appr_reject_gallery below
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Upload', 'kind' => 'text' ),
				array( 'key' => 'event', 'label' => 'Event', 'kind' => 'text' ),
				array( 'key' => 'photos', 'label' => 'Photos', 'kind' => 'text' ),
				array( 'key' => 'terms', 'label' => 'Terms', 'kind' => 'text' ),
			),
		);
		return $types;
	}
);

/** The event as the photo screens show it, or null. Only published WPCG events (never a P&C-tagged one). */
function wpcg_photos_event( $id ) {
	$p = get_post( (int) $id );
	if ( ! $p || 'tribe_events' !== $p->post_type || 'publish' !== $p->post_status ) {
		return null;
	}
	if ( taxonomy_exists( 'wpcg_owner' ) && has_term( 'pnc', 'wpcg_owner', $p ) ) {
		return null;
	}
	$start = (string) get_post_meta( $p->ID, '_EventStartDate', true );
	$end   = (string) get_post_meta( $p->ID, '_EventEndDate', true ) ?: $start;
	$venue = '';
	$vid   = (int) get_post_meta( $p->ID, '_EventVenueID', true );
	if ( $vid ) {
		$venue = get_the_title( $vid );
	}
	$tz     = wp_timezone();
	$to_iso = static function ( $local ) use ( $tz ) {
		if ( ! $local ) {
			return '';
		}
		$d = date_create_immutable( $local, $tz );
		return $d ? $d->format( DATE_ATOM ) : '';
	};
	$closes = $end ? date_create_immutable( $end, $tz ) : null;
	$open   = $closes && ( current_datetime() <= $closes->modify( '+' . WPCG_PHOTOS_OPEN_DAYS . ' days' ) );
	return array(
		'id'     => $p->ID,
		'title'  => get_the_title( $p ),
		'start'  => $to_iso( $start ),
		'end'    => $to_iso( $end ),
		'venue'  => $venue,
		'link'   => get_permalink( $p ),
		'status' => 'publish',
		'tenant' => 'wpcg',
		'open'   => (bool) $open,
	);
}

/** R-S3: event photos accept any signed-in user. */
function wpcg_photos_can_send( $user_id ) {
	return (int) $user_id > 0;
}

/**
 * Checks an upload before anything is stored (also the preview). $photos: list of {title, type, size}.
 * Returns true or WP_Error with the contract's error code.
 */
function wpcg_photos_check( $user_id, $event_id, array $photos, $terms ) {
	if ( ! wpcg_photos_can_send( $user_id ) ) {
		return new WP_Error( 'forbidden', 'Sign in to send photos.', array( 'status' => 401 ) );
	}
	if ( true !== $terms ) {
		return new WP_Error( 'terms_required', 'Tick the photo terms first.', array( 'status' => 400 ) );
	}
	if ( count( $photos ) < 1 || count( $photos ) > WPCG_PHOTOS_MAX ) {
		return new WP_Error( 'invalid_input', 'Send 1 to ' . WPCG_PHOTOS_MAX . ' photos.', array( 'status' => 400 ) );
	}
	foreach ( $photos as $p ) {
		if ( ! in_array( (string) ( $p['type'] ?? '' ), WPCG_PHOTOS_TYPES, true ) || (int) ( $p['size'] ?? 0 ) < 1 || (int) $p['size'] > WPCG_PHOTOS_MAX_BYTES ) {
			return new WP_Error( 'invalid_input', 'Photos must be JPEG, PNG, WebP or HEIC, up to 10 MB each.', array( 'status' => 400 ) );
		}
	}
	$ev = wpcg_photos_event( $event_id );
	if ( ! $ev || ! $ev['open'] ) {
		return new WP_Error( 'photos_closed', 'Photos have closed for this event.', array( 'status' => 400 ) );
	}
	return true;
}

/**
 * Stores an upload: originals into the private store, one submission row in the engine's table (in review), the
 * engine's log line and its "received" and "for your vote" mails. $files: list of {name, type, size, tmp_name}.
 * Returns the engine item or WP_Error.
 */
function wpcg_photos_submit( $user_id, $event_id, array $files, $terms ) {
	global $wpdb;
	$meta = array_map( static fn( $f ) => array( 'title' => $f['name'], 'type' => $f['type'], 'size' => $f['size'] ), $files );
	$ok   = wpcg_photos_check( $user_id, $event_id, $meta, $terms );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	foreach ( $files as $f ) {       // the real type, not the browser's word for it
		$real = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic' ) );
		if ( empty( $real['type'] ) ) {
			return new WP_Error( 'invalid_input', $f['name'] . ' is not a JPEG, PNG, WebP or HEIC photo.', array( 'status' => 400 ) );
		}
	}
	if ( ! function_exists( 'wpcg_appr_install' ) ) {
		return new WP_Error( 'engine', 'The approvals engine is not installed.', array( 'status' => 503 ) );
	}
	wpcg_appr_install();
	$ev    = wpcg_photos_event( $event_id );
	$n     = count( $files );
	$title = $ev['title'] . ': ' . $n . ' photo' . ( 1 === $n ? '' : 's' );
	$f     = array( 'title' => $title, 'event' => $ev['title'], 'event_id' => $ev['id'], 'photos' => (string) $n, 'terms' => 'ticked ' . current_time( 'mysql' ) );
	$row   = array(
		'type'         => 'event_photo',
		'status'       => 'review',
		'title'        => mb_substr( $title, 0, 255 ),
		'summary'      => mb_substr( $n . ' photo' . ( 1 === $n ? '' : 's' ) . ' for ' . $ev['title'], 0, 255 ),
		'fields'       => wp_json_encode( $f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		'submitter_id' => (int) $user_id,
		'plan'         => ( function_exists( 'wpcg_appr_member_plan' ) && wpcg_appr_member_plan( $user_id ) ) ? wpcg_appr_member_plan( $user_id )['label'] : 'Free account',
		'file_id'      => 0,
		'source'       => 'form',
		'is_test'      => function_exists( 'wpcg_appr_staging' ) && wpcg_appr_staging() ? 1 : 0,
		'created_at'   => current_time( 'mysql' ),
	);
	if ( ! $wpdb->insert( wpcg_appr_table( 'items' ), $row ) ) {
		return new WP_Error( 'db', 'Could not save the upload.', array( 'status' => 500 ) );
	}
	$item_id = (int) $wpdb->insert_id;
	foreach ( $files as $file ) {
		$key = wpcg_photos_store()->put( $item_id, $file['tmp_name'], $file['name'] );
		if ( is_wp_error( $key ) ) {
			wpcg_appr_log( $item_id, 'photos', 'store failed: ' . $key->get_error_message(), $user_id );
			return $key;
		}
		$wpdb->insert(
			wpcg_photos_table(),
			array(
				'item_id'     => $item_id,
				'event_id'    => $ev['id'],
				'title'       => mb_substr( sanitize_file_name( $file['name'] ), 0, 190 ),
				'mime'        => $file['type'],
				'size'        => (int) $file['size'],
				'store_key'   => $key,
				'status'      => 'private',
				'uploaded_by' => (int) $user_id,
				'created_at'  => current_time( 'mysql' ),
			)
		);
		wpcg_photos_drive_store( (int) $wpdb->insert_id );   // the Drive copy (pending folder); queued if n8n can't take it now
	}
	wpcg_appr_log( $item_id, 'submitted', "event_photo via app: {$n} photos for event {$ev['id']}, private store " . wpcg_photos_store()->name(), $user_id );
	wpcg_appr_notify_submitted( wpcg_appr_get( $item_id ) );
	return wpcg_appr_get( $item_id );
}

/** Photos as the screens show them; $private_ok lets the owner and the committee see thumbnails of private ones. */
function wpcg_photos_rows( $where_sql, array $args, $private_ok = false ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . " WHERE $where_sql ORDER BY id", $args ), ARRAY_A ); // phpcs:ignore
	$out  = array();
	foreach ( $rows as $r ) {
		if ( 'published' === $r['status'] && $r['attachment_id'] ) {
			$url   = (string) wp_get_attachment_image_url( (int) $r['attachment_id'], 'large' );
			$thumb = (string) wp_get_attachment_image_url( (int) $r['attachment_id'], 'medium' );
		} elseif ( $private_ok ) {
			$url   = home_url( '/app/api/photos/thumb/' . $r['id'] . '?size=large' );
			$thumb = home_url( '/app/api/photos/thumb/' . $r['id'] );
		} else {
			continue;
		}
		$out[] = array(
			'id'            => (int) $r['id'],
			'submission_id' => (int) $r['item_id'],
			'event_id'      => (int) $r['event_id'],
			'title'         => $r['title'],
			'url'           => $url,
			'thumb'         => $thumb,
			'status'        => $r['status'],
			'uploaded_by'   => (int) $r['uploaded_by'],
		);
	}
	return $out;
}

/**
 * The gallery-publish job (#45), run after any decision: approved uploads get a web copy in WordPress media and their
 * originals move to the approved folder; rejected ones move to the rejected folder and never leave the private store.
 * Idempotent: only photos still marked private are touched. Returns a count of photos handled.
 */
function wpcg_photos_settle_item( $item_id, $decision ) {
	global $wpdb;
	$done   = 0;
	$photos = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . " WHERE item_id = %d AND status = 'private'", (int) $item_id ), ARRAY_A ); // phpcs:ignore
	foreach ( $photos as $p ) {
		if ( 'rejected' === $decision ) {
			wpcg_photos_store()->move( $p['store_key'], 'rejected' );
			$wpdb->update( wpcg_photos_table(), array( 'status' => 'rejected' ), array( 'id' => (int) $p['id'] ) );
			++$done;
			continue;
		}
		$att = wpcg_photos_publish_copy( $p );
		if ( is_wp_error( $att ) ) {
			wpcg_appr_log( (int) $item_id, 'photos', 'publish failed for photo ' . $p['id'] . ': ' . $att->get_error_message(), 0 );
			continue;
		}
		wpcg_photos_store()->move( $p['store_key'], 'approved' );
		$wpdb->update( wpcg_photos_table(), array( 'status' => 'published', 'attachment_id' => $att ), array( 'id' => (int) $p['id'] ) );
		wpcg_photos_drive_approve( (int) $p['id'] );
		++$done;
	}
	return $done;
}

function wpcg_photos_reconcile() {
	global $wpdb;
	if ( ! function_exists( 'wpcg_appr_table' ) ) {
		return 0;
	}
	$items = $wpdb->get_results( 'SELECT DISTINCT i.id, i.status FROM ' . wpcg_appr_table( 'items' ) . ' i JOIN ' . wpcg_photos_table() . " p ON p.item_id = i.id WHERE i.type = 'event_photo' AND i.status IN ('approved','rejected') AND p.status = 'private'", ARRAY_A ); // phpcs:ignore
	$done  = 0;
	foreach ( $items as $it ) {
		$done += wpcg_photos_settle_item( (int) $it['id'], $it['status'] );
		wpcg_appr_log( (int) $it['id'], 'photos', 'backstop: ' . ( 'approved' === $it['status'] ? 'gallery: published web copies' : 'kept private (rejected; Drive original left in pending)' ), 0 );
	}
	// Drive copies that n8n could not take at upload time (not published yet, down): retry them.
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . wpcg_photos_table() . " WHERE drive_status IN ('queued','failed') ORDER BY id LIMIT 20" ) as $pid ) { // phpcs:ignore
		wpcg_photos_drive_store( (int) $pid );
	}
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . wpcg_photos_table() . " WHERE status = 'published' AND drive_status = 'pending' ORDER BY id LIMIT 20" ) as $pid ) { // phpcs:ignore
		wpcg_photos_drive_approve( (int) $pid );
	}
	return $done;
}

// Engine 0.2.0: the committee's decision runs the gallery step here, whatever screen cast the vote.
add_filter(
	'wpcg_appr_publish_gallery',
	static function ( $line, $item ) {
		if ( null !== $line || 'event_photo' !== ( $item['type'] ?? '' ) ) {
			return $line;
		}
		$n = wpcg_photos_settle_item( (int) $item['id'], 'approved' );
		return 'gallery: published ' . $n . ' web cop' . ( 1 === $n ? 'y' : 'ies' ) . '; originals to Drive approved';
	},
	10,
	2
);
add_filter(
	'wpcg_appr_reject_gallery',
	static function ( $line, $item ) {
		if ( null !== $line || 'event_photo' !== ( $item['type'] ?? '' ) ) {
			return $line;
		}
		$n = wpcg_photos_settle_item( (int) $item['id'], 'rejected' );
		return 'kept private: ' . $n . ' photo' . ( 1 === $n ? '' : 's' ) . ' (Drive original left in pending)';
	},
	10,
	2
);

/** Makes the web-size copy (longest side 1600 px, metadata stripped by the editor) and adds it to WordPress media. */
function wpcg_photos_publish_copy( array $p ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$src = wpcg_photos_store()->local_copy( $p['store_key'] );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	$ed = wp_get_image_editor( $src );
	if ( is_wp_error( $ed ) ) {
		return $ed;
	}
	$ed->resize( 1600, 1600, false );
	$up   = wp_upload_dir();
	$name = wp_unique_filename( $up['path'], 'event-' . (int) $p['event_id'] . '-photo-' . (int) $p['id'] . '.jpg' );
	$out  = $ed->save( trailingslashit( $up['path'] ) . $name, 'image/jpeg' );
	if ( is_wp_error( $out ) ) {
		return $out;
	}
	$att = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => 'Event photo ' . (int) $p['id'],
			'post_status'    => 'inherit',
			'post_parent'    => (int) $p['event_id'],
		),
		$out['path']
	);
	if ( ! $att || is_wp_error( $att ) ) {
		return new WP_Error( 'media', 'Could not add the web copy to media.' );
	}
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $out['path'] ) );
	update_post_meta( $att, '_wpcg_event_photo', (int) $p['id'] );
	return (int) $att;
}

// Run the reconcile after any approvals vote (the engine's own screen included), and every 5 minutes as a backstop.
add_action(
	'shutdown',
	static function () {
		if ( ! empty( $GLOBALS['wpcg_appr_route'] ) && 'vote' === $GLOBALS['wpcg_appr_route'] ) {
			wpcg_photos_reconcile();
		}
	}
);
add_filter(
	'cron_schedules',
	static function ( $s ) {
		$s['wpcg_photos_5min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes (event photos)' );
		return $s;
	}
);
add_action( 'wpcg_photos_reconcile', 'wpcg_photos_reconcile' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'wpcg_photos_reconcile' ) ) {
			wp_schedule_event( time() + 300, 'wpcg_photos_5min', 'wpcg_photos_reconcile' );
		}
	}
);
