<?php
// What the site has around the engine, as small stand-ins: the events type, the staging guard, a mailbox and a phone.
function fx_staging_guard_active() { return true; }
add_action( 'init', static function () {
	register_post_type( 'tribe_events', array( 'public' => true, 'label' => 'Events', 'rewrite' => array( 'slug' => 'event' ), 'supports' => array( 'title', 'editor', 'author' ) ) );
	if ( ! get_option( 'fx_rules' ) ) { flush_rewrite_rules( false ); update_option( 'fx_rules', 1 ); }
}, 1 );
function fx_note( $what, $row ) { file_put_contents( getenv( 'WPCG_RUN' ) . "/{$what}.jsonl", json_encode( $row ) . "\n", FILE_APPEND | LOCK_EX ); }
add_filter( 'pre_wp_mail', static function ( $r, $m ) { fx_note( 'mail', array( 'to' => $m['to'], 'subject' => $m['subject'], 'message' => $m['message'] ) ); return true; }, 10, 2 );
// The app's phone alerts: its table, and a push service that takes everything unless push-is-down is there.
function wpcg_notice_push_table() { global $wpdb; return $wpdb->prefix . 'wpcg_app_push'; }
function wpcg_notice_vapid() { return array( 'public' => 'x', 'private' => 'x', 'subject' => 'x' ); }
function wpcg_notice_push_one( $sub, $payload, $vapid ) { if ( is_file( getenv( 'WPCG_RUN' ) . '/push-is-down' ) ) { return false; } fx_note( 'push', json_decode( $payload, true ) ); return true; }
add_action( 'init', static function () { global $wpdb; if ( ! get_option( 'fx_push' ) ) { $wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . wpcg_notice_push_table() . ' (id bigint(20) NOT NULL AUTO_INCREMENT, endpoint_hash char(40) NOT NULL, endpoint varchar(1000) NOT NULL, fails int(11) NOT NULL DEFAULT 0, PRIMARY KEY (id), UNIQUE KEY endpoint_hash (endpoint_hash))' ); update_option( 'fx_push', 1 ); } }, 1 );
// A no-theme page: the post's own words, or a 404, which is what a visitor's status depends on.
add_filter( 'template_include', static function () { return getenv( 'WPCG_RUN' ) . '/page.php'; } );
if ( ! is_file( getenv( 'WPCG_RUN' ) . '/page.php' ) ) { file_put_contents( getenv( 'WPCG_RUN' ) . '/page.php', '<?php if ( is_404() ) { echo "not found"; } else { while ( have_posts() ) { the_post(); echo "<h1>"; the_title(); echo "</h1>"; echo get_the_content(); } }' ); }
// TidyCal behind its booking step (contract v3), as a file: what each page says, whether it is open, who has booked. A test
// says how it behaves in tidycal-is.json: {"times": "right"|"wrong", "refuse": "list:2"} refuses that action for that session.
function fx_tidycal( $set = null ) {
	$f = getenv( 'WPCG_RUN' ) . '/tidycal.json';
	if ( null !== $set ) { file_put_contents( $f, json_encode( $set ), LOCK_EX ); }
	return is_file( $f ) ? json_decode( file_get_contents( $f ), true ) : array();
}
// The committee sheet behind its connector step: people.json is what it answers (invented people); "down" is no answer.
add_filter( 'pre_http_request', static function ( $r, $a, $url ) {
	if ( 'https://connector.example.test/people' !== $url ) { return $r; }
	$f = getenv( 'WPCG_RUN' ) . '/people.json'; $say = is_file( $f ) ? file_get_contents( $f ) : 'down';
	return 'down' === $say ? new WP_Error( 'http', 'timed out' ) : array( 'response' => array( 'code' => empty( $a['headers']['X-WPCG-Key'] ) ? 401 : 200 ), 'headers' => array(), 'cookies' => array(), 'body' => $say );
}, 10, 3 );
add_filter( 'pre_http_request', static function ( $r, $a, $url ) {
	if ( 'https://connector.example.test/book' !== $url ) { return $r; }
	$is = array( 'times' => 'right', 'refuse' => '' ); $f = getenv( 'WPCG_RUN' ) . '/tidycal-is.json'; if ( is_file( $f ) ) { $is = json_decode( file_get_contents( $f ), true ) + $is; }
	$b = json_decode( $a['body'], true ); $id = $b['unique_id']; $do = $b['action'] ?? 'prepare'; $all = fx_tidycal();
	fx_note( 'booking', array( 'id' => $id, 'action' => $do, 'title' => $b['title'], 'key' => ! empty( $a['headers']['X-WPCG-Key'] ) ) );
	$say = static function ( $code, $body ) { return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'cookies' => array(), 'body' => wp_json_encode( $body ) ); };
	if ( $is['refuse'] && preg_match( '/^' . strtok( $is['refuse'], ':' ) . '$/', $do ) && preg_match( '/-' . substr( strrchr( $is['refuse'], ':' ), 1 ) . '$/', $id ) ) { return $say( 502, array( 'error' => 'tidycal', 'status' => 500 ) ); }
	$had = isset( $all[ $id ] ); if ( ! $had && 'prepare' !== $do ) { return $say( 404, array( 'error' => 'not_found' ) ); }
	$p = $all[ $id ] ?? array( 'state' => 'private', 'bookings' => 0 );
	if ( 'prepare' === $do ) { $p = array( 'title' => $b['title'], 'places' => $b['max_participants'], 'at' => $b['starts_at'] ) + $p; }
	if ( 'list' === $do ) { $p['state'] = 'listed'; } if ( 'withdraw' === $do ) { $p['state'] = 'withdrawn'; }
	$all[ $id ] = $p; fx_tidycal( $all );
	return $say( 200, array( 'booking_id' => crc32( $id ), 'booking_url' => 'https://book.example.test/' . $id, 'reused' => $had, 'state' => $p['state'], 'bookings' => $p['bookings'] ) + ( 'withdraw' === $do ? array() : array( 'class_slot' => 'right' === $is['times'], 'other_slots' => 'right' === $is['times'] ? 0 : 900 ) ) );
}, 10, 3 );
