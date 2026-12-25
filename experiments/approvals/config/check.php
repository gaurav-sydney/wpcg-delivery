<?php
/**
 * The settings files, checked (F-116, AC-C2 and AC-C3). Run: php experiments/approvals/config/check.php [a] [b]
 * Every file must hold every setting, each right. Then: what a and b (staging and live) say differently, and why. It fails
 * on a difference that the schema doesn't give a reason for. Going live is this list, and the private values on the server.
 */
define( 'ABSPATH', __DIR__ );
define( 'WPCG_APPR_DIR', __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/' );
require WPCG_APPR_DIR . 'config.php';
$files = array();
$bad   = 0;
foreach ( glob( __DIR__ . '/*.json' ) as $f ) {
	$name           = basename( $f, '.json' );
	$files[ $name ] = json_decode( (string) file_get_contents( $f ), true );
	$wrong          = is_array( $files[ $name ] ) ? wpcg_appr_config_problems( $files[ $name ] ) : array( 'is not JSON.' );
	echo $wrong ? "WRONG {$name}: " . implode( ' ', $wrong ) . "\n" : "ok {$name}: " . count( $files[ $name ] ) . " settings\n";
	$bad += count( $wrong );
}
list( $a, $b ) = array( $argv[1] ?? 'staging', $argv[2] ?? 'live' );
$say           = static function ( $v ) { return json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); };
echo "\n{$a} and {$b}, same code, " . count( array_uintersect_assoc( $files[ $a ], $files[ $b ], static function ( $x, $y ) { return $x === $y ? 0 : 1; } ) ) . " settings the same. What differs:\n";
foreach ( wpcg_appr_config_differs( $files[ $a ], $files[ $b ] ) as $name => $d ) {
	echo ( '' === $d['why'] ? 'NOT DECLARED ' : '- ' ) . "{$name}: {$say( $d['a'] )} / {$say( $d['b'] )}" . ( '' === $d['why'] ? "\n" : "\n    {$d['why']}\n" );
	$bad += '' === $d['why'] ? 1 : 0;
}
$need = array();
foreach ( $files[ $b ] as $v ) {
	foreach ( is_array( $v ) ? $v : array( $v ) as $x ) {
		if ( is_string( $x ) && '@' === ( $x[0] ?? '' ) ) {
			$need[ $x ] = true;
		}
	}
}
echo "\nPrivate values {$b} needs on its server: " . implode( ', ', array_keys( $need ) ) . "\n";
exit( $bad ? 1 : 0 );
