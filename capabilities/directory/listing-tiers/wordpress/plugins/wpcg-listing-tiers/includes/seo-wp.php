<?php
/**
 * On-page SEO score on WordPress (F-35): fetch the listing's page as a visitor would, score it, save it per layout.
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Score the listing's page now and save it under its current layout (premium, featured or basic) (AC-D29).
 *
 * @param int $listing_id Listing.
 * @return array|WP_Error Saved scores by layout, with the newest one as "latest".
 */
function wpcg_lt_seo_refresh( $listing_id ) {
	$p = wpcg_lt_listing( $listing_id );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( 'publish' !== $p->post_status ) {
		return new WP_Error( 'wpcg_lt_not_published', 'Only a published listing has a page to score.', array( 'status' => 409 ) );
	}
	do_action( 'litespeed_purge_post', $p->ID );
	$url = add_query_arg( 'wpcg_seo_check', time(), get_permalink( $p ) );
	$res = wp_remote_get( $url, array( 'timeout' => 25, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'wpcg_lt_fetch_failed', 'The listing page did not load for scoring.', array( 'status' => 502 ) );
	}
	$score  = wpcg_lt_seo_score(
		wp_remote_retrieve_body( $res ),
		array(
			'host'             => wp_parse_url( home_url(), PHP_URL_HOST ),
			'sitewide_noindex' => '0' === (string) get_option( 'blog_public' ),
		)
	);
	$layout = wpcg_lt_state( wpcg_lt_flags( $p->ID ) )['layout'];
	$saved  = get_post_meta( $p->ID, WPCG_LT_META_SEO, true );
	$saved  = is_array( $saved ) ? $saved : array();
	$saved[ $layout ] = array_merge( $score, array( 'layout' => $layout, 'at' => gmdate( 'c' ), 'url' => get_permalink( $p ) ) );
	$saved['latest']  = $layout;
	update_post_meta( $p->ID, WPCG_LT_META_SEO, $saved );
	return wpcg_lt_seo_get( $p->ID );
}

/** Saved scores for a listing. */
function wpcg_lt_seo_get( $listing_id ) {
	$p = wpcg_lt_listing( $listing_id );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$saved = get_post_meta( $p->ID, WPCG_LT_META_SEO, true );
	return array(
		'listing_id' => $p->ID,
		'title'      => get_the_title( $p ),
		'scores'     => is_array( $saved ) ? $saved : array(),
	);
}

/** Every listing that has a saved score: the report (AC-D29). */
function wpcg_lt_seo_report() {
	$ids  = get_posts(
		array(
			'post_type'      => 'at_biz_dir',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 200,
			'meta_key'       => WPCG_LT_META_SEO, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$rows = array();
	foreach ( $ids as $id ) {
		$s      = wpcg_lt_seo_get( $id )['scores'];
		$rows[] = array(
			'listing_id' => $id,
			'title'      => get_the_title( $id ),
			'url'        => get_permalink( $id ),
			'basic'      => isset( $s['basic'] ) ? $s['basic']['score'] : null,
			'featured'   => isset( $s['featured'] ) ? $s['featured']['score'] : null,
			'premium'    => isset( $s['premium'] ) ? $s['premium']['score'] : null,
			'latest'     => isset( $s['latest'] ) ? $s['latest'] : null,
			'at'         => isset( $s['latest'], $s[ $s['latest'] ] ) ? $s[ $s['latest'] ]['at'] : null,
		);
	}
	return $rows;
}

/** [wpcg_listing_seo_report]: the published report, basic vs premium per listing, with each check (staging). */
function wpcg_lt_seo_report_shortcode() {
	$rows = wpcg_lt_seo_report();
	if ( ! $rows ) {
		return '<p>No listing has been scored yet.</p>';
	}
	$h  = '<table class="wpcg-seo-report"><thead><tr><th>Listing</th><th>Basic page</th><th>Featured page</th><th>Premium page</th><th>Scored</th></tr></thead><tbody>';
	$sc = function ( $v ) {
		return null === $v ? '–' : (int) $v . ' / 100';
	};
	foreach ( $rows as $r ) {
		$h .= sprintf( '<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_url( $r['url'] ), esc_html( $r['title'] ), $sc( $r['basic'] ), $sc( $r['featured'] ), $sc( $r['premium'] ), esc_html( $r['at'] ? gmdate( 'j M Y H:i', strtotime( $r['at'] ) ) . ' UTC' : '' ) );
	}
	$h .= '</tbody></table>';
	foreach ( $rows as $r ) {
		$s = wpcg_lt_seo_get( $r['listing_id'] )['scores'];
		foreach ( array( 'basic', 'featured', 'premium' ) as $layout ) {
			if ( empty( $s[ $layout ]['checks'] ) ) {
				continue;
			}
			$h .= sprintf( '<details><summary>%s, %s page: %d / 100</summary><ul>', esc_html( $r['title'] ), esc_html( $layout ), (int) $s[ $layout ]['score'] );
			foreach ( $s[ $layout ]['checks'] as $id => $c ) {
				$h .= sprintf( '<li>%s %s (%d): %s</li>', $c['pass'] ? '&#10003;' : '&#10007;', esc_html( $id ), (int) $c['weight'], esc_html( $c['note'] ) );
			}
			$h .= '</ul></details>';
		}
	}
	return $h;
}
add_shortcode( 'wpcg_listing_seo_report', 'wpcg_lt_seo_report_shortcode' );
