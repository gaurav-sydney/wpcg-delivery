<?php
/**
 * Offers from outside, checked end to end on WPCG STAGING, over HTTP where the doors are (#52, #53, #57).
 * Run on the host: wp eval-file <this file> [real-booking] [snaps]   (snaps: keep what the committee screen is given at
 * each step, in ~/offers/snaps.json, for tests/screens.mjs)
 *
 * Invented organisers only (design/community-ops/mock/mail). While it runs, two test accounts sit on the committee so a
 * vote needs two people, and no alert goes out (for two minutes at most); the committee is put back at the end, and everything it made is removed.
 * With "real-booking" the approved class asks the staging booking connector for its one shared test page.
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
$one  = get_user_by( 'login', 'fx-test-wpcg-admin' );
$two  = get_user_by( 'login', 'fx-test-wpcg-assistant' );
$out  = get_user_by( 'login', 'fx-test-stranger' );
$was  = array( 'sponsors' => get_option( 'wpcg_offer_sponsors', array() ) );
$from = (int) $GLOBALS['wpdb']->get_var( 'SELECT COALESCE(MAX(id),0) FROM ' . wpcg_appr_table( 'items' ) );
$tidy = static function () use ( $was, $one, $two, $from ) {
	global $wpdb;
	foreach ( array( $one, $two ) as $u ) {
		$u->remove_role( WPCG_APPR_ROLE );
	}
	delete_option( 'wpcg_appr_quiet_until' );
	update_option( 'wpcg_offer_sponsors', $was['sponsors'], false );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id FROM ' . wpcg_appr_table( 'items' ) . " WHERE id > %d AND is_test = 1 AND source IN ('email','website')", $from ), ARRAY_A ) as $r ) { // phpcs:ignore
		if ( ! in_array( (int) $r['id'], $GLOBALS['fx_made'], true ) ) {
			continue;              // someone else's, arrived meanwhile
		}
		if ( $r['post_id'] ) {
			wp_delete_post( (int) $r['post_id'], true );
		}
		foreach ( array( 'offers' => 'item_id', 'votes' => 'item_id', 'log' => 'item_id', 'items' => 'id' ) as $t => $c ) {
			$wpdb->delete( wpcg_appr_table( $t ), array( $c => (int) $r['id'] ) );
		}
		wp_clear_scheduled_hook( 'wpcg_offer_book', array( (int) $r['id'] ) );
	}
	echo 'put back: committee of ', count( wpcg_appr_committee_ids() ), ", sponsors; test items removed\n";
};
$GLOBALS['fx_made'] = array();
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '\_transient%\_wpcg\_offer\_n\_%'" ); // the hourly counts of an earlier run
wp_cache_flush_runtime();
// WordPress ends the process itself on a fatal error, before any later shutdown step, so catch it and clean up first.
set_exception_handler( static function ( $e ) use ( $tidy ) {
	echo 'STOPPED: ', $e->getMessage(), ' line ', $e->getLine(), "\n";
	$tidy();
	exit( 1 );
} );
update_option( 'wpcg_appr_quiet_until', time() + 110, false );   // no alerts meanwhile; ends by itself
update_option( 'wpcg_offer_sponsors', array_merge( (array) $was['sponsors'], array( 'committee@wpcg.example' => $one->ID ) ), false );
$one->add_role( WPCG_APPR_ROLE );
$two->add_role( WPCG_APPR_ROLE );

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;
function ok( $id, $good, $saw = '' ) {
	global $pass, $fail;
	$good ? ++$pass : ++$fail;
	echo $good ? 'PASS ' : 'FAIL ', $id, $good || '' === $saw ? '' : ' (saw ' . ( is_string( $saw ) ? $saw : wp_json_encode( $saw ) ) . ')', "\n";
}
function post_json( $path, $body, $headers = array() ) {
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
ok( 'AC-O1 the offer comes in with its date and hub open', 201 === $code && 'needs_details' === $r['status'] && array( 'date', 'venue', 'registration' ) === $r['open'], $r );
$snap( '02-settle', $id );
ok( 'AC-O2 it has no draft post yet', 0 === (int) wpcg_appr_get( $id )['post_id'] );
list( $code, $again ) = $in( $as_mail( '01' ) );
ok( 'AC-O4 the same mail again is the same offer', 200 === $code && $again['id'] === $id, $again );
$v = wpcg_appr_vote( $id, $one->ID, 'approve' );
ok( 'AC-O2 it cannot be voted on yet', is_wp_error( $v ) && 'details' === $v->get_error_code() );
list( $code, $r ) = $in( $as_mail( '04' ) );
ok( 'AC-O4 their reply fills the date on the same offer', 200 === $code && $r['id'] === $id && array( 'venue', 'registration' ) === $r['open'], $r );
$v = wpcg_offer_settle( $id, array( 'registration' => array( 'mode' => 'text', 'to' => '0491 570 156' ) ), $one->ID );
ok( 'AC-V2 their number needs the tick', is_wp_error( $v ) && 422 === $v->get_error_data()['status'] );
$v = wpcg_offer_settle( $id, array( 'venue' => 'WPCG community hub' ), $out->ID );
ok( 'AC-O2 only the committee settles', is_wp_error( $v ) );
$tick = array( 'mode' => 'text', 'to' => '0491 570 156', 'show' => true );
$i    = wpcg_offer_settle( $id, array( 'venue' => 'WPCG community hub', 'registration' => $tick ), $one->ID );
ok( 'AC-O2 the last answer sends it to the vote', ! is_wp_error( $i ) && 'review' === $i['status'] && 'pending' === get_post_status( (int) $i['post_id'] ), is_wp_error( $i ) ? $i->get_error_message() : $i['status'] );
wpcg_appr_vote( $id, $one->ID, 'approve' );
$snap( '03-vote', $id );
ok( 'AC-R3 one vote of three does not decide', 'review' === wpcg_appr_get( $id )['status'] );
$old = (int) wpcg_appr_get( $id )['post_id'];
$c   = wpcg_offer_move( $id, 'change', $one->ID );
ok( 'AC-V6 change opens it again: no votes, no draft, not votable', ! is_wp_error( $c ) && 'needs_details' === $c['status'] && array( 0, 0 ) === wpcg_appr_counts( $id ) && 'trash' === get_post_status( $old ) && is_wp_error( wpcg_appr_vote( $id, $one->ID, 'approve' ) ) );
ok( 'AC-V5 only the committee can move an offer', is_wp_error( wpcg_offer_move( $id, 'drop', $out->ID ) ) );
$c = wpcg_offer_move( $id, 'drop', $one->ID );
ok( 'AC-V5 a dropped offer cannot be voted on or settled', 'dropped' === $c['status'] && is_wp_error( wpcg_appr_vote( $id, $one->ID, 'approve' ) ) && is_wp_error( wpcg_offer_settle( $id, array( 'title' => 'x' ), $one->ID ) ) && is_wp_error( wpcg_offer_move( $id, 'drop', $one->ID ) ) );
wpcg_offer_move( $id, 'back', $one->ID );
$was_a = wpcg_offer_row( $id )['answers'];
$i     = wpcg_offer_settle( $id, array( 'date' => $was_a['date']['value'], 'sessions' => $was_a['sessions']['value'], 'venue' => 'WPCG community hub', 'description' => $was_a['description']['value'], 'registration' => $tick ), $one->ID );
ok( 'AC-V5 brought back, settled again, it goes to the vote', ! is_wp_error( $i ) && 'review' === $i['status'], is_wp_error( $i ) ? $i->get_error_message() : '' );
wpcg_appr_vote( $id, $one->ID, 'approve' );
wpcg_appr_vote( $id, $two->ID, 'approve' );
$i    = wpcg_appr_get( $id );
$post = get_post( (int) $i['post_id'] );
$snap( '04-live', $id );
ok( 'AC-O7 two votes publish it at once, no booking asked', 'approved' === $i['status'] && 'publish' === $post->post_status && ! wpcg_offer_row( $id )['booking'], $i['outcome'] );
ok( 'AC-O11 the page has both sessions and how to register', false !== strpos( $post->post_content, 'Kindergarten to Year 2' ) && false !== strpos( $post->post_content, 'Years 3 to 6' ) && false !== strpos( $post->post_content, '0491 570 156' ) );
ok( 'AC-O11 the event runs 9:30 to 11:30 in Sydney', array( '2027-01-23 09:30:00', '2027-01-23 11:30:00', '2027-01-22 22:30:00' ) === array( get_post_meta( $post->ID, '_EventStartDate', true ), get_post_meta( $post->ID, '_EventEndDate', true ), get_post_meta( $post->ID, '_EventStartDateUTC', true ) ) );
$got  = wp_remote_get( get_permalink( $post ), array( 'timeout' => 40 ) );
$page = (string) wp_remote_retrieve_body( $got );
ok( "AC-O11 a visitor sees the class, not the organiser's private address or name", false !== strpos( $page, 'Years 3 to 6' ) && false === strpos( $page, 'robin@robotics.example' ) && false === strpos( $page, 'Robin Sample' ), array( is_wp_error( $got ) ? $got->get_error_message() : wp_remote_retrieve_response_code( $got ), 'sessions' => strpos( $page, 'Years 3 to 6' ), 'address' => strpos( $page, 'robin@' ), 'name' => strpos( $page, 'Robin Sample' ), 'link' => get_permalink( $post ) ) );
$n = wpcg_appr_hush( $post->ID, true );
wpcg_notice_sync();
ok( 'AC-L2 where alerts are closed, the app sends none for it', $n > 0 && ! $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM ' . wpcg_notice_table() . " WHERE item_id = %d AND status <> 'cancelled'", $post->ID ) ), $n ); // phpcs:ignore
list( $code, $r ) = $in( $as_mail( '04', array( 'message_id' => 'late' ) ) );
ok( 'AC-O4 a later mail changes nothing once it is decided', 200 === $code && 'approved' === $r['status'] && 1 === count( array_filter( array_column( wpcg_offer_row( $id )['updates'], 'filled' ) ) ) );

// WPCG takes the bookings: nothing is public until the link is back.
list( , $r ) = $in( $as_mail( '02' ) );
$id = (int) $r['id'];
$i  = wpcg_offer_settle( $id, array( 'description' => 'A gentle sunrise yoga class, good for beginners. Bring a mat.' ), $one->ID );
ok( 'AC-O2 the wording is checked, then it goes to the vote', ! is_wp_error( $i ) && 'review' === $i['status'], $r );
wpcg_appr_vote( $id, $one->ID, 'approve' );
wpcg_appr_vote( $id, $two->ID, 'approve' );
$i = wpcg_appr_get( $id );
$snap( '05-waiting', $id );
ok( 'AC-O8 approved, and still not public without its link', 'approved' === $i['status'] && 'pending' === get_post_status( (int) $i['post_id'] ) && 'waiting' === wpcg_offer_row( $id )['booking']['state'] );
if ( $real ) {
	$set = (array) get_option( 'wpcg_offer_booking' );
	add_filter( 'pre_option_wpcg_offer_booking', $times_on = static function () use ( $set ) { return array( 'check_times' => true ) + $set; } );
	wpcg_offer_book( $id );
	$b = wpcg_offer_row( $id )['booking'];
	$t = $b['slots'][0]['times'] ?? '';
	echo 'booking times said to be: ', $t, '; ', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT detail FROM ' . wpcg_appr_table( 'log' ) . " WHERE item_id = %d AND action = 'booking' ORDER BY id DESC LIMIT 1", $id ) ), "\n"; // phpcs:ignore
	if ( 'right' !== $t ) {
		ok( 'AC-V8 a page that offers other times holds the class back, and says so', 'waiting' === $b['state'] && ! empty( $b['times_asked'] ) && '' !== $b['slots'][0]['url'] && 'pending' === get_post_status( (int) $i['post_id'] ) );
		$snap( '05b-times', $id );
	}
	remove_filter( 'pre_option_wpcg_offer_booking', $times_on );
	add_filter( 'pre_option_wpcg_offer_booking', $times_off = static function () use ( $set ) { return array( 'check_times' => false ) + $set; } );
	ok( 'AC-O8 the booking page comes back and the class is published', true === wpcg_offer_book( $id ), wpcg_offer_row( $id )['booking']['error'] ?? '' );
	$url  = wpcg_offer_row( $id )['booking']['slots'][0]['url'] ?? '';
	$post = get_post( (int) $i['post_id'] );
	ok( 'AC-O8 the published page links to it', 'publish' === $post->post_status && '' !== $url && false !== strpos( $post->post_content, $url ) && false === strpos( $post->post_content, 'Book online' ) );
	$snap( '06-booked', $id );
	ok( 'AC-O8 asking again changes nothing', false === wpcg_offer_book( $id ) );
	remove_filter( 'pre_option_wpcg_offer_booking', $times_off );
	echo 'booking page host: ', wp_parse_url( $url, PHP_URL_HOST ), "\n";
}

// A mail that says it is approved is only an offer. A guest post needs no code of its own.
list( , $r ) = $in( $as_mail( '07' ) );
ok( 'AC-O5 a mail that says it is approved waits like any other', in_array( $r['status'], array( 'needs_details', 'review' ), true ), $r );
list( , $r ) = $in( $as_mail( '03' ) );
ok( 'AC-O5 a vague offer keeps every open detail', ! array_diff( array( 'date', 'sessions', 'venue', 'registration' ), $r['open'] ), $r );
list( , $r ) = $in( $as_mail( '06' ) );
ok( 'AC-O6 a guest post goes straight to the vote', 'review' === $r['status'] && 'post' === get_post_type( (int) wpcg_appr_get( (int) $r['id'] )['post_id'] ), $r );
wpcg_appr_vote( (int) $r['id'], $one->ID, 'reject' );
wpcg_appr_vote( (int) $r['id'], $two->ID, 'reject' );
ok( 'AC-O9 rejected: nothing is public', 'rejected' === wpcg_appr_get( (int) $r['id'] )['status'] && 'draft' === get_post_status( (int) wpcg_appr_get( (int) $r['id'] )['post_id'] ) );

// The website form.
$form = array( 'type' => 'class', 'title' => 'Clay for beginners ' . $run, 'description' => 'Make a small bowl by hand. Everything is provided.', 'date' => wp_date( 'Y-m-d', time() + 40 * DAY_IN_SECONDS ), 'start' => '10:00', 'end' => '12:00', 'venue_kind' => 'hub', 'reg_mode' => 'none', 'name' => 'Sam Example', 'organisation' => 'Bay Clay', 'email' => 'sam@clay.example' );
$send = static function ( $more = array() ) use ( $form ) { return post_json( '/wp-json/wpcg-offers/v1/form', array_merge( $form, $more ) ); };
$n    = $many();
ok( 'AC-W8 the table of outside offers is there', 1 === (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}wpdatatables WHERE title = 'WPCG offers from outside' AND editable = 0" ) );
ok( 'AC-W4 a filled trap field stores nothing', 201 === $send( array( 'company_fax' => 'x' ) )[0] && $n === $many() );
list( $code, $r ) = $send( array( 'email' => 'nope', 'date' => '2020-01-01' ) );
ok( 'AC-W1 wrong answers are named', 422 === $code && isset( $r['fields']['email'], $r['fields']['date'] ), $r );
list( $code, $r ) = $send( array( 'start2' => '13:00', 'end2' => '12:00' ) );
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
if ( in_array( 'snaps', $args ?? array(), true ) ) {
	file_put_contents( getenv( 'HOME' ) . '/offers/snaps.json', wp_json_encode( $GLOBALS['fx_snaps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}
echo "\n{$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
