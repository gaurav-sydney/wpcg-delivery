<?php
/**
 * Staging check for issue #35: the P&C Donation is on every P&C surface and on none of WPCG's (Gaurav, 22 Dec 2026:
 * "every P&C feature build goes to every P&C surface ... and stays out of WPCG's surfaces").
 * Reads what a visitor, an app or an assistant would get, over HTTP where there is one, else through the same code.
 *
 * Run on STAGING only, after the setup and an index build (the keys are the test assistants' MCP keys, not printed):
 *   set -a; . ~/community-ops/keys.env; set +a; wp eval-file surfaces-check.php <pnc-donation.yaml>   (exit 1 on a fail)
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
$check( 'AC-D1 the P&C app index lists both P&C Donation plans and no other plan', 200 === $st && $donation_ids === array_map( 'strval', array_keys( $rows ) ), "HTTP {$st}, plans " . implode( ',', array_keys( $rows ) ) );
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

echo "-- AC-D2 the P&C admin shows the donations\n";
/** Run a read-only community-ops ability over REST as a staging test user, as the Manage screen does (GET). */
$run_as = function ( $login, $ability, array $input = array() ) {
	$u = get_user_by( 'login', $login );
	wp_set_current_user( $u ? $u->ID : 0 );
	$req = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $ability . '/run' );
	$req->set_query_params( array( 'input' => array_merge( array( 'page' => 1 ), $input ) ) );
	$res = rest_do_request( $req );
	wp_set_current_user( 0 );
	return array( $res->get_status(), $res->get_data() );
};
list( $dst, $don ) = $run_as( 'fx-test-pnc-admin', 'pnc-admin/list-donations' );
$items = (array) ( $don['items'] ?? array() );
$check( 'AC-D2 a P&C admin lists the P&C donations (the test donor\'s orders are there)', 200 === $dst && $items && array_filter( $items, fn( $i ) => 'P&C donor (test)' === ( $i['donor'] ?? '' ) ), "HTTP {$dst}, " . count( $items ) . ' donations' );
$check( 'AC-D2 every donation has amount, date and donor, and is the P&C\'s', $items && ! array_filter( $items, fn( $i ) => '' === (string) ( $i['amount'] ?? '' ) || '' === (string) ( $i['date'] ?? '' ) || '' === (string) ( $i['donor'] ?? '' ) || 'pnc' !== ( $i['tenant'] ?? '' ) || ! in_array( (string) ( $i['plan_id'] ?? '' ), $donation_ids, true ) ), wp_json_encode( array_slice( $items, 0, 2 ) ) );
list( $wst ) = $run_as( 'fx-test-wpcg-admin', 'pnc-admin/list-donations' );
$check( 'AC-D2 a WPCG admin is refused the P&C donations', 403 === $wst, "HTTP {$wst}" );
$manage = (string) @file_get_contents( WP_CONTENT_DIR . '/plugins/wpcg-community-ops/assets/manage.html' );
$check( 'AC-D2 the P&C Manage screen (/pnc-app/manage) has the Donations tab', false !== strpos( $manage, '["donations", "Donations", "list-donations", null, null]' ) );

echo "-- AC-D3 the P&C MCP server reads the donations; the P&C assistant gives the donation link\n";
/**
 * One MCP session over HTTP on a tenant's server, as an assistant connects: the test user's application password from
 * the environment (provision.php keeps them in ~/community-ops/keys.env; run with `set -a; . ~/community-ops/keys.env`).
 */
$mcp = function ( $key_env, $route, array $calls ) {
	$key = (string) getenv( $key_env );
	if ( '' === $key ) {
		return array_fill( 0, count( $calls ), array( 'error' => "no {$key_env} in the environment" ) );
	}
	$send = function ( array $msg, $session ) use ( $route, $key ) {
		$h = array( 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'Authorization' => 'Basic ' . base64_encode( $key ) );
		if ( $session ) {
			$h['Mcp-Session-Id'] = $session;
		}
		$r    = wp_remote_post( home_url( $route ), array( 'headers' => $h, 'body' => wp_json_encode( $msg ), 'timeout' => 30, 'sslverify' => false ) );
		$body = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
		if ( preg_match( '/^data: (.*)$/m', $body, $m ) ) {
			$body = $m[1];
		}
		return array( is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'mcp-session-id' ), json_decode( $body, true ) );
	};
	list( $session ) = $send( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'surfaces-check', 'version' => '1' ) ) ), null );
	$send( array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ), $session );
	$out = array();
	foreach ( $calls as $i => $c ) {
		$out[] = $send( array( 'jsonrpc' => '2.0', 'id' => 2 + $i, 'method' => $c[0], 'params' => (object) ( $c[1] ?? array() ) ), $session )[1];
	}
	return $out;
};
list( $list, $call ) = $mcp( 'KIT_KEY_PNC_ASSISTANT', '/wp-json/pnc/mcp', array( array( 'tools/list' ), array( 'tools/call', array( 'name' => 'pnc-admin-list-donations', 'arguments' => new stdClass() ) ) ) );
$names = array_column( (array) ( $list['result']['tools'] ?? array() ), 'name' );
$check( 'AC-D3 the P&C MCP server lists the list-donations tool to the P&C assistant', in_array( 'pnc-admin-list-donations', $names, true ), implode( ',', $names ) );
$res  = $call['result'] ?? array();
$data = $res['structuredContent'] ?? json_decode( (string) ( $res['content'][0]['text'] ?? '' ), true );
$check( 'AC-D3 calling it returns the P&C donations with amount, date and donor', empty( $res['isError'] ) && ! empty( $data['items'] ) && isset( $data['items'][0]['amount'], $data['items'][0]['date'], $data['items'][0]['donor'] ), substr( wp_json_encode( $call ), 0, 300 ) );
// The P&C assistant (the P&C app's Ask) answers from the P&C index with the same code as the website assistant;
// its answer to "how do I donate to the P&C" is tested in node (assistant/tests/pnc-donation-surfaces.test.mjs).
// Here: the index it answers from holds the donation links.
$check( 'AC-D3 the P&C assistant answers from an index that has each donation\'s checkout link', count( $rows ) === 2 && ! array_filter( $rows, fn( $r ) => false === strpos( (string) ( $r['checkout_url'] ?? '' ), '?plan=' ) ) );

echo "-- AC-D4 WPCG's surfaces don't offer the P&C donation\n";
$page = get_page_by_path( $cfg['join_page_slug'] );
do_action( 'litespeed_purge_post', $page->ID );
list( $mst, $mhtml ) = $get( get_permalink( $page ) );
$check( 'AC-D4 the WPCG Membership page loads with its membership cards and no P&C Donation', 200 === $mst && false !== strpos( $mhtml, 'GENERAL MEMBER' ) && false === stripos( $mhtml, 'P&amp;C DONATION' ) && false === stripos( $mhtml, 'P&C DONATION' ) && ! preg_match( '/[?&](?:amp;|#038;)?plan=(' . implode( '|', $donation_ids ) . ')\b/', $mhtml ), "HTTP {$mst}" );
$check( 'AC-D4 the page content has no donation row', false === strpos( $page->post_content, WPCG_PNC_MARK_START ) && array( 1, 2 ) === wpcg_pnc_linked_plan_ids( $page->post_content ), implode( ',', wpcg_pnc_linked_plan_ids( $page->post_content ) ) );
$wplans = class_exists( 'FX_Agentic_WPCG_Index' ) ? array_column( FX_Agentic_WPCG_Index::plans(), 'id' ) : array( 'no index class' );
$check( 'AC-D4 the WPCG index plans (the WPCG app\'s Join list and the WPCG assistant) have no donation plan', $wplans && ! array_intersect( $donation_ids, $wplans ), implode( ',', $wplans ) );
list( $ist, $ibody ) = $get( FX_Agentic_WPCG_Index::file_url() );
$ip = array_column( (array) ( json_decode( (string) $ibody, true )['records']['plans'] ?? array() ), 'id' );
$check( 'AC-D4 the index file the WPCG assistant downloads has no donation plan', 200 === $ist && $ip && ! array_intersect( $donation_ids, $ip ), "HTTP {$ist}, plans " . implode( ',', $ip ) );
list( $ast2, $abody ) = $get( home_url( '/app/api/index' ) );
$ap = array_column( (array) ( json_decode( (string) $abody, true )['records']['plans'] ?? array() ), 'id' );
$check( 'AC-D4 the WPCG app (/app/) Join list has the memberships and no donation plan', 200 === $ast2 && $ap && ! array_intersect( $donation_ids, $ap ), "HTTP {$ast2}, plans " . implode( ',', $ap ) );
list( $wlist ) = $mcp( 'KIT_KEY_WPCG_ASSISTANT', '/wp-json/wpcg/mcp', array( array( 'tools/list' ) ) );
$wnames = array_column( (array) ( $wlist['result']['tools'] ?? array() ), 'name' );
$check( 'AC-D4 the WPCG MCP server offers no donation tool', $wnames && ! preg_grep( '/donat/i', $wnames ), count( $wnames ) . ' tools' );
$wmanage = (string) @file_get_contents( WP_CONTENT_DIR . '/plugins/wpcg-community-ops/assets/manage.html' );
$check( 'AC-D4 the WPCG Manage screen has no Donations tab', (bool) preg_match( '/:\s*\[\["posts", "News"[^;]*;/s', $wmanage, $wm ) && false === stripos( $wm[0], 'donation' ) );

printf( "%s %d of %d checks passed\n", $fails ? 'FAILED' : 'ALL PASS', $total - $fails, $total );
exit( $fails ? 1 : 0 );
