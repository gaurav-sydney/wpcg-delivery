<?php
/**
 * Staging check for the listing tiers journey and the on-page SEO score (F-34 AC-D18 to AC-D27, F-35 AC-D28 to AC-D30).
 * Drives every step through the REST routes (wpcg/v1) and abilities, as a manager, the listing's owner and a stranger,
 * then reads the page over HTTP as a visitor would. Each part runs alone first, then the whole journey.
 *
 * Run on STAGING only: wp eval-file staging-check.php <mock-client-package.json>   (last line: totals; exit 1 on a fail)
 * Leaves the mock listing as a premium page with an active test plan, for review.
 */

if ( false === strpos( home_url(), 'hostingersite.com' ) ) {
	WP_CLI::error( 'Staging only: this site is ' . home_url() );
}
$pkg   = json_decode( file_get_contents( $args[0] ), true );
$slug  = $pkg['business']['slug'];
$fails = 0;
$total = 0;
$t0    = microtime( true );
$check = function ( $id, $ok, $note = '' ) use ( &$fails, &$total ) {
	$total++;
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $id . ( '' !== $note ? ": {$note}" : '' ) . "\n";
};
$as    = function ( $user ) {
	wp_set_current_user( $user ? $user->ID : 0 );
};
$rest  = function ( $method, $path, $params = array() ) {
	$r = new WP_REST_Request( $method, '/wpcg/v1' . $path );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	$res = rest_do_request( $r );
	return array( $res->get_status(), $res->get_data() );
};
$page  = function ( $id ) {
	do_action( 'litespeed_purge_post', $id );
	$r = wp_remote_get( add_query_arg( 'nocache', microtime( true ), get_permalink( $id ) ), array( 'timeout' => 25, 'sslverify' => false ) );
	return is_wp_error( $r ) ? '' : wp_remote_retrieve_body( $r );
};
$biz_blocks = function ( $html ) {
	preg_match_all( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m );
	$n = wpcg_lt_seo_nodes( array_filter( array_map( function ( $j ) { return json_decode( $j, true ); }, $m[1] ) ) );
	return array_values( array_filter( $n, function ( $x ) { return (bool) array_intersect( wpcg_lt_seo_types( $x ), WPCG_LT_BUSINESS_TYPES ); } ) );
};
$dir_meta = function ( $id ) {
	$m = get_post_meta( $id );
	foreach ( array_keys( $m ) as $k ) {
		if ( 0 === strpos( $k, '_wpcg_' ) || '_featured' === $k || '_edit_lock' === $k ) {
			unset( $m[ $k ] );
		}
	}
	ksort( $m );
	return array( $m, get_post_field( 'post_content', $id ), get_post_field( 'post_title', $id ) );
};

$p       = get_page_by_path( $slug, OBJECT, 'at_biz_dir' );
$admin   = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
$owner   = $p ? get_user_by( 'id', $p->post_author ) : null;
$someone = get_user_by( 'login', 'fx-test-stranger' );
if ( ! $someone ) {
	$someone = get_user_by( 'id', wp_insert_user( array( 'user_login' => 'fx-test-stranger', 'user_email' => 'stranger@example.com', 'role' => 'subscriber', 'user_pass' => wp_generate_password( 32 ) ) ) );
}
$check( 'T-0 mock listing and owner exist', $p && $owner && 'publish' === $p->post_status );
if ( ! $p ) {
	exit( 1 );
}
$id = $p->ID;

// Reset to basic so every run starts the same (test data only).
$as( $admin );
$cust = \ProfilePress\Core\Membership\Models\Customer\CustomerFactory::fromUserId( $owner->ID );
if ( $cust->exists() ) {
	foreach ( $cust->get_subscriptions() as $old ) {
		if ( (int) $old->get_plan_id() === absint( get_option( 'wpcg_lt_premium_plan_id' ) ) && 'expired' !== $old->get_status() ) {
			$old->expire( false, false, true ); // Test data from earlier runs.
		}
	}
}
delete_post_meta( $id, WPCG_LT_META_SUB );
delete_post_meta( $id, WPCG_LT_META_LOG );
delete_post_meta( $id, WPCG_LT_META_SEO );
update_post_meta( $id, '_wpcg_premium', '0' );
wpcg_lt_write_featured( $id, false );

// --- Parts alone ---
echo "-- setup, surface and roles\n";
$plan_id = absint( get_option( 'wpcg_lt_premium_plan_id' ) );
$plan    = $plan_id ? ppress_get_plan( $plan_id ) : null;
$check( 'T-1 Premium Business Page plan set up', $plan && $plan->exists() && 'Premium Business Page' === $plan->name && 250.0 === (float) $plan->price, $plan ? "plan {$plan_id} {$plan->price} {$plan->billing_frequency}" : 'none' );
$names = array_map( function ( $a ) { return $a->get_name(); }, array_filter( wp_get_abilities(), function ( $a ) { return 0 === strpos( $a->get_name(), 'wpcg-listings/' ); } ) );
$check( 'T-2 nine operations registered as abilities (AC-D26)', 9 === count( $names ), implode( ', ', $names ) );
$mcp_ok = array_reduce( $names, function ( $c, $n ) { $m = wp_get_ability( $n )->get_meta(); return $c && ! empty( $m['mcp']['public'] ) && ! empty( $m['show_in_rest'] ); }, true );
$check( 'T-3 every ability is shown to REST and MCP', $mcp_ok );
$routes = array_filter( array_keys( rest_get_server()->get_routes() ), function ( $r ) { return 0 === strpos( $r, '/wpcg/v1/' ); } );
$check( 'T-4 REST routes under wpcg/v1', count( $routes ) >= 7, count( $routes ) . ' routes' );
$as( null );
list( $st ) = $rest( 'GET', "/listings/{$id}/tier" );
$check( 'T-5 anonymous cannot read a tier (AC-D25)', in_array( $st, array( 401, 403 ), true ), "HTTP {$st}" );
$as( $someone );
list( $st ) = $rest( 'POST', "/listings/{$id}/tier/premium/request" );
$check( 'T-6 another user cannot request premium for this listing', 403 === $st, "HTTP {$st}" );
$as( $owner );
list( $st ) = $rest( 'GET', "/listings/{$id}/tier" );
$check( 'T-7 owner can read its own tier', 200 === $st, "HTTP {$st}" );
list( $st ) = $rest( 'POST', "/listings/{$id}/tier/featured", array( 'featured' => true ) );
$check( 'T-8 owner cannot set featured (manager only)', 403 === $st, "HTTP {$st}" );
list( $st ) = $rest( 'POST', "/listings/{$id}/tier/premium/payment" );
$check( 'T-9 owner cannot record a payment', 403 === $st, "HTTP {$st}" );

echo "-- premium details and the basic page\n";
$as( $owner );
list( $st, $d ) = $rest( 'POST', "/listings/{$id}/premium-details", $pkg['premium_details'] );
$check( 'T-10 owner sets premium details through REST', 200 === $st && count( $d['updated'] ) >= 6, "HTTP {$st} " . ( isset( $d['updated'] ) ? implode( ',', $d['updated'] ) : '' ) );
$html = $page( $id );
$check( 'T-11 with details but no plan the page stays the directory layout', '' !== $html && false === strpos( $html, 'id="wpcg-premium"' ) );
$as( $admin );
list( $st, $seo ) = $rest( 'POST', "/listings/{$id}/seo-score" );
$basic = isset( $seo['scores']['basic']['score'] ) ? $seo['scores']['basic']['score'] : -1;
$check( 'T-12 basic page scored and saved (AC-D28, AC-D29)', 200 === $st && $basic >= 0, "basic {$basic}/100" );

echo "-- featured alone\n";
$before = $dir_meta( $id );
list( $st, $t ) = $rest( 'POST', "/listings/{$id}/tier/featured", array( 'featured' => true ) );
$check( 'T-13 featured on: state featured, premium off (AC-D19)', 200 === $st && 'featured' === $t['state'] && true === $t['featured'] && false === $t['premium'], "HTTP {$st} " . ( $t['state'] ?? wp_json_encode( $t ) ) );
$check( 'T-14 featured changed no other listing field', $dir_meta( $id ) === $before );
$dr = rest_do_request( new WP_REST_Request( 'GET', '/directorist/v2/listings/' . $id ) )->get_data();
$check( 'T-14b the directory\'s own API shows the listing as featured', is_array( $dr ) && ! empty( $dr['featured'] ), is_array( $dr ) && array_key_exists( 'featured', $dr ) ? 'featured=' . wp_json_encode( $dr['featured'] ) : 'no featured field' );
$html = $page( $id );
$check( 'T-15 featured page keeps the directory layout', false === strpos( $html, 'id="wpcg-premium"' ) );
list( , $seo ) = $rest( 'POST', "/listings/{$id}/seo-score" );
$featured_score = isset( $seo['scores']['featured']['score'] ) ? $seo['scores']['featured']['score'] : -1;

echo "-- premium request, payment, page\n";
$as( $owner );
list( $st, $t ) = $rest( 'POST', "/listings/{$id}/tier/premium/request" );
$sid = isset( $t['subscription']['id'] ) ? $t['subscription']['id'] : 0;
$check( 'T-16 owner requests premium: pending order on the plan (AC-D20)', 200 === $st && 'premium_pending' === $t['state'] && $sid && $plan_id === $t['subscription']['plan_id'], "HTTP {$st} " . ( $t['state'] ?? wp_json_encode( $t ) ) );
$order = $sid ? \ProfilePress\Core\Membership\Models\Order\OrderFactory::fromId( $t['subscription']['order_id'] ) : null;
$check( 'T-17 order is pending, offline test method, plan price', $order && $order->is_pending() && 'bank_transfer' === $order->payment_method && 250.0 === (float) $order->get_total(), $order ? "{$order->status} {$order->payment_method} {$order->total}" : '' );
list( $st, $t2 ) = $rest( 'POST', "/listings/{$id}/tier/premium/request" );
$check( 'T-18 asking again returns the same pending order', 200 === $st && isset( $t2['subscription']['id'] ) && $sid === $t2['subscription']['id'] );
$check( 'T-19 pending keeps the featured layout', 'featured' === $t2['layout'] && false === strpos( $page( $id ), 'id="wpcg-premium"' ) );
$as( $admin );
$before = $dir_meta( $id );
$ab     = wp_get_ability( 'wpcg-listings/premium-record-payment' )->execute( array( 'id' => $id, 'reference' => 'stagingcheck' ) );
$check( 'T-20 payment recorded through the ability: premium active (AC-D21, AC-D26)', is_array( $ab ) && 'premium_active' === $ab['state'] && true === $ab['premium'], is_wp_error( $ab ) ? $ab->get_error_message() : ( $ab['state'] ?? '' ) );
$check( 'T-21 featured kept when premium starts (AC-D22)', is_array( $ab ) && true === $ab['featured'] );
$check( 'T-22 no listing field edited by the upgrade', $dir_meta( $id ) === $before );
$order = \ProfilePress\Core\Membership\Models\Order\OrderFactory::fromId( $order ? $order->get_id() : 0 );
$check( 'T-23 order completed with a test reference, no card', $order->is_completed() && 0 === strpos( (string) $order->get_transaction_id(), 'wpcg-test-' ), (string) $order->get_transaction_id() );
$html  = $page( $id );
$biz   = $biz_blocks( $html );
$check( 'T-24 page opens as the premium page with the business name as h1 (AC-D9)', false !== strpos( $html, 'id="wpcg-premium"' ) && preg_match( '#<h1[^>]*>\s*' . preg_quote( esc_html( $p->post_title ), '#' ) . '#', $html ) );
$check( 'T-25 one business JSON-LD block, phone +61 (AC-D11)', 1 === count( $biz ) && '+61491570156' === ( $biz[0]['telephone'] ?? '' ), count( $biz ) . ' block(s) ' . ( $biz[0]['telephone'] ?? '' ) );
$check( 'T-26 FAQPage in the page', false !== strpos( $html, '"FAQPage"' ) );
list( $st, $seo ) = $rest( 'POST', "/listings/{$id}/seo-score" );
$prem = isset( $seo['scores']['premium']['score'] ) ? $seo['scores']['premium']['score'] : -1;
$check( 'T-27 premium page scores higher than the basic and featured pages (AC-D30)', $prem > $basic && $prem > $featured_score, "basic {$basic}, featured {$featured_score}, premium {$prem}" );
$check( 'T-27b premium title fits search results (65 characters or fewer)', ! empty( $seo['scores']['premium']['checks']['title']['pass'] ), $seo['scores']['premium']['checks']['title']['note'] ?? '' );
$failed_checks = isset( $seo['scores']['premium']['checks'] ) ? array_keys( array_filter( $seo['scores']['premium']['checks'], function ( $c ) { return ! $c['pass']; } ) ) : array();
echo '     premium checks not passed: ' . ( $failed_checks ? implode( ', ', $failed_checks ) : 'none' ) . "\n";
list( $st, $rep ) = $rest( 'GET', '/listings/seo-report' );
$row = array_values( array_filter( (array) $rep, function ( $r ) use ( $id ) { return $id === $r['listing_id']; } ) );
$check( 'T-28 report shows basic and premium for the listing (AC-D29)', 200 === $st && $row && null !== $row[0]['basic'] && null !== $row[0]['premium'] );

echo "-- independence, abilities = REST\n";
list( , $t ) = $rest( 'POST', "/listings/{$id}/tier/featured", array( 'featured' => false ) );
$check( 'T-29 featured off leaves premium on (AC-D22)', 'premium_active' === $t['state'] && false === $t['featured'] && true === $t['premium'] );
list( , $t ) = $rest( 'POST', "/listings/{$id}/tier/featured", array( 'featured' => true ) );
list( , $rt ) = $rest( 'GET', "/listings/{$id}/tier" );
$at = wp_get_ability( 'wpcg-listings/tier-get' )->execute( array( 'id' => $id ) );
$check( 'T-30 ability and REST give the same tier (AC-D26)', $rt === $at );
list( $st ) = $rest( 'POST', "/listings/{$id}/tier/premium/request" );
$check( 'T-31 request while premium is active is refused', 409 === $st, "HTTP {$st}" );

echo "-- expiry reverts, details kept\n";
$sub = wpcg_lt_subscription( $id );
$sub->expire(); // The membership plugin's own expiry, as its daily check does.
list( , $t ) = $rest( 'GET', "/listings/{$id}/tier" );
$check( 'T-32 expiry: premium off, back to the featured layout (AC-D23)', 'expired' === $t['state'] && 'featured' === $t['layout'] && false === $t['premium'] );
$check( 'T-33 premium details kept for a renewal (D-D16)', '' !== (string) get_post_meta( $id, '_wpcg_premium_copy', true ) && 'approved' === get_post_meta( $id, '_wpcg_premium_copy_status', true ) );
$check( 'T-34 expired page is not the premium page', false === strpos( $page( $id ), 'id="wpcg-premium"' ) );

echo "-- renew, then cancel\n";
$as( $owner );
list( $st, $t ) = $rest( 'POST', "/listings/{$id}/tier/premium/request" );
$check( 'T-35 request after expiry: new pending order', 200 === $st && 'premium_pending' === $t['state'] && $t['subscription']['id'] !== $sid );
$as( $admin );
list( , $t ) = $rest( 'POST', "/listings/{$id}/tier/premium/payment", array( 'reference' => 'renewal' ) );
$check( 'T-36 renewal paid: premium page back', 'premium_active' === $t['state'] && false !== strpos( $page( $id ), 'id="wpcg-premium"' ) );
list( $st, $t ) = $rest( 'POST', "/listings/{$id}/tier/premium/cancel" );
$check( 'T-37 cancel through REST: won\'t renew, premium stays for the paid year (AC-D23)', 200 === $st && 'premium_ending' === $t['state'] && true === $t['premium'] && 'cancelled' === $t['subscription']['status'] && false !== strpos( $page( $id ), 'id="wpcg-premium"' ), "HTTP {$st} " . ( $t['state'] ?? '' ) );
wpcg_lt_subscription( $id )->expire( false, false, true ); // The paid year ends.
list( , $t ) = $rest( 'GET', "/listings/{$id}/tier" );
$check( 'T-37b when the paid year ends the page reverts', 'expired' === $t['state'] && false === $t['premium'] && false === strpos( $page( $id ), 'id="wpcg-premium"' ), $t['state'] );

echo "-- change log\n";
$log    = get_post_meta( $id, WPCG_LT_META_LOG, true );
$events = array_column( (array) $log, 'event' );
$check( 'T-38 every change logged with who and when (AC-D24)', array( 'feature_on', 'premium_request', 'subscription_activated', 'feature_off', 'feature_on', 'subscription_expired', 'premium_request', 'subscription_activated', 'subscription_cancelled', 'subscription_expired' ) === $events && count( array_filter( (array) $log, 'wpcg_lt_log_entry_ok' ) ) === count( $events ), implode( ' > ', $events ) );

// Leave the listing as a premium page for review.
$as( $owner );
$rest( 'POST', "/listings/{$id}/tier/premium/request" );
$as( $admin );
list( , $t ) = $rest( 'POST', "/listings/{$id}/tier/premium/payment", array( 'reference' => 'review' ) );
$rest( 'POST', "/listings/{$id}/seo-score" );
echo "-- left for review: {$t['state']}, " . get_permalink( $id ) . "\n";
printf( "%s %d of %d checks passed in %.1fs\n", $fails ? 'FAILED' : 'ALL PASS', $total - $fails, $total, microtime( true ) - $t0 );
exit( $fails ? 1 : 0 );
