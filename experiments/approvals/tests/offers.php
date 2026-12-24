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
check( 'AC-O2 the choice of dates and the hub block the vote, the draft flyer does not', $keys( 'class', $one['answers'] ), array( 'date', 'venue', 'registration' ) );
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
check( 'AC-V2 their number is not shown until it is ticked', array( $keys( 'class', $a ), strpos( wpcg_offer_fields( 'class', $one['title'], $a )['description'], '0491' ) ), array( array( 'registration' ), false ) );
$a['registration']['value']['show'] = true;
check( 'AC-O2 settled: nothing blocks', $keys( 'class', $a ), array() );
$f = wpcg_offer_fields( 'class', $one['title'], $a );
check( 'AC-O11 the class runs from the first start to the last end', array( $f['start'], $f['end'] ), array( '2027-01-23T09:30', '2027-01-23T11:30' ) );
check( 'AC-O11 both sessions and how to register are in the text', 1 === preg_match( '/9:30 am to 10:15 am, Kindergarten.*10:30 am to 11:30 am, Years 3 to 6.*text 0491 570 156 with/s', $f['description'] ), true );
check( "AC-O7 they take the registrations: no booking asked for", wpcg_offer_wants( 'class', $a ), array() );

$b = $two['answers'];
check( 'AC-O8 WPCG takes the bookings: a link is wanted', wpcg_offer_wants( 'class', $b ), array( 'booking_link' ) );
$ask = wpcg_offer_bookings( 12, 'Sunrise yoga', $b );
check( 'AC-O8 one booking per session, in the connector\'s own words', $ask, array( array( 'unique_id' => 'wpcg-12-1', 'request_id' => 'wpcg-12-1', 'title' => 'Sunrise yoga', 'provider_name' => 'Bay Yoga', 'class_date' => '2027-02-07', 'start_time' => '07:00', 'duration_minutes' => 60, 'max_participants' => 15, 'starts_at' => '2027-02-06T20:00:00Z', 'ends_at' => '2027-02-06T21:00:00Z', 'description' => '<p>Sunday 7 February 2027, 7:00 am to 8:00 am, Peninsula Park.</p>' ) ) );
check( "AC-O10 the organiser's address never goes to the connector", strpos( json_encode( $ask ), '@' ), false );
check( 'AC-O8 staging shares one test page', array_unique( array_column( wpcg_offer_bookings( 13, 'x', $a + array( 'capacity' => array( 'value' => 9 ) ), 'stg-', 'stg-offer-1' ), 'unique_id' ) ), array( 'stg-offer-1' ) );
unset( $b['capacity'] );
check( 'AC-O5 a booking page needs a number of places: asked, not guessed', in_array( 'capacity', $keys( 'class', $b ), true ), true );
$b['registration'] = array( 'value' => array( 'mode' => 'none' ) );
check( 'AC-O5 without a booking page the number is not asked', in_array( 'capacity', $keys( 'class', $b ), true ), false );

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
check( 'AC-V3 the same class can be switched to WPCG bookings, and then asks for places', $keys( 'class', array( 'registration' => array( 'value' => array( 'mode' => 'tidycal' ) ) ) + $a ), array( 'capacity' ) );
$again = wpcg_offer_unsettle( 'class', $a );
check( 'AC-V6 changing a settled offer opens its details again with what was said', array( $keys( 'class', $again ), $again['date']['value'], isset( $again['registration']['value']['show'] ) ), array( array( 'date', 'sessions', 'venue', 'description', 'registration' ), '2027-01-23', false ) );
$ask = wpcg_offer_bookings( 12, 'Sunrise yoga', $two['answers'], 'wpcg-', '', 'Australia/Sydney' )[0];
check( 'AC-V8 the booking carries its exact time and says it in words', array( $ask['starts_at'], $ask['ends_at'], 1 === preg_match( '/Sunday 7 February 2027, 7:00 am to 8:00 am/', $ask['description'] ) ), array( '2027-02-06T20:00:00Z', '2027-02-06T21:00:00Z', true ) );
foreach ( array( array( array( 'class_slot' => true, 'other_slots' => 0 ), 'right' ), array( array( 'class_slot' => true, 'other_slots' => 40 ), 'wrong' ), array( array( 'class_slot' => false, 'other_slots' => 0 ), 'wrong' ), array( array(), 'unknown' ) ) as $c ) {
	check( 'AC-V8 the page is ' . $c[1] . ' for ' . json_encode( $c[0] ), wpcg_offer_times( $c[0] ), $c[1] );
}

// F-112 (#60): closed unless opened, off staging.
check( 'AC-L1 live opens only the committee and the mail door', array_map( static function ( $d ) { return wpcg_appr_door_open( $d, false, array() ); }, array( 'email', 'form', 'members', 'views', 'announce' ) ), array( true, false, false, false, false ) );
check( 'AC-L1 a setting opens one door', array( wpcg_appr_door_open( 'form', false, array( 'form' ) ), wpcg_appr_door_open( 'members', false, array( 'form' ) ) ), array( true, false ) );
check( 'AC-L1 staging has them all', wpcg_appr_door_open( 'members', true, array() ), true );
