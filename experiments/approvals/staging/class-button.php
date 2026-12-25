<?php
/**
 * The home page's "Offer a class" button opens the new form (AC-V1). The other buttons stay as they are. Only where the form's door is open.
 *   wp eval-file class-button.php          say what it would do
 *   wp eval-file class-button.php apply    change it, keeping a revision of the page
 *   wp eval-file class-button.php undo     put the older form's address back
 */
if ( ! function_exists( 'wpcg_appr_door' ) || ! wpcg_appr_door( 'form' ) ) {
	exit( "REFUSING: the website form is not open on this site (doors.open)\n" );
}
global $wpdb;
$do   = $args[0] ?? '';
$home = (int) get_option( 'page_on_front' );
$page = get_post( $home );
$card = '~<a class="wpcg-action-card" href="([^"]*)"([^>]*)>(\s*<span class="wpcg-action-icon">[^<]*</span>\s*<span class="wpcg-action-label">Offer a class</span>)~u';
if ( ! $page || 1 !== preg_match_all( $card, $page->post_content, $m ) ) {
	exit( "REFUSING: one \"Offer a class\" button expected\n" );
}
$kept = (array) get_option( 'wpcg_offer_class_button', array() );
$to   = 'undo' === $do ? ( $kept ? $kept : exit( "nothing kept\n" ) ) : array( 'href' => '/offer-a-class/', 'rest' => '' );
echo 'page ', $home, ': ', $m[1][0], ' -> ', $to['href'], "\n";
if ( ! in_array( $do, array( 'apply', 'undo' ), true ) || $m[1][0] === $to['href'] ) {
	exit( "nothing changed\n" );
}
if ( 'apply' === $do ) {
	update_option( 'wpcg_offer_class_button', array( 'href' => $m[1][0], 'rest' => $m[2][0] ), false );
}
wp_save_post_revision( $home );
$new = preg_replace_callback( $card, static function ( $x ) use ( $to ) { return '<a class="wpcg-action-card" href="' . esc_attr( $to['href'] ) . '"' . $to['rest'] . '>' . $x[3]; }, $page->post_content, 1 );
$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $home ) ); // straight in, so nothing else in the page is filtered
clean_post_cache( $home );
do_action( 'litespeed_purge_post', $home );
echo "done\n";
