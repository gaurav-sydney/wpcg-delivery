<?php
// Runs the P&C site's pure parts (wordpress/mu-plugins/wpcg-app/pnc-site.php) outside WordPress.
// php evals/pnc-site.php <json input> prints the answers as JSON. See pnc-site.test.ts.
define( 'ABSPATH', __DIR__ );
function add_action() {}
function did_action() { return 0; }
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/pnc-site.php';
$in  = json_decode( $argv[1], true );
$out = array( 'sections' => array(), 'words' => array() );
foreach ( $in['sections'] as $s ) {
	$out['sections'][] = wpcg_pnc_site_section( $s[0], $s[1], $s[2] );
}
foreach ( $in['words'] as $w ) {
	$out['words'][] = isset( $w[3] ) ? wpcg_pnc_site_words( $w[0], $w[1], 'https://wpcg.example/', $w[2], $w[3] ) : wpcg_pnc_site_words( $w[0], $w[1], 'https://wpcg.example/', $w[2] );
}
$out['share'] = isset( $in['share'] ) ? wpcg_pnc_site_share_tags( $in['share'] ) : null;
$out['robots'] = isset( $in['robots'] ) ? wpcg_pnc_site_robots( $in['robots'] ) : null;
$out['hero'] = isset( $in['hero'] ) ? array( 'file' => WPCG_PNC_SITE_HERO_FILE, 'pick' => wpcg_pnc_site_hero_pick( $in['hero'][0], $in['hero'][1], $in['hero'][2] ) ) : null;
$out['app_path'] = isset( $in['app_path'] ) ? array_map( 'wpcg_pnc_app_path', $in['app_path'] ) : null;
$out['redirect'] = isset( $in['redirect'] ) ? array_map( static function ( $r ) { return wpcg_pnc_preview_app_redirect( $r[0], $r[1], $r[2] ); }, $in['redirect'] ) : null;
echo json_encode( $out );
