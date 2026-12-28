<?php
// What a phone gets over some days, on a made-up site: php evals/alerts-told.php <json> prints it. See alerts-told.test.ts.
// Only what every version of the alerts has to have is used: the 15-minute job (by its hook), the phones' table and the push sender's
// name. What the site and WordPress give is made up here; nothing is sent. Tables are SQLite in memory. The clock is ours: "new
// DateTimeImmutable( 'now'" reads it, changed while the file is read and in no file.
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
$in   = json_decode( $argv[1], true );
$site = (object) array( 'now' => $in['from'], 'posts' => array(), 'options' => array(), 'job' => null, 'told' => array(), 'pnc' => array_map( 'strval', $in['pnc'] ?? array() ), 'closed' => ! empty( $in['alerts_closed'] ) );

class Site_Now extends DateTimeImmutable { public function __construct( $w, $z ) { parent::__construct( $GLOBALS['site']->now, $z ); } }
class Site_DB {
	public $prefix = 'wp_';
	private $db;
	public function __construct() { $this->db = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC ) ); }
	public function get_charset_collate() { return ''; }
	public function prepare( $q, ...$a ) {
		$a = is_array( $a[0] ?? null ) ? $a[0] : $a;
		return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$a ) { $v = array_shift( $a ); return '%d' === $m[0] ? (int) $v : $this->db->quote( (string) $v ); }, $q );
	}
	/** MySQL's words in SQLite's. A query it can't run stops the test, so nothing passes by silence. */
	private function ask( $q ) {
		$q = str_replace( 'INSERT IGNORE', 'INSERT OR IGNORE', $q );
		if ( preg_match( '/^\s*CREATE TABLE/', $q ) ) {
			$q = preg_replace( array( '/^\s*KEY .*$/m', '/PRIMARY KEY \(\w+\),?/', '/UNIQUE KEY \w+ (\([^)]*\))/', '/\b(\w+) (?:big)?int\(\d+\) NOT NULL AUTO_INCREMENT/', '/,\s*\)\s*$/' ), array( '', '', 'UNIQUE $1', '$1 INTEGER PRIMARY KEY AUTOINCREMENT', ')' ), $q );
		}
		$q = preg_replace( "/SHOW TABLES LIKE ('[^']+')/", "SELECT name FROM sqlite_master WHERE name = $1", $q );
		return $this->db->query( $q );
	}
	public function query( $q ) { return $this->ask( $q )->rowCount(); }
	public function get_results( $q ) { return $this->ask( $q )->fetchAll(); }
	public function get_row( $q ) { return $this->ask( $q )->fetch() ?: null; }
	public function get_col( $q ) { return array_map( 'current', $this->get_results( $q ) ); }
	public function get_var( $q ) { return $this->get_col( $q )[0] ?? null; }
	private function pairs( $a, $by ) { return implode( $by, array_map( fn( $k, $v ) => $k . ' = ' . ( null === $v ? 'NULL' : $this->db->quote( (string) $v ) ), array_keys( $a ), $a ) ); }
	public function insert( $t, $a ) { return $this->ask( "INSERT INTO {$t} (" . implode( ',', array_keys( $a ) ) . ') VALUES (' . implode( ',', array_map( fn( $v ) => $this->db->quote( (string) $v ), $a ) ) . ')' )->rowCount(); }
	public function update( $t, $a, $w ) { return $this->ask( "UPDATE {$t} SET " . $this->pairs( $a, ', ' ) . ' WHERE ' . $this->pairs( $w, ' AND ' ) )->rowCount(); }
	public function delete( $t, $w ) { return $this->ask( "DELETE FROM {$t} WHERE " . $this->pairs( $w, ' AND ' ) )->rowCount(); }
}
$wpdb = new Site_DB();

// WordPress and the site, as far as alerts read them.
function add_action( $hook, $do ) { if ( 'wpcg_app_notices_tick' === $hook ) { $GLOBALS['site']->job = $do; } }
function apply_filters( $n, $v ) { return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['site']->options[ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['site']->options[ $k ] = $v; return true; }
function add_option( $k, $v ) { return update_option( $k, $v ); }
function get_transient() { return false; }
function set_transient() {}
function delete_transient() {}
function current_time( $how ) { return $GLOBALS['site']->now; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_json_encode( $v, $o = 0 ) { return json_encode( $v, $o ); }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function post_type_exists() { return true; }
function taxonomy_exists() { return false; }
function term_exists() { return false; }
function wp_get_post_terms() { return array(); }
function the( $p ) { return $GLOBALS['site']->posts[ is_object( $p ) ? $p->ID : (int) $p ] ?? null; }
function get_posts( $a ) { return array_keys( array_filter( $GLOBALS['site']->posts, fn( $p ) => $p->post_type === $a['post_type'] ) ); }
function get_post( $p ) { return the( $p ); }
function get_post_type( $p ) { return the( $p )->post_type; }
function get_the_title( $p ) { return the( $p )->title; }
function get_permalink( $p ) { return 'https://site.example/' . the( $p )->ID; }
function get_the_excerpt( $p ) { return ''; }
function get_post_meta( $p, $k ) { return the( $p )->meta[ $k ] ?? ''; }
function update_post_meta( $p, $k, $v ) { the( $p )->meta[ $k ] = $v; return true; }
function get_post_time( $f, $gmt, $p ) { return strtotime( the( $p )->since ); }
function wpcg_app_home_text( $t ) { return trim( (string) $t ); }
function wpcg_app_instances() { return array( 'wpcg' => array( 'brand' => 'wpcg', 'host' => '', 'path' => '/app/' ), 'pnc' => array( 'brand' => 'pnc', 'host' => 'pnc.site.example', 'path' => '/app/' ) ); }
function wpcg_brands() { return array( 'pnc' => array( 'owned' => 'site_pnc_owned' ) ); }
function site_pnc_owned() { return array( 'ids' => $GLOBALS['site']->pnc ); }
function wpcg_appr_door( $door ) { return ! $GLOBALS['site']->closed; }
function wpcg_push_new_keys() { return array( 'private' => 'x', 'public' => 'x' ); }
function wpcg_push_send( $phone, $payload ) { $m = json_decode( $payload, true ); $GLOBALS['site']->told[ $phone['endpoint_hash'] ][] = array( 'at' => $GLOBALS['site']->now, 'title' => $m['title'], 'body' => $m['body'] ); return 201; }

date_default_timezone_set( 'Australia/Sydney' );
function site_reads( $file, $only = null ) {
	$code = str_replace( "new DateTimeImmutable( 'now'", "new Site_Now( 'now'", str_replace( '__DIR__', var_export( dirname( $file ), true ), file_get_contents( $file ) ) );
	if ( $only ) { preg_match( '/^function ' . $only . '\(.*?^\}/ms', $code, $m ); $code = "<?php\n" . $m[0]; }
	eval( '?>' . $code );
}
site_reads( dirname( __DIR__ ) . '/wordpress/mu-plugins/wpcg-app/notify.php' );
// What the approvals do for a class they publish while alerts to everyone are closed: that function alone.
site_reads( dirname( __DIR__, 3 ) . '/approvals/wordpress/mu-plugins/wpcg-approvals/types.php', 'wpcg_appr_hush' );

( $site->job )();        // the first look only writes down what is there
foreach ( array( 'wpcg' => '', 'pnc' => ',app:pnc' ) as $app => $mark ) {
	$wpdb->insert( 'wp_wpcg_app_push', array( 'endpoint_hash' => $app, 'endpoint' => 'https://push.example/' . $app, 'p256dh' => 'x', 'auth' => 'x', 'alert_groups' => 'events,deals,businesses,news' . $mark, 'created_at' => $in['from'], 'seen_at' => $in['from'] ) );
}
$until = strtotime( $in['until'] );
for ( $t = strtotime( $in['from'] ); $t <= $until; $t += 900 ) {        // the job runs every 15 minutes, day and night
	$site->now = date( 'Y-m-d H:i:s', $t );
	foreach ( $in['saves'] as $s ) {
		if ( $s['at'] !== $site->now ) { continue; }
		$new = ! isset( $site->posts[ $s['id'] ] );
		$site->posts[ $s['id'] ] = (object) array( 'ID' => $s['id'], 'post_type' => $s['type'], 'title' => $s['title'], 'since' => $site->posts[ $s['id'] ]->since ?? $site->now, 'meta' => $s['meta'] + ( $site->posts[ $s['id'] ]->meta ?? array() ) );
		if ( $new && ! empty( $s['by_the_committee'] ) ) { wpcg_appr_hush( $s['id'] ); }
	}
	( $site->job )();
}
echo json_encode( (object) $site->told );
