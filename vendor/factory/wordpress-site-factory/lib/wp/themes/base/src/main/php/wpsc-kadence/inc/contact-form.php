<?php
/**
 * [fx_theme_contact_form] A plain enquiry form that emails the club address
 * from Club details. No entries are stored.
 */

defined( 'ABSPATH' ) || exit;

function fx_theme_contact_topics() {
	return apply_filters( 'fx_theme_contact_topics', array( 'Programs', 'Venue hire', 'Membership', 'Volunteer or paid gig', 'Other' ) );
}

add_action(
	'template_redirect',
	static function () {
		if ( empty( $_POST['fx_theme_contact'] ) ) {
			return;
		}
		$back = wp_get_referer() ? wp_get_referer() : fx_theme_page_url( 'contact' );
		$fail = static function ( $code ) use ( $back ) {
			wp_safe_redirect( add_query_arg( 'enquiry', $code, remove_query_arg( 'enquiry', $back ) ) . '#fx-contact' );
			exit;
		};
		$nonce = isset( $_POST['_fx_theme_contact'] ) ? sanitize_text_field( wp_unslash( $_POST['_fx_theme_contact'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'fx_theme_contact' ) || ! empty( $_POST['website'] ) ) {
			$fail( 'error' );
		}
		$name    = isset( $_POST['fx_theme_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fx_theme_name'] ) ) : '';
		$email   = isset( $_POST['fx_theme_email'] ) ? sanitize_email( wp_unslash( $_POST['fx_theme_email'] ) ) : '';
		$topic   = isset( $_POST['fx_theme_topic'] ) ? sanitize_text_field( wp_unslash( $_POST['fx_theme_topic'] ) ) : '';
		$message = isset( $_POST['fx_theme_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['fx_theme_message'] ) ) : '';
		if ( '' === $name || ! is_email( $email ) || '' === $message ) {
			$fail( 'missing' );
		}
		if ( get_transient( 'fx_theme_contact_' . md5( $email ) ) ) {
			$fail( 'wait' );
		}
		$topic = in_array( $topic, fx_theme_contact_topics(), true ) ? $topic : 'Other';
		$to    = fx_theme_detail( 'email', get_option( 'admin_email' ) );
		$sent  = wp_mail(
			$to,
			sprintf( '[%s] Website enquiry: %s', get_bloginfo( 'name' ), $topic ),
			"Name: $name\nEmail: $email\nTopic: $topic\n\n$message\n",
			array( 'Reply-To: ' . $name . ' <' . $email . '>' )
		);
		set_transient( 'fx_theme_contact_' . md5( $email ), 1, MINUTE_IN_SECONDS );
		$fail( $sent ? 'sent' : 'error' );
	}
);

add_shortcode(
	'fx_theme_contact_form',
	static function () {
		$notes = array(
			'sent'    => 'Thanks. Your enquiry has been sent and we will be in touch.',
			'missing' => 'Please add your name, a valid email and a message.',
			'wait'    => 'Your enquiry was just sent. Please wait a minute before sending another.',
			'error'   => 'Sorry, that could not be sent. Please email us instead.',
		);
		$state = isset( $_GET['enquiry'] ) ? sanitize_key( wp_unslash( $_GET['enquiry'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$html  = '<form id="fx-contact" class="fx-form" method="post">';
		if ( isset( $notes[ $state ] ) ) {
			$html .= '<p class="fx-form__note' . ( 'sent' === $state ? ' is-ok' : '' ) . '" role="status">' . esc_html( $notes[ $state ] ) . '</p>';
		}
		$html .= wp_nonce_field( 'fx_theme_contact', '_fx_theme_contact', true, false ) . '<input type="hidden" name="fx_theme_contact" value="1">';
		$html .= '<p class="fx-form__hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
		$html .= '<div class="fx-form__row"><label>Name<input type="text" name="fx_theme_name" required autocomplete="name"></label><label>Email<input type="email" name="fx_theme_email" required autocomplete="email"></label></div>';
		$html .= '<label>How can we help?<select name="fx_theme_topic">';
		foreach ( fx_theme_contact_topics() as $topic ) {
			$html .= '<option>' . esc_html( $topic ) . '</option>';
		}
		$html .= '</select></label><label>Message<textarea name="fx_theme_message" rows="6" required></textarea></label>';
		return $html . '<button class="fx-btn is-orange" type="submit">Send enquiry →</button></form>';
	}
);
