<?php
// Two committee members, one paid-type member, one stranger, and what the committee has already decided, made by the engine itself.
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . getenv( 'WPCG_PORT' ); $_SERVER['REQUEST_URI'] = '/';
require getenv( 'WPCG_RUN' ) . '/site/wp-load.php';
wpcg_appr_install(); wpcg_offer_install();
$u = array();
update_option( 'wpcg_appr_private', array( 'president' => 'ana@example.test', 'booking_step' => 'https://connector.example.test/book', 'committee_sheet' => 'https://connector.example.test/people' ), false );
foreach ( array( 'ana', 'ben', 'mia', 'sam' ) as $n ) { $u[ $n ] = wp_insert_user( array( 'user_login' => $n, 'user_pass' => 'pw', 'user_email' => "{$n}@example.test", 'role' => 'subscriber' ) ); }
foreach ( array( 'ana', 'ben' ) as $n ) { get_userdata( $u[ $n ] )->add_role( WPCG_APPR_ROLE ); }
$both = static function ( $id, $vote = 'approve' ) use ( $u ) { foreach ( array( 'ana', 'ben' ) as $n ) { $r = wpcg_appr_vote( $id, $u[ $n ], $vote ); if ( is_wp_error( $r ) ) { fwrite( STDERR, $r->get_error_message() ); exit( 1 ); } } return wpcg_appr_get( $id ); };
$offer = static function ( $title, $mode = 'tidycal', $to = '', $two = false ) use ( $u ) {
	$day = wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
	$r = wpcg_offer_create( 'website', sha1( $title ), array( 'type' => 'class', 'title' => $title, 'offered_by' => array( 'name' => 'Olive Organiser', 'reply_to' => 'olive@example.test' ), 'questions' => array(), 'answers' => array(
		'date' => array( 'value' => $day ), 'sessions' => array( 'value' => array( array( 'label' => $title, 'start' => '10:00', 'end' => '11:00', 'about' => '' ) ) + ( $two ? array( 1 => array( 'label' => 'Improvers', 'start' => '11:30', 'end' => '12:30', 'about' => '' ) ) : array() ) ), 'venue' => array( 'value' => 'Library room' ),
		'description' => array( 'value' => "About {$title}." ), 'organiser' => array( 'value' => 'Bay Makers' ), 'capacity' => array( 'value' => 12 ), 'registration' => array( 'value' => array( 'mode' => $mode, 'to' => $to ) + ( $to ? array( 'show' => true ) : array() ) ) ) ), 0, 'mail-' . $title );
	if ( is_wp_error( $r ) || 'review' !== $r['item']['status'] ) { fwrite( STDERR, 'seed: ' . json_encode( $r ) ); exit( 1 ); }
	return (int) $r['item']['id'];
};
// The booking step is a stand-in (stand-ins.php), so a class goes live the way it does on the site: with its booking page.
wpcg_appr_key( 'booking', true );
wp_set_current_user( 0 );
$post = static function ( $title, $more = array() ) use ( $u ) { add_filter( 'wpcg_appr_types', $open = static function ( $t ) { $t['guest_post']['who'] = 'signed_in'; return $t; } );
	$i = wpcg_appr_submit( $u['mia'], 'guest_post', array( 'title' => $title, 'body' => "Body of {$title}." ) + $more, array( 'source' => 'form' ) ); remove_filter( 'wpcg_appr_types', $open ); if ( is_wp_error( $i ) ) { fwrite( STDERR, 'seed: ' . json_encode( $i ) ); exit( 1 ); } return (int) $i['id']; };
$out = array( 'users' => $u );
$out['class']   = $offer( 'Kite making' );            $both( $out['class'] ); wpcg_offer_book( $out['class'] );
$out['booked']  = $offer( 'Sunrise yoga', 'text', '0491 570 156' ); $both( $out['booked'] ); wpcg_offer_book( $out['booked'] );
$out['waiting'] = $offer( 'Still voting' );
$out['robots']  = $offer( 'Robot morning', 'text', '0491 570 156', true );
$out['clay']    = $offer( 'Clay bowls' );
$out['turned']  = $offer( 'Not for us' );             $both( $out['turned'], 'reject' );
// An event is not schedulable: the member's own form, and no booking page (AC-J2).
add_filter( 'wpcg_appr_types', $open = static function ( $t ) { foreach ( array( 'whats_on', 'class' ) as $k ) { $t[ $k ]['who'] = 'signed_in'; } return $t; } );
$out['event']   = (int) wpcg_appr_submit( $u['ana'], 'whats_on', array( 'title' => 'Harbour picnic', 'start' => wp_date( 'Y-m-d', time() + 20 * DAY_IN_SECONDS ) . 'T12:00', 'end' => wp_date( 'Y-m-d', time() + 20 * DAY_IN_SECONDS ) . 'T14:00', 'venue' => 'The green', 'description' => 'Bring a rug.', 'organiser' => 'WPCG' ), array( 'source' => 'form' ) )['id'];
$out['member']  = (int) wpcg_appr_submit( $u['ana'], 'class', array( 'title' => 'Tai chi', 'start' => wp_date( 'Y-m-d', time() + 21 * DAY_IN_SECONDS ) . 'T08:00', 'end' => wp_date( 'Y-m-d', time() + 21 * DAY_IN_SECONDS ) . 'T09:00', 'venue' => 'The green', 'description' => 'Slow moves.', 'organiser' => 'Lee', 'places' => '20' ), array( 'source' => 'form' ) )['id'];
remove_filter( 'wpcg_appr_types', $open );
$out['post']    = $post( 'Harbour walk' );            $both( $out['post'] );
$out['later']   = $post( 'New year note', array( 'publish_on' => wp_date( 'Y-m-d', time() + 9 * DAY_IN_SECONDS ) ) ); $both( $out['later'] );
foreach ( array( 'class', 'booked', 'post', 'later', 'robots', 'clay', 'event', 'member' ) as $k ) { $out['posts'][ $k ] = (int) wpcg_appr_get( $out[ $k ] )['post_id']; }
echo wp_json_encode( $out );
