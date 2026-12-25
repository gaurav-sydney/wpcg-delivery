<?php
/**
 * Private values that a settings file needs and this server doesn't have yet, by name, one line; nothing when all are there.
 * Before a deploy: wp eval-file missing.php <site>. After it, wp wpcg-appr config says the same.
 */
if ( ! function_exists( 'wpcg_appr_config_missing' ) ) {
	defined( 'WPCG_APPR_DIR' ) || define( 'WPCG_APPR_DIR', __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/' );
	require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/config.php';
}
echo implode( ' ', array_keys( wpcg_appr_config_missing( (array) json_decode( (string) file_get_contents( __DIR__ . '/' . basename( $args[0] ) . '.json' ), true ) ) ) );
