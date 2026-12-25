<?php
/**
 * Unit checks with no WordPress: the approval rule (AC-R1..R4), who may send (R-S1) and the staging guard (AC-G1..G6).
 * Run: php experiments/approvals/tests/unit.php   (exit 0 = all pass)
 */

// Minimal stand-ins for the WordPress functions these files touch at load time.
define( 'ABSPATH', '/tmp/not-wordpress/' );
define( 'WPCG_APPR_DB', 'test' );
function add_filter() {}
function add_action() {}
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function apply_filters( $n, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://unit.example' . $p; }
function get_option( $k, $d = null ) {
	if ( 'fx_staging_guard_mail_to' === $k ) {
		return array( 'committee.test@example.org', 'Member.Test@example.net' );
	}
	if ( 'fx_staging_guard_http_to' === $k ) {
		return array( 'https://connector.example.test/webhook/staging-booking' );
	}
	return 'home' === $k ? 'https://darkorchid-swallow-433462.hostingersite.com' : $d;
}

define( 'WPCG_APPR_DIR', __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/' );
require WPCG_APPR_DIR . 'config.php';
require WPCG_APPR_DIR . 'approvers.php';
require WPCG_APPR_DIR . 'core.php';
require __DIR__ . '/../staging/fx-staging-guard.php';

$fail = 0;
function check( $id, $got, $want ) {
	global $fail;
	$ok = $got === $want;
	$fail += $ok ? 0 : 1;
	echo $ok ? "PASS {$id}\n" : "FAIL {$id}: got " . json_encode( $got ) . ', want ' . json_encode( $want ) . "\n";
}

// AC-R1 more than half of all committee members decides.
foreach ( array( 1 => 1, 2 => 2, 3 => 2, 4 => 3, 5 => 3, 6 => 4, 7 => 4 ) as $n => $need ) {
	check( "AC-R1 threshold n={$n}", wpcg_appr_need( 'more_than_half', 2, $n )[0], $need );
}
// AC-R2 approval and rejection are symmetric; AC-R3 below the line stays in review; AC-R4 no committee, no decision.
check( 'AC-R2 approve 3 of 5', wpcg_appr_outcome( 3, 0, 5, 'more_than_half', 2 ), 'approved' );
check( 'AC-R2 reject 3 of 5', wpcg_appr_outcome( 1, 3, 5, 'more_than_half', 2 ), 'rejected' );
check( 'AC-R3 2 of 4 is not more than half', wpcg_appr_outcome( 2, 2, 4, 'more_than_half', 2 ), 'review' );
check( 'AC-R3 single member decides alone', wpcg_appr_outcome( 1, 0, 1, 'more_than_half', 2 ), 'approved' );
check( 'AC-R4 empty committee', wpcg_appr_outcome( 5, 0, 0, 'more_than_half', 2 ), 'review' );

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

// Who may send a type (R-S1). An unknown 'who' opens nothing (#49).
check( 'R-S1 a paid member sends a member type', wpcg_appr_may_submit( 'members', false, true ), true );
check( 'R-S1 a committee member sends a member type without a plan', wpcg_appr_may_submit( 'members', true, false ), true );
check( 'R-S1 a signed-in stranger does not', wpcg_appr_may_submit( 'members', false, false ), false );
check( 'R-S1 only the committee raises a proposal', wpcg_appr_may_submit( 'committee', false, true ), false );
check( 'R-P1 any signed-in user sends a signed_in type', wpcg_appr_may_submit( 'signed_in', false, false ), true );
check( "#49 an unknown 'who' opens nothing, even for the committee", wpcg_appr_may_submit( 'friends', true, true ), false );

// AC-G6 staging calls one listed connector address, whole; anything else on that kind of host stays blocked.
check( 'AC-G6 the listed address is allowed', fx_staging_guard_http_allowed( 'https://connector.example.test/webhook/staging-booking' ), true );
check( 'AC-G6 another path on the same host is not', fx_staging_guard_http_allowed( 'https://connector.example.test/webhook/live-booking' ), false );
check( 'AC-G6 a longer path is not', fx_staging_guard_http_allowed( 'https://connector.example.test/webhook/staging-booking/x' ), false );
check( 'AC-G6 a query is not', fx_staging_guard_http_allowed( 'https://connector.example.test/webhook/staging-booking?a=1' ), false );
check( 'AC-G6 plain http is not', fx_staging_guard_http_allowed( 'http://connector.example.test/webhook/staging-booking' ), false );
check( 'AC-G6 any other address on an automation host stays blocked', fx_staging_guard_blocked_host( 'flows.n8n.cloud' ), true );

// AC-N4 a mail the host will never take is not tried again; a busy host's refusal is.
check( 'AC-N4 temporary domain is final', wpcg_appr_mail_refused_for_good( '550 Sending email from a temporary domain is not allowed. Connect your own domain to send email.' ), true );
check( 'AC-N4 too many mails is not final', wpcg_appr_mail_refused_for_good( '451 Rate limit exceeded, try again later' ), false );

require __DIR__ . '/offers.php';
require __DIR__ . '/config.php';

echo $fail ? "\n{$fail} failed\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
