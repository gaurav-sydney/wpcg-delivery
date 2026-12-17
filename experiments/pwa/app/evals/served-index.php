<?php
// Runs the WordPress binding's privacy fence (wordpress/mu-plugins/wpcg-app/filter.php) outside WordPress:
// php evals/served-index.php <site index json> <partner index json or ""> [home json] prints what /app/api/index would serve.
require __DIR__ . '/../wordpress/mu-plugins/wpcg-app/filter.php';
$site    = json_decode( file_get_contents( $argv[1] ), true );
$partner = ( $argv[2] ?? '' ) !== '' ? json_decode( file_get_contents( $argv[2] ), true ) : null;
$home    = ( $argv[3] ?? '' ) !== '' ? json_decode( file_get_contents( $argv[3] ), true ) : null;
echo wpcg_app_served_json( $site, $partner, $home );
