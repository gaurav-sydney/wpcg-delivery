<?php
/**
 * Club news: the posts page. Heading and intro come from the News page's
 * title and excerpt.
 */

defined( 'ABSPATH' ) || exit;

get_header();
$news_page = (int) get_option( 'page_for_posts' );
echo '<div class="fx-page">';
echo fx_theme_page_hero( 'Club news', $news_page ? get_the_title( $news_page ) : 'Club news', $news_page ? get_post_field( 'post_excerpt', $news_page ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_page_hero.
echo '<section class="fx-sec">';
$posts_list = array();
while ( have_posts() ) {
	the_post();
	$posts_list[] = get_post();
}
echo fx_theme_news_markup( $posts_list, 'archive' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_news_markup.
the_posts_pagination( array( 'mid_size' => 1 ) );
echo '</section></div>';
get_footer();
