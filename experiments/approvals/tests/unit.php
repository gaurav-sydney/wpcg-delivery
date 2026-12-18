<?php
/**
 * Unit checks with no WordPress: the approval rule (AC-R1..R4) and the staging mail guard (AC-G1..G5).
 * Run: php experiments/approvals/tests/unit.php   (exit 0 = all pass)
 */

// Minimal stand-ins for the WordPress functions these files touch at load time.
define( 'ABSPATH', '/tmp/not-wordpress/' );
define( 'WPCG_APPR_DB', 'test' );
function add_filter() {}
function add_action() {}
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = null ) {
	if ( 'fx_staging_guard_mail_to' === $k ) {
		return array( 'committee.test@example.org', 'Member.Test@example.net' );
	}
	return 'home' === $k ? 'https://darkorchid-swallow-433462.hostingersite.com' : $d;
}

require __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/core.php';
require __DIR__ . '/../staging/fx-staging-guard.php';

$fail = 0;
function check( $id, $got, $want ) {
	global $fail;
	$ok = $got === $want;
	$fail += $ok ? 0 : 1;
	printf( "%s %s: got %s, want %s\n", $ok ? 'PASS' : 'FAIL', $id, var_export( $got, true ), var_export( $want, true ) );
}

// AC-R1 more than half of all committee members decides.
foreach ( array( 1 => 1, 2 => 2, 3 => 2, 4 => 3, 5 => 3, 6 => 4, 7 => 4 ) as $n => $need ) {
	check( "AC-R1 threshold n={$n}", wpcg_appr_threshold( $n ), $need );
}
// AC-R2 approval and rejection are symmetric; AC-R3 below the line stays in review; AC-R4 no committee, no decision.
check( 'AC-R2 approve 3 of 5', wpcg_appr_outcome( 3, 0, 5 ), 'approved' );
check( 'AC-R2 reject 3 of 5', wpcg_appr_outcome( 1, 3, 5 ), 'rejected' );
check( 'AC-R3 2 of 4 is not more than half', wpcg_appr_outcome( 2, 2, 4 ), 'review' );
check( 'AC-R3 single member decides alone', wpcg_appr_outcome( 1, 0, 1 ), 'approved' );
check( 'AC-R4 empty committee', wpcg_appr_outcome( 5, 0, 0 ), 'review' );

// Staging mail guard.
$mark = array( 'From: WPCG <wordpress@x>', 'X-WPCG-Approvals: 1' );
check( 'AC-G1 allowed address with marker', fx_staging_guard_mail_allowed( array( 'to' => 'committee.test@example.org', 'headers' => $mark ) ), true );
check( 'AC-G1 second allowed address, name form', fx_staging_guard_mail_allowed( array( 'to' => 'Member <MEMBER.test@example.net>', 'headers' => $mark ) ), true );
check( 'AC-G2 any other address is blocked', fx_staging_guard_mail_allowed( array( 'to' => 'someone@example.org', 'headers' => $mark ) ), false );
check( 'AC-G2 one bad address in a list blocks all', fx_staging_guard_mail_allowed( array( 'to' => array( 'committee.test@example.org', 'x@example.org' ), 'headers' => $mark ) ), false );
check( 'AC-G3 no marker is blocked', fx_staging_guard_mail_allowed( array( 'to' => 'committee.test@example.org', 'headers' => array() ) ), false );
check( 'AC-G4 Cc is blocked', fx_staging_guard_mail_allowed( array( 'to' => 'committee.test@example.org', 'headers' => array_merge( $mark, array( 'Cc: x@example.org' ) ) ) ), false );
check( 'AC-G4 Bcc in string headers is blocked', fx_staging_guard_mail_allowed( array( 'to' => 'committee.test@example.org', 'headers' => "X-WPCG-Approvals: 1\nBcc: committee.test@example.org" ) ), false );
check( 'AC-G5 empty recipient is blocked', fx_staging_guard_mail_allowed( array( 'to' => '', 'headers' => $mark ) ), false );

echo $fail ? "\n{$fail} failed\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
