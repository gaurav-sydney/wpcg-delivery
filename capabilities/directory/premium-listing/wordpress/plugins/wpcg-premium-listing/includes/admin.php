<?php
/**
 * "Premium page" box on the listing edit screen. Committee members fill it in; empty fields hide their section.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'add_meta_boxes_at_biz_dir',
	function () {
		add_meta_box( 'wpcg-premium', 'Premium page (WPCG)', 'wpcg_pl_meta_box', 'at_biz_dir', 'normal', 'default' );
	}
);

/**
 * Text fields of the box: key => [label, type, help].
 *
 * @return array
 */
function wpcg_pl_fields() {
	return array(
		'tagline'     => array( 'One-line tagline', 'text', 'Shown under the name and in the search description. Leave empty to use the listing\'s own tagline.' ),
		'copy'        => array( 'Long description (300 to 500 words)', 'html', 'Written by WPCG from facts the business supplied. Shown only once marked approved, or as a labelled draft in demo mode.' ),
		'copy_status' => array( 'Description status', 'select:draft,approved', 'Approved means the business has signed it off.' ),
		'book_url'    => array( 'Booking link', 'url', 'A current booking page. Leave empty if there is none.' ),
		'book_label'  => array( 'Booking button text', 'text', 'For example "Book a class".' ),
		'hours'       => array( 'Opening hours (JSON)', 'textarea', 'One entry per day the business confirmed, e.g. {"monday":"09:00-17:00","sunday":"closed"}. Days left out show nothing.' ),
		'gallery'     => array( 'Gallery image IDs', 'text', 'Comma-separated media IDs of photos the business supplied. Give each photo alt text in the media library.' ),
		'faqs'        => array( 'Extra FAQs', 'textarea', "Q: question\nA: answer. Answers must come from the business. Location and contact FAQs are added automatically." ),
		'gbp_review'  => array( 'Google review link (optional)', 'url', 'Only if WPCG manages or the business shares its Google Business Profile.' ),
		'gbp_maps'    => array( 'Google Maps profile link (optional)', 'url', '' ),
		'organizer'   => array( 'Events organiser ID', 'number', 'The Events Calendar organiser record for this business. Its events show on the page.' ),
		'related'     => array( 'Related post IDs', 'text', 'Comma-separated Local Guide or news post IDs. News that names the business is found automatically.' ),
		'schema_type' => array( 'Schema type', 'text', 'schema.org type such as LocalBusiness, ChildCare, Restaurant. Default LocalBusiness.' ),
	);
}

/**
 * Render the box.
 *
 * @param WP_Post $post Listing.
 */
function wpcg_pl_meta_box( $post ) {
	wp_nonce_field( 'wpcg_pl_save', 'wpcg_pl_nonce' );
	$get = function ( $k ) use ( $post ) {
		return (string) get_post_meta( $post->ID, WPCG_PL_META[ $k ], true );
	};
	echo '<p><label><input type="checkbox" name="wpcg_pl[enabled]" value="1"' . checked( $get( 'enabled' ), '1', false ) . '> <strong>Use the premium page for this listing</strong></label></p>';
	echo '<p><label><input type="checkbox" name="wpcg_pl[demo]" value="1"' . checked( $get( 'demo' ), '1', false ) . '> Demo mode: show empty sections as labelled samples (for showing the offer to businesses)</label></p>';
	echo '<p><label><input type="checkbox" name="wpcg_pl[hide_street]" value="1"' . checked( $get( 'hide_street' ), '1', false ) . '> Show suburb only, no street address or map pin</label></p>';
	echo '<table class="form-table" role="presentation">';
	foreach ( wpcg_pl_fields() as $k => $f ) {
		$id  = 'wpcg-pl-' . $k;
		$val = $get( $k );
		echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
		if ( 'html' === $f[1] || 'textarea' === $f[1] ) {
			echo '<textarea class="large-text" rows="' . ( 'html' === $f[1] ? 10 : 4 ) . '" id="' . esc_attr( $id ) . '" name="wpcg_pl[' . esc_attr( $k ) . ']">' . esc_textarea( $val ) . '</textarea>';
		} elseif ( 0 === strpos( $f[1], 'select:' ) ) {
			echo '<select id="' . esc_attr( $id ) . '" name="wpcg_pl[' . esc_attr( $k ) . ']">';
			foreach ( explode( ',', substr( $f[1], 7 ) ) as $opt ) {
				echo '<option value="' . esc_attr( $opt ) . '"' . selected( $val ?: 'draft', $opt, false ) . '>' . esc_html( ucfirst( $opt ) ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<input class="regular-text" type="' . esc_attr( $f[1] ) . '" id="' . esc_attr( $id ) . '" name="wpcg_pl[' . esc_attr( $k ) . ']" value="' . esc_attr( $val ) . '">';
		}
		if ( $f[2] ) {
			echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</table>';
}

add_action(
	'save_post_at_biz_dir',
	function ( $post_id ) {
		if ( ! isset( $_POST['wpcg_pl_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wpcg_pl_nonce'] ) ), 'wpcg_pl_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['wpcg_pl'] ) && is_array( $_POST['wpcg_pl'] ) ? wp_unslash( $_POST['wpcg_pl'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field sanitised below.
		foreach ( array( 'enabled', 'demo', 'hide_street' ) as $flag ) {
			update_post_meta( $post_id, WPCG_PL_META[ $flag ], empty( $in[ $flag ] ) ? '0' : '1' );
		}
		foreach ( wpcg_pl_fields() as $k => $f ) {
			$v = isset( $in[ $k ] ) ? (string) $in[ $k ] : '';
			switch ( $f[1] ) {
				case 'html':
					$v = wp_kses_post( $v );
					break;
				case 'url':
					$v = esc_url_raw( $v );
					break;
				case 'number':
					$v = $v ? (string) absint( $v ) : '';
					break;
				case 'textarea':
					$v = sanitize_textarea_field( $v );
					if ( 'hours' === $k && '' !== $v && null === json_decode( $v, true ) ) {
						$v = ''; // Not valid JSON: store nothing rather than a broken value.
					}
					break;
				default:
					$v = sanitize_text_field( $v );
			}
			if ( '' === $v ) {
				delete_post_meta( $post_id, WPCG_PL_META[ $k ] );
			} else {
				update_post_meta( $post_id, WPCG_PL_META[ $k ], $v );
			}
		}
	}
);
