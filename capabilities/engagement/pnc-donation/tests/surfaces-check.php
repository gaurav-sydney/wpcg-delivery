<?php
/**
 * Staging check for issue #35: the P&C Donation is on every P&C surface and on none of WPCG's (Gaurav, 22 Dec 2026:
 * "every P&C feature build goes to every P&C surface ... and stays out of WPCG's surfaces").
 * Reads what a visitor, an app or an assistant would get, over HTTP where there is one, else through the same code.
 *
 * Run on STAGING only, after the setup and an index build:
 *   wp eval-file surfaces-check.php <pnc-donation.yaml>        (exit 1 on a fail)
 */

require_once __DIR__ . '/../data/lib.php';

$cfg = wpcg_pnc_parse_config( (string) @file_get_contents( isset( $args[0] ) ? $args[0] : __DIR__ . '/../config/pnc-donation.yaml' ) );
if ( ! wpcg_pnc_host_allowed( home_url(), $cfg ) ) {
	WP_CLI::error( 'Refused: staging only. This site is ' . home_url() . '.' );
}
$fails = 0;
$total = 0;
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
$plans = array();
foreach ( WPCG_PNC_KEYS as $key ) {
	$plans[ $key ] = ! empty( $ids[ $key ] ) ? ppress_get_plan( (int) $ids[ $key ] ) : null;
}
if ( ! $plans['monthly'] || ! $plans['one_time'] || ! $plans['monthly']->is_active() || ! $plans['one_time']->is_active() ) {
	WP_CLI::error( 'Run the setup first: both P&C Donation plans must exist and be active.' );
}
$donation_ids = array( (string) $plans['monthly']->get_id(), (string) $plans['one_time']->get_id() );

echo "-- AC-D1 the P&C app lists the P&C Donation and opens it\n";
list( $st, $body ) = $get( home_url( '/pnc-app/api/index' ) );
$pnc  = json_decode( (string) $body, true );
$rows = array_column( (array) ( $pnc['records']['plans'] ?? array() ), null, 'id' );
$check( 'AC-D1 the P&C app index lists both P&C Donation plans and no other plan', 200 === $st && $donation_ids === array_keys( $rows ), "HTTP {$st}, plans " . implode( ',', array_keys( $rows ) ) );
foreach ( $plans as $key => $plan ) {
	$r = $rows[ (string) $plan->get_id() ] ?? array();
	$check( "AC-D1 {$plan->get_name()}: name, price label, period and its own checkout", $plan->get_name() === html_entity_decode( (string) ( $r['name'] ?? '' ) ) && wpcg_pnc_price_label( $plan->get_price() ) === ( $r['price_label'] ?? '' ) && wpcg_pnc_period( $plan->get_billing_frequency() ) === ( $r['period'] ?? null ) && $plan->get_checkout_url() === ( $r['checkout_url'] ?? '' ), wp_json_encode( $r ) );
	list( $cst, $chtml ) = $get( (string) ( $r['checkout_url'] ?? '' ) );
	$shown = preg_match( '#ppress-checkout_order_summary__plan_name">\s*(.*?)\s*<span#s', (string) $chtml, $cm ) ? html_entity_decode( $cm[1] ) : '';
	$check( "AC-D1 {$plan->get_name()}: opening it loads its checkout, which names the plan", 200 === $cst && $plan->get_name() === $shown, "HTTP {$cst}, summary '{$shown}'" );
}
list( $ast, $shell ) = $get( home_url( '/pnc-app/more' ) );
$js = preg_match_all( '#/pnc-app/_astro/[^"\']+\.js#', (string) $shell, $jm ) ? $jm[0] : array();
$bundle = '';
foreach ( array_unique( $js ) as $u ) {
	$bundle .= $get( home_url( $u ) )[1];
}
$check( 'AC-D1 the P&C app is served and its More screen has the P&C Donation card wording', 200 === $ast && false !== strpos( $bundle, 'P&C Donation' ) && false !== strpos( $bundle, 'joinEyebrow' ), "HTTP {$ast}, " . count( $js ) . ' scripts' );

printf( "%s %d of %d checks passed\n", $fails ? 'FAILED' : 'ALL PASS', $total - $fails, $total );
exit( $fails ? 1 : 0 );
