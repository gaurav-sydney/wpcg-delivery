<?php
/**
 * Offers from outside, with no WordPress (#52, #53, #57): the rules and the mail reader over the design's mock mails.
 * Included by unit.php; uses its check().
 */
require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/offer-rules.php';
require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/offer-reader.php';

$root  = __DIR__ . '/../../..';
$mails = array();
foreach ( glob( $root . '/design/community-ops/mock/mail/*.json' ) as $file ) {
	$mails[ substr( basename( $file ), 0, 2 ) ] = json_decode( file_get_contents( $file ), true );
}
check( 'AC-O6 the engine reads the same entry points as the contract', wpcg_offer_config(), json_decode( file_get_contents( $root . '/tests/acceptance/community-ops/twin/contract.json' ), true )['entry_points'] );

// AC-O12: the rules reader against what each mock mail is expected to give. Wording written to the committee, and not
// given for publication, is left for them to check, so 'description' may be open too.
foreach ( $mails as $n => $m ) {
	$r = wpcg_offer_read( $m['mail'] );
	$x = $m['expect'];
	$a = $r['answers'];
	check( "AC-O3 mail {$n} is an offer or not", $r['is_offer'], $x['is_offer'] );
	if ( isset( $x['type'] ) ) {
		check( "AC-O1 mail {$n} type", $r['type'], $x['type'] );
	}
	if ( isset( $x['date'] ) ) {
		check( "AC-O1 mail {$n} date", $a['date']['value'] ?? null, $x['date'] );
	}
	if ( isset( $x['date_options'] ) ) {
		check( "AC-O1 mail {$n} choice of dates", $a['date']['options'] ?? null, $x['date_options'] );
	}
	if ( isset( $x['sessions'] ) ) {
		check( "AC-O1 mail {$n} sessions", count( $a['sessions']['value'] ?? array() ), $x['sessions'] );
	}
	if ( isset( $x['registration_mode'] ) ) {
		check( "AC-O1 mail {$n} registration", $a['registration']['value']['mode'] ?? null, $x['registration_mode'] );
	}
	$unsure = array_keys( array_filter( $a, static function ( $v ) { return false === ( $v['confirmed'] ?? true ); } ) );
	check( "AC-O5 mail {$n} says what is unsure", array_values( array_diff( $unsure, array( 'description' ) ) ), $x['unconfirmed'] ?? array() );
	check( "AC-O5 mail {$n} guesses nothing", array_values( array_intersect( array_keys( $a ), $x['absent'] ?? array() ) ), array() );
	check( "AC-O5 mail {$n} carries no status or vote", array_intersect( array_keys( $r ), array( 'status', 'vote', 'publish' ) ), array() );
}
$keys = static function ( $type, $a ) { return array_column( wpcg_offer_blocking( $type, $a ), 'key' ); };
$one  = wpcg_offer_read( $mails['01']['mail'] );
check( 'AC-O2 the choice of dates, the hub and the places block the vote, the draft flyer does not', $keys( 'class', $one['answers'] ), array( 'date', 'venue', 'registration', 'capacity' ) );
$fwd         = $mails['02']['mail'];
$fwd['text'] = "Can we look at this one?\n\n---------- Forwarded message ---------\nFrom: Asha Example <asha@yoga.example>\nDate: Wed, 23 Dec 2026 at 09:00\nSubject: Sunrise yoga class offer\nTo: WPCG <committee@wpcg.example>\n\n" . $fwd['text'] . "\n\nOn Tue, 22 Dec 2026 at 10:00, WPCG wrote:\n> Saturday 2 January 2027, 1:00 to 2:00 pm";
$two         = wpcg_offer_read( $fwd );
check( 'AC-O1 a forwarded mail: who offers it is the organiser, not the forwarder', $two['offered_by']['reply_to'], 'asha@yoga.example' );
check( 'AC-O4 the quoted conversation is not read again', array( $two['answers']['date']['value'], count( $two['answers']['sessions']['value'] ) ), array( '2027-02-07', 1 ) );

$direct = wpcg_offer_read( $mails['03']['mail'] + array( 'from' => '"Pat Sample" <pat@seniors.example>' ) );
check( 'AC-O1 a mail straight to the group: the committee can see who to answer', $direct['offered_by'], array( 'name' => 'Pat', 'reply_to' => 'pat@seniors.example' ) );

// Settling and the engine's own answers.
$a          = $one['answers'];
$a['date']  = array( 'value' => '2027-01-23' );
$a['venue'] = array( 'value' => 'WPCG community hub' );
$a['capacity'] = array( 'value' => 12 );
check( 'AC-V2 their number is not shown until it is ticked', array( $keys( 'class', $a ), strpos( wpcg_offer_fields( 'class', $one['title'], $a )['description'], '0491' ) ), array( array( 'registration' ), false ) );
$a['registration']['value']['show'] = true;
check( 'AC-O2 settled: nothing blocks', $keys( 'class', $a ), array() );
$f = wpcg_offer_fields( 'class', $one['title'], $a );
check( 'AC-O11 the class runs from the first start to the last end', array( $f['start'], $f['end'] ), array( '2027-01-23T09:30', '2027-01-23T11:30' ) );
check( 'AC-O11 both sessions and how to register are in the text', 1 === preg_match( '/9:30 am to 10:15 am, Kindergarten.*10:30 am to 11:30 am, Years 3 to 6.*text 0491 570 156 to register, with/s', $f['description'] ), true );
check( 'AC-J5 the ticked number stands beside the booking link, not in its place', 1 === preg_match( '/Book online\.\s+You can also text 0491 570 156 to register/', $f['description'] ), true );

$b = $two['answers'];
check( 'AC-J1 every class wants a booking page, whoever takes the registrations', array( wpcg_offer_wants( 'class' ), wpcg_offer_schedulable( 'class' ) ), array( array( 'booking_link' ), true ) );
$all = array_keys( wpcg_offer_config()['types'] );
check( 'AC-J2 no other kind does', array_values( array_filter( $all, 'wpcg_offer_schedulable' ) ), array( 'class' ) );
check( 'AC-J2 every kind says which it is', array_filter( wpcg_offer_config()['types'], static function ( $t ) { return ! is_bool( $t['schedulable'] ?? null ); } ), array() );
$ask = wpcg_offer_bookings( 12, 'Sunrise yoga', $b );
check( 'AC-O8 one booking per session, in the connector\'s own words', $ask, array( array( 'unique_id' => 'wpcg-12-1', 'request_id' => 'wpcg-12-1', 'title' => 'Sunrise yoga', 'provider_name' => 'Bay Yoga', 'class_date' => '2027-02-07', 'start_time' => '07:00', 'duration_minutes' => 60, 'max_participants' => 15, 'starts_at' => '2027-02-06T20:00:00Z', 'ends_at' => '2027-02-06T21:00:00Z', 'description' => '<p>Sunday 7 February 2027, 7:00 am to 8:00 am, Peninsula Park.</p>' ) ) );
check( "AC-O10 the organiser's address never goes to the connector", strpos( json_encode( $ask ), '@' ), false );
check( 'AC-O8 staging has its two test pages and never a third', array( array_column( wpcg_offer_bookings( 13, 'x', $a, 'stg-', array( 'stg-offer-1', 'stg-offer-2' ) ), 'unique_id' ), array_column( wpcg_offer_bookings( 13, 'x', $a, 'stg-', array( 'stg-offer-1' ) ), 'unique_id' ) ), array( array( 'stg-offer-1', 'stg-offer-2' ), array( 'stg-offer-1', '' ) ) );
unset( $b['capacity'] );
check( 'AC-O5 a booking page needs a number of places: asked, not guessed', in_array( 'capacity', $keys( 'class', $b ), true ), true );
check( 'AC-O5 an event has no booking page, so no number is asked', in_array( 'capacity', $keys( 'whats_on', $b ), true ), false );

foreach ( array( 'https://tidycal.com/x' => true, 'https://book.club.example/x' => true, 'http://tidycal.com/x' => false, 'https://tidycal.com.evil.example/x' => false, 'https://evil.example/tidycal.com' => false, 'https://tidycal.com@evil.example/x' => false, '' => false ) as $u => $want ) {
	check( "AC-O8 a booking address is TidyCal's or our own: {$u}", wpcg_offer_booking_url_ok( $u, array( 'book.club.example' ) ), $want );
}

foreach ( array( array( 'date', '2027-02-30', false ), array( 'date', '2026-12-01', false ), array( 'date', '2027-01-23', true ), array( 'registration', array( 'mode' => 'text', 'to' => '' ), false ), array( 'registration', array( 'mode' => 'link', 'to' => 'javascript:alert(1)' ), false ), array( 'registration', array( 'mode' => 'none' ), true ), array( 'number', 0, false ), array( 'sessions', array( array( 'start' => '11:00', 'end' => '10:00' ) ), false ) ) as $c ) {
	check( 'AC-O2 an answer is checked: ' . $c[0] . ' ' . json_encode( $c[1] ), wpcg_offer_answer_ok( $c[0], $c[1], '2026-12-24' ), $c[2] );
}

// F-111 (#59): contact details, sessions, how people register, booking times.
check( 'AC-V2 finds phone numbers and addresses', wpcg_offer_contacts( 'Call 0491 570 156 or +61 2 5550 1234, or mail robin@robotics.example. Room 12, 9:30 to 10:15 on 2027-01-23, $1200.' ), array( 'robin@robotics.example', '0491570156', '61255501234' ) );
$w                = $a;
$w['description'] = array( 'value' => 'Come along. Text me on 0491 570 006.' );
check( 'AC-V2 a number in the wording holds the vote', $keys( 'class', $w ), array( 'description' ) );
$w['description'] = array( 'value' => 'Come along. Text 0491 570 156 to join.' );
check( 'AC-V2 the ticked number may be in the wording', $keys( 'class', $w ), array() );
$w['organiser']                     = array( 'value' => 'Little Gears 0491 570 006' );
$w['sessions']['value'][0]['about'] = 'ask robin@robotics.example';
$f                                  = wpcg_offer_fields( 'class', 'Robots, ring 0491 570 006', $w );
check( 'AC-V2 no other field can carry one', wpcg_offer_contacts( implode( ' ', $f ), array( '0491 570 156' ) ), array() );
check( 'AC-V3 a text number needs the tick, WPCG bookings do not', array( wpcg_offer_answer_ok( 'registration', array( 'mode' => 'text', 'to' => '0491 570 156' ), '2026-12-24' ), wpcg_offer_answer_ok( 'registration', array( 'mode' => 'text', 'to' => '0491 570 156', 'show' => true ), '2026-12-24' ), wpcg_offer_answer_ok( 'registration', array( 'mode' => 'tidycal' ), '2026-12-24' ) ), array( false, true, true ) );
check( 'AC-V3 the same class can be switched to the booking page only', $keys( 'class', array( 'registration' => array( 'value' => array( 'mode' => 'tidycal' ) ) ) + $a ), array() );
$again = wpcg_offer_unsettle( 'class', $a );
check( 'AC-V6 changing a settled offer opens its details again with what was said', array( $keys( 'class', $again ), $again['date']['value'], isset( $again['registration']['value']['show'] ) ), array( array( 'date', 'sessions', 'venue', 'description', 'registration', 'capacity' ), '2027-01-23', false ) );
$ask = wpcg_offer_bookings( 12, 'Sunrise yoga', $two['answers'], 'wpcg-', array(), 'Australia/Sydney' )[0];
check( 'AC-V8 the booking carries its exact time and says it in words', array( $ask['starts_at'], $ask['ends_at'], 1 === preg_match( '/Sunday 7 February 2027, 7:00 am to 8:00 am/', $ask['description'] ) ), array( '2027-02-06T20:00:00Z', '2027-02-06T21:00:00Z', true ) );
foreach ( array( array( array( 'class_slot' => true, 'other_slots' => 0 ), 'right' ), array( array( 'class_slot' => true, 'other_slots' => 40 ), 'wrong' ), array( array( 'class_slot' => false, 'other_slots' => 0 ), 'wrong' ), array( array(), 'unknown' ) ) as $c ) {
	check( 'AC-V8 the page is ' . $c[1] . ' for ' . json_encode( $c[0] ), wpcg_offer_times( $c[0] ), $c[1] );
}

// F-114 (#64): the website and TidyCal in step.
$mine = wpcg_offer_bookings( 12, 'Robots', $a );
$had  = array( 'state' => 'withdrawn', 'slots' => array( array( 'ask' => $mine[0], 'ref' => '7', 'url' => 'https://tidycal.com/a', 'state' => 'withdrawn', 'bookings' => 3, 'asked' => 'x' ), array( 'ask' => $mine[1], 'ref' => '8', 'url' => 'https://tidycal.com/b', 'state' => 'listed' ) ) );
$next = wpcg_offer_round( $had, array( $mine[0] ) );
check( 'AC-J4 going again uses the pages it already has', array( $next['state'], $next['slots'][0]['url'], $next['slots'][0]['bookings'], $next['slots'][0]['times'] ), array( 'waiting', 'https://tidycal.com/a', 3, '' ) );
check( 'AC-J4 a page no longer needed is kept in mind until it is closed', array_column( $next['spare'], 'url' ), array( 'https://tidycal.com/b' ) );
foreach ( array( array( 'list', 200, array( 'state' => 'listed' ), true ), array( 'list', 200, array(), false ), array( 'withdraw', 200, array( 'state' => 'withdrawn' ), true ), array( 'withdraw', 200, array( 'state' => 'private' ), false ), array( 'withdraw', 404, array(), true ), array( 'look', 404, array(), false ), array( 'list', 502, array( 'state' => 'private' ), false ), array( 'prepare', 200, array(), true ) ) as $c ) {
	check( "AC-J1 {$c[0]} answered {$c[1]} " . json_encode( $c[2] ), wpcg_offer_done( $c[0], $c[1], $c[2] + array( 'booking_url' => 'https://tidycal.com/x' ), array() ), $c[3] );
}
$f = array( 'start' => '2027-01-23T09:30', 'end' => '2027-01-23T11:30' );
check( 'AC-J3 the website still says what was approved', wpcg_offer_drift( 'Robots', $f, $a, 'Robots', '2027-01-23 09:30:00', '2027-01-23 11:30:00' ), array() );
check( 'AC-J3 a new name on the website is only a new name', wpcg_offer_drift( 'Robots', $f, $a, 'Robots &amp; more', '2027-01-23 09:30:00', '2027-01-23 11:30:00' ), array( 'title' => 'Robots & more' ) );
$d = wpcg_offer_drift( 'Robots', $f, $a, 'Robots', '2027-01-30 09:30:00', '2027-01-30 11:30:00' );
check( 'AC-J3 a new day goes back to the committee, sessions as they were', array( $d['answers']['date'], $d['answers']['sessions'] ), array( array( 'value' => '2027-01-30', 'confirmed' => false ), $a['sessions'] + array( 'confirmed' => false ) ) );
$one_s                         = $a;
$one_s['sessions']['value']    = array_slice( $a['sessions']['value'], 0, 1 );
$d                             = wpcg_offer_drift( 'Robots', array( 'start' => '2027-01-23T09:30', 'end' => '2027-01-23T10:15' ), $one_s, 'Robots', '2027-01-23 10:00:00', '2027-01-23 11:00:00' );
check( 'AC-J3 one session follows the new time', array( $d['answers']['sessions']['value'][0]['start'], $d['answers']['sessions']['value'][0]['end'] ), array( '10:00', '11:00' ) );
$html = wpcg_offer_links( '<p>About.</p><p>Book online.</p>', $next['slots'] );
check( 'AC-J5 the links take the place of the words, once however often it is done', array( substr_count( $html, 'tidycal.com/a' ), strpos( $html, 'Book online' ), wpcg_offer_links( $html, $next['slots'] ) === $html ), array( 1, false, true ) );
$app = wpcg_offer_from_fields( array( 'title' => 'Tai chi', 'start' => '2027-03-06T08:00', 'end' => '2027-03-06T09:00', 'venue' => 'Peninsula Park', 'description' => 'Slow moves.', 'organiser' => 'Lee', 'places' => '20', 'link' => '' ) );
check( 'AC-J1 a class sent in the app gets its page too', array( array_column( wpcg_offer_bookings( 9, 'Tai chi', $app ), 'max_participants' ), $app['date']['value'] ), array( array( 20 ), '2027-03-06' ) );

// F-112 (#60): closed unless opened, off staging.
check( 'AC-L1 live opens only the committee and the mail door', array_map( static function ( $d ) { return wpcg_appr_door_open( $d, false, array() ); }, array( 'email', 'form', 'members', 'views', 'announce' ) ), array( true, false, false, false, false ) );
check( 'AC-L1 a setting opens one door', array( wpcg_appr_door_open( 'form', false, array( 'form' ) ), wpcg_appr_door_open( 'members', false, array( 'form' ) ) ), array( true, false ) );
check( 'AC-L1 staging has them all', wpcg_appr_door_open( 'members', true, array() ), true );

// F-115 (#80): the same words read the same, whatever the mail app did to them (AC-K1).
$m    = $mails['01']['mail'];
$wrap = static function ( $t ) { return implode( "\n", array_map( static function ( $l ) { return wordwrap( $l, 72, "\n" ); }, explode( "\n", $t ) ) ); };
$sort = static function ( $r ) { unset( $r['offered_by']['reply_to'] ); return $r; };
$old  = "Hi Robin, would Saturday 9 January 10 am to 11 am work? Max 40 people. My number is 0491 570 006.";
$foot = "\n\n-- \nRobin Sample | Founder\nM: 0491 570 156\n\nThis email and any attachments are confidential and may be privileged. If you are not the intended recipient, please delete it and tell the sender straight away.\n\nSent from my iPhone";
$sent = static function ( $day, $who ) { return "From: {$who}\nSent: {$day} 9:14 PM\nTo: Committee WPCG <committee@wpcg.example>\nSubject: RE: Free holiday robotics\n\n"; };
$rule = "\n\n" . str_repeat( '_', 32 ) . "\n";
$ways = array(
	'long lines broken'            => $wrap( $m['text'] ),
	'forwarded in Gmail'           => "FYI\n\n---------- Forwarded message ---------\nFrom: Robin Sample <robin@robotics.example>\nDate: Tue, 22 Dec 2026 at 9:14 pm\nSubject: Re: Free holiday robotics\nTo: Committee <committee@wpcg.example>\n\n\n" . $wrap( $m['text'] ) . "\n\nOn Tue, 22 Dec 2026 at 7:41 pm, Committee WPCG <committee@wpcg.example>\nwrote:\n\n> {$old}\n",
	'forwarded in Outlook'         => "Worth a look?" . $rule . $sent( 'Tuesday, 22 December 2026', 'Robin Sample <robin@robotics.example>' ) . $m['text'] . $rule . $sent( 'Tuesday, 22 December 2026', 'Committee <committee@wpcg.example>' ) . $old,
	'forwarded on a phone'         => "Begin forwarded message:\n\n> From: Robin Sample <robin@robotics.example>\n> Date: 22 December 2026 at 9:14:00 pm AEDT\n> To: committee@wpcg.example\n> Subject: Free holiday robotics\n>\n" . preg_replace( '/^/m', '> ', $m['text'] ),
	'a signature and legal footer' => $wrap( $m['text'] ) . $foot,
	'bold labels'                  => preg_replace( '/^(Date|Venue|Registration):/m', '*$1:*', $wrap( $m['text'] ) ),
	'windows line ends'            => str_replace( "\n", "\r\n", $wrap( $m['text'] ) ),
);
foreach ( $ways as $way => $text ) {
	check( "AC-K1 {$way}: the same offer", $sort( wpcg_offer_read( array( 'text' => $text ) + $m ) ), $sort( $one ) );
}
$re = wpcg_offer_read( array( 'subject' => 'RE: Free holiday robotics', 'text' => $m['text'] . "\n\n-----Original Message-----\n" . $sent( 'Tuesday, 22 December 2026', 'Committee <committee@wpcg.example>' ) . $old ) + $m );
check( 'AC-K1 a reply from Outlook: the new words, not the ones it answers', array( $re['answers']['date'], $re['answers']['capacity'] ?? null ), array( $one['answers']['date'], null ) );
foreach ( array( '(0491) 570-156', '+61 491 570 156', '0491.570.156' ) as $n ) {
	check( "AC-K1 a number written {$n}", wpcg_offer_read( array( 'text' => str_replace( '0491 570 156', $n, $m['text'] ) ) + $m )['answers']['registration']['value']['to'] ?? null, $n );
}
$plain = wpcg_offer_read( array( 'subject' => 'Tai chi class', 'text' => "Hi,\n\nI would like to run a tai chi class at Peninsula Park on Saturday 6 March 2027, 8:00 to 9:00 am. Slow and easy moves for all ages.\n\nThanks,\nLee Sample" . $foot ) + $m );
check( 'AC-K1 a legal footer is never the description', strpos( json_encode( $plain ), 'confidential' ), false );

// AC-K4 (#82): a day that has passed is asked for again.
$gone = wpcg_offer_dated( $a, '2027-01-24' );
check( 'AC-K4 a settled day that has passed is open again, and says so', array( $keys( 'class', $gone ), wpcg_offer_open( 'class', $gone )[0]['note'] ), array( array( 'date' ), 'Sat 23 Jan has passed' ) );
check( 'AC-K4 a day still to come stays settled', wpcg_offer_dated( $a, '2027-01-23' ), $a );
check( 'AC-K4 of two days, the one that passed is not offered', wpcg_offer_dated( $one['answers'], '2027-01-20' )['date']['options'], array( '2027-01-23' ) );
check( 'AC-K4 both passed: a new day is asked for', array( wpcg_offer_dated( $one['answers'], '2027-02-01' )['date']['options'] ?? null, $keys( 'class', wpcg_offer_dated( $one['answers'], '2027-02-01' ) )[0] ), array( null, 'date' ) );

// AC-K6 (#83): a person's own name is public only once the committee has seen and confirmed it.
check( 'AC-K6 no group named: their own name waits for the committee', array( $plain['answers']['organiser']['value'], in_array( 'organiser', $keys( 'class', $plain['answers'] ), true ) ), array( 'Lee Sample', true ) );
check( 'AC-K6 a group\'s name needs no tick', in_array( 'organiser', $keys( 'class', $one['answers'] ), true ), false );
// AC-K7 (#83): one person's details taken out of any text, and nothing else.
check( 'AC-K7 their name, number and address go, the rest stays', wpcg_offer_without( 'Lee Sample runs it. Text 0491 570 156 or lee@taichi.example. Bring water.', array( 'Lee Sample', 'lee@taichi.example', '0491 570 156' ) ), 'runs it. Text or. Bring water.' );
