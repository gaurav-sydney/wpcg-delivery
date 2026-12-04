<?php
/**
 * The details record (email, phone, links) shown across the site. Its fields, option and name come from FX Content
 * (fx_details_fields, fx_details_option, fx_details_label), which the industry pack sets.
 */

defined( 'ABSPATH' ) || exit;

class FX_Desk_Details {

	const ID = 'details';

	public static function register( FX_Desk $desk ) {
		if ( ! function_exists( 'fx_details_fields' ) || ! fx_details_fields() ) {
			return;
		}
		$label = fx_details_label();
		$desk->register_module(
			self::ID,
			array(
				'label'       => $label,
				'description' => __( 'Contact details and registration links.', 'fx-desk' ),
				'slug'        => sanitize_title( $label ),
				'cap'         => FX_Desk_Roles::CAP_MANAGE,
				'render'      => array( __CLASS__, 'render' ),
				'save'        => array( __CLASS__, 'save' ),
			)
		);
	}

	public static function render( FX_Desk $desk ) {
		echo '<form class="fx-desk__card" method="post" action="' . esc_url( $desk->url( self::ID ) ) . '">';
		echo $desk->form_fields( self::ID, 'save' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<h2 class="fx-desk__title">' . esc_html( fx_details_label() ) . '</h2>';
		echo '<p class="fx-desk__sub">' . esc_html__( 'Change these once and they update in the header, footer and Contact page.', 'fx-desk' ) . '</p>';
		echo '<div class="fx-desk__grid">';
		foreach ( fx_details_fields() as $key => $field ) {
			$type = in_array( $field['type'], array( 'url', 'email' ), true ) ? $field['type'] : 'text';
			echo '<label><span>' . esc_html( $field['label'] ) . '</span><input type="' . esc_attr( $type ) . '" name="f[' . esc_attr( $key ) . ']" value="' . esc_attr( fx_detail( $key ) ) . '"></label>';
		}
		echo '</div><button class="fx-desk__btn is-wide" type="submit">' . esc_html__( 'Save', 'fx-desk' ) . '</button></form>';
	}

	public static function save( array $post, FX_Desk $desk ) {
		$input = ( isset( $post['f'] ) && is_array( $post['f'] ) ) ? $post['f'] : array();
		$clean = array();
		foreach ( fx_details_fields() as $key => $field ) {
			$clean[ $key ] = fx_content_sanitize( isset( $input[ $key ] ) ? $input[ $key ] : '', $field );
		}
		update_option( fx_details_option(), $clean );
		/* translators: %s: what the details record is called, e.g. "Club details". */
		return array( 'message' => sprintf( __( '%s saved.', 'fx-desk' ), fx_details_label() ) );
	}
}
