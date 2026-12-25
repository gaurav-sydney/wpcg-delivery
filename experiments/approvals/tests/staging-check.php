<?php
/**
 * Offers from outside, checked end to end on WPCG STAGING, over HTTP where the doors are (#52, #53, #57).
 * Run on the host: wp eval-file <this file> [real-booking] [snaps]   (snaps: keep what the committee screen is given at
 * each step, in ~/offers/snaps.json, for tests/screens.mjs)
 *
 * Invented organisers only (design/community-ops/mock/mail). It runs on the site's own settings and changes none: whoever
 * the settings let approve casts the votes, as live will (rules and lists of several people: tests/wp/config.mjs). No alert
 * goes out while it runs (two minutes at a time, so it ends by itself), and everything it made is removed.
 * Booking pages: a stand-in for TidyCal, or with "real-booking" the staging booking step and its two private test pages, where
 * only one thing is made up: once told to, that a page's hours have been set, because only a person can set them in TidyCal.
 */
if ( false === strpos( (string) home_url(), 'darkorchid-swallow-433462.hostingersite.com' ) ) {
	WP_CLI::error( 'REFUSING: not WPCG staging' );
}
$real  = in_array( 'real-booking', $args ?? array(), true );
$mails = array();
foreach ( glob( __DIR__ . '/../../../design/community-ops/mock/mail/*.json' ) as $f ) {
	$mails[ substr( basename( $f ), 0, 2 ) ] = json_decode( file_get_contents( $f ), true )['mail'];
}
$run  = 'check-' . wp_generate_password( 8, false );
if ( wpcg_appr_config_state() || ! wpcg_appr_committee_ids() ) {
	WP_CLI::error( 'The settings are not right yet: ' . implode( ' ', wpcg_appr_config_state() ?: array( 'nobody can approve.' ) ) );
}
$one  = get_userdata( wpcg_appr_committee_ids()[0] );
$out  = get_user_by( 'login', 'fx-test-stranger' );
$was  = array( 'conf' => sha1( wp_json_encode( array( wpcg_appr_config_file(), get_option( 'wpcg_appr_private' ), wpcg_appr_committee_ids() ) ) ), 'mails' => count( (array) get_option( 'wpcg_appr_mail_queue', array() ) ) );
$from = (int) $GLOBALS['wpdb']->get_var( 'SELECT COALESCE(MAX(id),0) FROM ' . wpcg_appr_table( 'items' ) );
$tidy = static function () use ( $from ) {
	global $wpdb;
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT detail FROM ' . wpcg_appr_table( 'log' ) . " WHERE item_id > %d AND action = 'booking' AND detail NOT LIKE '%%: HTTP 200%%' ORDER BY id", $from ) ) as $l ) { // phpcs:ignore
		echo 'booking step said: ', $l, "\n";
	}
	delete_option( 'wpcg_appr_quiet_until' );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id FROM ' . wpcg_appr_table( 'items' ) . " WHERE id > %d AND is_test = 1", $from ), ARRAY_A ) as $r ) { // phpcs:ignore
		if ( ! in_array( (int) $r['id'], $GLOBALS['fx_made'], true ) ) {
			continue;              // someone else's, arrived meanwhile
		}
		if ( $r['post_id'] ) {
			$wpdb->delete( wpcg_notice_table(), array( 'item_id' => (int) $r['post_id'] ) );
			wp_delete_post( (int) $r['post_id'], true );
		}
		foreach ( array( 'offers' => 'item_id', 'votes' => 'item_id', 'log' => 'item_id', 'items' => 'id' ) as $t => $c ) {
			$wpdb->delete( wpcg_appr_table( $t ), array( $c => (int) $r['id'] ) );
		}
		foreach ( array( 'wpcg_offer_book', 'wpcg_offer_sync', 'wpcg_offer_again' ) as $h ) {
			wp_clear_scheduled_hook( $h, array( (int) $r['id'] ) );
		}
	}
	echo "test items removed\n";
};
$GLOBALS['fx_made']  = array();
$GLOBALS['fx_calls'] = 0;
$GLOBALS['fx_hours'] = false;
$GLOBALS['fx_pages'] = array();
$fx_url              = wpcg_appr_secret( 'booking.url' );
add_filter( 'pre_http_request', static function ( $r, $a, $url ) use ( $real, $fx_url ) {
	if ( $url !== $fx_url ) {
		return $r;
	}
	++$GLOBALS['fx_calls'];
	if ( $real ) {                                 // TidyCal answers only so many questions a minute, and each call asks it a few
		static $at = array();
		$at = array_values( array_filter( $at, static function ( $t ) { return $t > time() - 62; } ) );
		if ( count( $at ) >= 8 ) {
			sleep( max( 1, $at[0] + 62 - time() ) );
		}
		$at[] = time();
		return $r;
	}
	$b  = json_decode( $a['body'], true );
	$id = $b['unique_id'];
	$p  = $GLOBALS['fx_pages'][ $id ] ?? 'private';
	$p  = array( 'list' => 'listed', 'withdraw' => 'withdrawn' )[ $b['action'] ] ?? $p;
	$GLOBALS['fx_pages'][ $id ] = $p;
	return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array(), 'body' => wp_json_encode( array( 'booking_id' => 1, 'booking_url' => 'https://tidycal.com/stand-in/' . $id, 'state' => $p, 'bookings' => 0 ) + ( 'withdraw' === $b['action'] ? array() : array( 'class_slot' => $GLOBALS['fx_hours'], 'other_slots' => $GLOBALS['fx_hours'] ? 0 : 900 ) ) ) );
}, 10, 3 );
add_filter( 'http_response', static function ( $r, $a, $url ) use ( $fx_url ) {
	$b = $url === $fx_url && $GLOBALS['fx_hours'] ? json_decode( (string) wp_remote_retrieve_body( $r ), true ) : null;
	if ( isset( $b['class_slot'] ) ) {
		$r['body'] = wp_json_encode( array( 'class_slot' => true, 'other_slots' => 0 ) + $b );
	}
	return $r;
}, 10, 3 );
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '\_transient%\_wpcg\_offer\_n\_%'" ); // the hourly counts of an earlier run
wp_cache_flush_runtime();
// WordPress ends the process itself on a fatal error, before any later shutdown step, so catch it and clean up first.
set_exception_handler( static function ( $e ) use ( $tidy ) {
	echo 'STOPPED: ', $e->getMessage(), ' line ', $e->getLine(), "\n";
	$tidy();
	exit( 1 );
} );
add_filter( 'pre_option_wpcg_appr_quiet_until', static function () { return time() + 60; } );   // no alerts from here
$GLOBALS['fx_quiet'] = static function () {                                                     // nor from the site; ends by itself
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "REPLACE INTO {$GLOBALS['wpdb']->options} (option_name, option_value, autoload) VALUES ('wpcg_appr_quiet_until', %s, 'no')", (string) ( time() + 110 ) ) );
	wp_cache_delete( 'wpcg_appr_quiet_until', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};
$GLOBALS['fx_quiet']();
// Everyone who may vote on it does, until it is decided.
$vote = static function ( $id, $v = 'approve' ) {
	foreach ( wpcg_appr_voters( wpcg_appr_get( $id ) ) as $uid ) {
		if ( 'review' === wpcg_appr_get( $id )['status'] ) {
			wpcg_appr_vote( $id, $uid, $v );
		}
	}
};

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;
// Only this check walks its items: the site's own schedule leaves them alone.
add_filter( 'pre_schedule_event', static function ( $r, $e ) { return in_array( $e->hook, array( 'wpcg_offer_book', 'wpcg_offer_sync', 'wpcg_offer_again' ), true ) ? true : $r; }, 10, 2 );
function ok( $id, $good, $saw = '' ) {
	global $pass, $fail;
	$good ? ++$pass : ++$fail;
	echo $good ? 'PASS ' : 'FAIL ', $id, $good || '' === $saw ? '' : ' (saw ' . ( is_string( $saw ) ? $saw : wp_json_encode( $saw ) ) . ')', "\n";
}
function post_json( $path, $body, $headers = array() ) {
	$GLOBALS['fx_quiet']();
	$r = wp_remote_post( home_url( $path ), array( 'timeout' => 40, 'headers' => array( 'Content-Type' => 'application/json' ) + $headers, 'body' => wp_json_encode( $body ) ) );
	$b = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : (array) json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( ! empty( $b['id'] ) ) {
		$GLOBALS['fx_made'][] = (int) $b['id'];
	}
	return array( is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ), $b );
}
$GLOBALS['fx_snaps'] = array();
$snap = static function ( $name, $id = 0 ) use ( $one ) {
	if ( $id ) {
		$GLOBALS['fx_snaps'][ $name ] = array( 'item' => wpcg_offer_detail( wpcg_appr_get( $id ), $one->ID ) );
		return;
	}
	$mine = static function ( $d ) { return in_array( $d['id'], $GLOBALS['fx_made'], true ); };
	$GLOBALS['fx_snaps'][ $name ] = array( 'lists' => array_map( static function ( $l ) use ( $mine ) { return array_values( array_filter( $l, $mine ) ); }, wpcg_offer_list( $one->ID ) ) );
};
$as_mail = static function ( $n, $more = array() ) use ( $mails, $run ) {
	$m = array_merge( $mails[ $n ], $more );
	foreach ( array( 'message_id', 'thread_ref' ) as $k ) {
		$m[ $k ] = $run . $m[ $k ];
	}
	return $m;
};
$key  = array( 'X-WPCG-Intake-Key' => wpcg_appr_key( 'intake-test' ) );
$in   = static function ( $mail, $k = null ) use ( $key ) { return post_json( '/wp-json/wpcg-offers/v1/intake', $mail, $k ?? $key ); };
$many = static function () { return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . wpcg_appr_table( 'items' ) ); };
$open = static function ( $id ) { $i = wpcg_appr_get( $id ); return 'needs_details' === $i['status'] ? array_column( wpcg_offer_blocking( $i['type'], wpcg_offer_row( $id )['answers'] ), 'key' ) : array(); };
$n0   = $many();

// The door.
ok( 'AC-O10 a wrong key is refused', 401 === $in( $as_mail( '01' ), array( 'X-WPCG-Intake-Key' => str_repeat( 'x', 64 ) ) )[0] );
ok( 'AC-O10 no key is refused', 401 === $in( $as_mail( '01' ), array() )[0] );
ok( 'AC-O10 the key opens no committee tool', in_array( post_json( '/app/api/approvals/settle', array( 'id' => 1, 'answers' => array() ), $key )[0], array( 401, 403 ), true ) );
ok( 'AC-O3 a mailbox not on the list is refused', array( 403, 'not_sponsored' ) === ( static function ( $r ) { return array( $r[0], $r[1]['error'] ?? '' ); } )( $in( $as_mail( '01', array( 'forwarded_by' => 'stranger@else.example' ) ) ) ) );
ok( 'AC-O3 a failed sender check is refused', 403 === $in( $as_mail( '01', array( 'sender_checked' => false ) ) )[0] );
ok( 'AC-O3 an advert is refused', array( 422, 'not_an_offer' ) === ( static function ( $r ) { return array( $r[0], $r[1]['error'] ?? '' ); } )( $in( $as_mail( '05' ) ) ) );
ok( 'AC-O3 none of those stored anything', $n0 === $many() );

// Two dates, the hub, two sessions; settled by a reply and by the committee; published at once.
list( $code, $r ) = $in( $as_mail( '01' ) );
$id = (int) ( $r['id'] ?? 0 );
ok( 'AC-O1 the offer comes in with its date and hub open', 201 === $code && 'needs_details' === $r['status'] && array( 'date', 'venue', 'registration', 'capacity' ) === $r['open'], $r );
$snap( '02-settle', $id );
ok( 'AC-O2 it has no draft post yet', 0 === (int) wpcg_appr_get( $id )['post_id'] );
list( $code, $again ) = $in( $as_mail( '01' ) );
ok( 'AC-O4 the same mail again is the same offer', 200 === $code && $again['id'] === $id, $again );
$v = wpcg_appr_vote( $id, $one->ID, 'approve' );
ok( 'AC-O2 it cannot be voted on yet', is_wp_error( $v ) && 'details' === $v->get_error_code() );
list( $code, $r ) = $in( $as_mail( '04' ) );
ok( 'AC-O4 their reply fills the date on the same offer', 200 === $code && $r['id'] === $id && array( 'venue', 'registration', 'capacity' ) === $r['open'], $r );
$v = wpcg_offer_settle( $id, array( 'registration' => array( 'mode' => 'text', 'to' => '0491 570 156' ) ), $one->ID );
ok( 'AC-V2 their number needs the tick', is_wp_error( $v ) && 422 === $v->get_error_data()['status'] );
$v = wpcg_offer_settle( $id, array( 'venue' => 'WPCG community hub' ), $out->ID );
ok( 'AC-O2 only the committee settles', is_wp_error( $v ) );
$tick = array( 'mode' => 'text', 'to' => '0491 570 156', 'show' => true );
$i    = wpcg_offer_settle( $id, array( 'venue' => 'WPCG community hub', 'registration' => $tick, 'capacity' => 12 ), $one->ID );
ok( 'AC-O2 the last answer sends it to the vote', ! is_wp_error( $i ) && 'review' === $i['status'] && 'pending' === get_post_status( (int) $i['post_id'] ), is_wp_error( $i ) ? $i->get_error_message() : $i['status'] );
$snap( '03-vote', $id );
$b = wpcg_appr_ballot( wpcg_appr_get( $id ) );
ok( 'AC-F9 the vote keeps the rule and the people of the settings', wpcg_appr_committee_ids() === $b['people'] && wpcg_appr_config( 'voting.rule' ) === $b['rule'], $b );
$old = (int) wpcg_appr_get( $id )['post_id'];
$c   = wpcg_offer_move( $id, 'change', $one->ID );
ok( 'AC-V6 change opens it again: no votes, no draft, not votable', ! is_wp_error( $c ) && 'needs_details' === $c['status'] && array( 0, 0 ) === wpcg_appr_counts( $id ) && 'draft' === get_post_status( $old ) && is_wp_error( wpcg_appr_vote( $id, $one->ID, 'approve' ) ) );
ok( 'AC-V5 only the committee can move an offer', is_wp_error( wpcg_offer_move( $id, 'drop', $out->ID ) ) );
$c = wpcg_offer_move( $id, 'drop', $one->ID );
ok( 'AC-V5 a dropped offer cannot be voted on or settled', 'dropped' === $c['status'] && is_wp_error( wpcg_appr_vote( $id, $one->ID, 'approve' ) ) && is_wp_error( wpcg_offer_settle( $id, array( 'title' => 'x' ), $one->ID ) ) && is_wp_error( wpcg_offer_move( $id, 'drop', $one->ID ) ) );
wpcg_offer_move( $id, 'back', $one->ID );
$was_a = wpcg_offer_row( $id )['answers'];
$i     = wpcg_offer_settle( $id, array( 'date' => $was_a['date']['value'], 'sessions' => $was_a['sessions']['value'], 'venue' => 'WPCG community hub', 'description' => $was_a['description']['value'], 'registration' => $tick, 'capacity' => 12 ), $one->ID );
ok( 'AC-V5 brought back, settled again, it goes to the vote', ! is_wp_error( $i ) && 'review' === $i['status'], is_wp_error( $i ) ? $i->get_error_message() : '' );
$vote( $id );
$i    = wpcg_appr_get( $id );
$has  = static function () use ( &$id ) { $o = wpcg_offer_row( $id ); return implode( ',', array_map( static function ( $s ) { return $s['state'] ?: 'none'; }, $o['booking']['slots'] ?? array() ) ); };
// In a process of its own, as in a visit to the site: the page cache's plugin tells the cache once per process.
$own  = static function ( $code ) { $GLOBALS['fx_quiet'](); return WP_CLI::runcommand( 'eval ' . escapeshellarg( $code ), array( 'return' => true, 'launch' => true, 'exit_error' => false ) ); };
$see  = static function ( $url ) { $g = wp_remote_get( $url, array( 'timeout' => 40, 'redirection' => 0 ) ); return is_wp_error( $g ) ? array( 0, '', $g->get_error_message() ) : array( (int) wp_remote_retrieve_response_code( $g ), (string) wp_remote_retrieve_body( $g ), (string) wp_remote_retrieve_header( $g, 'x-litespeed-cache' ) ); };
// The command line hands the page cache its news a moment later; a signed-in tap tells it with the answer.
$soon = static function ( $url, $want ) use ( $see ) { for ( $t = 0; $t < 8; $t++ ) { $v = $see( $url ); if ( $want === $v[0] ) { break; } sleep( 2 ); } return array_merge( $v, array( ( 2 * $t ) . ' s' ) ); };
ok( 'AC-J1 approved, and on neither until its booking pages are ready', 'approved' === $i['status'] && 'pending' === get_post_status( (int) $i['post_id'] ) && 'waiting' === wpcg_offer_row( $id )['booking']['state'] );
wpcg_offer_book( $id );
$b = wpcg_offer_row( $id )['booking'];
ok( 'AC-J1 two sessions, two pages, both still offering other times: held', 2 === count( array_unique( array_column( $b['slots'], 'url' ) ) ) && array( 'wrong', 'wrong' ) === array_column( $b['slots'], 'times' ) && 'pending' === get_post_status( (int) $i['post_id'] ), $b );
$snap( '04-times', $id );
$GLOBALS['fx_hours'] = true;                       // as if a committee member had set both pages' hours
ok( 'AC-J1 both right: both opened, and the class published with them', true === wpcg_offer_book( $id ) && 'listed,listed' === $has() && 'publish' === get_post_status( (int) $i['post_id'] ), array( $has(), wpcg_offer_row( $id )['booking']['error'] ?? '' ) );
$i    = wpcg_appr_get( $id );
$post = get_post( (int) $i['post_id'] );
$snap( '04-live', $id );
ok( 'AC-J5 the page links to both, beside the ticked number', 2 === count( array_filter( array_column( wpcg_offer_row( $id )['booking']['slots'], 'url' ), static function ( $u ) use ( $post ) { return false !== strpos( $post->post_content, $u ); } ) ) && false !== strpos( $post->post_content, 'You can also text 0491 570 156' ) );
ok( 'AC-O11 the page has both sessions and how to register', false !== strpos( $post->post_content, 'Kindergarten to Year 2' ) && false !== strpos( $post->post_content, 'Years 3 to 6' ) && false !== strpos( $post->post_content, '0491 570 156' ) );
ok( 'AC-O11 the event runs 9:30 to 11:30 in Sydney', array( '2027-01-23 09:30:00', '2027-01-23 11:30:00', '2027-01-22 22:30:00' ) === array( get_post_meta( $post->ID, '_EventStartDate', true ), get_post_meta( $post->ID, '_EventEndDate', true ), get_post_meta( $post->ID, '_EventStartDateUTC', true ) ) );
$got  = wp_remote_get( get_permalink( $post ), array( 'timeout' => 40 ) );
$page = (string) wp_remote_retrieve_body( $got );
ok( "AC-O11 a visitor sees the class, not the organiser's private address or name", false !== strpos( $page, 'Years 3 to 6' ) && false === strpos( $page, 'robin@robotics.example' ) && false === strpos( $page, 'Robin Sample' ), array( is_wp_error( $got ) ? $got->get_error_message() : wp_remote_retrieve_response_code( $got ), 'sessions' => strpos( $page, 'Years 3 to 6' ), 'address' => strpos( $page, 'robin@' ), 'name' => strpos( $page, 'Robin Sample' ), 'link' => get_permalink( $post ) ) );
$at = get_permalink( $post );
$see( $at );                                       // a second visit, so a page cache would have it by now
$v  = $see( $at );
ok( 'AC-B1 a visitor finds it before', 200 === $v[0] && false !== strpos( $v[1], 'Years 3 to 6' ), array( $v[0], $v[2] ) );
$own( "wpcg_appr_move( {$id}, 'take_down', {$one->ID}, 'The hub is not free that morning' );" );
clean_post_cache( $post->ID );
wpcg_offer_sync( $id );
$v = $soon( $at, 404 );
ok( 'AC-J4 taken off the site: both booking pages closed', 'taken_down' === wpcg_appr_get( $id )['status'] && 'withdrawn,withdrawn' === $has(), $has() );
ok( 'AC-B1 a visitor no longer finds the class, cached or not', 404 === $v[0] && false === strpos( $v[1], 'Years 3 to 6' ), array( $v[0], $v[2], $v[3] ) );
echo 'page cache followed after ', $v[3], "\n";
$list = $see( add_query_arg( 'x', $run, home_url( '/events/' ) ) );
ok( 'AC-B1 nor in the events list', false === strpos( $list[1], $at ), $list[0] );
$snap( '04-off', $id );
$x = wpcg_appr_move( $id, 'put_back', $one->ID );
ok( 'AC-J4 put back: not public before its booking pages are looked at', 'approved' === $x['status'] && 'publish' !== get_post_status( $post->ID ) );
wpcg_offer_again( $id );
$own( "do_action( 'litespeed_purge_post', {$post->ID} );" );
$v = $soon( $at, 200 );
ok( 'AC-J4 then both are back, at the same address', 'listed,listed' === $has() && 200 === $v[0] && false !== strpos( $v[1], 'Years 3 to 6' ), array( $has(), $v[0], $v[2] ) );
$x = wpcg_offer_amend( $id, array( 'title' => 'Robotics mornings for families', 'capacity' => 14 ), $one->ID );
ok( 'AC-J3 a new name and places are on both', ! is_wp_error( $x ) && 'Robotics mornings for families' === $x['title'] && '[TEST] Robotics mornings for families' === get_post( $post->ID )->post_title && array( 14, 14 ) === array_map( static function ( $s ) { return $s['ask']['max_participants']; }, wpcg_offer_row( $id )['booking']['slots'] ) && 'listed,listed' === $has(), is_wp_error( $x ) ? $x->get_error_message() : $x['title'] );
wpcg_offer_count( $id );
$n = array_column( wpcg_offer_row( $id )['booking']['slots'], 'bookings' );
ok( 'AC-J6 how many have booked: a number TidyCal gave, or none shown', array( 0, 0 ) === $n || ( $real && array() === $n && null === wpcg_offer_booked( wpcg_offer_row( $id ) ) ), $n );
echo 'bookings said by the booking step: ', $n ? implode( ', ', $n ) : 'not given', "\n";
tribe_update_event( $post->ID, array( 'EventStartDate' => '2027-01-30', 'EventStartHour' => '09', 'EventStartMinute' => '30', 'EventEndDate' => '2027-01-30', 'EventEndHour' => '11', 'EventEndMinute' => '30' ) );
wpcg_offer_sync( $id );
$x = wpcg_appr_get( $id );
ok( 'AC-J3 a new day set in The Events Calendar: off both, and back to the committee with it', 'needs_details' === $x['status'] && 'draft' === get_post_status( $post->ID ) && 'withdrawn,withdrawn' === $has() && '2027-01-30' === wpcg_offer_row( $id )['answers']['date']['value'], array( $x['status'], get_post_status( $post->ID ), $has(), wpcg_offer_row( $id )['answers']['date'] ) );
$GLOBALS['fx_hours'] = false;
$GLOBALS['wpdb']->delete( wpcg_notice_table(), array( 'item_id' => $post->ID ) );   // what staging's own 15-minute look may have written meanwhile
$n = wpcg_appr_hush( $post->ID, true );
wpcg_notice_sync();
ok( 'AC-L2 where alerts are closed, the app sends none for it', $n > 0 && ! $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM ' . wpcg_notice_table() . " WHERE item_id = %d AND status <> 'cancelled'", $post->ID ) ), $n ); // phpcs:ignore

// An event is not schedulable: public at once, taken off and put back, and never a booking call.
$calls = $GLOBALS['fx_calls'];
$i     = wpcg_appr_submit( $one->ID, 'whats_on', array( 'title' => 'Harbour picnic ' . $run, 'start' => wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) . 'T12:00', 'end' => wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) . 'T14:00', 'venue' => 'The green', 'description' => 'Bring a rug and a friend.', 'organiser' => 'WPCG' ), array( 'source' => 'form', 'is_test' => true ) );
$id    = is_wp_error( $i ) ? 0 : (int) $i['id'];
$GLOBALS['fx_made'][] = $id;
$vote( $id );
$post = (int) wpcg_appr_get( $id )['post_id'];
$at   = (string) get_permalink( $post );
$see( $at );
$a = $see( $at );
$own( "wpcg_appr_move( {$id}, 'take_down', {$one->ID}, 'Rain' );" );
$b = $soon( $at, 404 );
$own( "wpcg_appr_move( {$id}, 'put_back', {$one->ID} );" );
$c = $soon( $at, 200 );
ok( 'AC-J2 an event goes public, comes off and goes back at once', array( 200, 404, 200 ) === array( $a[0], $b[0], $c[0] ) && false === strpos( $b[1], 'Bring a rug' ), array( $a[0], $b[0], $b[2], $c[0] ) );
ok( 'AC-J2 with no booking call', $calls === $GLOBALS['fx_calls'] && ! wpcg_offer_row( $id ), $GLOBALS['fx_calls'] - $calls );

// WPCG takes the bookings: nothing is public until the link is back.
list( , $r ) = $in( $as_mail( '02' ) );
$id = (int) $r['id'];
$i  = wpcg_offer_settle( $id, array( 'description' => 'A gentle sunrise yoga class, good for beginners. Bring a mat.' ), $one->ID );
ok( 'AC-O2 the wording is checked, then it goes to the vote', ! is_wp_error( $i ) && 'review' === $i['status'], $r );
$vote( $id );
$i = wpcg_appr_get( $id );
$snap( '05-waiting', $id );
ok( 'AC-O8 approved, and still not public without its link', 'approved' === $i['status'] && 'pending' === get_post_status( (int) $i['post_id'] ) && 'waiting' === wpcg_offer_row( $id )['booking']['state'] );
list( $code, $r ) = $in( $as_mail( '02', array( 'message_id' => 'late' ) ) );
ok( 'AC-O4 a later mail changes nothing once it is decided', 200 === $code && 'approved' === $r['status'] && ! array_filter( array_column( wpcg_offer_row( $id )['updates'], 'filled' ) ), $r );
wpcg_offer_book( $id );
$b = wpcg_offer_row( $id )['booking'];
ok( 'AC-V8 a page that offers other times holds the class back, and says so', 'waiting' === $b['state'] && ! empty( $b['times_asked'] ) && '' !== $b['slots'][0]['url'] && 'pending' === get_post_status( (int) $i['post_id'] ), $b );
$snap( '05b-times', $id );
$GLOBALS['fx_hours'] = true;
$x = wpcg_offer_book( $id );
ok( 'AC-O8 its time set, the class is published with its link', ( true === $x || 'attached' === wpcg_offer_row( $id )['booking']['state'] ) && 'publish' === get_post_status( (int) $i['post_id'] ) && false !== strpos( get_post( (int) $i['post_id'] )->post_content, '"' . esc_url( wpcg_offer_row( $id )['booking']['slots'][0]['url'] ) . '"' ) && false === strpos( get_post( (int) $i['post_id'] )->post_content, 'Book online' ), array( is_wp_error( $x ) ? $x->get_error_message() : $x, wpcg_offer_row( $id )['booking']['error'] ?? '', get_post_status( (int) $i['post_id'] ) ) );
$snap( '06-booked', $id );
ok( 'AC-O8 asking again changes nothing', false === wpcg_offer_book( $id ) );
wp_trash_post( (int) $i['post_id'] );
wpcg_offer_sync( $id );
ok( 'AC-J4 binned in WordPress: its booking page is closed too', 'withdrawn' === $has(), $has() );
echo 'booking page host: ', wp_parse_url( $b['slots'][0]['url'], PHP_URL_HOST ), '; calls made: ', $GLOBALS['fx_calls'], $real ? ' to the staging booking step' : ' to the stand-in', "\n";

// A mail that says it is approved is only an offer. A guest post needs no code of its own.
list( , $r ) = $in( $as_mail( '07' ) );
ok( 'AC-O5 a mail that says it is approved waits like any other', in_array( $r['status'], array( 'needs_details', 'review' ), true ), $r );
list( , $r ) = $in( $as_mail( '03' ) );
ok( 'AC-O5 a vague offer keeps every open detail', ! array_diff( array( 'date', 'sessions', 'venue', 'registration' ), $r['open'] ), $r );
list( , $r ) = $in( $as_mail( '06' ) );
ok( 'AC-O6 a guest post goes straight to the vote', 'review' === $r['status'] && 'post' === get_post_type( (int) wpcg_appr_get( (int) $r['id'] )['post_id'] ), $r );
$vote( (int) $r['id'], 'reject' );
ok( 'AC-O9 rejected: nothing is public', 'rejected' === wpcg_appr_get( (int) $r['id'] )['status'] && 'draft' === get_post_status( (int) wpcg_appr_get( (int) $r['id'] )['post_id'] ) );

// The website form.
$form = array( 'type' => 'class', 'title' => 'Clay for beginners ' . $run, 'description' => 'Make a small bowl by hand. Everything is provided.', 'date' => wp_date( 'Y-m-d', time() + 40 * DAY_IN_SECONDS ), 'start' => '10:00', 'end' => '12:00', 'venue_kind' => 'hub', 'reg_mode' => 'tidycal', 'places' => 10, 'name' => 'Sam Example', 'organisation' => 'Bay Clay', 'email' => 'sam@clay.example' );
$send = static function ( $more = array() ) use ( $form ) { return post_json( '/wp-json/wpcg-offers/v1/form', array_merge( $form, $more ) ); };
$n    = $many();
ok( 'AC-W8 the table of outside offers is there', 1 === (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}wpdatatables WHERE title = 'WPCG offers from outside' AND editable = 0" ) );
ok( 'AC-W4 a filled trap field stores nothing', 201 === $send( array( 'company_fax' => 'x' ) )[0] && $n === $many() );
list( $code, $r ) = $send( array( 'email' => 'nope', 'date' => '2020-01-01' ) );
ok( 'AC-W1 wrong answers are named', 422 === $code && isset( $r['fields']['email'], $r['fields']['date'] ), $r );
list( $code, $r ) = $send( array( 'start2' => '13:00', 'end2' => '12:00' ) );
ok( 'AC-J1 a class needs its number of places', isset( $send( array( 'places' => '' ) )[1]['fields']['places'] ) );
ok( 'AC-V4 a second session is checked too', 422 === $code && isset( $r['fields']['end2'] ), $r );
list( $code ) = $send( array( 'label' => 'Beginners', 'label2' => 'Improvers', 'start2' => '13:00', 'end2' => '14:00', 'reg_mode' => 'email', 'reg_to' => 'sam@clay.example' ) );
$id = (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . wpcg_appr_table( 'items' ) . ' WHERE title = %s', $form['title'] ) ); // phpcs:ignore
$GLOBALS['fx_made'][] = $id;
ok( 'AC-W1 the form becomes one offer from the website', 201 === $code && $id && 'website' === wpcg_appr_get( $id )['source'] );
ok( 'AC-W2 the hub is left for the committee', array( 'venue', 'registration' ) === $open( $id ), $open( $id ) );
ok( 'AC-V4 both sessions came in', 2 === count( wpcg_offer_row( $id )['answers']['sessions']['value'] ) );
$snap( '07-website', $id );
$snap( '01-list' );
$send( array( 'label' => 'Beginners', 'label2' => 'Improvers', 'start2' => '13:00', 'end2' => '14:00', 'reg_mode' => 'email', 'reg_to' => 'sam@clay.example' ) );
ok( 'AC-O4 the same form twice is one offer', $n + 1 === $many() );
ok( 'AC-W3 their contact details are for the committee only', false === strpos( (string) wp_json_encode( wpcg_appr_public( wpcg_appr_get( $id ), $out->ID ) ), 'sam@clay' ) && 'sam@clay.example' === wpcg_offer_detail( wpcg_appr_get( $id ), $one->ID )['offer']['offered_by']->reply_to );
$html = (string) wp_remote_retrieve_body( wp_remote_get( home_url( '/app/' ), array( 'timeout' => 30 ) ) );
$menu = json_decode( (string) wp_remote_retrieve_body( wp_remote_get( home_url( '/app/api/approvals/menu' ), array( 'timeout' => 30 ) ) ), true );
ok( 'AC-V7 the app carries the committee tile, and a visitor is given none', false !== strpos( $html, 'data-committee' ) && array( 'tiles' => array() ) === $menu, $menu );
$codes = array();
for ( $k = 0; $k < 6; $k++ ) {
	$codes[] = $send( array( 'title' => $form['title'] . ' ' . $k ) )[0];
}
foreach ( $GLOBALS['wpdb']->get_col( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . wpcg_appr_table( 'items' ) . ' WHERE title LIKE %s', '%' . $run . '%' ) ) as $k ) { // phpcs:ignore
	$GLOBALS['fx_made'][] = (int) $k;
}
ok( 'AC-W4 too many from one address are refused', 429 === end( $codes ), $codes );

$tidy();
ok( 'AC-F1 it ran on the site\'s own settings, and changed none', $was['conf'] === sha1( wp_json_encode( array( wpcg_appr_config_file(), get_option( 'wpcg_appr_private' ), wpcg_appr_committee_ids() ) ) ) );
if ( in_array( 'snaps', $args ?? array(), true ) ) {
	file_put_contents( getenv( 'HOME' ) . '/offers/snaps.json', wp_json_encode( $GLOBALS['fx_snaps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}
wp_cache_delete( 'wpcg_appr_mail_queue', 'options' );
ok( 'no mail was tried or queued by this check', count( (array) get_option( 'wpcg_appr_mail_queue', array() ) ) <= $was['mails'] );
echo "\n{$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
