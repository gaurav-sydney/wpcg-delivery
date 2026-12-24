<?php
// Two committee members, one paid-type member, one stranger, and what the committee has already decided, made by the engine itself.
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . getenv( 'WPCG_PORT' ); $_SERVER['REQUEST_URI'] = '/';
require getenv( 'WPCG_RUN' ) . '/site/wp-load.php';
wpcg_appr_install(); wpcg_offer_install();
$u = array();
foreach ( array( 'ana', 'ben', 'mia', 'sam' ) as $n ) { $u[ $n ] = wp_insert_user( array( 'user_login' => $n, 'user_pass' => 'pw', 'user_email' => "{$n}@example.test", 'role' => 'subscriber' ) ); }
foreach ( array( 'ana', 'ben' ) as $n ) { get_userdata( $u[ $n ] )->add_role( WPCG_APPR_ROLE ); }
$both = static function ( $id, $vote = 'approve' ) use ( $u ) { foreach ( array( 'ana', 'ben' ) as $n ) { $r = wpcg_appr_vote( $id, $u[ $n ], $vote ); if ( is_wp_error( $r ) ) { fwrite( STDERR, $r->get_error_message() ); exit( 1 ); } } return wpcg_appr_get( $id ); };
$offer = static function ( $title, $mode = 'none' ) use ( $u ) {
	$day = wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
	$r = wpcg_offer_create( 'website', sha1( $title ), array( 'type' => 'class', 'title' => $title, 'offered_by' => array( 'name' => 'Olive Organiser', 'reply_to' => 'olive@example.test' ), 'questions' => array(), 'answers' => array(
		'date' => array( 'value' => $day ), 'sessions' => array( 'value' => array( array( 'label' => $title, 'start' => '10:00', 'end' => '11:00', 'about' => '' ) ) ), 'venue' => array( 'value' => 'Library room' ),
		'description' => array( 'value' => "About {$title}." ), 'organiser' => array( 'value' => 'Bay Makers' ), 'capacity' => array( 'value' => 12 ), 'registration' => array( 'value' => array( 'mode' => $mode, 'to' => '' ) ) ) ), 0, 'mail-' . $title );
	if ( is_wp_error( $r ) || 'review' !== $r['item']['status'] ) { fwrite( STDERR, 'seed: ' . json_encode( $r ) ); exit( 1 ); }
	return (int) $r['item']['id'];
};
// A stand-in booking connector, so a class with a booking link goes live the way it does on the site.
update_option( 'wpcg_offer_booking', array( 'url' => 'https://connector.example.test/book', 'hosts' => array( 'book.example.test' ) ) ); wpcg_appr_key( 'booking', true );
add_filter( 'pre_http_request', static function ( $r, $a, $url ) { return 'https://connector.example.test/book' === $url ? array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array(), 'body' => wp_json_encode( array( 'booking_id' => 'b1', 'booking_url' => 'https://book.example.test/class' ) ) ) : $r; }, 10, 3 );
wp_set_current_user( 0 );
$post = static function ( $title, $more = array() ) use ( $u ) { add_filter( 'wpcg_appr_types', $open = static function ( $t ) { $t['guest_post']['who'] = 'signed_in'; return $t; } );
	$i = wpcg_appr_submit( $u['mia'], 'guest_post', array( 'title' => $title, 'body' => "Body of {$title}." ) + $more, array( 'source' => 'form' ) ); remove_filter( 'wpcg_appr_types', $open ); if ( is_wp_error( $i ) ) { fwrite( STDERR, 'seed: ' . json_encode( $i ) ); exit( 1 ); } return (int) $i['id']; };
$out = array( 'users' => $u );
$out['class']   = $offer( 'Kite making' );            $both( $out['class'] );
$out['booked']  = $offer( 'Sunrise yoga', 'tidycal' ); $both( $out['booked'] ); wpcg_offer_book( $out['booked'] );
$out['waiting'] = $offer( 'Still voting' );
$out['turned']  = $offer( 'Not for us' );             $both( $out['turned'], 'reject' );
$out['post']    = $post( 'Harbour walk' );            $both( $out['post'] );
$out['later']   = $post( 'New year note', array( 'publish_on' => wp_date( 'Y-m-d', time() + 9 * DAY_IN_SECONDS ) ) ); $both( $out['later'] );
foreach ( array( 'class', 'booked', 'post', 'later' ) as $k ) { $out['posts'][ $k ] = (int) wpcg_appr_get( $out[ $k ] )['post_id']; }
echo wp_json_encode( $out );
