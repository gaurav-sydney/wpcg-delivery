<?php
/**
 * Who hears what (plan section 3.5): the committee gets a push on phones linked to their account and an email; the
 * submitter gets "received", then "it's live" or "not accepted". Committee pushes go at once (not on the app's
 * 15-minute tick). The submitter wording is draft wording until Gaurav approves it in the Email Template Index.
 */

defined( 'ABSPATH' ) || exit;

function wpcg_appr_app_url( $path = '' ) {
	return home_url( '/app/' . ltrim( $path, '/' ) );
}

/** Where a committee alert opens. An item with its own screen (an offer to settle) says so through the filter. */
function wpcg_appr_item_path( array $item ) {
	return (string) apply_filters( 'wpcg_appr_item_path', 'approvals?item=' . (int) $item['id'], $item );
}

/** Where test tools are on, a check may ask for quiet for up to two minutes. It ends by itself, so a check that crashes can't leave mail off. */
function wpcg_appr_quiet() {
	$until = (int) get_option( 'wpcg_appr_quiet_until', 0 );
	return wpcg_appr_config( 'test.tools' ) && $until > time() && $until <= time() + 120;
}

function wpcg_appr_mail( $user_id, $subject, $lines ) {
	if ( wpcg_appr_quiet() ) {
		return true;
	}
	$u = get_userdata( (int) $user_id );
	if ( ! $u || ! is_email( $u->user_email ) ) {
		return false;
	}
	$host    = wp_parse_url( home_url(), PHP_URL_HOST );
	$from    = 'wordpress@' . preg_replace( '/^www\./', '', (string) $host );
	$name    = wpcg_appr_config( 'mail.from_name' );
	$body    = implode( "\n", array_merge( array( 'Hi ' . ( $u->first_name ?: $u->display_name ) . ',', '' ), $lines, array( '', 'Wentworth Point Community Group' ) ) );
	$headers = array( 'From: ' . $name . ' <' . $from . '>', 'Content-Type: text/plain; charset=UTF-8', 'X-WPCG-Approvals: 1' );
	$back    = wpcg_appr_secret( 'mail.reply_to' );
	if ( is_email( $back ) ) {
		$headers[] = 'Reply-To: ' . $back;
	}
	$why     = '';
	$hear    = static function ( $e ) use ( &$why ) {
		$why = is_wp_error( $e ) ? $e->get_error_message() : '';
	};
	add_action( 'wp_mail_failed', $hear );
	$ok      = wp_mail( $u->user_email, wpcg_appr_config( 'mail.subject_prefix' ) . $subject, $body, $headers );
	remove_action( 'wp_mail_failed', $hear );
	$GLOBALS['wpcg_appr_mail_refused'] = ! $ok && wpcg_appr_mail_refused_for_good( $why );
	if ( ! $ok && ! $GLOBALS['wpcg_appr_mail_refused'] && empty( $GLOBALS['wpcg_appr_retrying'] ) ) {
		wpcg_appr_mail_queue( (int) $user_id, $subject, $lines );
	}
	return $ok;
}

/**
 * The host refuses more than about ten mails a minute from the site (found on staging, 19 Dec), so a mail that fails
 * waits in a small queue and is tried again a few minutes later, a few at a time, up to five tries.
 */
function wpcg_appr_mail_queue( $user_id, $subject, $lines ) {
	$q   = get_option( 'wpcg_appr_mail_queue', array() );
	$q   = is_array( $q ) ? $q : array();
	$q[] = array( 'u' => (int) $user_id, 's' => (string) $subject, 'l' => array_values( (array) $lines ), 't' => 0 );
	update_option( 'wpcg_appr_mail_queue', array_slice( $q, -200 ), false );
	if ( ! wp_next_scheduled( 'wpcg_appr_mail_retry' ) ) {
		wp_schedule_single_event( time() + 120, 'wpcg_appr_mail_retry' );
	}
}

add_action(
	'wpcg_appr_mail_retry',
	static function () {
		$q = get_option( 'wpcg_appr_mail_queue', array() );
		if ( ! is_array( $q ) || ! $q ) {
			return;
		}
		$GLOBALS['wpcg_appr_retrying'] = true;
		$left                          = array();
		$sent                          = 0;
		foreach ( $q as $m ) {
			if ( $sent < 6 && wpcg_appr_mail( $m['u'], $m['s'], $m['l'] ) ) {
				++$sent;
				continue;
			}
			if ( $sent < 6 ) {
				++$m['t'];
				if ( ! empty( $GLOBALS['wpcg_appr_mail_refused'] ) ) {
					continue; // dropped: the host won't ever take it
				}
			}
			if ( $m['t'] < 5 ) {
				$left[] = $m;
			}
		}
		$GLOBALS['wpcg_appr_retrying'] = false;
		update_option( 'wpcg_appr_mail_queue', $left, false );
		if ( $left ) {
			wp_schedule_single_event( time() + 180, 'wpcg_appr_mail_retry' );
		}
	}
);

/** Push to every phone linked to these users. Returns how many phones took it. */
function wpcg_appr_push_users( array $user_ids, $title, $body, $path, $tag, $respect_quiet = false ) {
	global $wpdb;
	if ( ! $user_ids || wpcg_appr_quiet() || ! function_exists( 'wpcg_notice_vapid' ) || ! function_exists( 'wpcg_notice_push_one' ) ) {
		return 0;
	}
	if ( $respect_quiet && function_exists( 'wpcg_notice_quiet' ) && wpcg_notice_quiet( new DateTimeImmutable( 'now', wp_timezone() ) ) ) {
		return 0;
	}
	$ids  = implode( ',', array_map( 'intval', $user_ids ) );
	$subs = $wpdb->get_results( 'SELECT s.* FROM ' . wpcg_notice_push_table() . ' s JOIN ' . wpcg_appr_table( 'push' ) . " l ON l.endpoint_hash = s.endpoint_hash WHERE l.user_id IN ({$ids}) AND s.fails < 5", ARRAY_A ); // phpcs:ignore
	if ( ! $subs ) {
		return 0;
	}
	$vapid = wpcg_notice_vapid();
	if ( ! $vapid ) {
		return 0;
	}
	$payload = wp_json_encode( array( 'title' => $title, 'body' => $body, 'url' => wp_parse_url( wpcg_appr_app_url( $path ), PHP_URL_PATH ) . ( wp_parse_url( wpcg_appr_app_url( $path ), PHP_URL_QUERY ) ? '?' . wp_parse_url( wpcg_appr_app_url( $path ), PHP_URL_QUERY ) : '' ), 'tag' => $tag ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$sent    = 0;
	foreach ( $subs as $sub ) {
		if ( wpcg_notice_push_one( $sub, $payload, $vapid ) ) {
			++$sent;
		}
	}
	return $sent;
}

function wpcg_appr_item_lines( array $item ) {
	$p     = wpcg_appr_public( $item );
	$lines = array( $p['typeLabel'] . ': ' . $p['title'] );
	foreach ( $p['fields'] as $row ) {
		if ( 'title' !== $row['label'] ) {
			$lines[] = $row['label'] . ': ' . wp_trim_words( (string) $row['value'], 60 );
		}
	}
	return $lines;
}

function wpcg_appr_notify_submitted( array $item ) {
	$p    = wpcg_appr_public( $item );
	$test = $p['test'] ? '[TEST] ' : '';
	// Submitter: received, reviewing (draft wording, Email Template Index). An offer from outside has no member to tell.
	$s = in_array( $item['source'], array( 'email', 'website' ), true ) || wpcg_appr_mail( $item['submitter_id'], 'We received your ' . strtolower( $p['typeLabel'] ) . ': ' . $p['title'], array( "Thanks, we received \"{$p['title']}\". The WPCG committee is reviewing it and we will email you when it is decided.", '', 'You can see where it stands in the WPCG app: ' . wpcg_appr_app_url( 'submit' ) ) );
	// Committee: for your vote.
	$rule  = $p['rule'];
	$c     = 0;
	$phone = 0;
	foreach ( wpcg_appr_committee_ids() as $uid ) {
		$c += (int) wpcg_appr_mail( $uid, 'For your vote: ' . $test . $p['title'], array_merge( array( 'A new item is waiting for the committee.', '' ), wpcg_appr_item_lines( $item ), array( '', $rule, '', 'Vote in the app: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ), '(Sign in with your WPCG website account if asked.)' ) ) );
	}
	$phone = wpcg_appr_push_users( wpcg_appr_committee_ids(), 'For your vote: ' . $test . $p['typeLabel'], $p['title'], wpcg_appr_item_path( $item ), 'wpcg-appr-' . $p['id'], wpcg_appr_config( 'alerts.quiet_hours' ) );
	wpcg_appr_log( $item['id'], 'notified', 'submitter mail ' . ( $s ? 'sent' : ( empty( $GLOBALS['wpcg_appr_mail_refused'] ) ? 'queued to retry' : 'refused by the host' ) ) . ", committee mails {$c}, committee phones {$phone}", 0 );
}

function wpcg_appr_notify_decided( array $item ) {
	$p    = wpcg_appr_public( $item );
	$test = $p['test'] ? '[TEST] ' : '';
	if ( in_array( $item['source'], array( 'email', 'website' ), true ) ) {
		$s = ! $item['submitter_id'] || wpcg_appr_notify_forwarder( $item, $p );
	} elseif ( 'approved' === $item['status'] ) {
		$lines = array( "Good news: the committee approved \"{$p['title']}\"." );
		if ( $p['held'] ) {
			$lines[] = 'It is kept as a draft for now, and nobody else can see it.';
		} elseif ( $p['link'] ) {
			$lines[] = 'It is live now: ' . $p['link'];
		} elseif ( false !== strpos( (string) $item['outcome'], 'scheduled' ) ) {
			$lines[] = 'It will go live on the date you asked for.';
		}
		$s = ! $item['submitter_id'] || wpcg_appr_mail( $item['submitter_id'], 'Approved: ' . $p['title'], $lines );
	} else {
		$s = ! $item['submitter_id'] || wpcg_appr_mail( $item['submitter_id'], 'About your ' . strtolower( $p['typeLabel'] ) . ': ' . $p['title'], array( "Thank you for sending \"{$p['title']}\". The committee decided not to publish it this time.", is_email( wpcg_appr_secret( 'mail.reply_to' ) ) ? 'If you would like to talk about it, reply to this email.' : 'If you would like to talk about it, use the contact page on the WPCG website.' ) );
	}
	$word  = 'approved' === $item['status'] ? 'Approved' : 'Not accepted';
	$phone = wpcg_appr_push_users( wpcg_appr_committee_ids(), $word . ': ' . $test . $p['title'], $p['approvals'] . ' approve, ' . $p['rejections'] . ' reject' . ( $p['held'] ? '. Kept as a draft' : '' ), wpcg_appr_item_path( $item ), 'wpcg-appr-' . $p['id'] );
	$phone += wpcg_appr_push_users( array( (int) $item['submitter_id'] ), $word . ': ' . $p['title'], 'approved' === $item['status'] ? 'The committee approved it.' . ( $p['held'] ? ' It is kept as a draft for now.' : '' ) : 'The committee decided not to publish it this time.', 'submit', 'wpcg-appr-mine-' . $p['id'] );
	wpcg_appr_log( $item['id'], 'notified', 'decision: submitter mail ' . ( $s ? 'sent' : ( empty( $GLOBALS['wpcg_appr_mail_refused'] ) ? 'queued to retry' : 'refused by the host' ) ) . ", phones {$phone}", 0 );
}

/**
 * The committee member whose mailbox brought an offer in hears what was decided. It isn't theirs, so they aren't thanked
 * for it, and they are told that the site has written to nobody outside (AC-K11).
 */
function wpcg_appr_notify_forwarder( array $item, array $p ) {
	$yes  = 'approved' === $item['status'];
	$next = $p['held'] ? 'It is kept as a draft, and nobody outside can see it. Open it in the app: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ) : ( $p['link'] ? 'It is live now: ' . $p['link'] : 'It goes live once its booking page is ready. Open it in the app: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ) );
	return wpcg_appr_mail( $item['submitter_id'], ( $yes ? 'Approved: ' : 'Not going ahead: ' ) . ( $p['test'] ? '[TEST] ' : '' ) . $p['title'], array_filter( array( 'The committee ' . ( $yes ? 'approved' : 'decided not to publish' ) . " \"{$p['title']}\", which came in by email.", $yes ? $next : '', wpcg_appr_not_told() ) ) );
}

function wpcg_appr_not_told() {
	return "The organiser hasn't been told. Write to them from the group's mailbox.";
}

/** One test alert to the phone that was just linked, so a person sees that alerts work (AC-K9). True when it was taken. */
function wpcg_appr_push_hello( $endpoint_hash ) {
	global $wpdb;
	$sub   = function_exists( 'wpcg_notice_push_one' ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_notice_push_table() . ' WHERE endpoint_hash = %s', $endpoint_hash ), ARRAY_A ) : null; // phpcs:ignore
	$vapid = $sub ? wpcg_notice_vapid() : null;
	return $vapid && wpcg_notice_push_one( $sub, wp_json_encode( array( 'title' => 'Alerts work on this phone', 'body' => 'New offers and votes will come here.', 'url' => wp_parse_url( wpcg_appr_app_url( 'offers' ), PHP_URL_PATH ), 'tag' => 'wpcg-appr-hello' ) ), $vapid );
}

function wpcg_appr_notify_reminder( array $item ) {
	$p = wpcg_appr_public( $item );
	if ( wpcg_appr_stuck( $item ) ) {
		foreach ( wpcg_appr_committee_ids() as $uid ) {
			wpcg_appr_mail( $uid, "This vote can't be finished: " . $p['title'], array( 'Too few of the people it opened with can still vote.', '', 'Open it to start the vote again with the committee of today: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ) ) );
		}
		wpcg_appr_log( $item['id'], 'reminded', "the vote can't be finished", 0 );
		return;
	}
	foreach ( wpcg_appr_voters( $item ) as $uid ) {
		global $wpdb;
		$voted = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wpcg_appr_table( 'votes' ) . ' WHERE item_id = %d AND user_id = %d', (int) $item['id'], $uid ) ); // phpcs:ignore
		if ( $voted ) {
			continue;
		}
		wpcg_appr_mail( $uid, 'Reminder, waiting for your vote: ' . $p['title'], array( 'This item is still waiting for the committee.', '', 'Vote in the app: ' . wpcg_appr_app_url( wpcg_appr_item_path( $item ) ) ) );
		wpcg_appr_push_users( array( $uid ), 'Waiting for your vote', $p['title'], wpcg_appr_item_path( $item ), 'wpcg-appr-' . $p['id'], true );
	}
	wpcg_appr_log( $item['id'], 'reminded', 'committee reminded', 0 );
}
