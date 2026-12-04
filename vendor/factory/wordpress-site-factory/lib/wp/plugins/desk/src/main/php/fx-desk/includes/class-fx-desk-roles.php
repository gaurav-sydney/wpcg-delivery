<?php
/**
 * Roles and permissions for the desk.
 *
 * The roles come from the industry pack (filter `fx_desk_roles`); each is built from desk-only permissions and none
 * can use wp-admin. Page visibility can be managed separately (for example with ProfilePress content protection);
 * these permissions are what every save is checked against.
 */

defined( 'ABSPATH' ) || exit;

class FX_Desk_Roles {

	/** The permission a section needs unless it names another. */
	const CAP_MANAGE = 'fx_desk_manage';

	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'keep_out_of_wp_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
	}

	/**
	 * The desk roles: role id => array( 'label' => ..., 'caps' => array( cap, ... ) ). 'read' is always added.
	 * Without a pack: one role that may use every section.
	 */
	public static function roles() {
		$roles = apply_filters(
			'fx_desk_roles',
			array(
				'fx_desk_admin' => array(
					'label' => __( 'Desk Admin', 'fx-desk' ),
					'caps'  => array( self::CAP_MANAGE ),
				),
			)
		);
		return is_array( $roles ) ? $roles : array();
	}

	/** Create or refresh the roles. Safe to run more than once. Administrators get every desk permission. */
	public static function install() {
		$all = array();
		foreach ( self::roles() as $id => $role ) {
			$caps = array( 'read' => true );
			foreach ( (array) $role['caps'] as $cap ) {
				$caps[ $cap ] = true;
				$all[ $cap ]  = true;
			}
			remove_role( $id );
			add_role( $id, $role['label'], $caps );
		}
		$all[ self::CAP_MANAGE ] = true;
		$admin                   = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_keys( $all ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/** True when every role the user holds is a desk role. */
	public static function is_desk_only( $user ) {
		if ( ! $user instanceof WP_User || empty( $user->roles ) ) {
			return false;
		}
		return count( array_diff( $user->roles, array_keys( self::roles() ) ) ) === 0;
	}

	public static function keep_out_of_wp_admin() {
		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
		if ( 'admin-post.php' === $script ) {
			return;
		}
		if ( self::is_desk_only( wp_get_current_user() ) ) {
			wp_safe_redirect( FX_Desk::instance()->url() );
			exit;
		}
	}

	public static function hide_admin_bar( $show ) {
		if ( is_user_logged_in() && self::is_desk_only( wp_get_current_user() ) ) {
			return false;
		}
		return $show;
	}

	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && self::is_desk_only( $user ) ) {
			return FX_Desk::instance()->url();
		}
		return $redirect_to;
	}
}
