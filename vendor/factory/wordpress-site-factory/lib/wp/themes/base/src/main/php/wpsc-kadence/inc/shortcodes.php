<?php
/**
 * The kit's own sections: one shortcode per dynamic section any business's site uses. Pages place these with a
 * Shortcode block; the headings and text around them are ordinary editable blocks. An industry pack adds its own
 * sections from its plugin (the sports-club pack: fx-sports-club/includes/sections.php; DP-022 W7 slice 3b).
 *
 * Every shortcode only reads data and returns escaped HTML.
 *
 *   [fx_theme_news count="3"]      latest posts
 *   [fx_theme_contact_list]        contact details       (the pack's details record)
 *   [fx_theme_register_button label=""]  the Register link (the pack's details record)
 *   [fx_theme_contact_form]        the contact form      (inc/contact-form.php)
 */

defined( 'ABSPATH' ) || exit;

/** News cards. Used by [fx_theme_news] and by the news archive template. */
function fx_theme_news_markup( array $posts, $layout = 'home' ) {
	if ( ! $posts ) {
		return fx_theme_empty( 'No news yet. Stories published in WordPress appear here.' );
	}
	$card = static function ( $post, $class, $size, $heading ) {
		$cats  = get_the_category( $post->ID );
		$html  = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( get_permalink( $post ) ) . '">';
		$html .= get_the_post_thumbnail( $post, $size, array( 'class' => 'fx-ph', 'loading' => false !== strpos( $class, 'is-lead' ) ? 'eager' : 'lazy' ) );
		$html .= '<span class="fx-story__text"><span class="fx-meta"><b>' . esc_html( $cats ? $cats[0]->name : 'News' ) . '</b><span>' . esc_html( get_the_date( 'd M Y', $post ) ) . '</span></span>';
		$html .= '<' . $heading . ' class="fx-d">' . esc_html( get_the_title( $post ) ) . '</' . $heading . '><span class="fx-link">Read story →</span></span></a>';
		return $html;
	};
	$lead = array_shift( $posts );
	$side = array_splice( $posts, 0, 2 );
	$html = '<div class="fx-news"><div class="fx-news__top">' . $card( $lead, 'fx-story is-lead', 'fx-card', 'h3' );
	if ( $side ) {
		$html .= '<div class="fx-news__side">';
		foreach ( $side as $post ) {
			$html .= $card( $post, 'fx-story is-side', 'fx-square', 'h3' );
		}
		$html .= '</div>';
	}
	$html .= '</div>';
	if ( 'archive' === $layout && $posts ) {
		$html .= '<div class="fx-news__grid">';
		foreach ( $posts as $post ) {
			$html .= $card( $post, 'fx-story is-grid', 'fx-card', 'h3' );
		}
		$html .= '</div>';
	}
	return $html . '</div>';
}

add_shortcode(
	'fx_theme_news',
	static function ( $atts ) {
		$atts = shortcode_atts( array( 'count' => 3 ), $atts, 'fx_theme_news' );
		return fx_theme_news_markup( get_posts( array( 'posts_per_page' => (int) $atts['count'], 'post_status' => 'publish' ) ), 'home' );
	}
);

// [fx_theme_register_button label="Membership form"] The Register link from the details record, as a button.
add_shortcode(
	'fx_theme_register_button',
	static function ( $atts ) {
		$atts = shortcode_atts( array( 'label' => '' ), $atts, 'fx_theme_register_button' );
		$url  = fx_theme_detail( 'register_url' );
		if ( ! $url ) {
			return '';
		}
		return '<a class="fx-btn is-orange" href="' . esc_url( $url ) . '">' . esc_html( $atts['label'] ? $atts['label'] : fx_theme_detail( 'register_label', 'Register now' ) ) . ' →</a>';
	}
);

add_shortcode(
	'fx_theme_contact_list',
	static function () {
		$email = fx_theme_detail( 'email' );
		$phone = fx_theme_detail( 'phone' );
		$html  = '<div class="fx-contact-list">';
		if ( $email ) {
			$html .= '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		}
		if ( $phone ) {
			$html .= '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
		}
		foreach ( array( 'address', 'hours' ) as $key ) {
			if ( fx_theme_detail( $key ) ) {
				$html .= '<span' . ( 'hours' === $key ? ' class="fx-muted"' : '' ) . '>' . esc_html( fx_theme_detail( $key ) ) . '</span>';
			}
		}
		return $html . '</div>';
	}
);
