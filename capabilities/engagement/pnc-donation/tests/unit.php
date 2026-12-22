<?php
/**
 * Unit tests for the P&C Donation plans (issue #26). Plain PHP, no WordPress: php tests/unit.php (exit 1 on a fail).
 * Each test names the acceptance criterion it covers. The staging half is tests/staging-check.php.
 */

require_once __DIR__ . '/../data/lib.php';

$fails = 0;
$total = 0;
function t( $name, $ok, $note = '' ) {
	global $fails, $total;
	$total++;
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( '' !== $note ? ": {$note}" : '' ) . "\n";
}

$cfg_file = __DIR__ . '/../config/pnc-donation.yaml';
$cfg      = wpcg_pnc_parse_config( file_get_contents( $cfg_file ) );
$fixture  = file_get_contents( __DIR__ . '/fixtures/join-wpcg.html' );
$urls     = array( 'monthly' => 'https://darkorchid-swallow-433462.hostingersite.com/checkout-3/?plan=10', 'one_time' => 'https://darkorchid-swallow-433462.hostingersite.com/checkout-3/?plan=11' );

// --- AC-N1: the monthly plan is a recurring monthly subscription.
$m = wpcg_pnc_plan_spec( $cfg, 'monthly' );
t( 'AC-N1 monthly plan is named "P&C Donation (monthly)"', 'P&C Donation (monthly)' === $m['name'], $m['name'] );
t( 'AC-N1 monthly plan bills monthly (recurring)', 'monthly' === $m['billing_frequency'] && 'lifetime' !== $m['billing_frequency'] );
t( 'AC-N1 monthly plan is active and renews until cancelled', 'true' === $m['status'] && 'renew_indefinitely' === $m['subscription_length'] );
t( 'AC-N1 monthly amount from the config (D-N1 $10)', '10.00' === $m['price'], $m['price'] );
$bad = $cfg;
$bad['monthly_billing'] = '1_year';
t( 'AC-N1 a config that makes the monthly plan yearly is refused', in_array( 'monthly_billing must be monthly (a recurring monthly subscription)', wpcg_pnc_config_errors( $bad ), true ) );

// --- AC-N2: the one-time plan is a single payment, no renewal.
$o = wpcg_pnc_plan_spec( $cfg, 'one_time' );
t( 'AC-N2 one-time plan is named "P&C Donation (one-time)"', 'P&C Donation (one-time)' === $o['name'], $o['name'] );
t( 'AC-N2 one-time plan is a ProfilePress one-time purchase (billing lifetime, no renewal)', 'lifetime' === $o['billing_frequency'] );
t( 'AC-N2 one-time plan is active', 'true' === $o['status'] );
t( 'AC-N2 one-time amount from the config (D-N1 $25)', '25.00' === $o['price'], $o['price'] );
$bad = $cfg;
$bad['one_time_billing'] = 'monthly';
t( 'AC-N2 a config that makes the one-time plan recurring is refused', (bool) wpcg_pnc_config_errors( $bad ) );

// --- AC-N3: both cards on the Membership page, in the same layout as the existing cards, each with price and checkout.
$section = wpcg_pnc_section( $cfg, 1832, $urls );
$page    = wpcg_pnc_place_section( $fixture, $section );
t( 'AC-N3 the section is placed on the page', is_string( $page ) && false !== strpos( $page, WPCG_PNC_MARK_START ) );
$after_cards = strpos( $page, WPCG_PNC_MARK_START ) > strrpos( $page, '?plan=2' );
$row_close   = strpos( $page, '<!-- /wp:kadence/rowlayout -->', strrpos( $page, '?plan=2' ) );
t( 'AC-N3 placed right after the row of membership cards, inside the same column', $after_cards && $row_close < strpos( $page, WPCG_PNC_MARK_START ) && strpos( $page, '<!-- /wp:kadence/column -->', strpos( $page, WPCG_PNC_MARK_END ) ) < strpos( $page, '<!-- /wp:kadence/rowlayout -->', strpos( $page, WPCG_PNC_MARK_END ) ) );
t( 'AC-N3 each card has its price heading', false !== strpos( $section, '<strong>$10/month</strong>' ) && false !== strpos( $section, '<strong>$25 one-time</strong>' ) );
t( 'AC-N3 each card has a button to its own checkout link', false !== strpos( $section, '"link":"' . $urls['monthly'] . '"' ) && false !== strpos( $section, '"link":"' . $urls['one_time'] . '"' ) );
// Same layout: the same block sequence and card styling as an existing card.
$card_blocks = function ( $html ) {
	preg_match_all( '#<!-- (/?)wp:([a-z/-]+)#', $html, $mm );
	$seq = array();
	foreach ( $mm[2] as $i => $b ) {
		$seq[] = $mm[1][ $i ] . $b;
	}
	// A card may list a different number of points; compare the shape, one list item standing for any number.
	return preg_replace( '#(list-item /list-item ?)+#', 'list-item /list-item ', implode( ' ', $seq ) );
};
$start    = strpos( $fixture, '<!-- wp:kadence/column {"borderWidth":["","","",""],"borderRadius":[15,15,15,15]' );
$existing = substr( $fixture, $start, strpos( $fixture, '<!-- /wp:kadence/column -->', $start ) + 27 - $start );
$mine     = wpcg_pnc_card( $cfg, 'monthly', 1832, $urls['monthly'] );
t( 'AC-N3 a donation card uses the same blocks, in the same order, as the General Member card', $card_blocks( $existing ) === $card_blocks( $mine ), $card_blocks( $mine ) );
t( 'AC-N3 same card style (15px rounded corners, #ddd8cf 1px border)', false !== strpos( $mine, '"borderRadius":[15,15,15,15]' ) && false !== strpos( $mine, '"top":["#ddd8cf","",1]' ) );
t( 'AC-N3 same row style as the membership row (#f7f4ee, two equal columns)', false !== strpos( $section, '"colLayout":"equal","bgColor":"#f7f4ee"' ) );
$opens  = preg_match_all( '#<!-- wp:([a-z/-]+)[^>]*?(?<!/)-->#', $section );
$closes = preg_match_all( '#<!-- /wp:#', $section );
t( 'AC-N3 every block in the section is closed', $opens === $closes, "{$opens} opened, {$closes} closed" );
t( 'AC-N3 "P&C" and "->" are encoded as WordPress writes them', false !== strpos( $section, '<p>P&amp;C DONATION - MONTHLY</p>' ) && false !== strpos( $section, '"text":"Donate monthly -\\u003e"' ) );
t( 'AC-N3 the page outside the section is unchanged', wpcg_pnc_remove_section( $page ) === $fixture );

// --- AC-N4: the app reads plans from the page's ?plan=N links; both donation plans are among them, with price and period.
t( 'AC-N4 the app sees both donation plans after the existing ones', array( 1, 2, 10, 11 ) === wpcg_pnc_linked_plan_ids( $page ), implode( ',', wpcg_pnc_linked_plan_ids( $page ) ) );
t( 'AC-N4 price labels as the app shows them', '$10' === wpcg_pnc_price_label( $m['price'] ) && '$25' === wpcg_pnc_price_label( $o['price'] ) && '$12.50' === wpcg_pnc_price_label( '12.5' ) );
t( 'AC-N4 period: "month" for the monthly plan, none for the one-time payment (the index map)', 'month' === wpcg_pnc_period( 'monthly' ) && '' === wpcg_pnc_period( 'lifetime' ) );
$index_src = (string) @file_get_contents( __DIR__ . '/../../../agentic-web/community-assistant/plugin/fx-agentic-wpcg/includes/class-fx-agentic-wpcg-index.php' );
t( 'AC-N4 the app index still reads plans from the join-wpcg page links with the same period map', '' !== $index_src && false !== strpos( $index_src, "get_page_by_path('join-wpcg')" ) && false !== strpos( $index_src, "'monthly' => 'month'" ) && false !== strpos( $index_src, "'lifetime' => ''" ) && false !== strpos( $index_src, "preg_match_all('/[?&](?:amp;)?plan=(\\d+)/'" ) );

// --- AC-N5: test orders use the offline method only (no card, no real charge).
t( 'AC-N5 test orders use the offline method (no card)', 'bank_transfer' === $cfg['test_payment_method'] );

// --- AC-N6: made from config, no duplicates on a re-run, staging host only.
t( 'AC-N6 the config file is complete and valid', array() === wpcg_pnc_config_errors( $cfg ), implode( '; ', wpcg_pnc_config_errors( $cfg ) ) );
$twice = wpcg_pnc_place_section( $page, wpcg_pnc_section( $cfg, 1832, $urls ) );
t( 'AC-N6 placing the section twice leaves one copy (page unchanged)', $twice === $page && 1 === substr_count( $twice, WPCG_PNC_MARK_START ) );
t( 'AC-N6 the section is the same on every run (stable block ids)', wpcg_pnc_section( $cfg, 1832, $urls ) === $section );
$changed = $cfg;
$changed['monthly_price'] = '15';
$again = wpcg_pnc_place_section( $page, wpcg_pnc_section( $changed, 1832, $urls ) );
t( 'AC-N6 a changed amount replaces the card, still one copy', 1 === substr_count( $again, WPCG_PNC_MARK_START ) && false !== strpos( $again, '$15/month' ) && false === strpos( $again, '$10/month' ) );
$plans = array( 1 => 'Annual', 2 => 'Business', 10 => 'P&C Donation (monthly)', 11 => 'P&C Donation (one-time)' );
t( 'AC-N6 a re-run reuses the remembered plan', 10 === wpcg_pnc_pick_plan_id( 10, 'P&C Donation (monthly)', $plans ) );
t( 'AC-N6 a lost id finds the plan by name, not a new one', 11 === wpcg_pnc_pick_plan_id( 0, 'P&C Donation (one-time)', $plans ) && 11 === wpcg_pnc_pick_plan_id( 99, 'P&C Donation (one-time)', $plans ) );
t( 'AC-N6 only a plan never made is new', 0 === wpcg_pnc_pick_plan_id( 0, 'P&C Donation (weekly)', $plans ) );
t( 'AC-N6 runs on the staging host', wpcg_pnc_host_allowed( 'https://darkorchid-swallow-433462.hostingersite.com', $cfg ) );
foreach ( array( 'https://wentworthpointcommunitygroup.com.au', 'https://www.wentworthpointcommunitygroup.com.au/', 'https://plum-hamster-663776.hostingersite.com', 'https://darkorchid-swallow-433462.hostingersite.com.evil.example', 'http://localhost', '' ) as $h ) {
	t( "AC-N6 refuses host {$h}", ! wpcg_pnc_host_allowed( $h, $cfg ) );
}
$live = $cfg;
$live['staging_host'] = 'wentworthpointcommunitygroup.com.au';
t( 'AC-N6 refuses even if the config is edited to name the live site', ! wpcg_pnc_host_allowed( 'https://wentworthpointcommunitygroup.com.au', $live ) );
$prod = $cfg;
$prod['environment'] = 'production';
t( 'AC-N6 a config not marked staging is refused', in_array( 'environment must be staging', wpcg_pnc_config_errors( $prod ), true ) );
$readme = (string) @file_get_contents( __DIR__ . '/../README.md' );
t( 'AC-N6 the undo steps are written down', false !== strpos( $readme, '## Undo' ) && false !== strpos( $readme, 'undo-pnc-donation.php' ) && file_exists( __DIR__ . '/../data/undo-pnc-donation.php' ) );
t( 'AC-N6 undo removes exactly the section', wpcg_pnc_remove_section( $page ) === $fixture );

// --- AC-D4 (issue #35): the donation is the P&C's, so the setup takes it off WPCG's Membership page.
$with  = wpcg_pnc_place_section( $fixture, wpcg_pnc_section( $cfg, 1832, $urls ) ); // the page as #26 left it on staging
$after = function_exists( 'wpcg_pnc_join_page_after_setup' ) ? wpcg_pnc_join_page_after_setup( $with ) : $with;
t( 'AC-D4 after the setup the Membership page links only the membership plans (no donation plan)', array( 1, 2 ) === wpcg_pnc_linked_plan_ids( $after ), implode( ',', wpcg_pnc_linked_plan_ids( $after ) ) );
t( 'AC-D4 after the setup the Membership page has no donation card', false === strpos( $after, WPCG_PNC_MARK_START ) && false === stripos( $after, 'DONATION' ) );
t( 'AC-D4 the rest of the Membership page is unchanged', $after === $fixture );
t( 'AC-D4 a page that never had the row is left as it is', function_exists( 'wpcg_pnc_join_page_after_setup' ) && wpcg_pnc_join_page_after_setup( $fixture ) === $fixture );

printf( "%s %d of %d checks passed\n", $fails ? 'FAILED' : 'ALL PASS', $total - $fails, $total );
exit( $fails ? 1 : 0 );
