<?php
/**
 * Undo the P&C Donation setup on STAGING (issue #26, AC-N6): take the donation cards off the Membership page and make
 * both plans inactive, so they can no longer be bought and the app's Join list drops them. Plans that have orders are
 * kept (inactive), so order history stays readable; delete them in ProfilePress > Membership Plans if wanted.
 *
 * Run on STAGING only:  wp eval-file undo-pnc-donation.php <path to pnc-donation.yaml>
 */

require_once __DIR__ . '/lib.php';

$file = isset( $args[0] ) ? $args[0] : __DIR__ . '/../config/pnc-donation.yaml';
$cfg  = wpcg_pnc_parse_config( (string) @file_get_contents( $file ) );
if ( ! wpcg_pnc_host_allowed( home_url(), $cfg ) ) {
	WP_CLI::error( 'Refused: staging only. This site is ' . home_url() . '.' );
}
$page = get_page_by_path( $cfg['join_page_slug'] ?? 'join-wpcg' );
if ( $page ) {
	$after = wpcg_pnc_remove_section( $page->post_content );
	if ( $after !== $page->post_content ) {
		wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $after ) ) );
		do_action( 'litespeed_purge_post', $page->ID );
		WP_CLI::log( "Removed the donation cards from page {$page->ID}." );
	}
}
foreach ( (array) get_option( WPCG_PNC_OPTION, array() ) as $key => $id ) {
	$plan = ppress_get_plan( (int) $id );
	if ( $plan && $plan->exists() ) {
		$plan->deactivate();
		WP_CLI::log( "Plan {$id} ({$plan->get_name()}) is now inactive." );
	}
}
delete_option( 'wpcg_pnc_donation_page_before' );
WP_CLI::success( 'P&C Donation undone (plan ids kept in ' . WPCG_PNC_OPTION . ' so a re-run reuses them).' );
