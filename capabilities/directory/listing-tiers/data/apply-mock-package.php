<?php
/**
 * Create the mock business, its owner account and its basic listing from mock-client-package.json (F-34 test).
 * Idempotent. The tier journey and the premium details then go through the REST routes (tests/staging-check.php).
 * Run on STAGING only: wp eval-file apply-mock-package.php <path to mock-client-package.json>
 *
 * The listing is seeded with WordPress's own functions and the directory's meta keys, as the approvals test items
 * are: the directory's create route takes form-builder field keys per directory type (harvest note T4).
 */

if ( false === strpos( home_url(), 'hostingersite.com' ) ) {
	WP_CLI::error( 'Staging only: this site is ' . home_url() );
}
$pkg = json_decode( file_get_contents( isset( $args[0] ) ? $args[0] : __DIR__ . '/mock-client-package.json' ), true );
$b   = $pkg['business'];
$o   = $pkg['owner'];

$user = get_user_by( 'login', $o['login'] );
if ( ! $user ) {
	$uid = wp_insert_user( array( 'user_login' => $o['login'], 'user_email' => $o['email'], 'display_name' => $o['display_name'], 'role' => 'subscriber', 'user_pass' => wp_generate_password( 32 ) ) );
	if ( is_wp_error( $uid ) ) {
		WP_CLI::error( $uid->get_error_message() );
	}
	$user = get_user_by( 'id', $uid );
}

$existing = get_page_by_path( $b['slug'], OBJECT, 'at_biz_dir' );
$id       = $existing ? $existing->ID : wp_insert_post(
	array(
		'post_type'    => 'at_biz_dir',
		'post_status'  => 'publish',
		'post_title'   => $b['name'],
		'post_name'    => $b['slug'],
		'post_content' => $b['short_description'],
		'post_author'  => $user->ID,
	),
	true
);
if ( is_wp_error( $id ) ) {
	WP_CLI::error( $id->get_error_message() );
}
wp_update_post( array( 'ID' => $id, 'post_author' => $user->ID ) );
foreach ( array( '_directory_type' => 3, '_address' => $b['suburb'], '_phone' => $b['phone'], '_email' => $b['email'], '_never_expire' => 1, '_wpcg_lt_mock' => 1 ) as $k => $v ) {
	update_post_meta( $id, $k, $v );
}
if ( ! $existing ) {
	update_post_meta( $id, '_featured', 0 );
}
wp_set_object_terms( $id, array( 3 ), 'atbdp_listing_types' );
$cat = get_term_by( 'slug', $b['category_slug'], 'at_biz_dir-category' );
if ( $cat ) {
	wp_set_object_terms( $id, array( $cat->term_id ), 'at_biz_dir-category' );
}
$loc = get_terms( array( 'taxonomy' => 'at_biz_dir-location', 'name' => $b['suburb'], 'hide_empty' => false ) );
if ( $loc && ! is_wp_error( $loc ) ) {
	wp_set_object_terms( $id, array( $loc[0]->term_id ), 'at_biz_dir-location' );
}
do_action( 'litespeed_purge_post', $id );
WP_CLI::success( sprintf( 'Listing %d %s, owner user %d', $id, get_permalink( $id ), $user->ID ) );
