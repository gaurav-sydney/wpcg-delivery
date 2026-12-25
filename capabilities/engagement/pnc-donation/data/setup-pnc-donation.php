<?php
/**
 * Make (or update) the two P&C Donation plans from config/pnc-donation.yaml (issue #26, AC-N1, AC-N2, AC-N6) and keep
 * them off WPCG's Membership page (issue #35, AC-D4: the P&C app lists them instead). Running it again changes nothing
 * new: the plans are found by their remembered id or their name; the page row, once removed, stays removed.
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

// Issue #35: the donation is the P&C's, so it is not on WPCG's Membership page (it is in the P&C app's Join list,
// which reads the plans from WPCG_PNC_OPTION). Take off the row #26 placed, if it is there.
$before  = (string) $page->post_content;
$content = wpcg_pnc_join_page_after_setup( $before );
if ( $content === $before ) {
	WP_CLI::log( "Page {$page->ID} has no donation row; unchanged." );
} else {
	$r = wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $content ) ), true );
	if ( is_wp_error( $r ) ) {
		WP_CLI::error( $r->get_error_message() );
	}
	do_action( 'litespeed_purge_post', $page->ID );
	WP_CLI::log( "Page {$page->ID}: the donation row is off the WPCG Membership page (a revision keeps the earlier copy)." );
}
WP_CLI::success( sprintf( 'P&C Donation plans: monthly %d, one-time %d.', $ids['monthly'], $ids['one_time'] ) );
