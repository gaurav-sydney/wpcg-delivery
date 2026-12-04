<?php
/**
 * Plugin Name: FX Content
 * Description: Turns a schema list into a site's own content types, their REST fields, wp-admin field boxes and sanitised saves, plus one shared details record. Data only: it draws no pages. The schema comes from an industry pack plugin.
 * Version: 0.2.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: FRACTEDGE
 * Text Domain: fx-content
 */

defined( 'ABSPATH' ) || exit;

define( 'FX_CONTENT_VERSION', '0.2.0' );

/**
 * Every content type and its fields, from the industry pack (filter `fx_content_schema`). Empty without a pack.
 *
 * One entry per post type:
 *   post_type => array( singular, plural, public, slug (when public), icon, fields => array( key => field ) )
 * A field: label, type (text|textarea|url|email|number|time|select|image), options (select), required, help, and
 * store, which says where the value lives: meta (default) | title | content | excerpt | menu_order | thumbnail.
 */
function fx_content_schema() {
	$schema = apply_filters( 'fx_content_schema', array() );
	return is_array( $schema ) ? $schema : array();
}

/** The details record's fields, from the pack (filter `fx_details_fields`). */
function fx_details_fields() {
	$fields = apply_filters( 'fx_details_fields', array() );
	return is_array( $fields ) ? $fields : array();
}

/** The option that holds the details record (filter `fx_details_option`). */
function fx_details_option() {
	return (string) apply_filters( 'fx_details_option', 'fx_details' );
}

/** What the details record is called in wp-admin (filter `fx_details_label`). */
function fx_details_label() {
	return (string) apply_filters( 'fx_details_label', 'Site details' );
}

/** Read one detail, e.g. fx_detail( 'email' ). */
function fx_detail( $key, $fallback = '' ) {
	$details = get_option( fx_details_option(), array() );
	return ( is_array( $details ) && isset( $details[ $key ] ) && '' !== $details[ $key ] ) ? $details[ $key ] : $fallback;
}

/** Clean one submitted value according to its field type. */
function fx_content_sanitize( $value, array $field ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	switch ( isset( $field['type'] ) ? $field['type'] : 'text' ) {
		case 'textarea':
			return sanitize_textarea_field( $value );
		case 'url':
			return esc_url_raw( trim( $value ) );
		case 'email':
			return sanitize_email( $value );
		case 'number':
			return '' === trim( $value ) ? '' : (string) ( 0 + preg_replace( '/[^0-9.\-]/', '', $value ) );
		case 'time':
			return preg_match( '/^([01]\d|2[0-3]):[0-5]\d/', $value, $m ) ? $m[0] : '';
		case 'select':
			return ( isset( $field['options'] ) && array_key_exists( $value, $field['options'] ) ) ? $value : '';
		default:
			return sanitize_text_field( $value );
	}
}

/** Register the schema's post types and meta fields. Runs on init; callable again after the schema changes. */
function fx_content_register() {
	foreach ( fx_content_schema() as $type => $def ) {
		$public = ! empty( $def['public'] );
		register_post_type(
			$type,
			array(
				'labels'              => array(
					'name'          => $def['plural'],
					'singular_name' => $def['singular'],
					'add_new_item'  => 'Add ' . strtolower( $def['singular'] ),
					'edit_item'     => 'Edit ' . strtolower( $def['singular'] ),
					'menu_name'     => $def['plural'],
				),
				'public'              => $public,
				'publicly_queryable'  => $public,
				'exclude_from_search' => ! $public,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => $public ? array( 'slug' => $def['slug'], 'with_front' => false ) : false,
				'menu_icon'           => isset( $def['icon'] ) ? $def['icon'] : null,
				'menu_position'       => 26,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ),
			)
		);

		foreach ( $def['fields'] as $key => $field ) {
			if ( isset( $field['store'] ) && 'meta' !== $field['store'] ) {
				continue;
			}
			register_post_meta(
				$type,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						return fx_content_sanitize( $value, $field );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}
}
add_action( 'init', 'fx_content_register', 9 );

// wp-admin field boxes, when Advanced Custom Fields (or Secure Custom Fields) is active.
add_action(
	'acf/init',
	static function () {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		$map = array( 'text' => 'text', 'textarea' => 'textarea', 'url' => 'url', 'email' => 'email', 'number' => 'number', 'time' => 'text', 'select' => 'select' );
		foreach ( fx_content_schema() as $type => $def ) {
			$fields = array();
			foreach ( $def['fields'] as $key => $field ) {
				if ( isset( $field['store'] ) && 'meta' !== $field['store'] ) {
					continue;
				}
				$acf = array(
					'key'          => 'field_' . $type . '_' . $key,
					'name'         => $key,
					'label'        => $field['label'],
					'type'         => isset( $map[ $field['type'] ] ) ? $map[ $field['type'] ] : 'text',
					'instructions' => isset( $field['help'] ) ? $field['help'] : '',
					'required'     => ! empty( $field['required'] ) ? 1 : 0,
				);
				if ( 'select' === $field['type'] ) {
					$acf['choices'] = $field['options'];
				}
				if ( 'time' === $field['type'] ) {
					$acf['placeholder'] = '16:00';
				}
				$fields[] = $acf;
			}
			acf_add_local_field_group(
				array(
					'key'      => 'group_' . $type,
					'title'    => $def['singular'] . ' details',
					'fields'   => $fields,
					'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => $type ) ) ),
					'position' => 'acf_after_title',
				)
			);
		}
	}
);

// [fx_detail key="email"] for use in pages, headers and footers.
add_shortcode(
	'fx_detail',
	static function ( $atts ) {
		$atts = shortcode_atts( array( 'key' => '', 'fallback' => '' ), $atts, 'fx_detail' );
		return esc_html( fx_detail( sanitize_key( $atts['key'] ), $atts['fallback'] ) );
	}
);

// Settings → <details label>, so the site owner can see and edit the same record in wp-admin.
add_action(
	'admin_init',
	static function () {
		register_setting(
			'fx_details',
			fx_details_option(),
			array(
				'type'              => 'array',
				'sanitize_callback' => static function ( $input ) {
					$clean = array();
					foreach ( fx_details_fields() as $key => $field ) {
						$clean[ $key ] = fx_content_sanitize( isset( $input[ $key ] ) ? $input[ $key ] : '', $field );
					}
					return $clean;
				},
			)
		);
	}
);
add_action(
	'admin_menu',
	static function () {
		if ( ! fx_details_fields() ) {
			return;
		}
		$label = fx_details_label();
		add_options_page(
			$label,
			$label,
			'manage_options',
			'fx-details',
			static function () use ( $label ) {
				echo '<div class="wrap"><h1>' . esc_html( $label ) . '</h1><p>Used in the header, footer and Contact page.</p><form method="post" action="options.php">';
				settings_fields( 'fx_details' );
				echo '<table class="form-table" role="presentation">';
				foreach ( fx_details_fields() as $key => $field ) {
					printf(
						'<tr><th scope="row"><label for="fx_cd_%1$s">%2$s</label></th><td><input class="regular-text" type="text" id="fx_cd_%1$s" name="%4$s[%1$s]" value="%3$s"></td></tr>',
						esc_attr( $key ),
						esc_html( $field['label'] ),
						esc_attr( fx_detail( $key ) ),
						esc_attr( fx_details_option() )
					);
				}
				echo '</table>';
				submit_button();
				echo '</form></div>';
			}
		);
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		// Make public content types' URLs work straight away.
		set_transient( 'fx_content_flush', 1, 60 );
	}
);
add_action(
	'init',
	static function () {
		$fingerprint = FX_CONTENT_VERSION . ':' . md5( wp_json_encode( array_keys( fx_content_schema() ) ) );
		if ( get_transient( 'fx_content_flush' ) || get_option( 'fx_content_version' ) !== $fingerprint ) {
			delete_transient( 'fx_content_flush' );
			update_option( 'fx_content_version', $fingerprint, false );
			flush_rewrite_rules( false );
		}
	},
	99
);
