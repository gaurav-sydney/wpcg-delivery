<?php
/**
 * A reusable desk section for "a list of things with a form".
 *
 * Most desk sections are the same shape: list the records, add one, edit one,
 * remove one. Each is described by a short config, which the industry pack
 * registers on fx_desk_register_modules, and this class does the rest, so a
 * new section is configuration, not new code.
 *
 * Field "store" says where a value lives on the record:
 *   meta (default) | title | content | excerpt | menu_order | thumbnail | term:<taxonomy>
 */

defined( 'ABSPATH' ) || exit;

class FX_Desk_Collection {

	/** @var array */
	private $c;

	public function __construct( array $config ) {
		$this->c = wp_parse_args(
			$config,
			array(
				'id'          => '',
				'slug'        => '',
				'label'       => '',
				'description' => '',
				'cap'         => FX_Desk_Roles::CAP_MANAGE,
				'post_type'   => '',
				'singular'    => 'item',
				'fields'      => array(),
				'orderby'     => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'meta_order'  => array(),   // Meta keys to sort the list by, in order.
				'summary'     => null,      // callable( WP_Post ): string shown under the title.
				'title_from'  => array(),   // Build the title from these field keys.
				'steps'       => array(),   // Optional wizard steps: label => array of field keys.
				'intro'       => '',
				'after_save'  => null,      // callable( int $post_id, bool $is_new ).
			)
		);
	}

	public function register( FX_Desk $desk ) {
		$desk->register_module(
			$this->c['id'],
			array(
				'label'       => $this->c['label'],
				'description' => $this->c['description'],
				'slug'        => $this->c['slug'] ? $this->c['slug'] : $this->c['id'],
				'cap'         => $this->c['cap'],
				'render'      => array( $this, 'render' ),
				'save'        => array( $this, 'save' ),
			)
		);
	}

	/* --------------------------------------------------------------------- */

	private function get( $id ) {
		$post = $id ? get_post( (int) $id ) : null;
		return ( $post && $post->post_type === $this->c['post_type'] && 'trash' !== $post->post_status ) ? $post : null;
	}

	private function all() {
		$posts = get_posts(
			array(
				'post_type'      => $this->c['post_type'],
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => $this->c['orderby'],
			)
		);
		if ( $this->c['meta_order'] ) {
			$keys = $this->c['meta_order'];
			usort(
				$posts,
				static function ( $a, $b ) use ( $keys ) {
					foreach ( $keys as $key ) {
						$cmp = strnatcmp( (string) get_post_meta( $a->ID, $key, true ), (string) get_post_meta( $b->ID, $key, true ) );
						if ( 0 !== $cmp ) {
							return $cmp;
						}
					}
					return 0;
				}
			);
		}
		return $posts;
	}

	private function value( $post, $key, array $field ) {
		if ( ! $post ) {
			return isset( $field['default'] ) ? $field['default'] : '';
		}
		$store = isset( $field['store'] ) ? $field['store'] : 'meta';
		switch ( $store ) {
			case 'title':
				return $post->post_title;
			case 'content':
				return $post->post_content;
			case 'excerpt':
				return $post->post_excerpt;
			case 'menu_order':
				return (string) $post->menu_order;
			case 'thumbnail':
				return (string) get_post_thumbnail_id( $post );
		}
		if ( 0 === strpos( $store, 'term:' ) ) {
			$terms = wp_get_object_terms( $post->ID, substr( $store, 5 ), array( 'fields' => 'ids' ) );
			return ( ! is_wp_error( $terms ) && $terms ) ? (string) $terms[0] : '';
		}
		return (string) get_post_meta( $post->ID, $key, true );
	}

	private function back( FX_Desk $desk ) {
		echo '<p><a class="fx-desk__back" href="' . esc_url( $desk->url( $this->c['id'] ) ) . '">← ' . esc_html( $this->c['label'] ) . '</a></p>';
	}

	/* ---------------------------------------------------------------------
	 * Display
	 * ------------------------------------------------------------------- */

	public function render( FX_Desk $desk ) {
		if ( ! post_type_exists( $this->c['post_type'] ) ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'This section is not available yet. The plugin that holds its data is not active.', 'fx-desk' ) . '</p></div>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view switches.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$id   = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		// phpcs:enable

		if ( 'edit' === $view ) {
			$this->render_form( $desk, $id );
		} else {
			$this->render_list( $desk );
		}
	}

	private function render_list( FX_Desk $desk ) {
		echo '<div class="fx-desk__head"><div><h2 class="fx-desk__title">' . esc_html( $this->c['label'] ) . '</h2>';
		if ( $this->c['intro'] ) {
			echo '<p class="fx-desk__sub">' . esc_html( $this->c['intro'] ) . '</p>';
		}
		echo '</div><a class="fx-desk__btn" href="' . esc_url( $desk->url( $this->c['id'], array( 'view' => 'edit' ) ) ) . '">+ ' . esc_html( sprintf( /* translators: %s: thing being added */ __( 'Add %s', 'fx-desk' ), $this->c['singular'] ) ) . '</a></div>';

		$posts = $this->all();
		if ( ! $posts ) {
			echo '<p class="fx-desk__empty">' . esc_html__( 'Nothing here yet.', 'fx-desk' ) . '</p>';
			return;
		}
		echo '<ul class="fx-desk__list">';
		foreach ( $posts as $post ) {
			$summary = is_callable( $this->c['summary'] ) ? (string) call_user_func( $this->c['summary'], $post ) : '';
			echo '<li class="fx-desk__row"><div class="fx-desk__match">';
			echo '<strong>' . esc_html( $post->post_title ? $post->post_title : __( '(no name)', 'fx-desk' ) ) . '</strong>';
			if ( $summary ) {
				echo '<span class="fx-desk__when">' . esc_html( $summary ) . '</span>';
			}
			if ( 'draft' === $post->post_status ) {
				echo '<span class="fx-desk__when">' . esc_html__( 'Hidden from the website', 'fx-desk' ) . '</span>';
			}
			echo '</div><div class="fx-desk__actions"><a class="fx-desk__btn is-quiet" href="' . esc_url( $desk->url( $this->c['id'], array( 'view' => 'edit', 'item' => $post->ID ) ) ) . '">' . esc_html__( 'Edit', 'fx-desk' ) . '</a></div></li>';
		}
		echo '</ul>';
	}

	private function render_field( $key, array $field, $value ) {
		$type     = isset( $field['type'] ) ? $field['type'] : 'text';
		$name     = 'f[' . $key . ']';
		$required = ! empty( $field['required'] ) ? ' required' : '';
		$wide     = in_array( $type, array( 'textarea', 'image' ), true ) ? ' class="is-full"' : '';

		echo '<label' . $wide . '><span>' . esc_html( $field['label'] ) . ( $required ? '' : ' <em>' . esc_html__( '(optional)', 'fx-desk' ) . '</em>' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string.

		switch ( $type ) {
			case 'textarea':
				echo '<textarea name="' . esc_attr( $name ) . '" rows="4"' . $required . '>' . esc_textarea( $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'select':
			case 'term':
				$options = isset( $field['options'] ) ? $field['options'] : array();
				if ( 'term' === $type ) {
					$terms = get_terms(
						array(
							'taxonomy'   => $field['taxonomy'],
							'hide_empty' => false,
						)
					);
					if ( ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$options[ (string) $term->term_id ] = $term->name;
						}
					}
				}
				echo '<select name="' . esc_attr( $name ) . '"' . $required . '><option value="">' . esc_html__( 'Choose…', 'fx-desk' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $options as $option => $text ) {
					echo '<option value="' . esc_attr( $option ) . '"' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $text ) . '</option>';
				}
				echo '</select>';
				break;
			case 'image':
				if ( $value ) {
					echo wp_get_attachment_image( (int) $value, 'medium', false, array( 'class' => 'fx-desk__thumb' ) );
				}
				echo '<input type="file" name="file_' . esc_attr( $key ) . '" accept="image/jpeg,image/png,image/webp">';
				break;
			default:
				$html = array( 'url' => 'url', 'email' => 'email', 'number' => 'number', 'time' => 'time' );
				$attr = 'number' === $type ? ' step="any" inputmode="decimal"' : '';
				echo '<input type="' . esc_attr( isset( $html[ $type ] ) ? $html[ $type ] : 'text' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $attr . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		if ( ! empty( $field['help'] ) ) {
			echo '<small>' . esc_html( $field['help'] ) . '</small>';
		}
		echo '</label>';
	}

	private function render_form( FX_Desk $desk, $id ) {
		$post = $this->get( $id );
		$this->back( $desk );
		if ( $id && ! $post ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'That item could not be found.', 'fx-desk' ) . '</p></div>';
			return;
		}

		echo '<form class="fx-desk__card" method="post" enctype="multipart/form-data" action="' . esc_url( $desk->url( $this->c['id'] ) ) . '">';
		echo $desk->form_fields( $this->c['id'], 'save' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<input type="hidden" name="item_id" value="' . esc_attr( $post ? $post->ID : 0 ) . '">';
		/* translators: %s: thing being edited */
		echo '<h2 class="fx-desk__title">' . esc_html( sprintf( $post ? __( 'Edit %s', 'fx-desk' ) : __( 'Add %s', 'fx-desk' ), $this->c['singular'] ) ) . '</h2>';

		// With steps, the same form is laid out as a numbered walk-through.
		$groups = $this->c['steps'] ? $this->c['steps'] : array( '' => array_keys( $this->c['fields'] ) );
		$number = 0;
		foreach ( $groups as $heading => $keys ) {
			++$number;
			if ( $heading ) {
				echo '<div class="fx-desk__step"><span>' . esc_html( $number ) . '</span><h3>' . esc_html( $heading ) . '</h3></div>';
			}
			echo '<div class="fx-desk__grid">';
			foreach ( $keys as $key ) {
				if ( isset( $this->c['fields'][ $key ] ) ) {
					$this->render_field( $key, $this->c['fields'][ $key ], $this->value( $post, $key, $this->c['fields'][ $key ] ) );
				}
			}
			echo '</div>';
		}

		$status = $post ? $post->post_status : 'publish';
		echo '<fieldset class="fx-desk__choices"><legend>' . esc_html__( 'Show on the website?', 'fx-desk' ) . '</legend>';
		echo '<label><input type="radio" name="visibility" value="publish"' . checked( $status, 'publish', false ) . '> ' . esc_html__( 'Yes, show it', 'fx-desk' ) . '</label>';
		echo '<label><input type="radio" name="visibility" value="draft"' . checked( $status, 'draft', false ) . '> ' . esc_html__( 'No, keep it hidden for now', 'fx-desk' ) . '</label>';
		echo '</fieldset>';

		echo '<button class="fx-desk__btn is-wide" type="submit">' . esc_html__( 'Save', 'fx-desk' ) . '</button>';
		echo '</form>';

		if ( $post ) {
			echo '<form class="fx-desk__remove" method="post" action="' . esc_url( $desk->url( $this->c['id'] ) ) . '">';
			echo $desk->form_fields( $this->c['id'], 'remove' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			echo '<input type="hidden" name="item_id" value="' . esc_attr( $post->ID ) . '">';
			echo '<label><input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'Yes, remove this', 'fx-desk' ) . '</label> ';
			echo '<button class="fx-desk__btn is-quiet" type="submit">' . esc_html__( 'Remove', 'fx-desk' ) . '</button>';
			echo '<small>' . esc_html__( 'Removed items go to the bin and can be restored by the site owner.', 'fx-desk' ) . '</small>';
			echo '</form>';
		}
	}

	/* ---------------------------------------------------------------------
	 * Saving. Login, permission and nonce are already checked by FX_Desk.
	 * ------------------------------------------------------------------- */

	public function save( array $post, FX_Desk $desk ) {
		if ( ! post_type_exists( $this->c['post_type'] ) ) {
			return array( 'type' => 'error', 'message' => __( 'This section is not available.', 'fx-desk' ) );
		}
		$action  = isset( $post['fx_desk_action'] ) ? sanitize_key( $post['fx_desk_action'] ) : '';
		$item_id = isset( $post['item_id'] ) ? absint( $post['item_id'] ) : 0;
		$item    = $this->get( $item_id );
		if ( $item_id && ! $item ) {
			return array( 'type' => 'error', 'message' => __( 'That item could not be found.', 'fx-desk' ) );
		}

		if ( 'remove' === $action ) {
			if ( ! $item || empty( $post['confirm'] ) ) {
				return array( 'type' => 'error', 'message' => __( 'Tick the box to confirm before removing.', 'fx-desk' ) );
			}
			wp_trash_post( $item->ID );
			/* translators: %s: item name */
			return array( 'message' => sprintf( __( 'Removed: %s.', 'fx-desk' ), $item->post_title ) );
		}
		if ( 'save' !== $action ) {
			return array( 'type' => 'error', 'message' => __( 'Nothing was saved.', 'fx-desk' ) );
		}

		$back   = $desk->url( $this->c['id'], array_filter( array( 'view' => 'edit', 'item' => $item_id ) ) );
		$input  = ( isset( $post['f'] ) && is_array( $post['f'] ) ) ? $post['f'] : array();
		$values = array();
		foreach ( $this->c['fields'] as $key => $field ) {
			if ( 'image' === $field['type'] ) {
				continue;
			}
			$raw = isset( $input[ $key ] ) ? $input[ $key ] : '';
			if ( 'term' === $field['type'] ) {
				$values[ $key ] = ( absint( $raw ) && term_exists( absint( $raw ), $field['taxonomy'] ) ) ? (string) absint( $raw ) : '';
			} elseif ( function_exists( 'fx_content_sanitize' ) ) {
				$values[ $key ] = fx_content_sanitize( $raw, $field );
			} else {
				$values[ $key ] = sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
			}
			if ( ! empty( $field['required'] ) && '' === $values[ $key ] ) {
				/* translators: %s: field label */
				return array( 'type' => 'error', 'message' => sprintf( __( 'Please fill in "%s".', 'fx-desk' ), $field['label'] ), 'redirect' => $back );
			}
		}

		$data = array(
			'post_type'   => $this->c['post_type'],
			'post_status' => ( isset( $post['visibility'] ) && 'draft' === $post['visibility'] ) ? 'draft' : 'publish',
		);
		foreach ( $this->c['fields'] as $key => $field ) {
			$store = isset( $field['store'] ) ? $field['store'] : 'meta';
			if ( 'title' === $store ) {
				$data['post_title'] = $values[ $key ];
			} elseif ( 'content' === $store ) {
				$data['post_content'] = $values[ $key ];
			} elseif ( 'excerpt' === $store ) {
				$data['post_excerpt'] = $values[ $key ];
			} elseif ( 'menu_order' === $store ) {
				$data['menu_order'] = (int) $values[ $key ];
			}
		}
		if ( $this->c['title_from'] ) {
			$parts = array();
			foreach ( $this->c['title_from'] as $key ) {
				$parts[] = isset( $values[ $key ] ) ? $values[ $key ] : '';
			}
			$data['post_title'] = trim( implode( ' ', array_filter( $parts ) ) );
		}

		if ( $item ) {
			$data['ID'] = $item->ID;
			$id         = wp_update_post( wp_slash( $data ), true );
		} else {
			$data['post_author'] = get_current_user_id();
			$id                  = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			return array( 'type' => 'error', 'message' => __( 'That could not be saved. Please try again.', 'fx-desk' ), 'redirect' => $back );
		}

		foreach ( $this->c['fields'] as $key => $field ) {
			$store = isset( $field['store'] ) ? $field['store'] : 'meta';
			if ( 'meta' === $store && 'image' !== $field['type'] ) {
				update_post_meta( $id, $key, wp_slash( $values[ $key ] ) );
			} elseif ( 0 === strpos( $store, 'term:' ) ) {
				wp_set_object_terms( $id, $values[ $key ] ? array( (int) $values[ $key ] ) : array(), substr( $store, 5 ) );
			}
		}

		$warning = $this->save_images( $id );

		update_post_meta(
			$id,
			'_fx_desk_last_edit',
			array(
				'user' => get_current_user_id(),
				'time' => current_time( 'mysql' ),
				'what' => $item ? 'edited' : 'added',
			)
		);
		if ( is_callable( $this->c['after_save'] ) ) {
			call_user_func( $this->c['after_save'], (int) $id, ! $item );
		}

		/* translators: %s: item name */
		$message = sprintf( __( 'Saved: %s.', 'fx-desk' ), get_the_title( $id ) );
		return array( 'message' => $warning ? $message . ' ' . $warning : $message );
	}

	/** Handle photo uploads. Returns a warning string, or '' when all is well. */
	private function save_images( $post_id ) {
		foreach ( $this->c['fields'] as $key => $field ) {
			$input = 'file_' . $key;
			if ( 'image' !== $field['type'] || empty( $_FILES[ $input ]['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in FX_Desk.
				continue;
			}
			if ( (int) $_FILES[ $input ]['size'] > 5 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				return __( 'The photo was not saved because it is larger than 5 MB.', 'fx-desk' );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment = media_handle_upload(
				$input,
				$post_id,
				array(),
				array(
					'test_form' => false,
					'mimes'     => array(
						'jpg|jpeg' => 'image/jpeg',
						'png'      => 'image/png',
						'webp'     => 'image/webp',
					),
				)
			);
			if ( is_wp_error( $attachment ) ) {
				return __( 'The photo was not saved. Use a JPG, PNG or WebP image.', 'fx-desk' );
			}
			if ( 'thumbnail' === ( isset( $field['store'] ) ? $field['store'] : '' ) ) {
				set_post_thumbnail( $post_id, $attachment );
			} else {
				update_post_meta( $post_id, $key, (int) $attachment );
			}
		}
		return '';
	}
}
