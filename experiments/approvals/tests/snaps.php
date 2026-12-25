<?php
/**
 * What the committee screen is given at each step of the two mock mails and one form, as JSON on stdout, for
 * tests/screens.mjs. The answers and open details come from the engine's own reader and rules, so they are what staging
 * sends for the same mails (tests/staging-check.php ... snaps keeps staging's own copy to compare).
 * Run: php experiments/approvals/tests/snaps.php
 */
define( 'ABSPATH', '/tmp/not-wordpress/' );
require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/offer-rules.php';
require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/offer-reader.php';
$read = static function ( $n ) {
	$m = json_decode( file_get_contents( glob( __DIR__ . "/../../../design/community-ops/mock/mail/{$n}-*.json" )[0] ), true )['mail'];
	return wpcg_offer_read( $m );
};
$item = static function ( $id, $r, $answers, array $more = array(), $booking = null, $source = 'email' ) {
	$open = in_array( $more['status'] ?? 'needs_details', array( 'needs_details', 'review' ), true ) ? wpcg_offer_open( $r['type'], $answers ) : array();
	return $more + array( 'id' => $id, 'type' => $r['type'], 'source' => $source, 'typeLabel' => 'guest_post' === $r['type'] ? 'Guest post' : 'Class or workshop', 'status' => 'needs_details', 'title' => $r['title'], 'summary' => '', 'fields' => array(), 'image' => '', 'fileUrl' => '',
		'from' => $r['offered_by']['organisation'] ?? $r['offered_by']['name'], 'plan' => '', 'test' => true, 'submitted' => '2026-12-24 10:16:11', 'decided' => null, 'outcome' => '', 'approvals' => 0, 'rejections' => 0, 'committee' => 3, 'needed' => 2, 'rule' => 'More than half of the committee decides: 2 of 3 votes.', 'mayVote' => true, 'stuck' => false, 'myVote' => '', 'link' => '',
		'offer' => array( 'offered_by' => (object) $r['offered_by'], 'answers' => (object) $answers, 'open' => $open, 'questions' => $r['questions'], 'updates' => array(), 'booking' => $booking ) + array( 'schedulable' => wpcg_offer_schedulable( $r['type'] ) ) + wpcg_offer_span( $answers ) );
};
$site = 'https://staging.example/event/';
$rob  = $read( '01' );
$ok   = array_merge( $rob['answers'], array( 'date' => array( 'value' => '2027-01-23' ), 'venue' => array( 'value' => 'WPCG community hub' ), 'capacity' => array( 'value' => 12 ) ) );
$ok['registration']['value']['show'] = true;
$yoga = $read( '02' );
$said = array_merge( $yoga['answers'], array( 'description' => array( 'value' => 'A gentle sunrise yoga class, good for beginners. Bring a mat.' ) ) );
$clay = array( 'type' => 'class', 'title' => 'Clay for beginners', 'offered_by' => array( 'name' => 'Sam Example', 'organisation' => 'Bay Clay', 'reply_to' => 'sam@clay.example' ), 'questions' => array( 'Does the hub have a sink?' ),
	'answers' => array( 'date' => array( 'options' => array( '2027-02-13', '2027-02-20' ), 'note' => 'Either suits them' ), 'sessions' => array( 'value' => array( array( 'label' => 'Clay for beginners', 'start' => '10:00', 'end' => '12:00', 'about' => '' ) ) ), 'venue' => array( 'value' => 'WPCG community hub', 'confirmed' => false, 'note' => 'WPCG to confirm it is free' ),
		'description' => array( 'value' => 'Make a small bowl by hand. No experience needed and everything is provided.' ), 'organiser' => array( 'value' => 'Bay Clay' ), 'cost' => array( 'value' => '$15 a person' ), 'capacity' => array( 'value' => 12 ), 'registration' => array( 'value' => array( 'mode' => 'tidycal', 'to' => '' ) ) ) );
$pat  = $read( '03' );
$tai  = wpcg_offer_read( array( 'message_id' => 't', 'thread_ref' => 't', 'subject' => 'Tai chi class', 'text' => "Hi,\n\nI would like to run a tai chi class at Peninsula Park on Saturday 6 March 2027, 8:00 to 9:00 am. Slow and easy moves for all ages. Max 20 people.\n\nThanks,\nLee Sample", 'received_at' => '2026-12-24T00:00:00Z' ) );
$page = 'https://tidycal.com/wpcg-staging-example';
$time = array( array( 'title' => 'Sunrise yoga class', 'day' => '2027-02-07', 'start' => '07:00', 'end' => '08:00', 'url' => $page, 'right' => false ) );
$rt   = static function ( $first ) use ( $page ) { return array( array( 'title' => 'Free holiday robotics mornings: Kindergarten to Year 2', 'day' => '2027-01-23', 'start' => '09:30', 'end' => '10:15', 'url' => $page . '-1', 'right' => $first ), array( 'title' => 'Free holiday robotics mornings: Years 3 to 6', 'day' => '2027-01-23', 'start' => '10:30', 'end' => '11:30', 'url' => $page . '-2', 'right' => false ) ); };
$bk   = static function ( $state, $more = array() ) use ( $page ) { return $more + array( 'state' => $state, 'tries' => 1, 'failed' => false, 'times' => array(), 'booked' => 0, 'urls' => array( $page . '-1', $page . '-2' ) ); };
$out  = array(
	'robotics'  => array( 'settle' => $item( 41, $rob, $rob['answers'] ), 'review' => $item( 41, $rob, $ok, array( 'status' => 'review' ) ), 'voted' => $item( 41, $rob, $ok, array( 'status' => 'review', 'approvals' => 1, 'myVote' => 'approve' ) ), 'times' => $item( 41, $rob, $ok, array( 'status' => 'approved', 'approvals' => 2, 'myVote' => 'approve' ), $bk( 'waiting', array( 'times' => $rt( true ) ) ) ), 'live' => $item( 41, $rob, $ok, array( 'status' => 'approved', 'approvals' => 2, 'myVote' => 'approve', 'link' => $site . 'robotics/' ), $bk( 'attached' ) ),
		'booked' => $item( 41, $rob, $ok, array( 'status' => 'approved', 'approvals' => 2, 'myVote' => 'approve', 'link' => $site . 'robotics/' ), $bk( 'attached', array( 'booked' => 5 ) ) ), 'off' => $item( 41, $rob, $ok, array( 'status' => 'taken_down', 'approvals' => 2, 'myVote' => 'approve', 'takenDown' => array( 'by' => 'Gaurav', 'at' => '2026-12-24 13:05:00', 'reason' => 'The hub is not free that morning' ) ), $bk( 'withdrawn', array( 'booked' => 5 ) ) ), 'change' => $item( 41, $rob, wpcg_offer_unsettle( 'class', $ok ) ) ),
	'yoga'      => array( 'settle' => $item( 42, $yoga, $yoga['answers'] ), 'review' => $item( 42, $yoga, $said, array( 'status' => 'review', 'approvals' => 1 ) ), 'waiting' => $item( 42, $yoga, $said, array( 'status' => 'approved', 'approvals' => 2 ), array( 'state' => 'waiting', 'tries' => 0, 'failed' => false, 'booked' => null, 'urls' => array() ) ), 'times' => $item( 42, $yoga, $said, array( 'status' => 'approved', 'approvals' => 2 ), array( 'state' => 'waiting', 'tries' => 1, 'failed' => false, 'times' => $time, 'booked' => 0, 'urls' => array( $page ) ) ), 'live' => $item( 42, $yoga, $said, array( 'status' => 'approved', 'approvals' => 2, 'link' => $site . 'yoga/' ), array( 'state' => 'attached', 'tries' => 1, 'failed' => false, 'booked' => 0, 'urls' => array( $page ) ) ) ),
	'clay'      => array( 'settle' => $item( 46, $clay, $clay['answers'], array(), null, 'website' ) ),
	'pat'       => array( 'settle' => $item( 44, $pat, $pat['answers'] ), 'dropped' => $item( 44, $pat, $pat['answers'], array( 'status' => 'dropped' ) ) ),
	// F-115: written again while it waited and its day went by; and an offer from one person, with no group.
	'late'      => array( 'over' => array_replace_recursive( $item( 47, array( 'title' => 'Kite making' ) + $clay, array( 'date' => array( 'value' => '2026-12-20' ), 'venue' => array( 'value' => 'Library room' ) ) + $clay['answers'], array( 'status' => 'review' ), null, 'email' ), array( 'offer' => array( 'over' => true, 'updates' => array( array( 'at' => '2026-12-22T09:10', 'filled' => array( 'How many places' ) ), array( 'at' => '2026-12-23T18:40', 'filled' => array() ) ) ) ) ) ),
	'taichi'    => array( 'settle' => $item( 48, $tai, $tai['answers'] ) ),
	'guestpost' => array( 'review' => $item( 45, $read( '06' ), $read( '06' )['answers'], array( 'status' => 'review' ) ) ),
);
if ( 'hash' === ( $argv[1] ?? '' ) ) {
	foreach ( array( 'robotics', 'yoga' ) as $n ) {
		$o = json_decode( json_encode( $out[ $n ]['robotics' === $n ? 'settle' : 'waiting'] ), true )['offer'];
		echo $n, ' ', substr( hash( 'sha256', json_encode( array( $o['answers'], $o['open'], $o['questions'] ) ) ), 0, 16 ), "\n";
	}
	exit;
}
echo json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
