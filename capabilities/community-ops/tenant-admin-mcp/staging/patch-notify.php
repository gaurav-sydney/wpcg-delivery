<?php
/**
 * Adds the wpcg_notice_for_app filter to wpcg-app notify.php (PR 2/8 code), so a tenant can limit its phones' alert
 * kinds (R-N2, AC-N2). The return value is unchanged unless a filter changes it. Idempotent. Staging only (deploy.sh).
 *   php patch-notify.php /path/to/notify.php            add the filter
 *   php patch-notify.php /path/to/notify.php --revert   take it out again, giving back the file byte for byte
 */
$f    = $argv[1];
$src  = file_get_contents( $f );
$from = "function wpcg_notice_for_app( array \$row, \$app ) {\n";
$to   = "function wpcg_notice_for_app( array \$row, \$app ) {\n\treturn (bool) apply_filters( 'wpcg_notice_for_app', wpcg_notice_for_app_brand( \$row, \$app ), \$row, \$app, wpcg_notice_app_brand( \$app ) );\n}\n\n/** The brand rule: every row in a WPCG app, only the brand's items in a brand app. */\nfunction wpcg_notice_for_app_brand( array \$row, \$app ) {\n";
if ( in_array( '--revert', $argv, true ) ) {
	if ( false === strpos( $src, $to ) ) {
		echo "notify.php: no filter to take out\n";
		exit( 0 );
	}
	file_put_contents( $f, str_replace( $to, $from, $src ) );
	echo "notify.php: wpcg_notice_for_app filter taken out\n";
	exit( 0 );
}
if ( false !== strpos( $src, "apply_filters( 'wpcg_notice_for_app'" ) ) {
	exit( 0 );
}
if ( false === strpos( $src, $from ) ) {
	fwrite( STDERR, "notify.php has changed: wpcg_notice_for_app not found as expected\n" );
	exit( 1 );
}
file_put_contents( $f, str_replace( $from, $to, $src ) );
echo "notify.php: wpcg_notice_for_app filter added\n";
