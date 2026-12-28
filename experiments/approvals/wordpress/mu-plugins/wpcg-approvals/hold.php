<?php
/**
 * What happens to an approved item apart from the vote: kept as a draft while publish.to says draft (F-124), put on the
 * site by a person, undone, and put back (F-113).
 *
 * One guard, below, stands for "nothing else makes it public": every way a page can go out ends in WordPress saving it or
 * changing its status, and both ask here first.
 */

defined( 'ABSPATH' ) || exit;

/** Whether this site keeps everything approved as a draft. Anything but a plain "site" does. */
function wpcg_appr_holding() {
	return 'site' !== wpcg_appr_config( 'publish.to' );
}

/** Whether this item was approved and is kept as a draft until a person puts it on the site. */
function wpcg_appr_is_held( $item ) {
	$item = is_array( $item ) ? $item : wpcg_appr_get( $item );
	return $item && 'approved' === $item['status'] && ! empty( $item['held'] );
}

/** Whether this account undoes alone: undo.who names it, and it is an administrator's (AC-B11). */
function wpcg_appr_undoes_alone( $user_id ) {
	$u = $user_id ? get_userdata( (int) $user_id ) : null;
	return $u && '' !== $u->user_email && user_can( $u, 'manage_options' ) && in_array( strtolower( $u->user_email ), array_map( 'strtolower', wpcg_appr_secret( 'undo.who' ) ), true );
}

/** Whoever approves here undoes too; undoing gives no right to approve (AC-B13). */
function wpcg_appr_may_undo( $user_id ) {
	return wpcg_appr_is_committee( $user_id ) || wpcg_appr_undoes_alone( $user_id );
}

/* ---------- Kept as a draft ---------- */

/** Keeps an approved item as a draft. What it needs from outside is still made, in private (a booking page). Returns the log line. */
function wpcg_appr_keep_draft( array $item ) {
	global $wpdb;
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'held' => 1 ), array( 'id' => (int) $item['id'] ) );
	$p = (int) $item['post_id'];
	if ( $p && get_post( $p ) && 'draft' !== get_post_status( $p ) ) {
		wpcg_appr_page_status( $p, 'draft' );
	}
	return 'kept as a draft';
}

/** The item whose own page this is, or null. A page the engine didn't make is nobody's here. */
function wpcg_appr_of_page( $post_id ) {
	$id   = (int) get_post_meta( (int) $post_id, '_wpcg_appr_item', true );
	$item = $id ? wpcg_appr_get( $id ) : null;
	return $item && (int) $item['post_id'] === (int) $post_id ? $item : null;
}

/** Whether this page has to stay a draft: it is the engine's, and the site keeps drafts or this item is kept as one. */
function wpcg_appr_page_stays( $post_id ) {
	$item = wpcg_appr_of_page( $post_id );
	return $item && ( wpcg_appr_holding() || wpcg_appr_is_held( $item ) );
}

// Saving it as public or for a later day, from wp-admin, the API or another plugin: it is saved as a draft instead. A page
// that is public already stays as it is, so it can still be edited.
add_filter( 'wp_insert_post_data', static function ( $data, $arr ) {
	$id = (int) ( $arr['ID'] ?? 0 );
	if ( $id && in_array( $data['post_status'], array( 'publish', 'future' ), true ) && 'publish' !== get_post_status( $id ) && wpcg_appr_page_stays( $id ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}, 30, 2 );

/** Back to a draft at once, and kept as one. */
function wpcg_appr_pull_back( $post_id, $why ) {
	$item = wpcg_appr_of_page( $post_id );
	wpcg_appr_page_status( $post_id, 'draft' );
	if ( $item && 'approved' === $item['status'] ) {
		wpcg_appr_keep_draft( $item );
		wpcg_appr_log( $item['id'], 'kept as a draft', $why, 0 );
	}
}

// Its day comes: scheduled before the setting said draft. This runs before WordPress's own step, which then finds a draft.
add_action( 'publish_future_post', static function ( $post_id ) {
	if ( 'future' === get_post_status( $post_id ) && wpcg_appr_page_stays( $post_id ) ) {
		wpcg_appr_pull_back( $post_id, 'its day came while this site keeps drafts' );
	}
}, 1 );

// The one way that saves nothing first: a plugin that calls wp_publish_post().
add_action( 'transition_post_status', static function ( $new, $old, $post ) {
	if ( 'publish' === $new && 'publish' !== $old && wpcg_appr_page_stays( $post->ID ) ) {
		wpcg_appr_pull_back( $post->ID, 'something published it while it is kept as a draft' );
	}
}, -100, 3 );

/** One tap by whoever approves: a kept draft goes out by the rules it would have had, with no new vote (AC-H4). */
function wpcg_appr_put_on_site( $id, $user_id ) {
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id, $user_id ) {
		global $wpdb;
		$item = wpcg_appr_get( $id );
		if ( ! $item ) {
			return new WP_Error( 'item', 'No such item.', array( 'status' => 404 ) );
		}
		if ( wpcg_appr_holding() ) {
			return new WP_Error( 'held', 'This site keeps everything approved as a draft for now.', array( 'status' => 409 ) );
		}
		$stop = (string) apply_filters( 'wpcg_appr_stop', '', $item, 'approve' );
		if ( '' !== $stop && wpcg_appr_is_held( $item ) ) {
			return new WP_Error( 'stop', $stop, array( 'status' => 409 ) );
		}
		// The claim comes first, so two taps landing together can't do it twice.
		if ( ! $wpdb->update( wpcg_appr_table( 'items' ), array( 'held' => 0 ), array( 'id' => (int) $id, 'status' => 'approved', 'held' => 1 ) ) ) {
			return new WP_Error( 'moved', 'This is not kept as a draft. Open it again.', array( 'status' => 409 ) );
		}
		$done = wpcg_appr_go_out( wpcg_appr_get( $id ) );
		if ( is_wp_error( $done ) ) {
			wpcg_appr_keep_draft( $item );
			return $done;
		}
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'outcome' => mb_substr( $done, 0, 255 ) ), array( 'id' => (int) $id ) );
		wpcg_appr_log( $id, 'put on the site', $done, $user_id );
		$out  = wpcg_appr_get( $id );
		$link = wpcg_appr_public( $out )['link'];
		if ( '' !== $link && $out['submitter_id'] ) {     // they heard that it is kept as a draft, so they hear this too
			wpcg_appr_mail( $out['submitter_id'], 'On the website: ' . $out['title'], array( "\"{$out['title']}\" is on the website now: {$link}" ) );
		}
		return $out;
	} );
}

/** What approval does, by the item's own rules. Returns the log line, or WP_Error when its page didn't go out. */
function wpcg_appr_go_out( array $item ) {
	$hold = (string) apply_filters( 'wpcg_appr_hold_publish', '', $item );
	if ( '' !== $hold ) {
		wpcg_offer_later( 'wpcg_offer_book', $item['id'] );
		return $hold;
	}
	kses_remove_filters();      // its words were settled; the person tapping changes none of them
	$done = wpcg_appr_on_approve( $item );
	kses_init();
	$p = (int) $item['post_id'];
	return ! $p || in_array( get_post_status( $p ), array( 'publish', 'future' ), true ) ? $done : new WP_Error( 'page', 'The page could not be changed. Try again.', array( 'status' => 500 ) );
}

/* ---------- Undo, and put back ---------- */

/**
 * 'take_down' undoes anything approved, wherever it stands: on the site, waiting for its day or its booking page, or kept as
 * a draft. It needs a reason, and takes back what the approval set off. 'put_back' approves it again with no new vote, and
 * from there publish.to decides. A page keeps its date. Votes and answers stay. Returns the item or WP_Error.
 */
function wpcg_appr_move( $id, $to, $user_id, $reason = '' ) {
	if ( ! wpcg_appr_may_undo( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	// Locked, so a booking page that is being made can't put it out a moment after it was undone.
	return wpcg_offer_locked( 'item' . (int) $id, static function () use ( $id, $to, $user_id, $reason ) {
		$item = wpcg_appr_get( $id );
		if ( ! $item ) {
			return new WP_Error( 'item', 'No such item.', array( 'status' => 404 ) );
		}
		return 'take_down' === $to ? wpcg_appr_undo( $item, $user_id, $reason ) : wpcg_appr_put_back( $item, $user_id );
	} );
}

/** Call it locked. */
function wpcg_appr_undo( array $item, $user_id, $reason ) {
	global $wpdb;
	$id     = (int) $item['id'];
	$reason = mb_substr( trim( sanitize_textarea_field( $reason ) ), 0, 500 );
	if ( '' === $reason ) {
		return new WP_Error( 'reason', 'Say why it is coming off the site.', array( 'status' => 422 ) );
	}
	if ( ! $wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => 'taken_down', 'held' => 0 ), array( 'id' => $id, 'status' => 'approved' ) ) ) {
		return new WP_Error( 'moved', 'There is nothing approved here to undo.', array( 'status' => 409 ) );
	}
	$p   = (int) $item['post_id'];
	$was = $p ? get_post_status( $p ) : '';
	if ( $p && in_array( $was, array( 'publish', 'future', 'pending', 'private' ), true ) && is_wp_error( wpcg_appr_page_status( $p, 'draft' ) ) ) {
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => 'approved', 'held' => (int) $item['held'] ), array( 'id' => $id ) );
		return new WP_Error( 'page', 'The page could not be changed. Try again.', array( 'status' => 500 ) );
	}
	if ( $p ) {        // a page that never went out has its rules still ahead of it when it is put back
		in_array( $was, array( 'publish', 'future' ), true ) ? delete_post_meta( $p, '_wpcg_appr_never_out' ) : update_post_meta( $p, '_wpcg_appr_never_out', 1 );
	}
	wpcg_appr_log( $id, 'taken down', $reason, $user_id );
	if ( '' !== (string) $item['gave'] ) {
		$u = get_userdata( (int) $item['submitter_id'] );
		if ( $u ) {
			$u->remove_role( $item['gave'] );
		}
		$wpdb->update( wpcg_appr_table( 'items' ), array( 'gave' => '' ), array( 'id' => $id ) );
		wpcg_appr_log( $id, 'role taken back', $item['gave'], $user_id );
	}
	do_action( 'wpcg_appr_undone', wpcg_appr_get( $id ), $user_id, $reason );
	return wpcg_appr_get( $id );
}

/** Call it locked. */
function wpcg_appr_put_back( array $item, $user_id ) {
	global $wpdb;
	$id   = (int) $item['id'];
	$stop = (string) apply_filters( 'wpcg_appr_stop', '', $item, 'put_back' );
	if ( '' !== $stop ) {
		return new WP_Error( 'stop', $stop, array( 'status' => 409 ) );
	}
	$held = wpcg_appr_holding();
	$p    = (int) $item['post_id'];
	if ( ( $p && 'draft' !== get_post_status( $p ) ) || ! $wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => 'approved', 'held' => $held ? 1 : 0 ), array( 'id' => $id, 'status' => 'taken_down' ) ) ) {
		return new WP_Error( 'moved', 'This has moved on. Open it again.', array( 'status' => 409 ) );
	}
	$item['status'] = 'approved';
	if ( $held ) {
		wpcg_appr_keep_draft( $item );
		wpcg_appr_log( $id, 'put back', 'kept as a draft', $user_id );
	} else {
		// A page that was out goes back as it is, with its date. One that never was goes out by its rules, as if just approved.
		$new  = ! $p || get_post_meta( $p, '_wpcg_appr_never_out', true );
		$done = $new ? wpcg_appr_go_out( $item ) : wpcg_appr_page_status( $p, 'publish' );
		if ( is_wp_error( $done ) ) {
			$wpdb->update( wpcg_appr_table( 'items' ), array( 'status' => 'taken_down' ), array( 'id' => $id ) );
			return new WP_Error( 'page', 'The page could not be changed. Try again.', array( 'status' => 500 ) );
		}
		if ( ! $new ) {
			wpcg_appr_sync_event( $p );
		}
		wpcg_appr_log( $id, 'put back', '', $user_id );
	}
	do_action( 'wpcg_appr_was_put_back', wpcg_appr_get( $id ), $user_id );
	return wpcg_appr_get( $id );
}
