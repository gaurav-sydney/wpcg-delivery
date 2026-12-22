<?php
// Runs the brand apps' pure part (wordpress/mu-plugins/wpcg-app/brand-cut.php) outside WordPress, after the WPCG
// fence: php evals/brand-cut.php <site json> <partner json> <home json> <owned json> <brand home json or ""> [<brand plans json>]
// prints what the brand app's api/index would serve. See brands.test.ts.
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/filter.php';
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/brand-cut.php';
$read   = static function ( $f ) { return '' === $f ? null : json_decode( file_get_contents( $f ), true ); };
$served = json_decode( wpcg_app_served_json( $read( $argv[1] ), $read( $argv[2] ), $read( $argv[3] ) ), true );
$home   = $read( $argv[5] ?? '' );
if ( is_array( $home ) ) {
	$fence = wpcg_app_public_home( $home );
	$home  = array_intersect_key( $fence, $home );
}
$cut = wpcg_brand_cut( $served, $read( $argv[4] ), array( 'site' => 'Test P&C', 'contact' => array( 'title' => 'P&C', 'url' => 'https://school.example/pc' ), 'plans' => (array) $read( $argv[6] ?? '' ) ), $home );
echo wpcg_app_json( array( 'cut' => $cut, 'counts' => wpcg_brand_counts( json_decode( wpcg_app_json( $cut ), true ) ) ) );
