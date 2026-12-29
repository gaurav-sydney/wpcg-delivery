<?php
/**
 * Event photos: the entry point's rules (entry-points.yaml, event_photo), its table, submit and the decision reconcile.
 */

defined( 'ABSPATH' ) || exit;

const WPCG_PHOTOS_MAX       = 10;
const WPCG_PHOTOS_MAX_BYTES = 10485760;            // 10 MB
const WPCG_PHOTOS_TYPES     = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic' );
const WPCG_PHOTOS_OPEN_DAYS = 7;                   // R-M4: open until 7 days after the event ends

/* ---------- Settings (P10 #94): the same code on staging and live; what differs is configuration ---------- */

/**
 * Event photo settings, kept inside the approvals engine's own settings (option wpcg_appr_settings, key 'photos'), so
 * there is one settings store. Unset keys take these defaults. Going to production is a settings change:
 *   terms          array( version, text ) — empty means the draft proposal (staging only; elsewhere uploads wait)
 *   children_rule  a line the committee sees on each upload, e.g. the rule for photos of children ('' = none)
 *   who_may_send   'signed_in' (any account) or 'members' (paid members and the committee)
 *   who_may_ask    'signed_in' (anyone signed in may ask for a take-down) or 'nobody' (the committee acts alone)
 *   max_photos, max_mb, open_days, web_px, phone_px, asks_per_day
 *   workflow_url   the Drive workflow's address (or constant WPCG_PHOTOS_N8N_URL in wp-config.php, which wins)
 * The engine's door 'photos' says whether this site takes photos at all (open on staging; elsewhere when listed).
 */
function wpcg_photos_settings() {
	$defaults = array(
		'terms'         => array(),
		'children_rule' => '',
		'who_may_send'  => 'signed_in',
		'who_may_ask'   => 'signed_in',
		'max_photos'    => WPCG_PHOTOS_MAX,
		'max_mb'        => (int) ( WPCG_PHOTOS_MAX_BYTES / 1048576 ),
		'open_days'     => WPCG_PHOTOS_OPEN_DAYS,
		'web_px'        => 1600,
		'phone_px'      => 2560,
		'asks_per_day'  => 5,
		'workflow_url'  => '',
	);
	$engine = function_exists( 'wpcg_appr_settings' ) ? wpcg_appr_settings() : (array) get_option( 'wpcg_appr_settings', array() );
	$mine   = isset( $engine['photos'] ) && is_array( $engine['photos'] ) ? $engine['photos'] : array();
	return array_merge( $defaults, $mine );
}

/** Whether this site takes photos: the engine's door 'photos' (open on staging, elsewhere only when the settings list it). */
function wpcg_photos_site_open() {
	if ( function_exists( 'wpcg_appr_door' ) ) {
		return (bool) wpcg_appr_door( 'photos' );
	}
	$staging = function_exists( 'wpcg_appr_staging' ) && wpcg_appr_staging();
	$s       = (array) get_option( 'wpcg_appr_settings', array() );
	return $staging || in_array( 'photos', (array) ( $s['doors'] ?? array() ), true );
}

function wpcg_photos_limits() {
	$s = wpcg_photos_settings();
	return array( 'max' => max( 1, (int) $s['max_photos'] ), 'bytes' => max( 1, (int) $s['max_mb'] ) * 1048576, 'types' => WPCG_PHOTOS_TYPES, 'edge' => (int) $s['phone_px'] );
}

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
			'who'     => 'members' === wpcg_photos_settings()['who_may_send'] ? 'members' : 'signed_in',   // a setting (P10)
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
	$open   = $closes && ( current_datetime() <= $closes->modify( '+' . (int) wpcg_photos_settings()['open_days'] . ' days' ) );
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

/* ---------- Photo terms (P4 #74) ---------- */

/** The proposal shown until WPCG sets its own terms (option wpcg_photos_terms = array( version, text )). */
const WPCG_PHOTOS_TERMS_DRAFT = array(
	'version' => 'photos-terms-draft-1',
	'text'    => "By sending photos to WPCG you confirm that:\n1. You took the photos, or have the right to share them.\n2. People who can be recognised in them are happy to appear. For any child who can be recognised, you are their parent or guardian and you agree.\n3. The WPCG committee may choose not to use them. Approved photos may appear in the event gallery on the WPCG website and app, and in WPCG's own posts about the event.\n4. WPCG keeps the original privately and shows a smaller copy. WPCG does not sell photos or give them to others.\n5. You can ask for a photo to be taken down at any time from the gallery, and the committee will remove it.",
);

/** The terms in force: array( version, text, draft ). Draft is true until WPCG sets its own. */
function wpcg_photos_terms() {
	$t = wpcg_photos_settings()['terms'];
	if ( is_array( $t ) && ! empty( $t['version'] ) && ! empty( $t['text'] ) ) {
		return array( 'version' => (string) $t['version'], 'text' => (string) $t['text'], 'draft' => false );
	}
	return WPCG_PHOTOS_TERMS_DRAFT + array( 'draft' => true );
}

/** Staging takes uploads under the draft terms; any other site waits for real terms in its settings. */
function wpcg_photos_staging() {
	return function_exists( 'wpcg_appr_staging' ) && wpcg_appr_staging();
}

/** R-S3: event photos accept any signed-in user. */
function wpcg_photos_can_send( $user_id ) {
	if ( (int) $user_id < 1 ) {
		return false;
	}
	if ( 'members' !== wpcg_photos_settings()['who_may_send'] ) {
		return true;
	}
	return ( function_exists( 'wpcg_appr_is_committee' ) && wpcg_appr_is_committee( $user_id ) ) || ( function_exists( 'wpcg_appr_member_plan' ) && wpcg_appr_member_plan( $user_id ) );
}

/**
 * Checks an upload before anything is stored (also the preview). $photos: list of {title, type, size}.
 * Returns true or WP_Error with the contract's error code.
 */
function wpcg_photos_check( $user_id, $event_id, array $photos, $terms ) {
	if ( ! wpcg_photos_site_open() ) {
		return new WP_Error( 'not_open', 'Photos are not open on this site yet.', array( 'status' => 403 ) );
	}
	if ( ! wpcg_photos_can_send( $user_id ) ) {
		return new WP_Error( 'forbidden', $user_id ? 'Photos are for WPCG members.' : 'Sign in to send photos.', array( 'status' => $user_id ? 403 : 401 ) );
	}
	if ( true !== $terms ) {
		return new WP_Error( 'terms_required', 'Tick the photo terms first.', array( 'status' => 400 ) );
	}
	if ( wpcg_photos_terms()['draft'] && ! wpcg_photos_staging() ) {
		return new WP_Error( 'terms_not_set', 'Photos open once WPCG has set its photo terms.', array( 'status' => 503 ) );
	}
	$lim = wpcg_photos_limits();
	if ( count( $photos ) < 1 || count( $photos ) > $lim['max'] ) {
		return new WP_Error( 'invalid_input', 'Send 1 to ' . $lim['max'] . ' photos.', array( 'status' => 400 ) );
	}
	foreach ( $photos as $p ) {
		if ( ! in_array( (string) ( $p['type'] ?? '' ), $lim['types'], true ) || (int) ( $p['size'] ?? 0 ) < 1 || (int) $p['size'] > $lim['bytes'] ) {
			return new WP_Error( 'invalid_input', 'Photos must be JPEG, PNG, WebP or HEIC, up to ' . (int) ( $lim['bytes'] / 1048576 ) . ' MB each.', array( 'status' => 400 ) );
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
function wpcg_photos_submit( $user_id, $event_id, array $files, $terms, $upload_key = '' ) {
	global $wpdb;
	// P1 #71 (AC-Q3): a phone that retries after the server already took the upload gets the same submission back.
	$claim = preg_match( '/^[A-Za-z0-9-]{8,64}$/', (string) $upload_key ) ? 'wpcg_photos_up_' . md5( (int) $user_id . '|' . $upload_key ) : '';
	if ( $claim && ( $seen = (int) get_transient( $claim ) ) && function_exists( 'wpcg_appr_get' ) ) {
		$it = wpcg_appr_get( $seen );
		if ( $it && (int) $it['submitter_id'] === (int) $user_id ) {
			return $it;
		}
	}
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
	$test  = function_exists( 'wpcg_appr_staging' ) && wpcg_appr_staging();
	$name  = $test ? preg_replace( '/^\[TEST\]\s*/', '', $ev['title'] ) : $ev['title'];   // the engine adds its own [TEST] (P9 #79)
	$title = $name . ': ' . $n . ' photo' . ( 1 === $n ? '' : 's' );
	$t     = wpcg_photos_terms();
	$f     = array( 'title' => $title, 'event' => $ev['title'], 'event_id' => $ev['id'], 'photos' => (string) $n, 'terms' => 'ticked ' . current_time( 'mysql' ), 'terms_version' => $t['version'], 'terms_at' => current_time( 'mysql' ) );
	$row   = array(
		'type'         => 'event_photo',
		'status'       => 'review',
		'title'        => mb_substr( $title, 0, 255 ),
		'summary'      => mb_substr( $n . ' photo' . ( 1 === $n ? '' : 's' ) . ' for ' . $name, 0, 255 ),
		'fields'       => wp_json_encode( $f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		'submitter_id' => (int) $user_id,
		'plan'         => ( function_exists( 'wpcg_appr_member_plan' ) && wpcg_appr_member_plan( $user_id ) ) ? wpcg_appr_member_plan( $user_id )['label'] : 'Free account',
		'file_id'      => 0,
		'source'       => 'form',
		'is_test'      => $test ? 1 : 0,
		'created_at'   => current_time( 'mysql' ),
	);
	if ( ! $wpdb->insert( wpcg_appr_table( 'items' ), $row ) ) {
		return new WP_Error( 'db', 'Could not save the upload.', array( 'status' => 500 ) );
	}
	$item_id = (int) $wpdb->insert_id;
	if ( $claim ) {
		set_transient( $claim, $item_id, DAY_IN_SECONDS );
	}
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
				'uploaded_by'  => (int) $user_id,
				'drive_status' => 'queued',      // the Drive copy is made after the answer (P1 #71, AC-Q4)
				'created_at'   => current_time( 'mysql' ),
			)
		);
		wpcg_photos_store()->preview( $key, '' );   // the small thumbnail now, so Your uploads shows it at once (AC-Q21)
	}
	wpcg_photos_drive_later();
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
		if ( function_exists( 'wpcg_appr_is_held' ) && wpcg_appr_is_held( (int) $it['id'] ) ) {
			continue;       // approved and kept as a draft (F-124): the photos stay private until a person puts them on the site
		}
		$done += wpcg_photos_settle_item( (int) $it['id'], $it['status'] );
		wpcg_appr_log( (int) $it['id'], 'photos', 'backstop: ' . ( 'approved' === $it['status'] ? 'gallery: published web copies' : 'kept private (rejected; Drive original left in pending)' ), 0 );
	}
	// Drive copies not made yet (queued at upload, or n8n was down): make them.
	wpcg_photos_drive_push();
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
// Engine 0.9.0: undone (F-113). The web copies go and the photos are private again; putting it back makes new copies from the
// originals, which never moved out of the private store. A photo that was taken down on its own stays down.
add_action(
	'wpcg_appr_undone',
	static function ( $item ) {
		global $wpdb;
		if ( 'event_photo' !== $item['type'] ) {
			return;
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, attachment_id FROM ' . wpcg_photos_table() . " WHERE item_id = %d AND status = 'published'", (int) $item['id'] ), ARRAY_A ) as $p ) { // phpcs:ignore
			if ( $p['attachment_id'] ) {
				wp_delete_attachment( (int) $p['attachment_id'], true );
			}
			$wpdb->update( wpcg_photos_table(), array( 'status' => 'private', 'attachment_id' => 0 ), array( 'id' => (int) $p['id'] ) );
		}
	}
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
	$px = max( 320, (int) wpcg_photos_settings()['web_px'] );
	$ed->resize( $px, $px, false );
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

/** Makes the Drive copies still queued (pending folder). Runs after the answer, from cron, and in the reconcile. */
function wpcg_photos_drive_push() {
	global $wpdb;
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . wpcg_photos_table() . " WHERE drive_status IN ('queued','failed') ORDER BY id LIMIT 20" ) as $pid ) { // phpcs:ignore
		wpcg_photos_drive_store( (int) $pid );
	}
}
add_action( 'wpcg_photos_drive_push', 'wpcg_photos_drive_push' );

/**
 * Asks for the Drive copies to be made once the guest has their answer: on PHP-FPM or LiteSpeed the request finishes
 * first and the copies follow in the same process; elsewhere a cron run within the minute does it (and the 5-minute
 * reconcile catches anything left).
 */
function wpcg_photos_drive_later() {
	if ( ! wp_next_scheduled( 'wpcg_photos_drive_push' ) ) {
		wp_schedule_single_event( time(), 'wpcg_photos_drive_push' );
	}
	if ( function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) ) {
		add_action(
			'shutdown',
			static function () {
				function_exists( 'fastcgi_finish_request' ) ? fastcgi_finish_request() : litespeed_finish_request();
				wpcg_photos_drive_push();
			},
			99
		);
	}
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

/* ---------- Taking a photo down (P3 #73) ---------- */

/**
 * A committee member takes one published photo off the gallery ($to 'remove', reason needed) or puts it back
 * ($to 'restore'). The web copy is deleted on removal and made again from the private original on restore; the
 * original never moves, so a removal can always be undone. Logged on the upload's own record. Returns the row or WP_Error.
 */
function wpcg_photos_move( $photo_id, $to, $user_id, $reason = '' ) {
	global $wpdb;
	if ( ! function_exists( 'wpcg_appr_is_committee' ) || ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'forbidden', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . ' WHERE id = %d', (int) $photo_id ), ARRAY_A ); // phpcs:ignore
	if ( ! $p ) {
		return new WP_Error( 'not_found', 'No such photo.', array( 'status' => 404 ) );
	}
	$down   = 'remove' === $to;
	$reason = mb_substr( trim( sanitize_textarea_field( (string) $reason ) ), 0, 500 );
	if ( $down && '' === $reason ) {
		return new WP_Error( 'invalid_input', 'Say why the photo is coming down.', array( 'status' => 422 ) );
	}
	$from = $down ? 'published' : 'removed';
	// Claim first, so two taps landing together can't do it twice.
	if ( ! $wpdb->update( wpcg_photos_table(), array( 'status' => $down ? 'removing' : 'restoring' ), array( 'id' => (int) $p['id'], 'status' => $from ) ) ) {
		return new WP_Error( 'moved', $down ? 'This photo is not in the gallery.' : 'This photo is not taken down.', array( 'status' => 409 ) );
	}
	if ( $down ) {
		if ( $p['attachment_id'] ) {
			wp_delete_attachment( (int) $p['attachment_id'], true );   // the web copy and its sizes; the original stays private
		}
		$wpdb->update( wpcg_photos_table(), array( 'status' => 'removed', 'attachment_id' => 0 ), array( 'id' => (int) $p['id'] ) );
		wpcg_appr_log( (int) $p['item_id'], 'photo taken down', 'photo ' . (int) $p['id'] . ': ' . $reason, (int) $user_id );
	} else {
		$att = wpcg_photos_publish_copy( $p );
		if ( is_wp_error( $att ) ) {
			$wpdb->update( wpcg_photos_table(), array( 'status' => 'removed' ), array( 'id' => (int) $p['id'] ) );
			return $att;
		}
		$wpdb->update( wpcg_photos_table(), array( 'status' => 'published', 'attachment_id' => $att ), array( 'id' => (int) $p['id'] ) );
		wpcg_appr_log( (int) $p['item_id'], 'photo put back', 'photo ' . (int) $p['id'], (int) $user_id );
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . ' WHERE id = %d', (int) $p['id'] ), ARRAY_A ); // phpcs:ignore
}

/**
 * Anyone signed in asks for a published photo to be taken down (AC-Q9). The committee is mailed and the request is
 * logged; nothing changes until a committee member removes it. Five asks a day per person.
 */
function wpcg_photos_report( $photo_id, $user_id, $reason ) {
	global $wpdb;
	if ( ! $user_id ) {
		return new WP_Error( 'forbidden', 'Sign in to ask for a photo to come down.', array( 'status' => 401 ) );
	}
	if ( 'nobody' === wpcg_photos_settings()['who_may_ask'] && ! ( function_exists( 'wpcg_appr_is_committee' ) && wpcg_appr_is_committee( $user_id ) ) ) {
		return new WP_Error( 'forbidden', 'Ask the committee directly about this photo.', array( 'status' => 403 ) );
	}
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . " WHERE id = %d AND status = 'published'", (int) $photo_id ), ARRAY_A ); // phpcs:ignore
	if ( ! $p ) {
		return new WP_Error( 'not_found', 'No such photo in the gallery.', array( 'status' => 404 ) );
	}
	$reason = mb_substr( trim( sanitize_textarea_field( (string) $reason ) ), 0, 500 );
	if ( '' === $reason ) {
		return new WP_Error( 'invalid_input', 'Say why it should come down.', array( 'status' => 422 ) );
	}
	$count = 'wpcg_photos_asks_' . (int) $user_id;
	$cap   = max( 1, (int) wpcg_photos_settings()['asks_per_day'] );
	if ( (int) get_transient( $count ) >= $cap ) {
		return new WP_Error( 'too_many', 'You have asked ' . $cap . ' times today. The committee will reply.', array( 'status' => 429 ) );
	}
	set_transient( $count, (int) get_transient( $count ) + 1, DAY_IN_SECONDS );
	$u = get_userdata( (int) $user_id );
	wpcg_appr_log( (int) $p['item_id'], 'takedown asked', 'photo ' . (int) $p['id'] . ': ' . $reason, (int) $user_id );
	$ev   = wpcg_photos_event( (int) $p['event_id'] );
	$name = $ev ? $ev['title'] : 'an event';
	$body = "Someone asked for a photo to be taken down from the gallery for {$name}.\n\nAsked by: " . ( $u ? $u->display_name : 'a signed-in user' ) . "\nWhy: {$reason}\n\nOpen the gallery to look at it and remove it: " . home_url( '/app/photos/e/' . (int) $p['event_id'] . '/gallery?photo=' . (int) $p['id'] ) . "\n";
	foreach ( wpcg_appr_committee_ids() as $cid ) {
		$c = get_userdata( $cid );
		if ( $c && $c->user_email ) {
			wp_mail( $c->user_email, 'Asked to take down a photo: ' . $name, $body );
		}
	}
	return true;
}
