<?php
/**
 * Who approves, and by what rule (F-116, #96). Both are settings: approvers.from and voting.rule.
 *
 *   only      one named account decides alone
 *   sheet     the committee sheet, read by a connector step; a good copy is kept here, and only a good copy replaces it
 *   accounts  every account an administrator has marked as a committee member
 *
 * Anyone can open an account on the website, and the site doesn't check that its email address is theirs. So an address on
 * the sheet is never enough: the account must also have been marked by an administrator, or be one.
 *
 * When a vote opens, its rule and its people are kept with it (wpcg_appr_open_vote). Someone who joins later votes on what
 * opens later. Someone taken off can't vote from that moment on.
 */

defined( 'ABSPATH' ) || exit;

const WPCG_APPR_ROLE = 'wpcg_committee';

/* ---------- The rule ---------- */

/** Votes needed to approve and to reject, of n people. A rule this version doesn't know decides nothing. Pure. */
function wpcg_appr_need( $rule, $number, $n ) {
	switch ( $rule ) {
		case 'more_than_half':
			$k = (int) floor( max( 0, (int) $n ) / 2 ) + 1;
			return array( $k, $k );
		case 'any_one':
			return array( 1, 1 );
		case 'everyone':
			return array( max( 1, (int) $n ), 1 );
		case 'number':
			return array( max( 1, (int) $number ), max( 1, (int) $number ) );
	}
	return array( PHP_INT_MAX, PHP_INT_MAX );
}

/** 'approved', 'rejected' or 'review' for these counts, of n people. Pure. */
function wpcg_appr_outcome( $approvals, $rejections, $n, $rule, $number ) {
	list( $yes, $no ) = wpcg_appr_need( $rule, $number, $n );
	return $n < 1 ? 'review' : ( $approvals >= $yes ? 'approved' : ( $rejections >= $no ? 'rejected' : 'review' ) );
}

/** The rule in words, for a mail or a screen. Pure. */
function wpcg_appr_rule_says( $rule, $number, $n ) {
	$need = wpcg_appr_need( $rule, $number, $n )[0];
	if ( 1 === (int) $n && 1 === $need ) {
		return 'Your vote decides.';
	}
	switch ( $rule ) {
		case 'more_than_half':
			return "More than half of the committee decides: {$need} of {$n} votes.";
		case 'any_one':
			return 'Any one of the committee decides.';
		case 'everyone':
			return "All {$n} of the committee must approve.";
		case 'number':
			return "{$need} votes of the {$n} on the committee decide.";
	}
	return '';
}

/** Votes needed today for a committee of this size. */
function wpcg_appr_threshold( $n ) {
	return wpcg_appr_need( wpcg_appr_config( 'voting.rule' ), wpcg_appr_config( 'voting.number' ), $n )[0];
}

/* ---------- The people ---------- */

/** Whether an administrator stands behind this account: marked as a committee member, or an administrator. */
function wpcg_appr_vouched( $user ) {
	return $user && ( in_array( WPCG_APPR_ROLE, (array) $user->roles, true ) || user_can( $user, 'manage_options' ) );
}

/** The account with this address, when an administrator stands behind it; 0 otherwise. */
function wpcg_appr_account( $email ) {
	$u = is_email( $email ) ? get_user_by( 'email', $email ) : null;
	return $u && wpcg_appr_vouched( $u ) ? (int) $u->ID : 0;
}

/** Everyone who may vote on what opens now: user ids. */
function wpcg_appr_committee_ids() {
	switch ( wpcg_appr_config( 'approvers.from' ) ) {
		case 'only':
			return array_values( array_filter( array( wpcg_appr_account( wpcg_appr_secret( 'approvers.only' ) ) ) ) );
		case 'accounts':
			return array_map( 'intval', get_users( array( 'role' => WPCG_APPR_ROLE, 'fields' => 'ID' ) ) );
		case 'sheet':
			// Looked at again on every use: the account still has the address it was matched by, and is still marked.
			$out = array();
			foreach ( (array) ( wpcg_appr_people()['ids'] ?? array() ) as $id => $hash ) {
				$u = get_userdata( (int) $id );
				if ( $u && wpcg_appr_vouched( $u ) && hash_equals( (string) $hash, wpcg_appr_address_hash( $u->user_email ) ) ) {
					$out[] = (int) $id;
				}
			}
			return $out;
	}
	return array();
}

function wpcg_appr_is_committee( $user_id ) {
	return $user_id && in_array( (int) $user_id, wpcg_appr_committee_ids(), true );
}

/* ---------- The committee sheet ---------- */

function wpcg_appr_address_hash( $email ) {
	return hash( 'sha256', strtolower( trim( (string) $email ) ) . wp_salt( 'nonce' ) );
}

/** The good copy and how the last look went: ids (user id => hash of the address it was matched by), good_at, why, told. */
function wpcg_appr_people() {
	$p = get_option( 'wpcg_appr_people', array() );
	return ( is_array( $p ) ? $p : array() ) + array( 'ids' => array(), 'good_at' => 0, 'why' => '', 'told' => false );
}

/** What the sheet says: the addresses that may vote, how many voting rows have none, and why it can't be used. Pure. */
function wpcg_appr_sheet_read( array $body, array $roles, array $statuses ) {
	$no = static function ( $why, $blank = 0 ) { return array( 'emails' => array(), 'no_email' => $blank, 'why' => $why ); };
	if ( 1 !== ( $body['contract'] ?? null ) || ! is_array( $body['people'] ?? null ) ) {
		return $no( 'the answer is not a list of people' );
	}
	if ( ! $body['people'] ) {
		return $no( 'the sheet has no rows' );
	}
	$low    = static function ( $v ) { return mb_strtolower( trim( is_scalar( $v ) ? (string) $v : '' ) ); };
	$roles  = array_map( $low, $roles );
	$status = array_map( $low, $statuses );
	$emails = array();
	$blank  = 0;
	foreach ( $body['people'] as $p ) {
		if ( ! is_array( $p ) || array_diff( array( 'email', 'role', 'status' ), array_keys( $p ) ) ) {
			return $no( 'a column is missing: email, role and status are needed' );
		}
		if ( ! in_array( $low( $p['role'] ), $roles, true ) || ! in_array( $low( $p['status'] ), $status, true ) ) {
			continue;
		}
		if ( false === filter_var( $low( $p['email'] ), FILTER_VALIDATE_EMAIL ) ) {
			++$blank;
			continue;
		}
		$emails[ $low( $p['email'] ) ] = true;
	}
	return $emails ? array( 'emails' => array_keys( $emails ), 'no_email' => $blank, 'why' => '' ) : $no( $blank ? 'nobody on it who may vote has an email address' : 'nobody on it has a voting role and an approved status', $blank );
}

/** Asks the connector for the sheet. Returns what wpcg_appr_sheet_read() returns. Changes nothing. */
function wpcg_appr_sheet_ask() {
	$url = wpcg_appr_secret( 'approvers.sheet' );
	$key = wpcg_appr_key( 'approvers' );
	if ( '' === $url || '' === $key ) {
		return array( 'emails' => array(), 'no_email' => 0, 'why' => 'no step is set up to read the sheet' );
	}
	$r    = wp_remote_post( $url, array( 'timeout' => 20, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json', 'X-WPCG-Key' => $key ), 'body' => '{"contract":1}' ) );
	$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
	if ( 200 !== $code ) {
		return array( 'emails' => array(), 'no_email' => 0, 'why' => $code ? "the step answered {$code}" : 'the step could not be reached' );
	}
	return wpcg_appr_sheet_read( (array) json_decode( (string) wp_remote_retrieve_body( $r ), true ), wpcg_appr_config( 'approvers.sheet_roles' ), wpcg_appr_config( 'approvers.sheet_status' ) );
}

/** Accounts for the addresses on the sheet: ids (id => hash), and how many rows have no account or an unmarked one. */
function wpcg_appr_sheet_match( array $read ) {
	$out = array( 'ids' => array(), 'no_account' => 0, 'not_marked' => 0 );
	foreach ( $read['emails'] as $email ) {
		$u = get_user_by( 'email', $email );
		if ( ! $u ) {
			++$out['no_account'];
		} elseif ( ! wpcg_appr_vouched( $u ) ) {
			++$out['not_marked'];
		} else {
			$out['ids'][ (int) $u->ID ] = wpcg_appr_address_hash( $email );
		}
	}
	return $out;
}

/** Looks at the sheet and keeps a new good copy. Anything else leaves the people as they are. Returns '' or why. */
function wpcg_appr_people_refresh() {
	$had  = wpcg_appr_people();
	$read = wpcg_appr_sheet_ask();
	$got  = wpcg_appr_sheet_match( $read );
	$why  = $read['why'] ?: ( $got['ids'] ? '' : 'nobody on it has an account here that an administrator has marked' );
	if ( '' !== $why ) {
		if ( $why !== $had['why'] ) {
			wpcg_appr_log( 0, 'approvers', "sheet not used: {$why}. The last good list stays (" . count( $had['ids'] ) . ')', 0 );
		}
		$had['why'] = $why;
		if ( ! $had['told'] && $had['good_at'] && $had['good_at'] < time() - HOUR_IN_SECONDS * (int) wpcg_appr_config( 'approvers.sheet_silent_hours' ) ) {
			$had['told'] = true;
			foreach ( wpcg_appr_committee_ids() as $uid ) {
				wpcg_appr_mail( $uid, "The committee sheet can't be used", array( 'The website could not use the committee sheet for a while: ' . $why . '.', 'The same people as before can still vote. Changes on the sheet count once it can be read again.' ) );
			}
		}
		update_option( 'wpcg_appr_people', $had, false );
		return $why;
	}
	$in  = array_keys( array_diff_key( $got['ids'], $had['ids'] ) );
	$off = array_keys( array_diff_key( $had['ids'], $got['ids'] ) );
	update_option( 'wpcg_appr_people', array( 'ids' => $got['ids'], 'good_at' => time(), 'why' => '', 'told' => false ), false );
	if ( $in || $off ) {
		$names = static function ( $ids ) { return implode( ', ', array_map( static function ( $id ) { $u = get_userdata( $id ); return $u ? $u->display_name : "account {$id}"; }, $ids ) ); };
		wpcg_appr_log( 0, 'approvers', trim( ( $in ? 'can vote now: accounts ' . implode( ', ', $in ) . '. ' : '' ) . ( $off ? 'no longer: accounts ' . implode( ', ', $off ) . '. ' : '' ) ) . ' Rows without an account: ' . $got['no_account'] . ', not marked: ' . $got['not_marked'] . ', without an address: ' . $read['no_email'], 0 );
		// Everyone it concerns hears it, so a wrong change is seen the same day.
		foreach ( array_unique( array_merge( array_keys( $had['ids'] ), array_keys( $got['ids'] ) ) ) as $uid ) {
			wpcg_appr_mail( $uid, 'Who can approve has changed', array_filter( array( 'The committee sheet has changed.', $in ? 'Can vote now: ' . $names( $in ) . '.' : '', $off ? 'Can no longer vote: ' . $names( $off ) . '.' : '', "If this isn't right, check the sheet." ) ) );
		}
	}
	return '';
}

add_action( 'wpcg_appr_hourly', static function () {
	if ( WPCG_APPR_DB !== get_option( 'wpcg_appr_db' ) ) {
		return;
	}
	wpcg_appr_config_noted();
	if ( 'sheet' === wpcg_appr_config( 'approvers.from' ) ) {
		wpcg_appr_people_refresh();
	}
}, 5 );

/* ---------- The rule and the people of one vote ---------- */

/** Keeps today's rule and people with an item whose vote opens now. With nobody to vote it waits, and is tried again. */
function wpcg_appr_open_vote( $id ) {
	global $wpdb;
	$people = wpcg_appr_committee_ids();
	if ( ! $people ) {
		return false;
	}
	$b = array( 'rule' => wpcg_appr_config( 'voting.rule' ), 'number' => wpcg_appr_config( 'voting.number' ), 'people' => $people );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'ballot' => wp_json_encode( $b ) ), array( 'id' => (int) $id ) );
	wpcg_appr_log( $id, 'vote opened', str_replace( '_', ' ', $b['rule'] ) . ( 'number' === $b['rule'] ? " ({$b['number']})" : '' ) . ', accounts ' . implode( ', ', $people ), 0 );
	return $b;
}

/** The rule and the people that decide this item: those kept with it, or today's while it has none. */
function wpcg_appr_ballot( array $item ) {
	$b = json_decode( (string) ( $item['ballot'] ?? '' ), true );
	return is_array( $b ) && ! empty( $b['people'] ) ? $b : array( 'rule' => wpcg_appr_config( 'voting.rule' ), 'number' => wpcg_appr_config( 'voting.number' ), 'people' => wpcg_appr_committee_ids() );
}

/** People of this vote who can still vote: on it, and on the committee today. */
function wpcg_appr_voters( array $item ) {
	return array_values( array_intersect( wpcg_appr_ballot( $item )['people'], wpcg_appr_committee_ids() ) );
}

/** Whether a vote can no longer be decided either way, because too few of its people can still vote. */
function wpcg_appr_stuck( array $item ) {
	if ( 'review' !== $item['status'] || ! wpcg_appr_committee_ids() ) {
		return false;
	}
	global $wpdb;
	$b    = wpcg_appr_ballot( $item );
	$can  = wpcg_appr_voters( $item );
	$cast = array( 'approve' => 0, 'reject' => 0 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, vote FROM ' . wpcg_appr_table( 'votes' ) . ' WHERE item_id = %d', (int) $item['id'] ), ARRAY_A ) as $v ) { // phpcs:ignore
		if ( ! in_array( (int) $v['user_id'], $can, true ) ) {
			++$cast[ $v['vote'] ];     // cast before they left: it counts, and can't change
		}
	}
	list( $yes, $no ) = wpcg_appr_need( $b['rule'], $b['number'], count( $b['people'] ) );
	return $cast['approve'] + count( $can ) < $yes && $cast['reject'] + count( $can ) < $no;
}

/** Starts a vote that can't be finished again, with today's rule and people. Returns the item or WP_Error. */
function wpcg_appr_vote_again( $id, $user_id ) {
	global $wpdb;
	if ( ! wpcg_appr_is_committee( $user_id ) ) {
		return new WP_Error( 'committee', 'Only committee members can do this.', array( 'status' => 403 ) );
	}
	$item = wpcg_appr_get( $id );
	if ( ! $item || ! wpcg_appr_stuck( $item ) ) {
		return new WP_Error( 'moved', $item ? 'This vote can still be finished as it is.' : 'No such item.', array( 'status' => $item ? 409 : 404 ) );
	}
	$n = count( wpcg_appr_committee_ids() );
	if ( wpcg_appr_threshold( $n ) > $n ) {
		return new WP_Error( 'too_few', 'The rule needs ' . wpcg_appr_threshold( $n ) . " votes, and {$n} can vote. The rule or the list has to change first.", array( 'status' => 409 ) );
	}
	$wpdb->delete( wpcg_appr_table( 'votes' ), array( 'item_id' => (int) $id ) );
	wpcg_appr_log( $id, 'vote again', 'too few of its people could still vote', $user_id );
	wpcg_appr_open_vote( $id );
	return wpcg_appr_get( $id );
}
