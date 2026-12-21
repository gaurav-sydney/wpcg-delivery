<?php
/**
 * Unit checks for the listing tiers journey and the on-page SEO scorer, with no WordPress (F-34, F-35).
 * Written before the code. Run: php capabilities/directory/listing-tiers/tests/unit.php   (exit 0 = all pass)
 */

define( 'ABSPATH', '/tmp/not-wordpress/' );
$base = __DIR__ . '/../wordpress/plugins/wpcg-listing-tiers/includes/';
require $base . 'core.php';
require $base . 'seo.php';

$fail = 0;
function check( $id, $got, $want ) {
	global $fail;
	$ok    = $got === $want;
	$fail += $ok ? 0 : 1;
	printf( "%s %s%s\n", $ok ? 'PASS' : 'FAIL', $id, $ok ? '' : ': got ' . var_export( $got, true ) . ', want ' . var_export( $want, true ) );
}
function flags( $featured, $premium, $sub ) {
	return array( 'featured' => $featured, 'premium' => $premium, 'sub_status' => $sub );
}

// --- Journey state (AC-D18, AC-D23) ---
check( 'J-S1 basic', wpcg_lt_state( flags( false, false, null ) ), array( 'state' => 'basic', 'layout' => 'basic' ) );
check( 'J-S2 featured', wpcg_lt_state( flags( true, false, null ) ), array( 'state' => 'featured', 'layout' => 'featured' ) );
check( 'J-S3 premium pending keeps featured layout', wpcg_lt_state( flags( true, false, 'pending' ) ), array( 'state' => 'premium_pending', 'layout' => 'featured' ) );
check( 'J-S4 premium active', wpcg_lt_state( flags( false, true, 'active' ) ), array( 'state' => 'premium_active', 'layout' => 'premium' ) );
check( 'J-S5 expired reverts to basic', wpcg_lt_state( flags( false, false, 'expired' ) ), array( 'state' => 'expired', 'layout' => 'basic' ) );
check( 'J-S6 cancelled while featured reverts to featured', wpcg_lt_state( flags( true, false, 'cancelled' ) ), array( 'state' => 'expired', 'layout' => 'featured' ) );
check( 'J-S7 premium flag set by hand with no plan (F-33 demo) is reported apart', wpcg_lt_state( flags( false, true, null ) ), array( 'state' => 'premium_manual', 'layout' => 'premium' ) );
check( 'J-S9 cancelled but paid: premium until the year ends', wpcg_lt_state( flags( false, true, 'ending' ) ), array( 'state' => 'premium_ending', 'layout' => 'premium' ) );
check( 'J-S8 premium flag left on after the plan ended is not premium', wpcg_lt_state( flags( false, true, 'expired' ) ), array( 'state' => 'expired', 'layout' => 'basic' ) );

// --- Transitions (AC-D19 to AC-D23) ---
$r = wpcg_lt_apply( flags( false, false, null ), 'feature_on' );
check( 'J-T1 feature on touches featured only', $r, array( 'ok' => true, 'flags' => flags( true, false, null ), 'changed' => true ) );
$r = wpcg_lt_apply( flags( true, true, 'active' ), 'feature_off' );
check( 'J-T2 feature off leaves premium on (AC-D22)', $r['flags'], flags( false, true, 'active' ) );
$r = wpcg_lt_apply( flags( true, false, null ), 'premium_request' );
check( 'J-T3 premium request -> pending, featured kept', $r['flags'], flags( true, false, 'pending' ) );
$r = wpcg_lt_apply( flags( true, false, 'pending' ), 'premium_request' );
check( 'J-T4 repeat request is idempotent (AC-D20)', array( $r['ok'], $r['changed'] ), array( true, false ) );
$r = wpcg_lt_apply( flags( false, true, 'active' ), 'premium_request' );
check( 'J-T5 request while active refused', array( $r['ok'], $r['error'] ), array( false, 'already_premium' ) );
$r = wpcg_lt_apply( flags( true, false, 'pending' ), 'payment_recorded' );
check( 'J-T6 payment -> premium active, featured kept (AC-D21, AC-D22)', $r['flags'], flags( true, true, 'active' ) );
$r = wpcg_lt_apply( flags( false, false, null ), 'payment_recorded' );
check( 'J-T7 payment with nothing pending refused', array( $r['ok'], $r['error'] ), array( false, 'nothing_pending' ) );
$r = wpcg_lt_apply( flags( true, true, 'active' ), 'subscription_expired' );
check( 'J-T8 expiry -> premium off, featured kept (AC-D23)', $r['flags'], flags( true, false, 'expired' ) );
$r = wpcg_lt_apply( flags( false, true, 'active' ), 'subscription_cancelled' );
check( 'J-T9 cancel stops renewal; premium stays until the paid year ends (membership plugin rule)', $r['flags'], flags( false, true, 'ending' ) );
$r = wpcg_lt_apply( flags( false, true, 'ending' ), 'subscription_expired' );
check( 'J-T13 paid year ends after a cancel -> premium off', $r['flags'], flags( false, false, 'expired' ) );
$r = wpcg_lt_apply( flags( true, false, 'pending' ), 'subscription_cancelled' );
check( 'J-T14 cancel while unpaid -> no premium', $r['flags'], flags( true, false, 'cancelled' ) );
$r = wpcg_lt_apply( flags( false, true, 'ending' ), 'premium_request' );
check( 'J-T15 request while the paid year runs is refused', array( $r['ok'], $r['error'] ), array( false, 'already_premium' ) );
$r = wpcg_lt_apply( flags( false, false, 'expired' ), 'subscription_activated' );
check( 'J-T10 renewal brings premium back', $r['flags'], flags( false, true, 'active' ) );
$r = wpcg_lt_apply( flags( false, false, 'expired' ), 'premium_request' );
check( 'J-T11 request after expiry -> pending again', $r['flags'], flags( false, false, 'pending' ) );
$r = wpcg_lt_apply( flags( false, false, null ), 'fly_to_moon' );
check( 'J-T12 unknown event refused', array( $r['ok'], $r['error'] ), array( false, 'unknown_event' ) );

// --- Change log (AC-D24) ---
$log = wpcg_lt_log_append( array(), array( 'at' => '2026-12-21T00:00:00Z', 'event' => 'feature_on', 'from' => 'basic', 'to' => 'featured', 'by' => 'user:1' ), 2 );
$log = wpcg_lt_log_append( $log, array( 'at' => 't2', 'event' => 'premium_request', 'from' => 'featured', 'to' => 'premium_pending', 'by' => 'user:1' ), 2 );
$log = wpcg_lt_log_append( $log, array( 'at' => 't3', 'event' => 'payment_recorded', 'from' => 'premium_pending', 'to' => 'premium_active', 'by' => 'user:1' ), 2 );
check( 'J-L1 log keeps newest entries up to its limit', array( count( $log ), $log[0]['at'], $log[1]['to'] ), array( 2, 't2', 'premium_active' ) );
check( 'J-L2 log entry needs from, to, event, by, at', wpcg_lt_log_entry_ok( array( 'at' => 'x', 'event' => 'e', 'from' => 'a', 'to' => 'b' ) ), false );

// --- Test-only payments (AC-D27) ---
check( 'J-P1 staging host allowed', wpcg_lt_test_payments_allowed( 'https://darkorchid-swallow-433462.hostingersite.com' ), true );
check( 'J-P2 live host refused', wpcg_lt_test_payments_allowed( 'https://wentworthpointcommunitygroup.com.au' ), false );
check( 'J-P3 look-alike host refused', wpcg_lt_test_payments_allowed( 'https://darkorchid-swallow-433462.hostingersite.com.evil.example' ), false );

// --- On-page SEO score (AC-D28, AC-D30) ---
$basic   = file_get_contents( __DIR__ . '/fixtures/basic.html' );
$premium = file_get_contents( __DIR__ . '/fixtures/premium.html' );
$sb      = wpcg_lt_seo_score( $basic, array( 'host' => 'staging.example', 'sitewide_noindex' => true ) );
$sp      = wpcg_lt_seo_score( $premium, array( 'host' => 'staging.example', 'sitewide_noindex' => true ) );
$ids     = array( 'title', 'meta-description', 'one-h1', 'canonical', 'indexable', 'local-business', 'one-business-block', 'faq-page', 'breadcrumbs', 'word-count', 'image-alt', 'internal-links', 'contact-link', 'section-headings' );
check( 'S-1 every named check reported', array_keys( $sp['checks'] ), $ids );
check( 'S-2 weights add to 100', array_sum( array_column( $sp['checks'], 'weight' ) ), 100 );
check( 'S-3 premium fixture passes every check', $sp['score'], 100 );
check( 'S-4 basic fixture scores lower than premium (AC-D30)', $sb['score'] < $sp['score'], true );
check( 'S-5 basic: directory phone +161 fails LocalBusiness', $sb['checks']['local-business']['pass'], false );
check( 'S-6 basic: no FAQPage', $sb['checks']['faq-page']['pass'], false );
check( 'S-7 basic: thin content', $sb['checks']['word-count']['pass'], false );
check( 'S-8 site-wide noindex reported apart, not counted against the page', array( $sb['checks']['indexable']['pass'], $sb['sitewide_noindex'] ), array( true, true ) );
$own_noindex = str_replace( '</head>', '<meta name="robots" content="noindex, follow" /></head>', $premium );
$so          = wpcg_lt_seo_score( $own_noindex, array( 'host' => 'staging.example', 'sitewide_noindex' => false ) );
check( 'S-9 page-level noindex fails indexable', $so['checks']['indexable']['pass'], false );
$two_h1 = str_replace( '<h2 id="about">', '<h1>Another</h1><h2 id="about">', $premium );
check( 'S-10 two h1 fail one-h1', wpcg_lt_seo_score( $two_h1, array( 'host' => 'staging.example' ) )['checks']['one-h1']['pass'], false );
$no_alt = str_replace( 'alt="Wheel-thrown bowls drying on a shelf"', 'alt=""', $premium );
check( 'S-11 image without alt fails', wpcg_lt_seo_score( $no_alt, array( 'host' => 'staging.example' ) )['checks']['image-alt']['pass'], false );
check( 'S-12 empty page scores 0..20 and does not crash', wpcg_lt_seo_score( '', array( 'host' => 'staging.example' ) )['score'] <= 20, true );
check( 'S-13 deterministic', wpcg_lt_seo_score( $premium, array( 'host' => 'staging.example', 'sitewide_noindex' => true ) ), $sp );

echo $fail ? "FAILED: {$fail}\n" : "ALL PASS\n";
exit( $fail ? 1 : 0 );
