<?php
/**
 * Make (or update) the two P&C Donation plans from config/pnc-donation.yaml and show them on the Membership page,
 * beside the existing membership cards (issue #26, AC-N1 to AC-N4, AC-N6). Running it again changes nothing new: the
 * plans are found by their remembered id or their name, and the page section between its markers is replaced.
 *
 * Run on STAGING only:  wp eval-file setup-pnc-donation.php <path to pnc-donation.yaml>
 * Any other host (live WPCG included) is refused before anything is read or written.
 */

require_once __DIR__ . '/lib.php';

$file = isset( $args[0] ) ? $args[0] : __DIR__ . '/../config/pnc-donation.yaml';
$cfg  = wpcg_pnc_parse_config( (string) @file_get_contents( $file ) );
if ( ! wpcg_pnc_host_allowed( home_url(), $cfg ) ) {
	WP_CLI::error( 'Refused: staging only. This site is ' . home_url() . '; the config allows ' . ( $cfg['staging_host'] ?? '(none)' ) . '.' );
}
$errors = wpcg_pnc_config_errors( $cfg );
if ( $errors ) {
	WP_CLI::error( 'Config ' . $file . ': ' . implode( '; ', $errors ) );
}
if ( ! function_exists( 'ppress_get_plan' ) || ! class_exists( '\ProfilePress\Core\Membership\Models\Plan\PlanEntity' ) ) {
	WP_CLI::error( 'ProfilePress membership is not active on this site.' );
}
$page = get_page_by_path( $cfg['join_page_slug'] );
if ( ! $page ) {
	WP_CLI::error( 'No page ' . $cfg['join_page_slug'] . '.' );
}

$existing = array();
foreach ( \ProfilePress\Core\Membership\Repositories\PlanRepository::init()->retrieveAll() as $p ) {
	$existing[ (int) $p->get_id() ] = $p->get_name();
}
$remembered = get_option( WPCG_PNC_OPTION, array() );
$ids        = array();
$urls       = array();
foreach ( WPCG_PNC_KEYS as $key ) {
	$spec = wpcg_pnc_plan_spec( $cfg, $key );
	$id   = wpcg_pnc_pick_plan_id( $remembered[ $key ] ?? 0, $spec['name'], $existing );
	$plan = $id ? ppress_get_plan( $id ) : new \ProfilePress\Core\Membership\Models\Plan\PlanEntity();
	$made = ! $id;
	foreach ( $spec as $field => $value ) {
		$plan->$field = $value;
	}
	$saved = $plan->save();
	if ( ! $saved ) {
		WP_CLI::error( "ProfilePress did not save the plan {$spec['name']}." );
	}
	$id = $plan->exists() ? (int) $plan->get_id() : (int) $saved;
	ppress_get_plan( $id )->activate(); // ProfilePress saves no status on add or update; activate it explicitly.
	$plan                 = ppress_get_plan( $id );
	$ids[ $key ]          = $id;
	$urls[ $key ]         = $plan->get_checkout_url();
	$existing[ $id ]      = $plan->get_name();
	WP_CLI::log( sprintf( '%s plan %d "%s": %s, billing %s, active %s.', $made ? 'Made' : 'Updated', $id, $plan->get_name(), $plan->get_price(), $plan->get_billing_frequency(), $plan->is_active() ? 'yes' : 'no' ) );
}
update_option( WPCG_PNC_OPTION, $ids, false );

$before  = (string) $page->post_content;
$content = wpcg_pnc_place_section( $before, wpcg_pnc_section( $cfg, $page->ID, $urls ) );
if ( null === $content ) {
	WP_CLI::error( 'The Membership page has no membership cards (?plan= links) to place the donation cards beside.' );
}
if ( $content === $before ) {
	WP_CLI::log( "Page {$page->ID} already shows the donation cards; unchanged." );
} else {
	if ( false === get_option( 'wpcg_pnc_donation_page_before' ) ) {
		update_option( 'wpcg_pnc_donation_page_before', array( 'page_id' => $page->ID, 'content' => wpcg_pnc_remove_section( $before ), 'at' => gmdate( 'c' ) ), false );
	}
	$r = wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $content ) ), true );
	if ( is_wp_error( $r ) ) {
		WP_CLI::error( $r->get_error_message() );
	}
	do_action( 'litespeed_purge_post', $page->ID );
	WP_CLI::log( "Page {$page->ID} now shows the donation cards (a revision keeps the earlier copy)." );
}
WP_CLI::success( sprintf( 'P&C Donation plans: monthly %d, one-time %d.', $ids['monthly'], $ids['one_time'] ) );
