<?php
/**
 * Site header and footer, in place of Kadence's builder versions.
 *
 * What you can change without code:
 *   Logo ............. Appearance → Customize → Site Identity
 *   Menus ............ Appearance → Menus (three WPSC locations)
 *   Email, phone, top-bar message, Register button ... Club Desk → Club details
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function () {
		remove_action( 'kadence_header', 'Kadence\header_markup' );
		remove_action( 'kadence_footer', 'Kadence\footer_markup' );
		add_action( 'kadence_header', 'fx_theme_header' );
		add_action( 'kadence_footer', 'fx_theme_footer' );
	},
	30
);

/** Logo plus the club name split over two lines, as in the design. */
function fx_theme_brand_mark( $class = '' ) {
	$name  = get_bloginfo( 'name' );
	$words = explode( ' ', $name );
	$last  = count( $words ) > 2 ? implode( ' ', array_splice( $words, -2 ) ) : '';
	$first = implode( ' ', $words );
	$logo  = get_theme_mod( 'custom_logo' );

	$html = '<a class="fx-brand ' . esc_attr( $class ) . '" href="' . esc_url( home_url( '/' ) ) . '">';
	if ( $logo ) {
		$html .= wp_get_attachment_image( $logo, 'medium', false, array( 'alt' => $name . ' logo' ) );
	}
	$html .= '<span><b>' . esc_html( $first ) . '</b>' . ( $last ? '<i>' . esc_html( $last ) . '</i>' : '' ) . '</span></a>';
	return $html;
}

function fx_theme_register_button( $class = 'fx-btn is-orange is-small' ) {
	$url = fx_theme_detail( 'register_url' );
	if ( ! $url ) {
		return '';
	}
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( fx_theme_detail( 'register_label', 'Register now' ) ) . ' →</a>';
}

/** Facebook and Instagram links from Club details, as icon links. Empty when neither is set. */
function fx_theme_social_links() {
	$icons = array(
		'facebook'  => '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.6-1.5h1.5V4.4c-.3 0-1.2-.1-2.2-.1-2.2 0-3.7 1.3-3.7 3.800v2.400H8.200v3h2.500V21z"/></svg>',
		'instagram' => '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 7.300a4.700 4.700 0 1 0 0 9.400 4.700 4.700 0 0 0 0-9.400zm0 7.700a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm4.900-8.900a1.100 1.100 0 1 0 0 2.200 1.100 1.100 0 0 0 0-2.200zM16.500 3h-9A4.500 4.500 0 0 0 3 7.500v9A4.500 4.500 0 0 0 7.500 21h9a4.500 4.500 0 0 0 4.500-4.500v-9A4.500 4.500 0 0 0 16.500 3zm2.800 13.500a2.800 2.800 0 0 1-2.800 2.800h-9a2.800 2.800 0 0 1-2.800-2.800v-9a2.800 2.800 0 0 1 2.800-2.800h9a2.800 2.800 0 0 1 2.800 2.800z"/></svg>',
	);
	$html  = '';
	foreach ( $icons as $key => $icon ) {
		$url = fx_theme_detail( $key );
		if ( $url ) {
			$html .= '<a class="fx-social__link" href="' . esc_url( $url ) . '" rel="noopener" aria-label="' . esc_attr( ucfirst( $key ) ) . '">' . $icon . '</a>';
		}
	}
	return $html ? '<span class="fx-social">' . $html . '</span>' : '';
}

/** Cart link with item count. Shown only when WooCommerce is active. */
function fx_theme_cart_link() {
	if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_get_cart_url' ) ) {
		return '';
	}
	$count = ( WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
	return '<a class="fx-cart" href="' . esc_url( wc_get_cart_url() ) . '" aria-label="Cart"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round" d="M3 4h2.500l2.200 11h10.600l2-8H6.500M9.500 19.500h.01M17 19.500h.01"/></svg>' . fx_theme_cart_count( $count ) . '</a>';
}

function fx_theme_cart_count( $count ) {
	return '<span class="fx-cart__count' . ( $count ? '' : ' is-empty' ) . '">' . (int) $count . '</span>';
}

// Keep the count right after "Add to cart" without a page reload, and on cached pages.
add_filter(
	'woocommerce_add_to_cart_fragments',
	static function ( $fragments ) {
		$fragments['span.fx-cart__count'] = fx_theme_cart_count( WC()->cart ? WC()->cart->get_cart_contents_count() : 0 );
		return $fragments;
	}
);
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( function_exists( 'WC' ) ) {
			wp_enqueue_script( 'wc-cart-fragments' );
		}
	},
	40
);

function fx_theme_header() {
	$email = fx_theme_detail( 'email' );
	$phone = fx_theme_detail( 'phone' );

	echo '<div class="fx-util"><span>' . esc_html( fx_theme_detail( 'tagline', get_bloginfo( 'description' ) ) ) . '</span><div>';
	if ( $email ) {
		echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
	}
	if ( $phone ) {
		echo '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
	}
	echo fx_theme_social_links(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_social_links.
	echo '</div></div>';

	echo '<header class="fx-hdr">';
	echo fx_theme_brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_brand_mark.
	echo '<div class="fx-hdr__tools">' . fx_theme_cart_link(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_cart_link.
	echo '<button class="fx-burger" type="button" aria-expanded="false" aria-controls="fx-nav" onclick="var n=document.getElementById(\'fx-nav\'),o=n.classList.toggle(\'is-open\');this.setAttribute(\'aria-expanded\',o)"><span></span><span></span><span></span><b class="screen-reader-text">Menu</b></button>';
	echo '</div>';
	echo '<nav id="fx-nav" class="fx-nav" aria-label="Main">';
	wp_nav_menu(
		array(
			'theme_location' => 'fx_theme_primary',
			'container'      => false,
			'depth'          => 3,
			'fallback_cb'    => false,
			'menu_class'     => 'fx-menu',
		)
	);
	echo fx_theme_register_button(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_register_button.
	echo '</nav></header>';
}

function fx_theme_footer() {
	$email   = fx_theme_detail( 'email' );
	$address = fx_theme_detail( 'address' );

	echo '<footer class="fx-ftr"><div class="fx-ftr__top"><div class="fx-ftr__brand">';
	echo fx_theme_brand_mark( 'is-large' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_brand_mark.
	echo '<p>' . esc_html( fx_theme_detail( 'tagline', get_bloginfo( 'description' ) ) ) . '</p></div><div class="fx-ftr__cols">';

	foreach ( array( 'fx_theme_explore' => 'Explore', 'fx_theme_involved' => 'Get involved' ) as $location => $heading ) {
		echo '<div><span class="fx-eyebrow is-light">' . esc_html( $heading ) . '</span>';
		wp_nav_menu(
			array(
				'theme_location' => $location,
				'container'      => false,
				'depth'          => 1,
				'fallback_cb'    => false,
				'menu_class'     => 'fx-ftr__menu',
			)
		);
		if ( 'fx_theme_involved' === $location ) {
			echo fx_theme_social_links(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fx_theme_social_links.
			echo '<ul class="fx-ftr__menu">';
			if ( $email ) {
				echo '<li><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></li>';
			}
			if ( $address ) {
				echo '<li>' . esc_html( $address ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	echo '</div></div><div class="fx-ftr__bot"><span>© ' . esc_html( wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ) ) . '</span><span>';
	echo '<a href="' . esc_url( home_url( '/wp-sitemap.xml' ) ) . '">Sitemap</a> <a href="' . esc_url( fx_theme_page_url( 'contact' ) ) . '">Contact</a>';
	if ( function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() ) {
		echo ' <a href="' . esc_url( get_privacy_policy_url() ) . '">Privacy</a>';
	}
	echo '</span></div></footer>';
}

/** The navy heading band at the top of inner pages. */
function fx_theme_page_hero( $tick, $title, $lead = '' ) {
	$html = '<section class="fx-phero"><p class="fx-tick">' . esc_html( $tick ) . '</p><h1 class="fx-d">' . esc_html( $title ) . '</h1>';
	if ( $lead ) {
		$html .= '<p class="fx-lead">' . esc_html( $lead ) . '</p>';
	}
	return $html . '</section>';
}
