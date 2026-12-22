<?php
// Runs the alerts' pure parts (wordpress/mu-plugins/wpcg-app/notify.php and webpush.php) outside WordPress.
// php evals/alerts.php <json> prints the answers as JSON. See alerts.test.ts.
define( 'WPCG_APP_TEST', 1 );
function add_action() {}
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/webpush.php';
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/notify.php';
$in  = json_decode( $argv[1], true );
$out = array();
$t   = static function ( $s ) { return wpcg_notice_time( $s ); };
$out['events']  = wpcg_notice_event_rows( $in['event'] );
$out['deal']    = wpcg_notice_deal_ending_row( $in['deal'] );
$out['nodeal']  = wpcg_notice_deal_ending_row( array( 'id' => 1, 'title' => 'x', 'url' => '', 'ends' => '' ) );
$out['quiet']   = array_map( static function ( $s ) use ( $t ) { return wpcg_notice_quiet( $t( $s ) ); }, $in['quiet'] );
$out['title']   = wpcg_notice_title_now( $out['events'][0], $t( $in['sent_on'] ) );
$out['kinds']   = wpcg_notice_kinds();
$out['hosts']   = array_map( 'wpcg_push_endpoint_ok', $in['endpoints'] );
$keys           = wpcg_push_new_keys();
$out['vapid']   = wpcg_push_vapid_header( 'https://fcm.googleapis.com/fcm/send/abc', array( 'private' => $keys['private'], 'public' => $keys['public'], 'subject' => 'https://example.org/app/' ), 1000 );
$out['body']    = base64_encode( (string) wpcg_push_encrypt( $in['p256dh'], $in['auth'], '{"title":"Tomorrow: Market"}' ) );
echo json_encode( $out );
