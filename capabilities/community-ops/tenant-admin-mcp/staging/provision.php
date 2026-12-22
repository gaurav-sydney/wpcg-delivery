<?php
/**
 * Staging provisioning for community operations (#15): run by deploy.sh as `wp eval-file provision.php <state dir>`.
 * Idempotent. Makes only what the tests need, every record marked as a test:
 * - the P&C category `pnc-news` (the tenant's own category; tools never create categories, R-C1);
 * - one test account per role (example.invalid addresses) and an application password each, written to
 *   <state>/keys.env (mode 600, on the hosting account only, never in the repo or a report);
 * - a test membership for the test member through the approvals engine's own setup-test (PR 6);
 * - [TEST] drafts that mirror design/community-ops/mock/data.json, so the scenarios find the same titles.
 * Nothing is published and nothing is mailed, except one [TEST] submission the first time (committee mail goes to
 * the staging guard's allow-list only).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
$state = $args[0] ?? ( getenv( 'HOME' ) . '/community-ops' );
if ( false === strpos( (string) home_url(), 'darkorchid-swallow-433462.hostingersite.com' ) ) {
	WP_CLI::error( 'REFUSING: not WPCG staging' );
}
do_action( 'init' ); // roles and the P&C tag term of the plugin

// The P&C category.
if ( ! get_term_by( 'slug', 'pnc-news', 'category' ) ) {
	wp_insert_term( 'P&C News', 'category', array( 'slug' => 'pnc-news', 'description' => 'News from the Wentworth Point Public School P&C.' ) );
	WP_CLI::log( 'category pnc-news made' );
}

// Test accounts, one per role.
$accounts = array(
	'PNC_ADMIN'      => array( 'fx-test-pnc-admin', 'pnc_admin', 'P&C admin (staging test)' ),
	'PNC_ASSISTANT'  => array( 'fx-test-pnc-assistant', 'pnc_assistant', 'P&C assistant (staging test)' ),
	'WPCG_ASSISTANT' => array( 'fx-test-wpcg-assistant', 'wpcg_assistant', 'WPCG assistant (staging test)' ),
	'WPCG_ADMIN'     => array( 'fx-test-wpcg-admin', 'fx_test_wpcg_admin', 'WPCG admin (staging test)' ),
	'WPCG_MEMBER'    => array( 'fx-test-member', 'subscriber', 'WPCG member (staging test)' ),
	'WPCG_USER'      => array( 'fx-test-stranger', 'subscriber', 'Signed-in user, no plan (staging test)' ),
);
$keys_file = $state . '/keys.env';
$keys      = is_readable( $keys_file ) ? (string) file_get_contents( $keys_file ) : '';
$ids       = array();
foreach ( $accounts as $env => list( $login, $role, $name ) ) {
	$u = get_user_by( 'login', $login );
	if ( ! $u ) {
		$id = wp_insert_user( array( 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => wp_generate_password( 32 ), 'display_name' => $name, 'role' => $role ) );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $login . ': ' . $id->get_error_message() );
		}
		$u = get_user_by( 'id', $id );
		update_user_meta( $id, 'fx_test_account', 'community-ops' );
		WP_CLI::log( "account {$login} made ({$role})" );
	} elseif ( ! in_array( $role, (array) $u->roles, true ) ) {
		$u->set_role( $role );
	}
	$ids[ $env ] = (int) $u->ID;
	if ( false === strpos( $keys, "KIT_KEY_{$env}=" ) ) {
		list( $pw ) = WP_Application_Passwords::create_new_application_password( $u->ID, array( 'name' => 'community-ops acceptance kit' ) );
		$keys      .= "export KIT_KEY_{$env}='{$login}:{$pw}'\n";
	}
}
$old = umask( 077 );
file_put_contents( $keys_file, $keys );
umask( $old );
chmod( $keys_file, 0600 );
WP_CLI::log( 'keys kept in ' . $keys_file . ' (not printed)' );

// The test member's membership, through PR 6's own staging setup (it records what it made, for its undo).
if ( function_exists( 'wpcg_appr_member_plan' ) && null === wpcg_appr_member_plan( $ids['WPCG_MEMBER'] ) ) {
	$committee = function_exists( 'wpcg_appr_committee_ids' ) ? wpcg_appr_committee_ids() : array();
	if ( 1 === count( $committee ) ) {
		WP_CLI::runcommand( 'wpcg-appr setup-test --committee=' . (int) $committee[0] . ' --member=' . $ids['WPCG_MEMBER'] . ' --plan=2', array( 'launch' => false ) );
	} else {
		WP_CLI::warning( 'committee is not one person; test membership not made' );
	}
}

// [TEST] drafts mirroring the mock data.
function fx_co_seed( $type, $title, array $post, array $meta = array(), $pnc = false ) {
	$found = get_posts( array( 'post_type' => $type, 'title' => $title, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( $found ) {
		return (int) $found[0];
	}
	$id = wp_insert_post( array_merge( array( 'post_type' => $type, 'post_title' => $title, 'post_status' => 'draft' ), $post ) );
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	update_post_meta( $id, 'fx_test_record', 'community-ops' );
	if ( $pnc ) {
		wp_set_object_terms( $id, array( 'pnc' ), 'wpcg_owner', true );
	}
	WP_CLI::log( "seeded {$type} {$id}: {$title}" );
	return $id;
}
$pnc_cat = get_term_by( 'slug', 'pnc-news', 'category' );
$p1      = fx_co_seed( 'post', '[TEST] P&C Christmas raffle winners', array( 'post_content' => 'Thank you to everyone who bought tickets.', 'post_category' => array( $pnc_cat->term_id ) ), array(), true );
fx_co_seed( 'post', '[TEST] P&C fun run thanks from the community group', array( 'post_content' => 'A WPCG post that names the P&C but is not theirs (D-K3).' ) );
fx_co_seed( 'post', '[TEST] Bay Run clean-up day thanks', array( 'post_content' => 'Forty neighbours joined in.' ) );
if ( function_exists( 'tribe_create_event' ) && ! get_posts( array( 'post_type' => 'tribe_events', 'title' => '[TEST] P&C summer disco', 'post_status' => 'any', 'numberposts' => 1 ) ) ) {
	$org = get_posts( array( 'post_type' => 'tribe_organizer', 'title' => 'Wentworth Point Public School P&C Assoc', 'numberposts' => 1, 'fields' => 'ids' ) );
	$id  = tribe_create_event( array( 'post_title' => '[TEST] P&C summer disco', 'post_content' => 'Years 3 to 6.', 'post_status' => 'draft', 'EventStartDate' => '2027-02-13', 'EventStartHour' => '18', 'EventStartMinute' => '00',
		'EventEndDate' => '2027-02-13', 'EventEndHour' => '20', 'EventEndMinute' => '00', 'EventTimezone' => wp_timezone_string(), 'Organizer' => $org ? array( 'OrganizerID' => $org[0] ) : array() ) );
	wp_set_object_terms( $id, array( 'pnc' ), 'wpcg_owner', true );
	update_post_meta( $id, 'fx_test_record', 'community-ops' );
	WP_CLI::log( "seeded event {$id}: [TEST] P&C summer disco" );
}
fx_co_seed( 'wpcg_partner_offer', '[TEST] Bayside Clay Studio (test): First lesson free', array( 'post_status' => 'publish', 'post_content' => 'One free taster lesson.' ),
	array( '_wpcg_cpo_business_name' => 'Bayside Clay Studio (test)', '_wpcg_cpo_offer_title' => '[TEST] First lesson free', '_wpcg_cpo_discount_label' => 'Free first lesson',
		'_wpcg_cpo_offer_details' => 'One free taster lesson.', '_wpcg_cpo_claim_instructions' => 'Book online.', '_wpcg_cpo_start_date' => '2026-10-01', '_wpcg_cpo_end_date' => '2026-11-30',
		'_wpcg_cpo_publish_permission' => 'no' ) );

// One submission waiting for the committee, made once through the real submit path.
if ( function_exists( 'wpcg_appr_submit' ) ) {
	global $wpdb;
	$waiting = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . wpcg_appr_table( 'items' ) . " WHERE status = 'review'" ); // phpcs:ignore
	if ( ! $waiting && null !== wpcg_appr_member_plan( $ids['WPCG_MEMBER'] ) ) {
		$r = wpcg_appr_submit( $ids['WPCG_MEMBER'], 'guest_post', array( 'title' => '[TEST] My first year in Wentworth Point', 'body' => 'A staging test guest post waiting for the committee.' ), array( 'source' => 'seed', 'is_test' => 1 ) );
		WP_CLI::log( is_wp_error( $r ) ? 'submission not made: ' . $r->get_error_message() : 'submission ' . $r['id'] . ' waiting for the committee' );
	}
}
WP_CLI::success( 'provisioned' );
