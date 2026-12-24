<?php
/**
 * Offers from outside, on WordPress (#52, #53, #57): what comes in by email or from the website form becomes one item in
 * the approvals engine, waits for its open details, is voted on like anything else, and is published, after a booking
 * link when one is wanted. The rules are in offer-rules.php and the mail reader in offer-reader.php; this file is the
 * database, the doors and the alerts.
 *
 * Doors: POST /wp-json/wpcg-offers/v1/intake  one mail, header X-WPCG-Intake-Key; can submit and nothing else
 *        POST /wp-json/wpcg-offers/v1/form    the website form ([wpcg_offer_form]), no sign-in
 *        /app/api/approvals/{offers,offer,settle,rebook}  committee members, signed in, for the screen at /app/offers
 * Out:   one call per session to the booking connector, from this server, with this server's key, only after approval.
 */

defined( 'ABSPATH' ) || exit;

const WPCG_OFFER_DB = '1';

/* ---------- Storage: one row beside the engine's item ---------- */

function wpcg_offer_install() {
	if ( WPCG_OFFER_DB === get_option( 'wpcg_offer_db' ) || WPCG_APPR_DB !== get_option( 'wpcg_appr_db' ) ) {
		return;
	}
	global $wpdb;
	$t = wpcg_appr_table( 'offers' );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t} (
		item_id bigint(20) NOT NULL,
		channel varchar(20) NOT NULL,
		thread_hash char(40) NOT NULL,
		offered_by longtext NOT NULL,
		answers longtext NOT NULL,
		questions longtext NOT NULL,
		updates longtext NOT NULL,
		messages longtext NOT NULL,
		booking longtext NOT NULL,
		organiser varchar(120) NOT NULL DEFAULT '',
		open_details varchar(255) NOT NULL DEFAULT '',
		event_date date DEFAULT NULL,
		booking_state varchar(20) NOT NULL DEFAULT '',
		PRIMARY KEY (item_id),
		UNIQUE KEY thread (thread_hash)
	) {$wpdb->get_charset_collate()}" );
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
		return;
	}
	$i = wpcg_appr_table( 'items' );
	wpcg_appr_register_view(
		'WPCG offers from outside',
		"SELECT o.item_id AS item, i.title, i.type, o.channel, o.organiser, i.status, o.open_details, o.event_date, o.booking_state, i.created_at AS received, i.decided_at AS decided, i.outcome, i.is_test AS test FROM {$t} o JOIN {$i} i ON i.id = o.item_id ORDER BY o.item_id DESC",
		array(
			'item'          => array( 'Item', 'int' ),
			'title'         => array( 'Title', 'string' ),
			'type'          => array( 'Type', 'string' ),
			'channel'       => array( 'Came by', 'string' ),
			'organiser'     => array( 'Organiser', 'string' ),
			'status'        => array( 'Status', 'string' ),
			'open_details'  => array( 'To settle', 'string' ),
			'event_date'    => array( 'Date', 'date' ),
			'booking_state' => array( 'Booking', 'string' ),
			'received'      => array( 'Received', 'datetime' ),
			'decided'       => array( 'Decided', 'datetime' ),
			'outcome'       => array( 'Outcome', 'string' ),
			'test'          => array( 'Test', 'int' ),
		),
		'item',
		'Offers by email and from the website form. Written by WPCG approvals. View only, for the committee.'
	);
	update_option( 'wpcg_offer_db', WPCG_OFFER_DB, false );
}
add_action( 'init', 'wpcg_offer_install', 6 );

function wpcg_offer_json_columns() {
	return array( 'offered_by', 'answers', 'questions', 'updates', 'messages', 'booking' );
}

/** The offer row of an item, decoded, or null when the item didn't come from outside. */
function wpcg_offer_row( $item_id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_appr_table( 'offers' ) . ' WHERE item_id = %d', (int) $item_id ), ARRAY_A ); // phpcs:ignore
	return $r ? wpcg_offer_decode( $r ) : null;
}

function wpcg_offer_decode( array $r ) {
	foreach ( wpcg_offer_json_columns() as $c ) {
		$r[ $c ] = json_decode( (string) $r[ $c ], true ) ?: array();
	}
	return $r;
}

/** Saves changed columns, and the plain ones the list view shows. */
function wpcg_offer_save( $item_id, $type, $status, array $o ) {
	global $wpdb;
	$row = array();
	foreach ( wpcg_offer_json_columns() as $c ) {
		$row[ $c ] = wp_json_encode( $o[ $c ] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
	$row['organiser']     = mb_substr( (string) ( $o['answers']['organiser']['value'] ?? $o['offered_by']['organisation'] ?? $o['offered_by']['name'] ?? '' ), 0, 120 );
	$row['open_details']  = 'needs_details' === $status ? mb_substr( implode( ', ', array_column( wpcg_offer_blocking( $type, $o['answers'] ), 'ask' ) ), 0, 255 ) : '';
	$row['event_date']    = wpcg_offer_settled( $o['answers']['date'] ?? null ) ? $o['answers']['date']['value'] : null;
	$row['booking_state'] = (string) ( $o['booking']['state'] ?? '' );
	return $wpdb->update( wpcg_appr_table( 'offers' ), $row, array( 'item_id' => (int) $item_id ) );
}

/** One at a time per key, so the same mail arriving twice at once, or two taps, can't make two of anything. */
function wpcg_offer_locked( $key, callable $do ) {
	global $wpdb;
	$name = 'wpcg_offer_' . substr( sha1( DB_NAME . $key ), 0, 32 );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 15)', $name ) ) ) {
		return new WP_Error( 'busy', 'Busy, try again.', array( 'status' => 503 ) );
	}
	try {
		return $do();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

/* ---------- Coming in ---------- */

/** The committee member whose mailbox this is, or 0. The list is a site option: address => user id. */
function wpcg_offer_sponsor( $address ) {
	$list = array_change_key_case( (array) get_option( 'wpcg_offer_sponsors', array() ), CASE_LOWER );
	$uid  = (int) ( $list[ strtolower( trim( (string) $address ) ) ] ?? 0 );
	return $uid && wpcg_appr_is_committee( $uid ) ? $uid : 0;
}

/**
 * wpcg/intake for a mail (mail.received/1). Returns array( item, created ) or WP_Error. R-S4: only a mail a committee
 * mailbox forwarded, with the sender check passed. R-S6: one conversation is one submission.
 */
function wpcg_offer_mail_in( array $mail ) {
	foreach ( array( 'message_id', 'thread_ref', 'forwarded_by', 'subject', 'text' ) as $k ) {
		if ( ! isset( $mail[ $k ] ) || ! is_string( $mail[ $k ] ) || ( 'subject' !== $k && '' === trim( $mail[ $k ] ) ) ) {
			return new WP_Error( 'invalid_input', "The mail has no {$k}.", array( 'status' => 422 ) );
		}
	}
	$mail['text']    = mb_substr( $mail['text'], 0, 20000 );
	$mail['subject'] = mb_substr( $mail['subject'], 0, 300 );
	if ( empty( $mail['received_at'] ) || ! strtotime( (string) $mail['received_at'] ) ) {
		$mail['received_at'] = wp_date( 'c' );
	}
	$sponsor = wpcg_offer_sponsor( $mail['forwarded_by'] );
	if ( ! $sponsor || true !== ( $mail['sender_checked'] ?? false ) ) {
		return new WP_Error( 'not_sponsored', 'No committee mailbox forwarded this, or its sender check did not pass.', array( 'status' => 403 ) );
	}
	return wpcg_offer_locked(
		'thread' . $mail['thread_ref'],
		static function () use ( $mail, $sponsor ) {
			global $wpdb;
			$hash  = sha1( $mail['thread_ref'] );
			$known = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM ' . wpcg_appr_table( 'offers' ) . ' WHERE thread_hash = %s', $hash ) ); // phpcs:ignore
			if ( $known ) {
				return wpcg_offer_follow( $known, $mail );
			}
			$r = wpcg_offer_read( $mail );
			if ( ! $r['is_offer'] || ! in_array( $r['type'], wpcg_offer_config()['channels']['email']['types'], true ) ) {
				return new WP_Error( 'not_an_offer', 'This mail offers nothing to publish.', array( 'status' => 422 ) );
			}
			return wpcg_offer_create( 'email', $hash, $r, $sponsor, $mail['message_id'] );
		}
	);
}

/** Stores a new offer. $r: offer.reading/1. Returns array( item, created ) or WP_Error. */
function wpcg_offer_create( $channel, $thread_hash, array $r, $submitter, $message_id ) {
	global $wpdb;
	wpcg_appr_install();
	wpcg_offer_install();
	$ok = $wpdb->insert(
		wpcg_appr_table( 'items' ),
		array(
			'type'         => $r['type'],
			'status'       => 'needs_details',
			'title'        => mb_substr( sanitize_text_field( $r['title'] ), 0, 200 ),
			'summary'      => '',
			'fields'       => '{}',
			'submitter_id' => (int) $submitter,
			'plan'         => $submitter ? 'Committee' : '',
			'source'       => $channel,
			'is_test'      => wpcg_appr_staging() ? 1 : 0,
			'created_at'   => current_time( 'mysql' ),
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $ok || ! $id ) {
		return new WP_Error( 'db', 'Could not save the offer.', array( 'status' => 500 ) );
	}
	$o = array(
		'offered_by' => $r['offered_by'] ?: array(),
		'answers'    => $r['answers'],
		'questions'  => $r['questions'] ?? array(),
		'updates'    => array(),
		'messages'   => array( sha1( $message_id ) ),
		'booking'    => array(),
	);
	$row = array( 'item_id' => $id, 'channel' => $channel, 'thread_hash' => $thread_hash ) + array_fill_keys( wpcg_offer_json_columns(), '[]' );
	if ( ! $wpdb->insert( wpcg_appr_table( 'offers' ), $row ) ) {
		$wpdb->delete( wpcg_appr_table( 'items' ), array( 'id' => $id ) );
		return new WP_Error( 'db', 'Could not save the offer.', array( 'status' => 500 ) );
	}
	wpcg_offer_save( $id, $r['type'], 'needs_details', $o );
	wpcg_appr_log( $id, 'received', $r['type'] . ' by ' . $channel . ', open: ' . ( implode( ', ', array_column( wpcg_offer_blocking( $r['type'], $o['answers'] ), 'key' ) ) ?: 'nothing' ), $submitter );
	$moved = wpcg_offer_advance( $id );
	if ( is_wp_error( $moved ) || ! $moved ) {
		wpcg_offer_tell_open( wpcg_appr_get( $id ), 'New offer' );
	}
	return array( 'item' => wpcg_appr_get( $id ), 'created' => true );
}

/** A later mail in the conversation, or the same one again. It fills what is open and changes nothing once it is in review. */
function wpcg_offer_follow( $id, array $mail ) {
	$item = wpcg_appr_get( $id );
	$o    = wpcg_offer_row( $id );
	$mid  = sha1( $mail['message_id'] );
	if ( in_array( $mid, $o['messages'], true ) ) {
		return array( 'item' => $item, 'created' => false );
	}
	$r      = wpcg_offer_read( $mail );
	$filled = array();
	if ( 'needs_details' === $item['status'] ) {
		foreach ( wpcg_offer_open( $item['type'], $o['answers'] ) as $n ) {
			if ( wpcg_offer_settled( $r['answers'][ $n['key'] ] ?? null ) ) {
				$o['answers'][ $n['key'] ] = $r['answers'][ $n['key'] ];
				$filled[]                  = $n['key'];
			}
		}
	}
	$o['messages'][] = $mid;
	$o['updates'][]  = array( 'at' => $mail['received_at'], 'subject' => sanitize_text_field( $mail['subject'] ), 'filled' => $filled );
	wpcg_offer_save( $id, $item['type'], $item['status'], $o );
	wpcg_appr_log( $id, 'reply', $filled ? 'filled ' . implode( ', ', $filled ) : 'noted, nothing changed', (int) $item['submitter_id'] );
	$moved = wpcg_offer_advance( $id );
	if ( 'dropped' === $item['status'] ) {
		wpcg_offer_tell( $item, 'They wrote back, but it was dropped: ', 'Open it to bring it back.' );
	} elseif ( ! $moved || is_wp_error( $moved ) ) {
		wpcg_offer_tell_open( wpcg_appr_get( $id ), 'They wrote back' );
	}
	return array( 'item' => wpcg_appr_get( $id ), 'created' => false );
}

/** Goes to the vote when nothing that blocks is open: the engine's answers, the draft post and the "for your vote" alerts. */
function wpcg_offer_advance( $id ) {
	global $wpdb;
	$item = wpcg_appr_get( $id );
	$o    = wpcg_offer_row( $id );
	if ( ! $item || ! $o || 'needs_details' !== $item['status'] || wpcg_offer_blocking( $item['type'], $o['answers'] ) ) {
		return false;
	}
	list( $f, $errors ) = wpcg_appr_clean_fields( $item['type'], wpcg_offer_fields( $item['type'], $item['title'], $o['answers'] ) );
	if ( $errors ) {
		wpcg_appr_log( $id, 'held', 'answers need a look: ' . implode( ', ', array_keys( $errors ) ), 0 );
		return new WP_Error( 'fields', 'Some answers need a look: ' . implode( ', ', array_keys( $errors ) ) . '.', array( 'status' => 422, 'fields' => $errors ) );
	}
	$row = array( 'status' => 'review', 'fields' => wp_json_encode( $f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 'summary' => mb_substr( wpcg_appr_summary( $item['type'], $f ), 0, 255 ) );
	if ( ! $wpdb->update( wpcg_appr_table( 'items' ), $row, array( 'id' => $id, 'status' => 'needs_details' ) ) ) {
		return false;
	}
	$item    = wpcg_appr_get( $id );
	$post_id = wpcg_appr_make_draft( $item, $f, 0 );
	if ( $post_id ) {
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'post_id' => $post_id ), array( 'id' => $id ) );
	}
	wpcg_offer_save( $id, $item['type'], 'review', $o );
	wpcg_appr_log( $id, 'ready', 'all details settled' . ( $post_id ? ', draft post ' . $post_id : '' ), get_current_user_id() );
	$item = wpcg_appr_get( $id );
	wpcg_appr_notify_submitted( $item );
	do_action( 'wpcg_appr_submitted', $item );
	return true;
}

/** Committee: an offer has details to settle. One mail each and one alert on linked phones. */
function wpcg_offer_tell_open( array $item, $what ) {
	$o     = wpcg_offer_row( $item['id'] );
	$asks  = array_column( wpcg_offer_blocking( $item['type'], $o['answers'] ), 'ask' );
	$n     = count( $asks );
	$label = wpcg_appr_types()[ $item['type'] ]['label'];
	$test  = $item['is_test'] ? '[TEST] ' : '';
	$by    = 'email' === $item['source'] ? 'by email' : 'from the website';
	$line  = $n . ( 1 === $n ? ' detail' : ' details' ) . ' to settle: ' . strtolower( implode( ', ', $asks ) );
	$sent  = 0;
	foreach ( wpcg_appr_committee_ids() as $uid ) {
		$sent += (int) wpcg_appr_mail( $uid, $what . ' ' . $by . ': ' . $test . $item['title'], array( $label . ': ' . $item['title'], '', ucfirst( $line ) . '.', 'It goes to the vote once these are settled.', '', 'Open it in the app: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ), '(Sign in with your WPCG website account if asked.)' ) );
	}
	$phones = wpcg_appr_push_users( wpcg_appr_committee_ids(), $what . ': ' . $test . $item['title'], ucfirst( $line ), wpcg_appr_item_path( $item ), 'wpcg-appr-' . $item['id'], ! empty( wpcg_appr_settings()['committee_quiet_hours'] ) );
	wpcg_appr_log( $item['id'], 'notified', "to settle: committee mails {$sent}, phones {$phones}", 0 );
}

add_filter( 'wpcg_appr_item_path', static function ( $path, $item ) {
	return in_array( $item['source'], array( 'email', 'website' ), true ) ? 'offers/' . (int) $item['id'] : $path;
}, 10, 2 );

/* ---------- Settling ---------- */

/** A committee member answers what is open, and may correct the title and the wording. Returns the item or WP_Error. */
function wpcg_offer_settle( $id, array $answers, $user_id ) {
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can settle this.', array( 'status' => 403 ) );
	}
	return wpcg_offer_locked(
		'item' . (int) $id,
		static function () use ( $id, $answers, $user_id ) {
			global $wpdb;
			$item = wpcg_appr_get( $id );
			$o    = $item ? wpcg_offer_row( $id ) : null;
			if ( ! $o ) {
				return new WP_Error( 'item', 'No such offer.', array( 'status' => 404 ) );
			}
			if ( 'needs_details' !== $item['status'] ) {
				return new WP_Error( 'settled', 'This has nothing left to settle.', array( 'status' => 409 ) );
			}
			$title = isset( $answers['title'] ) ? sanitize_text_field( (string) $answers['title'] ) : '';
			unset( $answers['title'] );
			$open = array_column( wpcg_offer_open( $item['type'], $o['answers'] ), null, 'key' );
			if ( ! $answers && '' === $title ) {
				return new WP_Error( 'invalid_input', 'Answer at least one.', array( 'status' => 422 ) );
			}
			// It can be changed for a class at any time while its details are being settled, asked or not (AC-V3).
			if ( isset( $answers['registration'] ) && ! isset( $open['registration'] ) && in_array( 'registration', wpcg_offer_config()['types'][ $item['type'] ]['needs'] ?? array(), true ) ) {
				$open['registration'] = array( 'key' => 'registration' ) + wpcg_offer_config()['needs_catalogue']['registration'];
			}
			// How people register comes first: it decides what else is asked, and which contact may be in the wording.
			$answers = array_intersect_key( array( 'registration' => 1 ), $answers ) ? array( 'registration' => $answers['registration'] ) + $answers : $answers;
			foreach ( $answers as $k => $v ) {
				if ( ! isset( $open[ $k ] ) && 'registration' !== $k && array_key_exists( $k, $o['answers'] ) && wpcg_offer_settled( $o['answers'][ $k ] ) && ( $o['answers'][ $k ]['value'] === $v ) ) {
					continue; // the same answer again
				}
				if ( ! isset( $open[ $k ] ) ) {
					return new WP_Error( 'invalid_input', "{$k} is not open.", array( 'status' => 422 ) );
				}
				$v = wpcg_offer_clean_answer( $open[ $k ]['kind'], $v, $item['title'] );
				if ( ! wpcg_offer_answer_ok( $open[ $k ]['kind'], $v, wp_date( 'Y-m-d' ) ) ) {
					$say = array( 'date' => 'Pick a day from today on.', 'sessions' => 'Give a start and a later end time.', 'registration' => 'Say how people register. A number or address needs your tick to show it.' );
					return new WP_Error( 'invalid_input', $say[ $k ] ?? $open[ $k ]['ask'] . ' needs an answer.', array( 'status' => 422 ) );
				}
				if ( 'registration' === $k ) {
					$had = $o['answers'][ $k ]['value'] ?? array();
					if ( ! empty( $had['note'] ) && ( $had['mode'] ?? '' ) === $v['mode'] && ( $had['to'] ?? '' ) === $v['to'] ) {
						$v['note'] = $had['note'];
					}
				}
				$o['answers'][ $k ] = array( 'value' => $v );
				if ( in_array( $k, array( 'description', 'body' ), true ) && wpcg_offer_hold_back( $k, $o['answers'][ $k ], $o['answers'] ) ) {
					return new WP_Error( 'invalid_input', 'The wording has a phone number or email address in it. Take it out, or tick it under how people register.', array( 'status' => 422 ) );
				}
				if ( 'registration' === $k ) {
					$open = array_column( wpcg_offer_open( $item['type'], $o['answers'] ), null, 'key' ) + $open;
				}
			}
			if ( '' !== $title && $title !== $item['title'] ) {
				$wpdb->update( wpcg_appr_table( 'items' ), array( 'title' => mb_substr( $title, 0, 200 ) ), array( 'id' => (int) $id ) );
			}
			wpcg_offer_save( $id, $item['type'], 'needs_details', $o );
			wpcg_appr_log( $id, 'settled', implode( ', ', array_merge( array_keys( $answers ), '' !== $title ? array( 'title' ) : array() ) ), $user_id );
			$moved = wpcg_offer_advance( $id );
			return is_wp_error( $moved ) ? $moved : wpcg_appr_get( $id );
		}
	);
}

/**
 * A committee member moves an offer aside or back (AC-V5, AC-V6). $to: 'drop' an offer still being settled, 'back' brings
 * a dropped one back, 'change' opens a settled one again before it is decided: its votes and its draft post go.
 */
function wpcg_offer_move( $id, $to, $user_id ) {
	$from = array( 'drop' => 'needs_details', 'back' => 'dropped', 'change' => 'review' )[ $to ] ?? '';
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	return wpcg_offer_locked(
		'item' . (int) $id,
		static function () use ( $id, $to, $from, $user_id ) {
			global $wpdb;
			$item = wpcg_appr_get( $id );
			$o    = $item ? wpcg_offer_row( $id ) : null;
			if ( ! $o ) {
				return new WP_Error( 'item', 'No such offer.', array( 'status' => 404 ) );
			}
			$row = 'drop' === $to ? array( 'status' => 'dropped', 'decided_at' => current_time( 'mysql' ), 'outcome' => 'not going ahead' ) : array( 'status' => 'needs_details', 'decided_at' => null, 'outcome' => '' );
			if ( '' === $from || ! $wpdb->update( wpcg_appr_table( 'items' ), $row, array( 'id' => (int) $id, 'status' => $from ) ) ) {
				return new WP_Error( 'moved', 'This has moved on. Open it again.', array( 'status' => 409 ) );
			}
			if ( 'change' === $to ) {
				$wpdb->delete( wpcg_appr_table( 'votes' ), array( 'item_id' => (int) $id ) );
				$wpdb->update( wpcg_appr_table( 'items' ), array( 'post_id' => 0 ), array( 'id' => (int) $id ) );
				if ( (int) $item['post_id'] && 'publish' !== get_post_status( (int) $item['post_id'] ) && (int) get_post_meta( (int) $item['post_id'], '_wpcg_appr_item', true ) === (int) $id ) {
					wp_trash_post( (int) $item['post_id'] );
				}
				$o['answers'] = wpcg_offer_unsettle( $item['type'], $o['answers'] );
			}
			wpcg_offer_save( $id, $item['type'], $row['status'], $o );
			wpcg_appr_log( $id, array( 'drop' => 'dropped', 'back' => 'brought back', 'change' => 'reopened' )[ $to ], 'change' === $to ? 'votes cleared, details open again' : '', $user_id );
			return wpcg_appr_get( $id );
		}
	);
}

function wpcg_offer_clean_answer( $kind, $v, $title ) {
	if ( 'sessions' === $kind && is_array( $v ) ) {
		$out = array();
		foreach ( array_slice( array_values( $v ), 0, 6 ) as $s ) {
			$s     = (array) $s;
			$out[] = array( 'label' => mb_substr( sanitize_text_field( (string) ( $s['label'] ?? '' ) ), 0, 80 ) ?: $title, 'start' => (string) ( $s['start'] ?? '' ), 'end' => (string) ( $s['end'] ?? '' ), 'about' => mb_substr( sanitize_text_field( (string) ( $s['about'] ?? '' ) ), 0, 200 ) );
		}
		return $out;
	}
	if ( 'registration' === $kind && is_array( $v ) ) {
		return array( 'mode' => sanitize_key( $v['mode'] ?? '' ), 'to' => mb_substr( sanitize_text_field( (string) ( $v['to'] ?? '' ) ), 0, 200 ) ) + ( true === ( $v['show'] ?? false ) ? array( 'show' => true ) : array() ) + ( empty( $v['note'] ) ? array() : array( 'note' => mb_substr( sanitize_text_field( (string) $v['note'] ), 0, 200 ) ) );
	}
	if ( 'number' === $kind ) {
		return is_numeric( $v ) ? (int) $v : 0;
	}
	return is_string( $v ) ? mb_substr( trim( sanitize_textarea_field( $v ) ), 0, 12000 ) : '';
}

/* ---------- After the vote: a booking link first, when one is wanted ---------- */

add_filter( 'wpcg_appr_hold_publish', static function ( $why, $item ) {
	$o = wpcg_offer_row( $item['id'] );
	if ( '' !== $why || ! $o || ! in_array( 'booking_link', wpcg_offer_wants( $item['type'], $o['answers'] ), true ) ) {
		return $why;
	}
	$set          = (array) get_option( 'wpcg_offer_booking', array() );
	$o['booking'] = array( 'state' => 'waiting', 'since' => time(), 'tries' => 0, 'slots' => array_map( static function ( $b ) { return array( 'ask' => $b, 'ref' => '', 'url' => '' ); }, wpcg_offer_bookings( $item['id'], $item['title'], $o['answers'], $set['prefix'] ?? 'wpcg-', $set['fixed_id'] ?? '' ) ) );
	wpcg_offer_save( $item['id'], $item['type'], 'approved', $o );
	wp_schedule_single_event( time() + 60, 'wpcg_offer_book', array( (int) $item['id'] ) );
	return 'approved, waiting for the booking link';
}, 10, 2 );

// Ask straight after the answer has gone to the voter's phone; the scheduled call above is the backup.
add_action( 'wpcg_appr_decided', static function ( $item ) {
	$o = wpcg_offer_row( $item['id'] );
	if ( $o && 'waiting' === ( $o['booking']['state'] ?? '' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		$id = (int) $item['id'];
		register_shutdown_function( static function () use ( $id ) {
			ignore_user_abort( true );
			function_exists( 'litespeed_finish_request' ) ? litespeed_finish_request() : ( function_exists( 'fastcgi_finish_request' ) ? fastcgi_finish_request() : null );
			wpcg_offer_book( $id );
		} );
	}
} );
add_action( 'wpcg_offer_book', 'wpcg_offer_book' );

/** Asks the connector for every session's page still missing, then publishes. Safe to repeat. */
function wpcg_offer_book( $id ) {
	return wpcg_offer_locked(
		'item' . (int) $id,
		static function () use ( $id ) {
			$item = wpcg_appr_get( $id );
			$o    = $item ? wpcg_offer_row( $id ) : null;
			if ( ! $o || 'approved' !== $item['status'] || 'waiting' !== ( $o['booking']['state'] ?? '' ) ) {
				return false;
			}
			$set  = (array) get_option( 'wpcg_offer_booking', array() );
			$url  = (string) ( $set['url'] ?? '' );
			$look = ! empty( $set['check_times'] );
			$wait = false;
			$key  = wpcg_appr_key( 'booking' );
			$fail = '';
			++$o['booking']['tries'];
			foreach ( $o['booking']['slots'] as &$slot ) {
				if ( '' !== $slot['url'] && ( ! $look || 'right' === ( $slot['times'] ?? '' ) ) ) {
					continue;
				}
				if ( '' === $url || '' === $key ) {
					$fail = 'no booking connector set up';
					break;
				}
				$res  = wp_remote_post( $url, array( 'timeout' => 30, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json', 'X-WPCG-Key' => $key ), 'body' => wp_json_encode( $slot['ask'] + ( '' !== $slot['url'] ? array( 'check' => true ) : array() ) ) ) );
				$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
				$body = is_wp_error( $res ) ? array() : (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
				$page = (string) ( $body['booking_url'] ?? '' );
				if ( $code >= 200 && $code < 300 && wpcg_offer_booking_url_ok( $page, (array) ( $set['hosts'] ?? array() ) ) ) {
					$slot['ref'] = sanitize_text_field( (string) ( $body['booking_id'] ?? '' ) );
					$slot['url'] = esc_url_raw( $page );
					$slot['times'] = wpcg_offer_times( $body );
					$wait          = $wait || ( $look && 'right' !== $slot['times'] );
					wpcg_appr_log( $id, 'booking', 'page for ' . $slot['ask']['unique_id'] . ( empty( $body['reused'] ) ? ' made' : ' already there, reused' ) . ", HTTP {$code}, times {$slot['times']}" . ( isset( $body['other_slots'] ) ? ' (class time ' . ( empty( $body['class_slot'] ) ? 'no' : 'yes' ) . ', others ' . (int) $body['other_slots'] . ')' : '' ), 0 );
				} else {
					$fail = is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . $code . ' ' . ( $code < 300 ? 'without a booking address we accept' : sanitize_text_field( is_scalar( $body['error'] ?? null ) ? (string) $body['error'] : '' ) );
					break;
				}
			}
			unset( $slot );
			if ( '' !== $fail ) {
				$o['booking']['error'] = $fail;
				wpcg_offer_save( $id, $item['type'], 'approved', $o );
				wpcg_appr_log( $id, 'booking', 'not yet, try ' . $o['booking']['tries'] . ': ' . $fail, 0 );
				if ( $o['booking']['tries'] < 12 ) {
					wp_schedule_single_event( time() + min( 3600, 120 * $o['booking']['tries'] ), 'wpcg_offer_book', array( (int) $id ) );
				}
				if ( 3 === $o['booking']['tries'] ) {
					wpcg_offer_tell( $item, 'Booking link not back yet: ', 'It is approved but not published. Open it to try again.' );
				}
				return false;
			}
			if ( $wait ) {
				// Nobody can set a page's hours from outside, so a committee member does, then presses Check again (AC-V8).
				$first = empty( $o['booking']['times_asked'] );
				$o['booking']['times_asked'] = true;
				unset( $o['booking']['error'] );
				wpcg_offer_save( $id, $item['type'], 'approved', $o );
				if ( $first ) {
					wpcg_offer_tell( $item, 'Set the booking time: ', 'It is approved. It goes live once its booking page offers only the class time. Open it to see which page.' );
				}
				return false;
			}
			$o['booking']['state'] = 'attached';
			unset( $o['booking']['error'] );
			wpcg_offer_save( $id, $item['type'], 'approved', $o );
			wpcg_offer_publish_with_links( $item, $o );
			return true;
		}
	);
}

function wpcg_offer_publish_with_links( array $item, array $o ) {
	global $wpdb;
	$many  = count( $o['booking']['slots'] ) > 1;
	$links = '';
	foreach ( $o['booking']['slots'] as $s ) {
		$links .= '<p><a href="' . esc_url( $s['url'] ) . '">' . esc_html( $many ? 'Book ' . wpcg_offer_clock( $s['ask']['start_time'] ) . ', ' . $s['ask']['title'] : 'Book a place' ) . '</a></p>';
	}
	$post = get_post( (int) $item['post_id'] );
	if ( $post ) {
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => str_replace( array( '<p>Book online.</p>', 'Book online.' ), '', $post->post_content ) . $links ) ) );
		update_post_meta( $post->ID, '_EventURL', esc_url_raw( $o['booking']['slots'][0]['url'] ) );
	}
	$done = wpcg_appr_on_approve( $item );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'outcome' => mb_substr( $done . ', with ' . count( $o['booking']['slots'] ) . ' booking link' . ( $many ? 's' : '' ), 0, 255 ) ), array( 'id' => (int) $item['id'] ) );
	wpcg_appr_log( $item['id'], 'published', $done, 0 );
	$link = (string) get_permalink( (int) $item['post_id'] );
	wpcg_offer_tell( $item, 'Live with its booking link: ', 'See it: ' . $link );
}

/** A short word to the committee's phones, and to the member who brought it in by mail. */
function wpcg_offer_tell( array $item, $start, $line ) {
	$test   = $item['is_test'] ? '[TEST] ' : '';
	$phones = wpcg_appr_push_users( wpcg_appr_committee_ids(), $start . $test . $item['title'], 'Tap to open it.', wpcg_appr_item_path( $item ), 'wpcg-appr-' . $item['id'] );
	$mail   = $item['submitter_id'] ? (int) wpcg_appr_mail( $item['submitter_id'], $start . $test . $item['title'], array( $line ) ) : 0;
	wpcg_appr_log( $item['id'], 'notified', "mails {$mail}, phones {$phones}", 0 );
}

/* ---------- What the committee's screen shows ---------- */

add_filter( 'wpcg_appr_public', static function ( $out, $item, $viewer ) {
	if ( ! $viewer || ! wpcg_appr_is_committee( $viewer ) || ! in_array( $item['source'], array( 'email', 'website' ), true ) ) {
		return $out;
	}
	$o           = wpcg_offer_row( $item['id'] );
	$out['from'] = (string) ( $o['organiser'] ?? '' ) ?: $out['from'];
	$out['plan'] = 'email' === $item['source'] ? 'by email' : 'from the website';
	return $out;
}, 10, 3 );

/** One offer with everything the screen draws. Committee only: it holds the organiser's own details. */
function wpcg_offer_detail( array $item, $viewer ) {
	$p = wpcg_appr_public( $item, $viewer );
	$o = wpcg_offer_row( $item['id'] );
	if ( ! $o ) {
		return $p;
	}
	$open = in_array( $item['status'], array( 'needs_details', 'review' ), true ) ? wpcg_offer_open( $item['type'], $o['answers'] ) : array();
	return $p + array(
		'offer' => array(
			'offered_by' => (object) $o['offered_by'],
			'answers'    => (object) $o['answers'],
			'open'       => $open,
			'questions'  => $o['questions'],
			'updates'    => $o['updates'],
			'booking'    => $o['booking'] ? array( 'state' => $o['booking']['state'], 'tries' => $o['booking']['tries'] ?? 0, 'failed' => ! empty( $o['booking']['error'] ), 'times' => 'waiting' === $o['booking']['state'] && ! empty( $o['booking']['times_asked'] ) ? array_map( static function ( $s ) { return array( 'title' => $s['ask']['title'], 'day' => $s['ask']['class_date'], 'start' => $s['ask']['start_time'], 'url' => $s['url'], 'right' => 'right' === ( $s['times'] ?? '' ) ); }, $o['booking']['slots'] ) : array(), 'unchecked' => 'attached' === $o['booking']['state'] && (bool) array_filter( $o['booking']['slots'], static function ( $s ) { return 'right' !== ( $s['times'] ?? '' ); } ), 'urls' => array_values( array_filter( array_column( $o['booking']['slots'], 'url' ) ) ) ) : null,
		) + wpcg_offer_span( $o['answers'] ),
	);
}

function wpcg_offer_list( $viewer ) {
	global $wpdb;
	$t    = wpcg_appr_table( 'items' );
	$get  = static function ( $where, $order, $n ) use ( $wpdb, $t, $viewer ) {
		return array_map( static function ( $r ) use ( $viewer ) { return wpcg_offer_detail( $r, $viewer ); }, (array) $wpdb->get_results( "SELECT * FROM {$t} WHERE {$where} ORDER BY {$order} LIMIT {$n}", ARRAY_A ) ); // phpcs:ignore
	};
	// What is off the site or waiting for its day is listed whoever sent it, and first.
	$held = "(status = 'taken_down' OR (status = 'approved' AND EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = post_id AND p.post_status = 'future')))";
	return array(
		'settle'  => $get( "status = 'needs_details'", 'id DESC', 50 ),
		'vote'    => $get( "status = 'review'", 'id DESC', 50 ),
		'decided' => array_merge( $get( $held, 'decided_at DESC', 50 ), $get( "status IN ('approved','rejected','dropped') AND source IN ('email','website') AND NOT {$held}", 'decided_at DESC', 10 ) ),
	);
}

add_filter( 'wpcg_appr_api_routes', static function ( $routes ) {
	$need = static function ( $uid ) {
		if ( ! $uid || ! wpcg_appr_is_committee( $uid ) ) {
			wpcg_appr_json( array( 'error' => $uid ? 'Committee members only.' : 'Please sign in.' ), $uid ? 403 : 401 );
		}
	};
	$answer = static function ( $r, $uid ) {
		is_wp_error( $r ) ? wpcg_appr_error( $r ) : wpcg_appr_json( array( 'ok' => true, 'item' => wpcg_offer_detail( $r, $uid ) ) );
	};
	return $routes + array(
		'offers' => static function ( $method, $uid ) use ( $need ) {
			$need( $uid );
			wpcg_appr_json( wpcg_offer_list( $uid ) );
		},
		'offer'  => static function ( $method, $uid ) use ( $need, $answer ) {
			$need( $uid );
			$item = wpcg_appr_get( (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore
			$answer( $item ?: new WP_Error( 'item', 'Not found.', array( 'status' => 404 ) ), $uid );
		},
		'settle' => static function ( $method, $uid ) use ( $need, $answer ) {
			$need( $uid );
			if ( 'POST' !== $method ) {
				wpcg_appr_json( array( 'error' => 'Not found.' ), 404 );
			}
			$b = wpcg_appr_body();
			$answer( wpcg_offer_settle( (int) ( $b['id'] ?? 0 ), (array) ( $b['answers'] ?? array() ), $uid ), $uid );
		},
		'move'   => static function ( $method, $uid ) use ( $need, $answer ) {
			$need( $uid );
			if ( 'POST' !== $method ) {
				wpcg_appr_json( array( 'error' => 'Not found.' ), 404 );
			}
			$b = wpcg_appr_body();
			$id = (int) ( $b['id'] ?? 0 );
			$to = (string) ( $b['to'] ?? '' );
			$answer( in_array( $to, array( 'take_down', 'put_back' ), true ) ? wpcg_appr_move( $id, $to, $uid, (string) ( $b['reason'] ?? '' ) ) : wpcg_offer_move( $id, $to, $uid ), $uid );
		},
		'menu'   => static function ( $method, $uid ) {
			wpcg_appr_json( array( 'tiles' => $uid && wpcg_appr_is_committee( $uid ) ? array_values( (array) apply_filters( 'wpcg_appr_menu', wpcg_offer_menu(), $uid ) ) : array() ) );
		},
		'rebook' => static function ( $method, $uid ) use ( $need, $answer ) {
			$need( $uid );
			if ( 'POST' !== $method ) {
				wpcg_appr_json( array( 'error' => 'Not found.' ), 404 );
			}
			$id = (int) ( wpcg_appr_body()['id'] ?? 0 );
			wpcg_offer_book( $id );
			$answer( wpcg_appr_get( $id ) ?: new WP_Error( 'item', 'Not found.', array( 'status' => 404 ) ), $uid );
		},
	);
} );

/* ---------- The screen: /app/offers and /app/offers/<id>, inside the app's own address ---------- */

add_action( 'init', static function () {
	$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore
	$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( ! preg_match( '#^' . preg_quote( $base, '#' ) . '/app/offers(?:/(\d+))?/?$#', $path, $m ) ) {
		return;
	}
	$id = (int) ( $m[1] ?? 0 );
	// Set aside from the app's own router (init, 0) and drawn once every post type is registered, like the API.
	$_SERVER['REQUEST_URI'] = $base . '/wpcg-offers-screen';
	add_action( 'wp_loaded', static function () use ( $id, $base ) {
		wpcg_offer_screen( $id, $base );
	}, 0 );
}, -1 );

function wpcg_offer_screen( $id, $base ) {
	$uid  = get_current_user_id();
	$role = ! $uid ? 'visitor' : ( wpcg_appr_is_committee( $uid ) ? 'committee' : 'other' );
	$boot = array(
		'role'  => $role,
		'base'  => $base . '/app/',
		'nonce' => $uid ? wp_create_nonce( 'wpcg_appr' ) : '',
		'login' => wp_login_url( wpcg_appr_app_url( 'offers' . ( $id ? '/' . $id : '' ) ) ),
		'test'  => wpcg_appr_staging(),
		'today' => wp_date( 'Y-m-d' ),
	);
	if ( 'committee' === $role ) {
		$item          = $id ? wpcg_appr_get( $id ) : null;
		$boot['lists'] = $item ? null : wpcg_offer_list( $uid );
		$boot['item']  = $item ? wpcg_offer_detail( $item, $uid ) : null;
	}
	$dir = WPCG_APPR_DIR . 'offers/';
	$put = array( '/*TOKENS*/' => 'tokens.css', '/*BRAND*/' => 'wpcg.css', '/*KIT*/' => 'kit.css', '/*KITJS*/' => 'kit.js' );
	$out = (string) file_get_contents( $dir . 'screen.html' );
	foreach ( $put as $mark => $file ) {
		$out = str_replace( $mark, (string) @file_get_contents( $dir . $file ), $out );
	}
	$out = str_replace( '"__BOOT__"', wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $out );
	status_header( 200 );
	nocache_headers();
	header( 'Cache-Control: no-store, max-age=0' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: same-origin' );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput -- our own file; the data is JSON with tags escaped.
	exit;
}

/* ---------- The way in from the app's More tab (AC-V7) ---------- */

/** Tiles for a committee member: array( title, line, path under /app/, count ). Another type adds its own by filter. */
function wpcg_offer_menu() {
	global $wpdb;
	$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . wpcg_appr_table( 'items' ) . " WHERE status IN ('needs_details','review')" ); // phpcs:ignore
	return array( array( 'title' => 'Offers', 'line' => $n ? $n . ' waiting for the committee' : 'Nothing waiting', 'path' => 'offers', 'count' => $n ) );
}

// The app is a built page, so the tile is a few lines added as it is served: only on the app's own pages, and it draws
// nothing unless the server says this visitor is on the committee. The built files are not touched.
add_action( 'init', static function () {
	$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore
	$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$host = static function ( $h ) { return preg_replace( '/^www\.|:\d+$/', '', strtolower( (string) $h ) ); };
	if ( ! preg_match( '#^' . preg_quote( $base, '#' ) . '/app/([a-z-]+/?)?$#', $path ) || $host( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) !== $host( wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ) ) { // phpcs:ignore
		return;
	}
	ob_start( static function ( $html ) use ( $base ) {
		$at = false === strpos( $html, '_astro/' ) ? false : strripos( $html, '</body>' );
		return false === $at ? $html : substr_replace( $html, '<script>' . str_replace( '__BASE__', $base . '/app/', (string) file_get_contents( WPCG_APPR_DIR . 'offers/menu.js' ) ) . '</script>', $at, 0 );
	} );
}, -2 );

/* ---------- The doors ---------- */

/** Names of keys allowed to submit, each held as a fingerprint only: name => sha256 hex. */
function wpcg_offer_intake_key_ok( $given ) {
	$ok   = false;
	$hash = hash( 'sha256', (string) $given );
	foreach ( (array) get_option( 'wpcg_offer_intake_keys', array() ) as $want ) {
		$ok = hash_equals( (string) $want, $hash ) || $ok;
	}
	return $ok && strlen( (string) $given ) >= 32;
}

/** Counts a call in an hour window; true while under the limit. */
function wpcg_offer_under( $what, $limit ) {
	$k = 'wpcg_offer_n_' . substr( hash( 'sha256', $what . wp_salt( 'nonce' ) ), 0, 32 );
	$n = (int) get_transient( $k );
	if ( $n >= $limit ) {
		return false;
	}
	set_transient( $k, $n + 1, HOUR_IN_SECONDS );
	return true;
}

function wpcg_offer_response( $r ) {
	if ( is_wp_error( $r ) ) {
		$d = (array) $r->get_error_data();
		return new WP_REST_Response( array_filter( array( 'error' => $r->get_error_code(), 'message' => $r->get_error_message(), 'fields' => $d['fields'] ?? null ) ), (int) ( $d['status'] ?? 400 ) );
	}
	$i = $r['item'];
	$o = wpcg_offer_row( $i['id'] );
	return new WP_REST_Response( array( 'id' => (int) $i['id'], 'status' => $i['status'], 'open' => 'needs_details' === $i['status'] ? array_column( wpcg_offer_blocking( $i['type'], $o['answers'] ), 'key' ) : array() ), $r['created'] ? 201 : 200 );
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'wpcg-offers/v1', '/intake', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',     // the key is checked first thing below, so a refusal is ours and plain
		'callback'            => static function ( WP_REST_Request $q ) {
			if ( ! wpcg_offer_intake_key_ok( $q->get_header( 'x_wpcg_intake_key' ) ) ) {
				return new WP_REST_Response( array( 'error' => 'unauthorised' ), 401 );
			}
			if ( ! wpcg_offer_under( 'intake', 120 ) ) {
				return new WP_REST_Response( array( 'error' => 'too_many' ), 429 );
			}
			$mail = $q->get_json_params();
			return wpcg_offer_response( is_array( $mail ) ? wpcg_offer_mail_in( $mail ) : new WP_Error( 'invalid_input', 'Send JSON.', array( 'status' => 422 ) ) );
		},
	) );
	register_rest_route( 'wpcg-offers/v1', '/form', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',     // open to anyone, like any contact form: trap field, limits, vote
		'callback'            => 'wpcg_offer_form_in',
	) );
} );

/* ---------- The website form (#57) ---------- */

/** One filled form in. Straight answers, so no reader; a WPCG venue is always left for the committee to confirm. */
function wpcg_offer_form_in( WP_REST_Request $q ) {
	if ( ! wpcg_appr_door( 'form' ) ) {
		return new WP_REST_Response( array( 'error' => 'closed' ), 404 );
	}
	$f    = (array) $q->get_json_params();
	$text = static function ( $k, $n = 200 ) use ( $f ) { return mb_substr( trim( sanitize_textarea_field( (string) ( is_scalar( $f[ $k ] ?? '' ) ? $f[ $k ] ?? '' : '' ) ) ), 0, $n ); };
	$bad  = static function ( $why, array $fields = array(), $status = 422 ) { return wpcg_offer_response( new WP_Error( 'invalid_input', $why, array( 'status' => $status, 'fields' => $fields ?: null ) ) ); };
	if ( ! wpcg_appr_same_origin() ) {
		return $bad( 'Please use the form on the website.', array(), 403 );
	}
	if ( '' !== $text( 'company_fax' ) ) {
		return new WP_REST_Response( array( 'ok' => true ), 201 );   // the trap field: a person never sees it
	}
	$type = $text( 'type', 20 );
	if ( ! in_array( $type, wpcg_offer_config()['channels']['website']['types'], true ) ) {
		return $bad( 'Choose what you are offering.', array( 'type' => 'Needed.' ) );
	}
	$miss = array();
	$must = array( 'title', 'name', 'email', 'guest_post' === $type ? 'body' : 'description' );
	foreach ( $must as $k ) {
		if ( '' === $text( $k, 12000 ) ) {
			$miss[ $k ] = 'Needed.';
		}
	}
	if ( '' !== $text( 'email' ) && ! is_email( $text( 'email' ) ) ) {
		$miss['email'] = 'That is not an email address.';
	}
	$today = wp_date( 'Y-m-d' );
	$a     = array();
	if ( 'guest_post' === $type ) {
		$a['body']        = array( 'value' => $text( 'body', 12000 ) );
		$a['author_line'] = array( 'value' => $text( 'author_line' ) ?: $text( 'name' ) );
	} else {
		$dates = array_values( array_unique( array_filter( array( $text( 'date', 10 ), $text( 'date2', 10 ) ) ) ) );
		foreach ( $dates as $n => $d ) {
			if ( ! wpcg_offer_answer_ok( 'date', $d, $today ) ) {
				$miss[ $n ? 'date2' : 'date' ] = 'Pick a day from today on.';
			}
		}
		if ( ! $dates ) {
			$miss['date'] = 'Needed.';
		}
		$a['date'] = count( $dates ) > 1 ? array( 'options' => $dates, 'note' => 'Either suits them' ) : array( 'value' => $dates[0] ?? '' );
		$slots     = array( array( 'label' => $text( 'label', 80 ), 'start' => $text( 'start', 5 ), 'end' => $text( 'end', 5 ) ) );
		if ( '' !== $text( 'start2', 5 ) . $text( 'end2', 5 ) ) {
			$slots[] = array( 'label' => $text( 'label2', 80 ), 'start' => $text( 'start2', 5 ), 'end' => $text( 'end2', 5 ) );
			if ( ! wpcg_offer_answer_ok( 'sessions', array_slice( $slots, 1 ), $today ) ) {
				$miss['end2'] = 'Give a start and a later end time.';
			}
		}
		$slots     = wpcg_offer_clean_answer( 'sessions', $slots, $text( 'title' ) );
		if ( ! wpcg_offer_answer_ok( 'sessions', array_slice( $slots, 0, 1 ), $today ) ) {
			$miss['end'] = 'Give a start and a later end time.';
		}
		$a['sessions'] = array( 'value' => $slots );
		if ( 'hub' === $text( 'venue_kind' ) ) {
			$a['venue'] = array( 'value' => 'WPCG community hub', 'confirmed' => false, 'note' => 'WPCG to confirm it is free' );
		} elseif ( '' === $text( 'venue' ) ) {
			$miss['venue'] = 'Needed.';
		} else {
			$a['venue'] = array( 'value' => $text( 'venue' ) ) + ( preg_match( '/\b(hub|wpcg)\b/i', $text( 'venue' ) ) ? array( 'confirmed' => false ) : array() );
		}
		$a['description'] = array( 'value' => $text( 'description', 2000 ) );
		$a['organiser']   = array( 'value' => $text( 'organisation' ) ?: $text( 'name' ) );
		if ( '' !== $text( 'cost' ) ) {
			$a['cost'] = array( 'value' => $text( 'cost' ) );
		}
		if ( (int) $text( 'places' ) > 0 ) {
			$a['capacity'] = array( 'value' => min( 999, (int) $text( 'places' ) ) );
		}
		$reg = wpcg_offer_clean_answer( 'registration', array( 'mode' => $text( 'reg_mode' ), 'to' => $text( 'reg_to' ) ), '' );
		if ( ! wpcg_offer_answer_ok( 'registration', $reg + array( 'show' => true ), $today ) ) { // shown only once the committee ticks it
			$miss['reg_to'] = 'Say where people register.';
		}
		$a['registration'] = array( 'value' => $reg );
		if ( 'tidycal' === $reg['mode'] && empty( $a['capacity'] ) ) {
			$miss['places'] = 'Needed when WPCG takes the bookings.';
		}
	}
	if ( $miss ) {
		return $bad( 'Some answers need a look.', $miss );
	}
	$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore -- only counted, as a salted hash, for an hour.
	if ( ! wpcg_offer_under( 'form' . $ip, (int) apply_filters( 'wpcg_offer_form_limit', 5 ) ) || ! wpcg_offer_under( 'form', 40 ) ) {
		return $bad( 'That is a lot at once. Please try again in an hour.', array(), 429 );
	}
	$id = 'form-' . hash( 'sha256', wp_json_encode( array( $type, $text( 'title' ), $text( 'email' ), $a ) ) . $today );   // the same form sent twice is one offer
	$r  = array( 'type' => $type, 'title' => $text( 'title', 120 ), 'offered_by' => array_filter( array( 'name' => $text( 'name' ), 'organisation' => $text( 'organisation' ), 'reply_to' => $text( 'email' ), 'phone' => $text( 'phone', 30 ) ), 'strlen' ), 'answers' => $a, 'questions' => array_values( array_filter( array( $text( 'question', 300 ) ), 'strlen' ) ) );
	$out = wpcg_offer_locked( 'thread' . $id, static function () use ( $id, $r ) {
		global $wpdb;
		$known = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM ' . wpcg_appr_table( 'offers' ) . ' WHERE thread_hash = %s', sha1( $id ) ) ); // phpcs:ignore
		return $known ? array( 'item' => wpcg_appr_get( $known ), 'created' => false ) : wpcg_offer_create( 'website', sha1( $id ), $r, 0, $id );
	} );
	return is_wp_error( $out ) ? wpcg_offer_response( $out ) : new WP_REST_Response( array( 'ok' => true ), 201 );
}

add_shortcode( 'wpcg_offer_form', static function () {
	if ( ! wpcg_appr_door( 'form' ) ) {
		return '';
	}
	$html = (string) file_get_contents( WPCG_APPR_DIR . 'offers/form.html' );
	return str_replace( array( '__ACTION__', '__TODAY__' ), array( esc_url( rest_url( 'wpcg-offers/v1/form' ) ), esc_attr( wp_date( 'Y-m-d' ) ) ), $html );
} );
