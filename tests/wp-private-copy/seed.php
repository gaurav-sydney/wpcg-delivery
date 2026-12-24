<?php
// Seeds the private copy: committee member, two free accounts, an open and a closed event. Prints the ids as JSON.
$mk = static function ( $login, $role ) {
	$u = get_user_by( 'login', $login );
	$id = $u ? $u->ID : wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'private-copy-only', 'user_email' => $login . '@example.invalid', 'display_name' => ucfirst( $login ), 'role' => 'subscriber' ) );
	if ( $role ) {
		( new WP_User( $id ) )->add_role( $role );
	}
	return (int) $id;
};
if ( ! get_role( 'wpcg_committee' ) ) {
	add_role( 'wpcg_committee', 'Committee', array( 'read' => true ) );
}
$ev = static function ( $title, $start, $end ) {
	$found = get_posts( array( 'post_type' => 'tribe_events', 'title' => $title, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	$id = $found ? (int) $found[0] : wp_insert_post( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => $title ) );
	update_post_meta( $id, '_EventStartDate', $start );
	update_post_meta( $id, '_EventEndDate', $end );
	return (int) $id;
};
$today = current_datetime();
echo wp_json_encode(
	array(
		'committee' => $mk( 'committee1', 'wpcg_committee' ),
		'guest'     => $mk( 'guest1', '' ),
		'other'     => $mk( 'guest2', '' ),
		'open'      => $ev( 'Carols by the bay', $today->modify( '-1 day' )->format( 'Y-m-d 18:30:00' ), $today->modify( '-1 day' )->format( 'Y-m-d 20:30:00' ) ),
		'closed'    => $ev( 'Spring fair', $today->modify( '-30 days' )->format( 'Y-m-d 10:00:00' ), $today->modify( '-30 days' )->format( 'Y-m-d 14:00:00' ) ),
	)
);
