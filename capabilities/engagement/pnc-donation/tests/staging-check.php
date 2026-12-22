<?php
/**
 * Staging check for the P&C Donation plans (issue #26, AC-N1 to AC-N6). Reads the plans from ProfilePress, the
 * Membership page over HTTP as a visitor sees it, the app's plan list (the index the app downloads), then places a
 * test-mode order of each plan for a test donor and records an offline test payment (no card, no real charge).
 *
 * Run on STAGING only, after the setup:  wp eval-file staging-check.php <pnc-donation.yaml>   (exit 1 on a fail)
 * Test data it leaves: user fx-test-pnc-donor with one active test subscription per plan (earlier runs' test
 * subscriptions are expired first, so every run starts the same).
 */

use ProfilePress\Core\Membership\Models\Customer\CustomerEntity;
use ProfilePress\Core\Membership\Models\Customer\CustomerFactory;
use ProfilePress\Core\Membership\Models\Order\OrderFactory;
use ProfilePress\Core\Membership\Models\Subscription\SubscriptionFactory;
use ProfilePress\Core\Membership\Repositories\PlanRepository;

require_once __DIR__ . '/../data/lib.php';

$cfg = wpcg_pnc_parse_config( (string) @file_get_contents( isset( $args[0] ) ? $args[0] : __DIR__ . '/../config/pnc-donation.yaml' ) );
if ( ! wpcg_pnc_host_allowed( home_url(), $cfg ) ) {
	WP_CLI::error( 'Refused: staging only. This site is ' . home_url() . '.' );
}
$fails = 0;
$total = 0;
$t0    = microtime( true );
$check = function ( $id, $ok, $note = '' ) use ( &$fails, &$total ) {
	$total++;
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $id . ( '' !== $note ? ": {$note}" : '' ) . "\n";
};
$get = function ( $url ) {
	$r = wp_remote_get( add_query_arg( 'nocache', microtime( true ), $url ), array( 'timeout' => 30, 'sslverify' => false, 'redirection' => 3 ) );
	return is_wp_error( $r ) ? array( 0, $r->get_error_message() ) : array( (int) wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_body( $r ) );
};

$ids   = (array) get_option( WPCG_PNC_OPTION, array() );
$all   = PlanRepository::init()->retrieveAll();
$plans = array();
foreach ( WPCG_PNC_KEYS as $key ) {
	$plans[ $key ] = ! empty( $ids[ $key ] ) ? ppress_get_plan( (int) $ids[ $key ] ) : null;
}
$m = $plans['monthly'];
$o = $plans['one_time'];

echo "-- plans in ProfilePress\n";
$check( 'AC-N1 plan "P&C Donation (monthly)" exists and is active', $m && $m->exists() && 'P&C Donation (monthly)' === $m->get_name() && $m->is_active(), $m ? "plan {$m->get_id()} status {$m->status}" : 'none' );
$check( 'AC-N1 it is a recurring subscription billed monthly', $m && $m->is_recurring() && 'monthly' === $m->get_billing_frequency() && 'renew_indefinitely' === $m->get_subscription_length(), $m ? "{$m->get_billing_frequency()} {$m->get_subscription_length()}" : '' );
$check( 'AC-N1 monthly amount from the config', $m && (float) $cfg['monthly_price'] === (float) $m->get_price(), $m ? $m->get_price() : '' );
$check( 'AC-N2 plan "P&C Donation (one-time)" exists and is active', $o && $o->exists() && 'P&C Donation (one-time)' === $o->get_name() && $o->is_active(), $o ? "plan {$o->get_id()} status {$o->status}" : 'none' );
$check( 'AC-N2 it is a single payment with no renewal', $o && ! $o->is_recurring() && $o->is_lifetime() && 'lifetime' === $o->get_billing_frequency(), $o ? $o->get_billing_frequency() : '' );
$check( 'AC-N2 one-time amount from the config', $o && (float) $cfg['one_time_price'] === (float) $o->get_price(), $o ? $o->get_price() : '' );
if ( ! $m || ! $o ) {
	printf( "FAILED %d of %d checks passed (run the setup first)\n", $total - $fails, $total );
	exit( 1 );
}

echo "-- set up from config, no duplicates, staging only\n";
$same = array();
foreach ( $all as $p ) {
	$same[ $p->get_name() ] = ( $same[ $p->get_name() ] ?? 0 ) + 1;
}
$check( 'AC-N6 one plan of each name after the setup ran twice (no duplicate)', 1 === ( $same['P&C Donation (monthly)'] ?? 0 ) && 1 === ( $same['P&C Donation (one-time)'] ?? 0 ), wp_json_encode( array_intersect_key( $same, array_flip( array( 'P&C Donation (monthly)', 'P&C Donation (one-time)' ) ) ) ) );
$page = get_page_by_path( $cfg['join_page_slug'] );
$check( 'AC-N6 one donation section on the Membership page', $page && 1 === substr_count( $page->post_content, WPCG_PNC_MARK_START ) && 1 === substr_count( $page->post_content, WPCG_PNC_MARK_END ) );
$check( 'AC-N6 the guard allows this staging host and refuses live WPCG', wpcg_pnc_host_allowed( home_url(), $cfg ) && ! wpcg_pnc_host_allowed( 'https://wentworthpointcommunitygroup.com.au', $cfg ) );

echo "-- on the site, beside the membership plans\n";
do_action( 'litespeed_purge_post', $page->ID );
list( $st, $html ) = $get( get_permalink( $page ) );
$check( 'AC-N3 Membership page loads', 200 === $st, "HTTP {$st} " . get_permalink( $page ) );
$check( 'AC-N3 the existing membership cards are still there', false !== strpos( $html, 'GENERAL MEMBER' ) && false !== strpos( $html, 'LOCAL BUSINESS' ) && false !== strpos( $html, '?plan=1' ) && false !== strpos( $html, '?plan=2' ) );
foreach ( array( 'monthly' => $m, 'one_time' => $o ) as $key => $plan ) {
	$price = wpcg_pnc_price_label( $plan->get_price() ) . $cfg[ "{$key}_heading_suffix" ];
	$url   = $plan->get_checkout_url();
	$check( "AC-N3 {$plan->get_name()}: card with its price ({$price})", false !== strpos( $html, '<strong>' . esc_html( $price ) . '</strong>' ) );
	$check( "AC-N3 {$plan->get_name()}: button to its checkout", (bool) preg_match( '#<a [^>]*href="' . preg_quote( esc_url( $url ), '#' ) . '"[^>]*class="[^"]*kb-button#', $html ) || (bool) preg_match( '#<a [^>]*class="[^"]*kb-button[^"]*"[^>]*href="' . preg_quote( esc_url( $url ), '#' ) . '"#', $html ), $url );
	list( $cst, $chtml ) = $get( $url );
	$shown = preg_match( '#ppress-checkout_order_summary__plan_name">\s*(.*?)\s*<span class="ppress-checkout_order_summary__plan_price">\(([^)]*)\)#s', (string) $chtml, $cm ) ? array( html_entity_decode( $cm[1] ), $cm[2] ) : array( '', '' );
	$check( "AC-N3 {$plan->get_name()}: the checkout link works and its order summary shows this plan and price", 200 === $cst && $plan->get_name() === $shown[0] && 0 === strpos( $shown[1], '$' . number_format( (float) $plan->get_price(), 2 ) ), "HTTP {$cst}, summary: {$shown[0]} ({$shown[1]})" );
}
// Same layout: each donation card is a Kadence column with the same wrapper and button classes as the existing cards.
preg_match_all( '#class="wp-block-kadence-column kadence-column(\d+_[0-9a-f]{6}-[0-9a-f]{2})"#', $html, $cols );
$mine = array( wpcg_pnc_uid( $page->ID, 'monthly-col' ), wpcg_pnc_uid( $page->ID, 'one_time-col' ) );
$check( 'AC-N3 same layout: the donation cards render as Kadence columns like the membership cards', ! array_diff( $mine, $cols[1] ) && count( $cols[1] ) >= 4, count( $cols[1] ) . ' columns' );
$css_ok = true;
foreach ( $mine as $uid ) {
	$css_ok = $css_ok && (bool) preg_match( '#\.kadence-column' . preg_quote( $uid, '#' ) . '[^{]*\{[^}]*border#', $html );
}
$check( 'AC-N3 same card style: Kadence wrote the border styles for the donation cards', $css_ok );

echo "-- in the app's Join list\n";
$rows = class_exists( 'FX_Agentic_WPCG_Index' ) ? FX_Agentic_WPCG_Index::plans() : array();
$by   = array_column( $rows, null, 'id' );
foreach ( array( 'monthly' => array( $m, 'month' ), 'one_time' => array( $o, '' ) ) as $key => list( $plan, $period ) ) {
	$r = $by[ (string) $plan->get_id() ] ?? null;
	$check( "AC-N4 {$plan->get_name()} in the app's plans with name, price label, period and checkout URL", $r && $plan->get_name() === html_entity_decode( $r['name'] ) && wpcg_pnc_price_label( $plan->get_price() ) === $r['price_label'] && $period === $r['period'] && $plan->get_checkout_url() === $r['checkout_url'], wp_json_encode( $r ) );
}
$check( 'AC-N4 the existing plans are still listed first', array( '1', '2' ) === array_slice( array_column( $rows, 'id' ), 0, 2 ), implode( ',', array_column( $rows, 'id' ) ) );
list( $ist, $ibody ) = $get( FX_Agentic_WPCG_Index::file_url() );
$index = json_decode( (string) $ibody, true );
$app   = array_column( (array) ( $index['records']['plans'] ?? array() ), null, 'id' );
$check( 'AC-N4 the index the app downloads lists both donation plans', 200 === $ist && isset( $app[ (string) $m->get_id() ], $app[ (string) $o->get_id() ] ) && 'month' === $app[ (string) $m->get_id() ]['period'], "HTTP {$ist}, plans " . implode( ',', array_keys( $app ) ) );

echo "-- a test-mode order of each plan\n";
$donor = get_user_by( 'login', 'fx-test-pnc-donor' );
if ( ! $donor ) {
	$donor = get_user_by( 'id', wp_insert_user( array( 'user_login' => 'fx-test-pnc-donor', 'user_email' => 'fx-test-pnc-donor@example.com', 'display_name' => 'P&C donor (test)', 'role' => 'subscriber', 'user_pass' => wp_generate_password( 32 ) ) ) );
}
$cust = CustomerFactory::fromUserId( $donor->ID );
if ( ! $cust->exists() ) {
	$c          = new CustomerEntity();
	$c->user_id = $donor->ID;
	$cust       = CustomerFactory::fromId( (int) $c->save() ); // fromUserId() would return its cached miss here.
}
$check( 'AC-N5 test donor is a ProfilePress customer', $cust->exists() && $cust->get_id() > 0 && (int) $donor->ID === $cust->get_user_id(), "customer {$cust->get_id()}, user {$donor->ID}" );
foreach ( $cust->get_subscriptions() as $old ) { // Test data from earlier runs.
	if ( in_array( (int) $old->get_plan_id(), array( $m->get_id(), $o->get_id() ), true ) && 'expired' !== $old->get_status() ) {
		$old->expire( false, false, true );
	}
}
wp_cache_flush(); // ProfilePress caches a customer's subscriptions for the request; drop the copy from before the expiry.
$check( 'AC-N5 test payments only on the staging host', wpcg_pnc_host_allowed( home_url(), $cfg ) );
foreach ( array( 'monthly' => $m, 'one_time' => $o ) as $key => $plan ) {
	$r = ppress_subscribe_user_to_plan( $plan->get_id(), $cust->get_id(), array( 'amount' => $plan->get_price(), 'order_status' => 'pending', 'payment_method' => $cfg['test_payment_method'] ) );
	$order = OrderFactory::fromId( is_array( $r ) && isset( $r['order_id'] ) ? $r['order_id'] : 0 );
	$check( "AC-N5 {$plan->get_name()}: pending order, offline method, plan price", ! is_wp_error( $r ) && $order->exists() && $order->is_pending() && 'bank_transfer' === $order->payment_method && (float) $plan->get_price() === (float) $order->get_total(), is_wp_error( $r ) ? $r->get_error_message() : "order {$order->get_id()} {$order->status} {$order->payment_method} {$order->total}" );
	if ( is_wp_error( $r ) || ! $order->exists() ) {
		continue;
	}
	$order->complete_order( 'wpcg-test-pnc-' . $key . '-' . gmdate( 'YmdHis' ) );
	$sub = SubscriptionFactory::fromId( is_array( $r ) && isset( $r['subscription_id'] ) ? $r['subscription_id'] : $order->get_subscription_id() );
	$sub->activate_subscription();
	$sub   = SubscriptionFactory::fromId( $sub->get_id() );
	$order = OrderFactory::fromId( $order->get_id() );
	$check( "AC-N5 {$plan->get_name()}: order completed with a recorded test payment, no card", $order->is_completed() && 0 === strpos( (string) $order->get_transaction_id(), 'wpcg-test-pnc-' ) && 'bank_transfer' === $order->payment_method, "order {$order->get_id()} {$order->status} " . $order->get_transaction_id() );
	if ( 'monthly' === $key ) {
		$days = ( ppress_strtotime_utc( $sub->expiration_date ) - time() ) / DAY_IN_SECONDS;
		$check( 'AC-N5 monthly: active recurring subscription, renews in about a month', $sub->is_active() && $sub->is_recurring() && ! $sub->is_lifetime() && 'monthly' === $sub->billing_frequency && $days > 26 && $days < 32 && (float) $plan->get_price() === (float) $sub->get_recurring_amount(), "sub {$sub->get_id()} {$sub->get_status()} {$sub->billing_frequency}, renews {$sub->expiration_date}" );
	} else {
		$check( 'AC-N5 one-time: active, single payment, no renewal date', $sub->is_active() && ! $sub->is_recurring() && $sub->is_lifetime(), "sub {$sub->get_id()} {$sub->get_status()} {$sub->billing_frequency}, expiry '{$sub->expiration_date}'" );
	}
}

printf( "%s %d of %d checks passed in %.1fs\n", $fails ? 'FAILED' : 'ALL PASS', $total - $fails, $total, microtime( true ) - $t0 );
exit( $fails ? 1 : 0 );
