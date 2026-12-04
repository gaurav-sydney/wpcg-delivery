<?php
/**
 * Undo for tools/setup.php: puts back the page content, titles and templates
 * that were in place before setup ran. Run with:
 *   wp eval-file wp-content/themes/wpsc-kadence/tools/restore.php
 * It does not remove menus, sample news or sample products.
 */
if ( ! defined( 'ABSPATH' ) ) {
	return;
}
$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_wpsc_prev_content' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
foreach ( $pages as $page ) {
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $page->ID,
				'post_content' => get_post_meta( $page->ID, '_wpsc_prev_content', true ),
				'post_title'   => get_post_meta( $page->ID, '_wpsc_prev_title', true ),
			)
		)
	);
	update_post_meta( $page->ID, '_wp_page_template', get_post_meta( $page->ID, '_wpsc_prev_template', true ) );
	delete_post_meta( $page->ID, '_wpsc_prev_content' );
	delete_post_meta( $page->ID, '_wpsc_prev_title' );
	delete_post_meta( $page->ID, '_wpsc_prev_template' );
	echo 'restored /' . get_page_uri( $page ) . "/\n";
}
update_option( 'page_for_posts', 0 );
echo "done\n";
