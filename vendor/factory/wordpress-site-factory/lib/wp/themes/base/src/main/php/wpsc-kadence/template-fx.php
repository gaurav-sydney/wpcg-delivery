<?php
/**
 * Template Name: Full width
 * Template Post Type: page
 *
 * Prints the page's own blocks edge to edge. Everything on these pages is
 * edited in the page editor; dynamic sections are shortcode blocks.
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) {
	the_post();
	echo '<div class="fx-page">';
	the_content();
	echo '</div>';
}
get_footer();
