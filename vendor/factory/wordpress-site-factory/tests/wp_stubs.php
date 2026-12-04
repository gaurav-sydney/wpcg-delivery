<?php
/**
 * In-memory stand-ins for the WordPress functions the pipeline scripts call, so their logic (idempotency,
 * managed versus seeded) can be exercised without a WordPress. This is not evidence that they work on a site.
 *
 *   php wp_stubs.php <package.json>
 *
 * Applies twice, then verifies, then changes a seeded page body and a managed template and applies again.
 */
define( 'FX_NO_AUTORUN', true );
define( 'ABSPATH', sys_get_temp_dir() . '/fx-no-wordpress/' );
$GLOBALS['db'] = array( 'posts' => array(), 'meta' => array(), 'options' => array(), 'terms' => array(), 'termmeta' => array(), 'mods' => array(), 'next' => 1 );

class WP_Error {
	public $m;
	function __construct( $c = '', $m = '' ) { $this->m = $m; }
	function get_error_message() { return $this->m; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_json_encode( $x ) { return json_encode( $x ); }
function get_posts( $q ) {
	$out = array();
	foreach ( $GLOBALS['db']['posts'] as $id => $p ) {
		if ( $p->post_type === $q['post_type'] && ( $GLOBALS['db']['meta'][ $id ][ $q['meta_key'] ] ?? null ) === $q['meta_value'] ) { $out[] = $id; }
	}
	return $out;
}
function wp_insert_post( $a, $e = false ) {
	$id = $GLOBALS['db']['next']++;
	$GLOBALS['db']['posts'][ $id ] = (object) ( $a + array( 'ID' => $id, 'post_parent' => 0, 'post_name' => '', 'post_content' => '', 'post_status' => 'publish' ) );
	return $id;
}
function wp_update_post( $a ) { foreach ( $a as $k => $v ) { if ( 'ID' !== $k ) { $GLOBALS['db']['posts'][ $a['ID'] ]->$k = $v; } } return $a['ID']; }
function wp_delete_post( $id, $f = false ) { unset( $GLOBALS['db']['posts'][ $id ] ); }
function get_post( $id ) { return $GLOBALS['db']['posts'][ $id ]; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['db']['meta'][ $id ][ $k ] = $v; }
function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['db']['meta'][ $id ][ $k ] ?? ''; }
function get_option( $k, $d = false ) { return $GLOBALS['db']['options'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['db']['options'][ $k ] = $v; }
function get_theme_mod( $k, $d = false ) { return $GLOBALS['db']['mods'][ $k ] ?? $d; }
function set_theme_mod( $k, $v ) { $GLOBALS['db']['mods'][ $k ] = $v; }
function post_type_exists( $t ) { return 'not_registered' !== $t; }
function wp_get_nav_menu_object( $name ) { foreach ( $GLOBALS['db']['terms'] as $id => $n ) { if ( $n === $name ) { return (object) array( 'term_id' => $id ); } } return false; }
function wp_create_nav_menu( $name ) { $id = $GLOBALS['db']['next']++; $GLOBALS['db']['terms'][ $id ] = $name; return $id; }
function wp_get_nav_menu_items( $menu_id ) { return array_values( array_filter( $GLOBALS['db']['posts'], function ( $p ) use ( $menu_id ) { return 'nav_menu_item' === $p->post_type && $p->menu === (int) $menu_id; } ) ); }
function wp_update_nav_menu_item( $menu_id, $item, $a ) { $id = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_title' => $a['menu-item-title'] ) ); $GLOBALS['db']['posts'][ $id ]->menu = (int) $menu_id; return $id; }
function get_term_meta( $id, $k, $s = false ) { return $GLOBALS['db']['termmeta'][ $id ][ $k ] ?? ''; }
function update_term_meta( $id, $k, $v ) { $GLOBALS['db']['termmeta'][ $id ][ $k ] = $v; }
function term_exists( $n, $t ) { return array( 'term_id' => 1 ); }
function wp_set_post_terms( $id, $t, $x ) {}
function set_post_thumbnail( $id, $t ) { update_post_meta( $id, '_thumbnail_id', $t ); }
function wp_tempnam( $n ) { return tempnam( sys_get_temp_dir(), 'fx' ); }
function download_url( $u ) { return new WP_Error( 'fx', 'no network in the stub' ); }
function media_handle_sideload( $f, $p ) { @unlink( $f['tmp_name'] ); return wp_insert_post( array( 'post_type' => 'attachment', 'post_title' => $f['name'] ) ); }
foreach ( array( 'file', 'media', 'image' ) as $inc ) {
	@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
	file_put_contents( ABSPATH . "wp-admin/includes/$inc.php", "<?php\n" );
}

$wp   = dirname( __DIR__ ) . '/pipeline/wp';
$args = array( $argv[1] );
require $wp . '/apply-package.php';
require $wp . '/verify-package.php';

function fx_count() { return count( $GLOBALS['db']['posts'] ); }
echo "== dry-run\n";  fx_apply_main( array( $argv[1], 'dry-run' ) ); $after_dry = fx_count();
echo "== apply 1\n";  $f1 = fx_apply_main( $args ); $after_1 = fx_count();
echo "== apply 2\n";  $f2 = fx_apply_main( $args ); $after_2 = fx_count();
echo "== verify\n";   $fv = fx_verify_main( $args );

// A client edits a page body (seeded) and someone changes its template (managed).
$pkg  = json_decode( file_get_contents( $argv[1] ), true );
$page = null;
foreach ( $pkg['pages'] as $p ) { if ( $p['template'] ) { $page = $p; break; } }
$id = fx_find( $pkg['identity_meta_key'], $page['key'], 'page' );
wp_update_post( array( 'ID' => $id, 'post_content' => 'edited by the client' ) );
update_post_meta( $id, '_wp_page_template', 'changed-by-hand.php' );
echo "== apply 3\n";  fx_apply_main( $args );

echo json_encode( array(
	'dry_run_created'   => $after_dry,
	'fail_1'            => $f1,
	'fail_2'            => $f2,
	'fail_verify'       => $fv,
	'objects_after_1'   => $after_1,
	'objects_after_2'   => $after_2,
	'seeded_body_kept'  => 'edited by the client' === get_post( $id )->post_content,
	'managed_restored'  => get_post_meta( $id, '_wp_page_template', true ) === $page['template'],
) ) . "\n";
