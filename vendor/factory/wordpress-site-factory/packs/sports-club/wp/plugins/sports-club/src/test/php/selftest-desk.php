<?php
/**
 * The sports-club pack's desk self-test (was WPSC's stage 2 self-test; moved from the desk module by DP-022 W7).
 * Run with:  wp eval-file selftest-desk.php   (FX Content, FX Desk and this pack's plugin active)
 * Creates two test records, checks them, and bins the session it made.
 */
if ( ! class_exists( 'FX_Desk' ) ) {
	echo "FAIL  FX Desk is not active\n";
	return;
}
$desk  = FX_Desk::instance();
$check = static function ( $name, $ok, $detail = '' ) {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . ( $detail ? '  [' . $detail . ']' : '' ) . "\n";
};
$save  = static function ( $module, array $post ) use ( $desk ) {
	$m = $desk->get_module( $module );
	return $m ? (array) call_user_func( $m['save'], $post, $desk ) : array( 'type' => 'error', 'message' => 'module missing' );
};
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( $admins ? (int) $admins[0] : 1 );

echo "--- pages\n";
$pages = (array) get_option( 'fx_desk_pages', array() );
foreach ( array( 'home', 'matches', 'chapters', 'timetable', 'venues', 'jobs', 'people', 'sponsors', 'details' ) as $key ) {
	$check( 'page ' . $key, ! empty( $pages[ $key ] ) && 'publish' === get_post_status( $pages[ $key ] ), isset( $pages[ $key ] ) ? get_permalink( $pages[ $key ] ) : 'missing' );
}

echo "--- render\n";
foreach ( array( '', 'matches', 'chapters', 'timetable', 'venues', 'jobs', 'people', 'sponsors', 'details' ) as $id ) {
	$html = do_shortcode( '[fx_desk module="' . $id . '"]' );
	$ok   = strlen( $html ) > 500 && false === strpos( $html, 'not available' );
	$check( 'render ' . ( $id ? $id : 'home' ), $ok, strlen( $html ) . ' chars' . ( $ok ? '' : ': ' . substr( preg_replace( '/\s+/', ' ', $html ), 0, 160 ) ) );
}
$html = do_shortcode( '[fx_desk module="chapters"]' );
$check( 'chapters list shows seeded Soccer', false !== strpos( $html, 'Soccer' ) );

echo "--- saves\n";
$r = $save( 'timetable', array( 'fx_desk_action' => 'save', 'item_id' => 0, 'visibility' => 'publish', 'f' => array( 'title' => 'Selftest session', 'fxsc_day' => '5', 'fxsc_start' => '18:00', 'fxsc_end' => '19:00', 'fxsc_ages' => 'U10', 'fxsc_venue' => 'Test field' ) ) );
$found   = get_posts( array( 'post_type' => 'fxsc_session', 'title' => 'Selftest session', 'post_status' => 'any', 'posts_per_page' => 1 ) );
$session = $found ? $found[0]->ID : 0;
$check( 'timetable add', $session && 'error' !== ( isset( $r['type'] ) ? $r['type'] : '' ), isset( $r['message'] ) ? $r['message'] : '' );
$check( 'timetable meta', $session && '5' === get_post_meta( $session, 'fxsc_day', true ) && '18:00' === get_post_meta( $session, 'fxsc_start', true ) && '19:00' === get_post_meta( $session, 'fxsc_end', true ) );

$r = $save( 'timetable', array( 'fx_desk_action' => 'save', 'item_id' => $session, 'visibility' => 'publish', 'f' => array( 'title' => 'Selftest session', 'fxsc_day' => '6', 'fxsc_start' => '09:00', 'fxsc_end' => '10:00' ) ) );
$check( 'timetable edit', $session && '6' === get_post_meta( $session, 'fxsc_day', true ), isset( $r['message'] ) ? $r['message'] : '' );

$r = $save( 'chapters', array( 'fx_desk_action' => 'save', 'item_id' => 0, 'f' => array( 'title' => 'No sport chosen' ) ) );
$check( 'required field refused', 'error' === ( isset( $r['type'] ) ? $r['type'] : '' ), isset( $r['message'] ) ? $r['message'] : '' );
$check( 'refused record not created', ! get_posts( array( 'post_type' => 'fxsc_chapter', 'title' => 'No sport chosen', 'post_status' => 'any' ) ) );

$r = $save( 'people', array( 'fx_desk_action' => 'save', 'item_id' => 0, 'visibility' => 'draft', 'f' => array( '_wpcm_firstname' => 'Selftest', '_wpcm_lastname' => 'Person' ) ) );
$person = get_posts( array( 'post_type' => 'wpcm_staff', 'title' => 'Selftest Person', 'post_status' => 'draft', 'posts_per_page' => 1 ) );
$check( 'people add builds name', (bool) $person, isset( $r['message'] ) ? $r['message'] : '' );
if ( $person ) {
	wp_trash_post( $person[0]->ID );
}

if ( false === get_option( fx_details_option(), false ) ) {
	echo 'SKIP  club details readable  [no ' . fx_details_option() . " record on this site]\n";
} else {
	$check( 'club details readable', '' !== fx_detail( 'email' ), fx_detail( 'email' ) );
}

$r = $save( 'timetable', array( 'fx_desk_action' => 'remove', 'item_id' => $session ) );
$check( 'remove needs confirmation', 'error' === ( isset( $r['type'] ) ? $r['type'] : '' ) );
$r = $save( 'timetable', array( 'fx_desk_action' => 'remove', 'item_id' => $session, 'confirm' => '1' ) );
$check( 'remove sends to bin', $session && 'trash' === get_post_status( $session ) );

echo "--- permissions\n";
$u = get_user_by( 'login', 'matchtest' );
if ( $u ) {
	wp_set_current_user( $u->ID );
	$mine = array_keys( $desk->modules_for_current_user() );
	$check( 'match admin sees only matches', array( 'matches' ) === $mine, implode( ',', $mine ) );
	$check( 'match admin cannot edit posts', ! current_user_can( 'edit_posts' ) );
} else {
	echo "SKIP  matchtest user not found\n";
}
$u = get_user_by( 'login', 'clubtest' );
if ( $u ) {
	wp_set_current_user( $u->ID );
	$mine = array_keys( $desk->modules_for_current_user() );
	$check( 'club admin sees all eight sections', 8 === count( $mine ), implode( ',', $mine ) );
	$check( 'club admin cannot edit posts', ! current_user_can( 'edit_posts' ) );
} else {
	echo "SKIP  clubtest user not found\n";
}

echo "--- context for the theme stage\n";
echo 'wpcm_mode=' . get_option( 'wpcm_mode' ) . ' default_club=' . get_option( 'wpcm_default_club' ) . "\n";
foreach ( array( 'post', 'page', 'product', 'wpcm_sponsor', 'wpcm_staff', 'wpcm_club', 'wpcm_match', 'wpcm_player' ) as $type ) {
	$count = post_type_exists( $type ) ? wp_count_posts( $type ) : null;
	echo str_pad( $type, 14 ) . ( $count ? (int) $count->publish . ' published' : 'not registered' ) . "\n";
}
foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 80, 'orderby' => 'menu_order title', 'order' => 'ASC' ) ) as $p ) {
	echo 'page ' . $p->ID . '  /' . get_page_uri( $p ) . '/  ' . $p->post_title . "\n";
}
foreach ( wp_get_nav_menus() as $menu ) {
	echo 'menu ' . $menu->term_id . '  ' . $menu->name . '  (' . $menu->count . " items)\n";
}
echo 'menu locations: ' . wp_json_encode( get_nav_menu_locations() ) . "\n";
echo 'front page id=' . get_option( 'page_on_front' ) . ' posts page id=' . get_option( 'page_for_posts' ) . ' permalinks=' . get_option( 'permalink_structure' ) . "\n";
