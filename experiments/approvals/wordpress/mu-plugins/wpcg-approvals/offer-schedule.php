<?php
/**
 * A schedulable item is on the website and on the scheduler together, and stays in step (F-114, #64). The website is this
 * site; the scheduler is TidyCal, reached through one booking step (contract v3) that decides nothing.
 *
 *   approved -> every session's page is made and looked at -> once each offers only its own time, all are listed and the
 *   website's page is published; if either can't be done, both are taken back.
 *
 * After that there is one rule, wpcg_offer_sync(): the pages are open when the item is approved and its website page is
 * public, and closed otherwise. It is looked at whenever the website's page changes, by whatever route, and every hour.
 * A page is only ever closed, never deleted, and no booking is touched.
 */

defined( 'ABSPATH' ) || exit;

/* ---------- One call ---------- */

/** Asks the booking step for one thing: look, prepare, list or withdraw. Returns array( ok, code, body, why ). */
function wpcg_offer_call( array $ask, $action ) {
	$url = wpcg_appr_secret( 'booking.url' );
	$key = wpcg_appr_key( 'booking' );
	$no  = static function ( $why ) { return array( 'ok' => false, 'code' => 0, 'body' => array(), 'why' => $why ); };
	if ( '' === $url || '' === $key ) {
		return $no( 'no booking connector set up' );
	}
	if ( '' === $ask['unique_id'] ) {
		return $no( 'this site has ' . count( wpcg_appr_config( 'booking.fixed_pages' ) ) . ' test pages, and this has more sessions' );
	}
	if ( wpcg_appr_config( 'booking.contract' ) < 3 ) {
		return $no( 'the booking step is not on contract 3 yet' );
	}
	$res  = wp_remote_post( $url, array( 'timeout' => 30, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json', 'X-WPCG-Key' => $key ), 'body' => wp_json_encode( array( 'action' => $action ) + $ask ) ) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$body = is_wp_error( $res ) ? array() : (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$ok   = wpcg_offer_done( $action, $code, $body, wpcg_appr_config( 'booking.hosts' ) );
	$why  = $ok ? '' : ( is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . $code . ' ' . ( 200 === $code ? 'without the answer we need' : sanitize_text_field( implode( ' ', array_filter( array( $body['error'] ?? '', $body['status'] ?? '' ), 'is_scalar' ) ) ) ) );
	return array( 'ok' => $ok, 'code' => $code, 'body' => $body, 'why' => $ok ? '' : trim( $action . ': ' . $why ) );
}

/** One call for one session's page, with what it answered kept on the page's row and in the log. Returns '' or why not. */
function wpcg_offer_page( $id, array &$slot, $action ) {
	$r = wpcg_offer_call( $slot['ask'], $action );
	$b = $r['body'];
	if ( $r['ok'] ) {
		if ( ! empty( $b['booking_url'] ) ) {
			$slot['ref'] = sanitize_text_field( (string) ( $b['booking_id'] ?? '' ) );
			$slot['url'] = esc_url_raw( (string) $b['booking_url'] );
		}
		if ( isset( $b['class_slot'] ) || in_array( $action, array( 'look', 'prepare' ), true ) ) {
			$slot['times'] = wpcg_offer_times( $b );
		}
		if ( 'prepare' === $action ) {
			$slot['asked'] = sha1( wp_json_encode( $slot['ask'] ) );
		}
	}
	if ( in_array( $action, array( 'list', 'withdraw' ), true ) ) {
		// A list that went wrong may still have happened, so it counts as open until it is closed.
		$slot['state'] = $r['ok'] ? ( 'list' === $action ? 'listed' : 'withdrawn' ) : 'listed';
	}
	if ( isset( $b['bookings'] ) && is_int( $b['bookings'] ) ) {
		$slot['bookings'] = $b['bookings'];
	}
	wpcg_appr_log( $id, 'booking', "{$action} {$slot['ask']['unique_id']}: " . ( $r['ok'] ? "HTTP {$r['code']}" . ( 'prepare' === $action ? ( empty( $b['reused'] ) ? ', made' : ', already there, reused' ) : '' ) . ( isset( $b['class_slot'] ) ? ", times {$slot['times']} (class time " . ( $b['class_slot'] ? 'yes' : 'no' ) . ', others ' . (int) ( $b['other_slots'] ?? 0 ) . ')' : '' ) : $r['why'] ), 0 );
	return $r['why'];
}

/** Closes every page that is, or may be, open. Returns '' or why one is not closed yet. */
function wpcg_offer_close( $id, array &$o ) {
	$why = '';
	foreach ( array( 'slots', 'spare' ) as $g ) {
		foreach ( $o['booking'][ $g ] ?? array() as $k => $s ) {
			if ( 'listed' === ( $s['state'] ?? '' ) ) {
				$no  = wpcg_offer_page( $id, $o['booking'][ $g ][ $k ], 'withdraw' );
				$why = $why ?: $no;
			}
		}
	}
	return $why;
}

/** People who have booked a session of it, as far as TidyCal last said; null when it hasn't said. */
function wpcg_offer_booked( array $o ) {
	$n = array_column( $o['booking']['slots'] ?? array(), 'bookings' );
	return $n ? array_sum( $n ) : null;
}

/* ---------- After the vote ---------- */

/** What the booking step is asked for each session of this item. */
function wpcg_offer_asks( array $item, $title, array $answers ) {
	return wpcg_offer_bookings( $item['id'], $title, $answers, wpcg_appr_config( 'booking.prefix' ), wpcg_appr_config( 'booking.fixed_pages' ) );
}

/** The offer row of a schedulable item, made from the member's own form when it was sent in the app. */
function wpcg_offer_row_or_made( array $item ) {
	$o = wpcg_offer_row( $item['id'] );
	if ( $o ) {
		return $o;
	}
	global $wpdb;
	wpcg_offer_install();
	$o = array( 'offered_by' => array(), 'answers' => wpcg_offer_from_fields( (array) json_decode( (string) $item['fields'], true ) + array( 'title' => $item['title'] ) ), 'questions' => array(), 'updates' => array(), 'messages' => array(), 'booking' => array() );
	$wpdb->insert( wpcg_appr_table( 'offers' ), array( 'item_id' => (int) $item['id'], 'channel' => 'app', 'thread_hash' => sha1( 'item-' . $item['id'] ) ) + array_fill_keys( wpcg_offer_json_columns(), '[]' ) );
	wpcg_offer_save( $item['id'], $item['type'], $item['status'], $o );
	return $o;
}

// Undone: every page it has, open or still private, goes out of use. The hourly look repeats it until TidyCal has done it (AC-B12).
add_action( 'wpcg_appr_undone', static function ( $item ) {
	$o = wpcg_offer_schedulable( $item['type'] ) ? wpcg_offer_row( $item['id'] ) : null;
	if ( ! $o || empty( $o['booking']['slots'] ) ) {
		return;
	}
	foreach ( $o['booking']['slots'] as $k => $s ) {
		if ( 'withdrawn' !== $s['state'] && '' !== $s['url'] ) {
			$o['booking']['slots'][ $k ]['state'] = 'listed';      // counts as open until it is closed
		}
	}
	$o['booking']['state'] = 'attached';
	unset( $o['booking']['times_asked'], $o['booking']['error'] );
	wpcg_offer_save( $item['id'], $item['type'], $item['status'], $o );
	wpcg_offer_later( 'wpcg_offer_sync', $item['id'] );
} );
// Put back while this site keeps drafts: its booking page is looked at again, and stays private.
add_action( 'wpcg_appr_was_put_back', static function ( $item ) {
	if ( wpcg_appr_is_held( $item ) && wpcg_offer_schedulable( $item['type'] ) ) {
		wpcg_offer_start( $item );
		wpcg_offer_later( 'wpcg_offer_book', $item['id'] );
	}
} );

add_filter( 'wpcg_appr_hold_publish', static function ( $why, $item ) {
	return '' !== $why || ! wpcg_offer_schedulable( $item['type'] ) ? $why : wpcg_offer_start( $item );
}, 10, 2 );

/** Starts a round: approved, and on neither until both can take it. */
function wpcg_offer_start( array $item ) {
	$o            = wpcg_offer_row_or_made( $item );
	$o['booking'] = wpcg_offer_round( $o['booking'], wpcg_offer_asks( $item, $item['title'], $o['answers'] ) );
	wpcg_offer_save( $item['id'], $item['type'], 'approved', $o );
	wp_schedule_single_event( time() + 60, 'wpcg_offer_book', array( (int) $item['id'] ) );
	return 'approved, waiting for its booking page';
}

/** Runs after the answer has gone to the phone; the scheduled call is the backup. */
function wpcg_offer_later( $what, $id, $wait = 60 ) {
	static $queued = array();
	if ( isset( $queued[ $what . $id ] ) ) {
		return;
	}
	$queued[ $what . $id ] = true;
	wp_schedule_single_event( time() + $wait, $what, array( (int) $id ) );
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return;
	}
	register_shutdown_function( static function () use ( $what, $id ) {
		ignore_user_abort( true );
		function_exists( 'litespeed_finish_request' ) ? litespeed_finish_request() : ( function_exists( 'fastcgi_finish_request' ) ? fastcgi_finish_request() : null );
		// The answer has gone, so the page cache can't be told by a header: its plugin keeps the news for the next page served.
		add_filter( 'litespeed_delay_purge', '__return_true' );
		$told = false;
		add_action( 'litespeed_purged', static function () use ( &$told ) { $told = true; } );
		$what( (int) $id );
		if ( $told ) {
			wp_remote_get( add_query_arg( 'fresh', time(), home_url( '/' ) ), array( 'timeout' => 15 ) );
		}
	} );
}

add_action( 'wpcg_appr_decided', static function ( $item ) {
	if ( 'approved' === $item['status'] && wpcg_offer_schedulable( $item['type'] ) ) {
		wpcg_offer_later( 'wpcg_offer_book', $item['id'] );
	}
} );
add_action( 'wpcg_offer_book', 'wpcg_offer_book' );
add_action( 'wpcg_offer_sync', 'wpcg_offer_sync' );
add_action( 'wpcg_offer_again', 'wpcg_offer_again' );

/** Every session's page made or looked at; when all offer only their own time, all listed and the website published. Safe to repeat. */
function wpcg_offer_book( $id ) {
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id ) {
		$item = wpcg_appr_get( $id );
		$o    = $item ? wpcg_offer_row( $id ) : null;
		if ( ! $o || 'approved' !== $item['status'] || 'waiting' !== ( $o['booking']['state'] ?? '' ) ) {
			return false;
		}
		$save = static function () use ( $id, $item, &$o ) { wpcg_offer_save( $id, $item['type'], 'approved', $o ); };
		if ( wpcg_offer_over( $item ) ) {                // its day went by while it waited: nothing to open, and no more tries (AC-K4)
			wpcg_offer_close( $id, $o );
			$o['booking']['error'] = 'its day has passed';
			$save();
			return false;
		}
		if ( wpcg_appr_holding() && ! wpcg_appr_is_held( $item ) ) {     // approved before the setting said draft
			wpcg_appr_keep_draft( $item );
			$item['held'] = 1;
		}
		++$o['booking']['tries'];
		$wait = false;
		$fail = wpcg_offer_close( $id, $o );             // a page left open by an earlier round closes first
		foreach ( $o['booking']['slots'] as $k => $s ) {
			if ( '' !== $fail ) {
				break;
			}
			$new  = '' === $s['url'] || sha1( wp_json_encode( $s['ask'] ) ) !== ( $s['asked'] ?? '' );
			$fail = wpcg_offer_page( $id, $o['booking']['slots'][ $k ], $new ? 'prepare' : 'look' );
			$wait = $wait || 'right' !== ( $o['booking']['slots'][ $k ]['times'] ?? '' );
		}
		if ( '' === $fail && wpcg_appr_is_held( $item ) ) {              // made and private; a person puts both out later (AC-H1)
			$o['booking']['state'] = 'held';
			unset( $o['booking']['error'], $o['booking']['times_asked'] );
			$save();
			return false;
		}
		if ( '' === $fail && $wait ) {
			// Nobody can set a page's hours from outside, so a committee member does, then presses Check again (AC-V8).
			$first = empty( $o['booking']['times_asked'] );
			$o['booking']['times_asked'] = true;
			unset( $o['booking']['error'] );
			$save();
			if ( $first ) {
				wpcg_offer_tell( $item, 'Set the booking time: ', 'It is approved. It goes on the website and TidyCal together once its booking page offers only the class time. Open it to see which page.' );
			}
			return false;
		}
		foreach ( $o['booking']['slots'] as $k => $s ) {
			$fail = '' === $fail ? wpcg_offer_page( $id, $o['booking']['slots'][ $k ], 'list' ) : $fail;
		}
		if ( '' === $fail ) {
			$save();                                     // so a stop here is seen, and closed, by the next look
			$fail = wpcg_offer_publish( $item, $o ) ? '' : 'the website did not take it';
		}
		if ( '' !== $fail ) {
			wpcg_offer_close( $id, $o );                 // together or not at all
			$o['booking']['error'] = $fail;
			$save();
			wpcg_appr_log( $id, 'booking', 'not yet, try ' . $o['booking']['tries'] . ': ' . $fail, 0 );
			if ( $o['booking']['tries'] < 12 ) {
				wp_schedule_single_event( time() + min( 3600, 120 * $o['booking']['tries'] ), 'wpcg_offer_book', array( (int) $id ) );
			}
			if ( 3 === $o['booking']['tries'] ) {
				wpcg_offer_tell( $item, wpcg_appr_is_held( $item ) ? 'Its booking page is not ready: ' : 'Not published yet: ', wpcg_appr_is_held( $item ) ? 'It is approved and kept as a draft, but its booking page could not be made. Open it to try again.' : 'It is approved, but its booking page is not ready, so it is not on the website either. Open it to try again.' );
			}
			return false;
		}
		$o['booking']['state'] = 'attached';
		unset( $o['booking']['error'], $o['booking']['times_asked'] );
		$save();
		wpcg_offer_tell( $item, 'Live on the website and TidyCal: ', 'See it: ' . get_permalink( (int) $item['post_id'] ) . ( in_array( $item['source'], array( 'email', 'website' ), true ) ? "\n\n" . wpcg_appr_not_told() : '' ) );
		return true;
	} );
}

/** Marks what this file publishes itself, so the guard below lets it through. */
function wpcg_offer_publishing( $post_id = null ) {
	static $now = 0;
	if ( null !== $post_id ) {
		$now = (int) $post_id;
	}
	return $now;
}

/** Puts the links on the website's page and publishes it. True once it is public. */
function wpcg_offer_publish( array $item, array $o ) {
	global $wpdb;
	$post = get_post( wpcg_offer_own_page( $item ) );
	if ( ! $post ) {
		return false;
	}
	wpcg_offer_publishing( $post->ID );
	kses_remove_filters();
	wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => wpcg_offer_links( $post->post_content, $o['booking']['slots'] ) ) ) );
	update_post_meta( $post->ID, '_EventURL', esc_url_raw( $o['booking']['slots'][0]['url'] ) );
	$done = wpcg_appr_on_approve( $item );
	kses_init();
	wpcg_offer_publishing( 0 );
	$n = count( $o['booking']['slots'] );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'outcome' => mb_substr( $done . ', with ' . $n . ' booking page' . ( 1 === $n ? '' : 's' ), 0, 255 ) ), array( 'id' => (int) $item['id'] ) );
	wpcg_appr_log( $item['id'], 'published', $done, 0 );
	return 'publish' === get_post_status( $post->ID );
}

/* ---------- Staying in step ---------- */

/** The schedulable item whose website page this is, or null. */
function wpcg_offer_of_page( $post_id ) {
	$item = (int) get_post_meta( (int) $post_id, '_wpcg_appr_item', true );
	$item = $item ? wpcg_appr_get( $item ) : null;
	return $item && (int) $item['post_id'] === (int) $post_id && wpcg_offer_schedulable( $item['type'] ) ? $item : null;
}

// Its page can't go public on its own, from wp-admin or anywhere: it waits as pending, and both go up together (AC-J4).
add_filter( 'wp_insert_post_data', static function ( $data, $arr ) {
	$id = (int) ( $arr['ID'] ?? 0 );
	if ( ! $id || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) || wpcg_offer_publishing() === $id || 'publish' === get_post_status( $id ) ) {
		return $data;
	}
	$item = wpcg_offer_of_page( $id );
	if ( $item ) {
		$data['post_status'] = 'pending';
		if ( in_array( $item['status'], array( 'approved', 'taken_down' ), true ) ) {
			wpcg_offer_later( 'wpcg_offer_again', $item['id'], 30 );
		}
	}
	return $data;
}, 20, 2 );

// Whatever changes the page, look whether the scheduler still matches it, once, after the request.
$wpcg_offer_look = static function ( $post_id ) {
	if ( wpcg_offer_publishing() !== (int) $post_id && ( $item = wpcg_offer_of_page( $post_id ) ) ) { // phpcs:ignore
		wpcg_offer_later( 'wpcg_offer_sync', $item['id'] );
	}
};
add_action( 'transition_post_status', static function ( $new, $old, $post ) use ( $wpcg_offer_look ) {
	if ( 'tribe_events' === $post->post_type && ( 'publish' === $new || 'publish' === $old ) ) {
		$wpcg_offer_look( $post->ID );
	}
}, 20, 3 );
add_action( 'before_delete_post', $wpcg_offer_look );
$wpcg_offer_meta = static function ( $meta_id, $post_id, $key ) use ( $wpcg_offer_look ) {
	if ( in_array( $key, array( '_EventStartDate', '_EventEndDate' ), true ) && 'publish' === get_post_status( $post_id ) ) {
		$wpcg_offer_look( $post_id );
	}
};
add_action( 'updated_post_meta', $wpcg_offer_meta, 10, 3 );
add_action( 'added_post_meta', $wpcg_offer_meta, 10, 3 );
add_action( 'wpcg_appr_hourly', static function () {
	global $wpdb;
	if ( WPCG_OFFER_DB !== get_option( 'wpcg_offer_db' ) ) {
		return;
	}
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM ' . wpcg_appr_table( 'offers' ) . " WHERE booking_state = 'attached' AND (event_date IS NULL OR event_date >= %s) LIMIT 100", wp_date( 'Y-m-d' ) ) ) as $id ) { // phpcs:ignore
		wpcg_offer_sync( (int) $id );                    // asks nothing of TidyCal while the two match
	}
} );

/** Approved again after it was off: both come back together. */
function wpcg_offer_again( $id ) {
	$ready = wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id ) {
		$item = wpcg_appr_get( $id );
		if ( ! $item || 'approved' !== $item['status'] || wpcg_appr_is_held( $item ) || ! wpcg_offer_schedulable( $item['type'] ) || 'publish' === get_post_status( (int) $item['post_id'] ) || 'waiting' === ( wpcg_offer_row( $id )['booking']['state'] ?? '' ) ) {
			return false;
		}
		wpcg_offer_start( $item );
		return true;
	} );
	return true === $ready ? wpcg_offer_book( $id ) : false;
}

/** The one rule: open pages only while the item is approved and its website page is public, and saying what that page says. */
function wpcg_offer_sync( $id ) {
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id ) {
		$item = wpcg_appr_get( $id );
		$o    = $item ? wpcg_offer_row( $id ) : null;
		if ( ! $o || empty( $o['booking']['slots'] ) ) {
			return false;
		}
		$b    = &$o['booking'];
		$page = (int) $item['post_id'];
		$live = 'approved' === $item['status'] && 'publish' === get_post_status( $page );
		if ( $live && 'attached' !== $b['state'] ) {     // it got out alone: back in, and both go up together
			wpcg_appr_page_status( $page, 'pending' );
			if ( 'waiting' !== $b['state'] ) {
				wpcg_offer_start( $item );
			}
			return false;
		}
		if ( $live ) {
			$f = (array) json_decode( (string) $item['fields'], true );
			$d = wpcg_offer_drift( $item['title'], $f, $o['answers'], get_post( $page )->post_title, get_post_meta( $page, '_EventStartDate', true ), get_post_meta( $page, '_EventEndDate', true ) );
			if ( isset( $d['answers'] ) ) {
				$item['title'] = $d['title'] ?? $item['title'];
				$GLOBALS['wpdb']->update( wpcg_appr_table( 'items' ), array( 'title' => $item['title'] ), array( 'id' => (int) $id ) );
				$again = wpcg_offer_reopen( $item, $o, $d['answers'], get_current_user_id(), 'its day or time was changed on the website' );
				if ( ! is_wp_error( $again ) ) {
					wpcg_offer_tell( $again, 'Its time was changed, please check: ', 'Its day or time was changed on the website, so it is off the website and TidyCal until the committee settles it again.' );
				}
				$item = wpcg_appr_get( $id );
				$o    = wpcg_offer_row( $id );
				$b    = &$o['booking'];
			} elseif ( isset( $d['title'] ) || ! empty( $b['error'] ) ) {
				return '' === wpcg_offer_amend_now( $item, $o, $d['title'] ?? $item['title'], (int) ( $o['answers']['capacity']['value'] ?? 0 ), 0 );
			} else {
				return true;
			}
		}
		if ( 'waiting' === $b['state'] && 'approved' === $item['status'] ) {
			return false;                                // wpcg_offer_book closes what is open before it goes on
		}
		$fail = wpcg_offer_close( $id, $o );
		if ( '' === $fail ) {
			$b['state'] = wpcg_appr_is_held( $item ) ? 'held' : 'withdrawn';
			unset( $b['error'], $b['closing'] );
		} else {
			$b['state']   = 'attached';                  // so the hourly look keeps trying
			$b['error']   = $fail;
			$b['closing'] = 1 + (int) ( $b['closing'] ?? 0 );
			if ( $b['closing'] < 6 ) {
				wp_schedule_single_event( time() + 120 * $b['closing'], 'wpcg_offer_sync', array( (int) $id ) );
			}
			if ( 3 === $b['closing'] ) {
				wpcg_offer_tell( $item, 'Still open on TidyCal: ', 'It is off the website, but its TidyCal page could not be closed yet. It keeps trying; you can also switch the page off in TidyCal.' );
			}
		}
		wpcg_offer_save( $id, $item['type'], $item['status'], $o );
		return '' === $fail;
	} );
}

/* ---------- A live class's name or places (AC-J3) ---------- */

/** A committee member corrects the name or the number of places of a live class: on both, or on neither. */
function wpcg_offer_amend( $id, array $to, $user_id ) {
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id, $to, $user_id ) {
		$item = wpcg_appr_get( $id );
		$o    = $item ? wpcg_offer_row( $id ) : null;
		if ( ! $o || 'approved' !== $item['status'] || 'attached' !== ( $o['booking']['state'] ?? '' ) || 'publish' !== get_post_status( (int) $item['post_id'] ) ) {
			return new WP_Error( 'moved', 'Only a live class can be corrected this way.', array( 'status' => 409 ) );
		}
		$title  = mb_substr( trim( sanitize_text_field( (string) ( $to['title'] ?? $item['title'] ) ) ), 0, 200 );
		$places = (int) ( $to['capacity'] ?? $o['answers']['capacity']['value'] );
		if ( '' === $title || wpcg_offer_contacts( $title ) || ! wpcg_offer_answer_ok( 'number', $places, '' ) ) {
			return new WP_Error( 'invalid_input', 'Give a name, with no phone number or email address in it, and how many places.', array( 'status' => 422 ) );
		}
		$booked = max( array_merge( array( 0 ), array_map( 'intval', array_column( $o['booking']['slots'], 'bookings' ) ) ) );
		if ( $places < $booked ) {
			return new WP_Error( 'invalid_input', "{$booked} have booked already, so it can't have fewer places than that.", array( 'status' => 422 ) );
		}
		$why = wpcg_offer_amend_now( $item, $o, $title, $places, $user_id );
		return '' === $why ? wpcg_appr_get( $id ) : new WP_Error( 'booking', "TidyCal didn't take it, so nothing was changed. Try again.", array( 'status' => 502 ) );
	} );
}

/** TidyCal first, every page; then the website. If a page refuses, the ones done get their old words back. Call it locked. */
function wpcg_offer_amend_now( array $item, array $o, $title, $places, $user_id ) {
	global $wpdb;
	$id      = (int) $item['id'];
	$answers = array( 'capacity' => array( 'value' => $places ) ) + $o['answers'];
	$was     = $o['booking']['slots'];
	$why     = '';
	foreach ( wpcg_offer_asks( $item, $title, $answers ) as $k => $ask ) {
		$o['booking']['slots'][ $k ]['ask'] = $ask;
		$why = wpcg_offer_page( $id, $o['booking']['slots'][ $k ], 'prepare' );
		if ( '' !== $why ) {
			$back = '';
			foreach ( array_slice( $was, 0, $k + 1, true ) as $j => $s ) {
				$o['booking']['slots'][ $j ]['ask'] = $s['ask'];
				$back = wpcg_offer_page( $id, $o['booking']['slots'][ $j ], 'prepare' ) ?: $back;
			}
			break;
		}
	}
	if ( '' !== $why ) {
		if ( '' !== $back || ! $user_id ) {
			$o['booking']['error'] = $why;               // the hourly look puts them in step
		}
		wpcg_offer_save( $id, $item['type'], 'approved', $o );
		return $why;
	}
	unset( $o['booking']['error'] );
	$o['answers'] = $answers;
	$f            = array( 'title' => $title, 'places' => (string) $places ) + (array) json_decode( (string) $item['fields'], true );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'title' => $title, 'fields' => wp_json_encode( $f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 'summary' => mb_substr( wpcg_appr_summary( $item['type'], $f ), 0, 255 ) ), array( 'id' => $id ) );
	wpcg_offer_save( $id, $item['type'], 'approved', $o );
	$post = get_post( (int) $item['post_id'] );
	kses_remove_filters();
	wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => ( $item['is_test'] ? '[TEST] ' : '' ) . $title, 'post_content' => wpcg_offer_links( $post->post_content, $o['booking']['slots'] ) ) ) );
	kses_init();
	wpcg_appr_sync_event( $post->ID );
	wpcg_appr_log( $id, 'corrected', $title . ', ' . $places . ' places, on the website and TidyCal', $user_id );
	return '';
}

/** Looks at every page again, so the committee sees how many have booked before it changes anything (AC-J6). */
function wpcg_offer_count( $id ) {
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id ) {
		$item = wpcg_appr_get( $id );
		$o    = $item ? wpcg_offer_row( $id ) : null;
		if ( ! $o ) {
			return new WP_Error( 'item', 'No such offer.', array( 'status' => 404 ) );
		}
		foreach ( $o['booking']['slots'] ?? array() as $k => $s ) {
			unset( $o['booking']['slots'][ $k ]['bookings'] );  // an old number is worse than none
			if ( '' !== $s['url'] ) {
				wpcg_offer_page( $id, $o['booking']['slots'][ $k ], 'look' );
			}
		}
		wpcg_offer_save( $id, $item['type'], $item['status'], $o );
		return $item;
	} );
}
