<?php
/**
 * The desk shell: module registry, pages, the [fx_desk] shortcode,
 * and one guarded entry point for every save.
 *
 * A module is a label, a permission, a render callback and a save callback.
 * Modules never talk to each other, so adding or removing one cannot break
 * another.
 */

defined( 'ABSPATH' ) || exit;

class FX_Desk {

	const PAGES_OPTION = 'fx_desk_pages';

	/** @var FX_Desk|null */
	private static $instance = null;

	/** @var array<string,array> */
	private $modules = array();

	/** What the desk is called on its pages (filter `fx_desk_title`; the pack sets it). Its home page slug follows it unless `fx_desk_slug` says otherwise. */
	public static function title() {
		return (string) apply_filters( 'fx_desk_title', __( 'Desk', 'fx-desk' ) );
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'fx_desk', array( $this, 'shortcode' ) );
		add_action( 'wp_loaded', array( $this, 'handle_post' ) );
		add_action( 'template_redirect', array( $this, 'no_cache' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
	}

	/* ---------------------------------------------------------------------
	 * Activation
	 * ------------------------------------------------------------------- */

	public static function activate() {
		// Roles and pages are made on the next page load (maybe_upgrade), once every plugin, the pack's included,
		// has loaded and registered its sections and roles.
		delete_option( 'fx_desk_version' );
	}

	/** Runs once per plugin version: refresh roles, create any missing desk pages. */
	public function maybe_upgrade() {
		$pages   = (array) get_option( self::PAGES_OPTION, array() );
		$missing = array_diff( array_merge( array( 'home' ), array_keys( $this->modules ) ), array_keys( $pages ) );
		$current = get_option( 'fx_desk_version' ) === FX_DESK_VERSION;

		// A section added later (for example when another plugin is activated) still gets its page.
		if ( $current && ! $missing ) {
			return;
		}
		if ( $current ) {
			$this->install_pages();
			return;
		}
		FX_Desk_Roles::install();
		$this->install_pages();
		update_option( 'fx_desk_version', FX_DESK_VERSION, false );
	}

	/** Create a page for the desk home and for each module. Existing pages are never overwritten. */
	public function install_pages() {
		$pages = get_option( self::PAGES_OPTION, array() );
		if ( ! is_array( $pages ) ) {
			$pages = array();
		}

		$wanted = array(
			'home' => array(
				'title'   => self::title(),
				'slug'    => sanitize_title( apply_filters( 'fx_desk_slug', self::title() ) ),
				'content' => '[fx_desk]',
			),
		);
		foreach ( $this->modules as $id => $module ) {
			$wanted[ $id ] = array(
				'title'   => $module['label'],
				'slug'    => $module['slug'] ? $module['slug'] : $id,
				'content' => '[fx_desk module="' . $id . '"]',
			);
		}

		foreach ( $wanted as $key => $page ) {
			if ( ! empty( $pages[ $key ] ) && 'page' === get_post_type( $pages[ $key ] ) && 'trash' !== get_post_status( $pages[ $key ] ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $page['title'],
					'post_name'      => $page['slug'],
					'post_content'   => $page['content'],
					'post_parent'    => ( 'home' !== $key && ! empty( $pages['home'] ) ) ? (int) $pages['home'] : 0,
					'comment_status' => 'closed',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				$pages[ $key ] = (int) $id;
			}
		}

		update_option( self::PAGES_OPTION, $pages, false );
	}

	/* ---------------------------------------------------------------------
	 * Modules
	 * ------------------------------------------------------------------- */

	/**
	 * Register a desk module.
	 *
	 * @param string $id   Short id, e.g. "matches".
	 * @param array  $args label, description, cap, render (callable), save (callable).
	 */
	public function register_module( $id, array $args ) {
		$this->modules[ sanitize_key( $id ) ] = wp_parse_args(
			$args,
			array(
				'label'       => $id,
				'description' => '',
				'slug'        => '',
				'cap'         => FX_Desk_Roles::CAP_MANAGE,
				'render'      => null,
				'save'        => null,
			)
		);
	}

	/** One registered module, or null. Used by tests and runbooks. */
	public function get_module( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}

	public function modules_for_current_user() {
		return array_filter(
			$this->modules,
			static function ( $module ) {
				return current_user_can( $module['cap'] );
			}
		);
	}

	/** URL of the desk home, or of one module's page. */
	public function url( $module = 'home', array $args = array() ) {
		$pages = get_option( self::PAGES_OPTION, array() );
		$url   = ! empty( $pages[ $module ] ) ? get_permalink( $pages[ $module ] ) : '';
		if ( ! $url ) {
			$url = home_url( '/' );
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	private function is_desk_page() {
		$pages = get_option( self::PAGES_OPTION, array() );
		return is_array( $pages ) && $pages && is_page( array_map( 'intval', $pages ) );
	}

	public function no_cache() {
		if ( $this->is_desk_page() ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}

	public function robots( $robots ) {
		if ( $this->is_desk_page() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/* ---------------------------------------------------------------------
	 * Saving: one guarded entry point for every module
	 * ------------------------------------------------------------------- */

	public function handle_post() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || empty( $_POST['fx_desk_module'] ) ) {
			return;
		}

		$id = sanitize_key( wp_unslash( $_POST['fx_desk_module'] ) );
		if ( ! isset( $this->modules[ $id ] ) || ! is_callable( $this->modules[ $id ]['save'] ) ) {
			return;
		}
		$module = $this->modules[ $id ];

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $this->url( $id ) ) );
			exit;
		}

		$nonce = isset( $_POST['_fx_desk_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_fx_desk_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'fx_desk_' . $id ) ) {
			$this->set_notice( 'error', __( 'That form expired. Please try again.', 'fx-desk' ) );
			wp_safe_redirect( $this->url( $id ) );
			exit;
		}

		if ( ! current_user_can( $module['cap'] ) ) {
			$this->set_notice( 'error', __( 'Your account is not allowed to change this.', 'fx-desk' ) );
			wp_safe_redirect( $this->url() );
			exit;
		}

		// The module returns array( 'type' => 'success'|'error', 'message' => '', 'redirect' => '' ).
		$result = call_user_func( $module['save'], wp_unslash( $_POST ), $this );
		$result = wp_parse_args(
			is_array( $result ) ? $result : array(),
			array(
				'type'     => 'success',
				'message'  => '',
				'redirect' => $this->url( $id ),
			)
		);

		if ( $result['message'] ) {
			$this->set_notice( $result['type'], $result['message'] );
		}
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	private function set_notice( $type, $message ) {
		set_transient(
			'fx_desk_notice_' . get_current_user_id(),
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => $message,
			),
			60
		);
	}

	private function take_notice() {
		$key    = 'fx_desk_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
		}
		return is_array( $notice ) ? $notice : null;
	}

	/** Hidden fields every desk form needs. */
	public function form_fields( $module, $action ) {
		return '<input type="hidden" name="fx_desk_module" value="' . esc_attr( $module ) . '">'
			. '<input type="hidden" name="fx_desk_action" value="' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'fx_desk_' . $module, '_fx_desk_nonce', true, false );
	}

	/* ---------------------------------------------------------------------
	 * Display
	 * ------------------------------------------------------------------- */

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'module' => '' ), $atts, 'fx_desk' );
		$id   = sanitize_key( $atts['module'] );

		wp_enqueue_style( 'fx-desk', FX_DESK_URL . 'assets/desk.css', array(), FX_DESK_VERSION );

		ob_start();
		echo '<div class="fx-desk">';

		if ( ! is_user_logged_in() ) {
			$here = $id ? $this->url( $id ) : $this->url();
			echo '<div class="fx-desk__card fx-desk__center">';
			echo '<h2>' . esc_html( self::title() ) . '</h2>';
			echo '<p>' . esc_html__( 'Please log in to continue.', 'fx-desk' ) . '</p>';
			echo '<a class="fx-desk__btn" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Log in', 'fx-desk' ) . '</a>';
			echo '</div></div>';
			return ob_get_clean();
		}

		$mine = $this->modules_for_current_user();
		$user = wp_get_current_user();

		// Top bar: who is logged in, links to the modules they may use.
		echo '<div class="fx-desk__bar">';
		echo '<a class="fx-desk__home" href="' . esc_url( $this->url() ) . '">' . esc_html( self::title() ) . '</a>';
		echo '<nav class="fx-desk__nav">';
		foreach ( $mine as $key => $module ) {
			$current = $key === $id ? ' is-current' : '';
			echo '<a class="' . esc_attr( trim( $current ) ) . '" href="' . esc_url( $this->url( $key ) ) . '">' . esc_html( $module['label'] ) . '</a>';
		}
		echo '</nav>';
		echo '<span class="fx-desk__user">' . esc_html( $user->display_name ) . ' · <a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Log out', 'fx-desk' ) . '</a></span>';
		echo '</div>';

		$notice = $this->take_notice();
		if ( $notice ) {
			echo '<div class="fx-desk__notice is-' . esc_attr( $notice['type'] ) . '" role="status">' . esc_html( $notice['message'] ) . '</div>';
		}

		if ( '' === $id ) {
			$this->render_home( $mine );
		} elseif ( ! isset( $this->modules[ $id ] ) ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'This part of the desk is not available.', 'fx-desk' ) . '</p></div>';
		} elseif ( ! isset( $mine[ $id ] ) ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'Your account does not have access to this part of the desk.', 'fx-desk' ) . '</p></div>';
		} elseif ( is_callable( $this->modules[ $id ]['render'] ) ) {
			call_user_func( $this->modules[ $id ]['render'], $this );
		}

		echo '</div>';
		return ob_get_clean();
	}

	private function render_home( array $mine ) {
		echo '<h2 class="fx-desk__title">' . esc_html__( 'What would you like to do?', 'fx-desk' ) . '</h2>';
		if ( ! $mine ) {
			echo '<div class="fx-desk__card"><p>' . esc_html__( 'Your account has no desk access yet. Ask the site owner.', 'fx-desk' ) . '</p></div>';
			return;
		}
		echo '<div class="fx-desk__tiles">';
		foreach ( $mine as $key => $module ) {
			echo '<a class="fx-desk__tile" href="' . esc_url( $this->url( $key ) ) . '">';
			echo '<strong>' . esc_html( $module['label'] ) . '</strong>';
			echo '<span>' . esc_html( $module['description'] ) . '</span>';
			echo '</a>';
		}
		echo '</div>';
	}
}
