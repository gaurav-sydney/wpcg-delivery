<?php
/**
 * Plugin Name:       WPCG community operations (tenants, abilities, MCP servers, Manage screen)
 * Description:       One contract, two tenants: WPCG and the P&C. Every tool is a WordPress ability from design/community-ops/contract.yaml, served by one MCP server per tenant (/wp-json/wpcg/mcp, /wp-json/pnc/mcp) and by the app's Manage screen. Role and tenant are checked in every call; every write previews first. Staging first (wpcg-delivery #15).
 * Version:           0.1.4
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            FRACTEDGE
 * License:           GPL-2.0-or-later
 */

namespace FX\CommunityOps;

use FX\CommunityOps\Adapters\Wp\ApprovalsSubmissions;
use FX\CommunityOps\Adapters\Wp\ContentStore;
use FX\CommunityOps\Adapters\Wp\DealStore;
use FX\CommunityOps\Adapters\Wp\DonationStore;
use FX\CommunityOps\Adapters\Wp\ListingStore;
use FX\CommunityOps\Adapters\Wp\Tables;
use FX\CommunityOps\Adapters\Wp\WpChangeLog;
use FX\CommunityOps\Adapters\Wp\WpOutbox;
use FX\CommunityOps\Application\Caller;
use FX\CommunityOps\Application\Engine;
use FX\CommunityOps\Domain\Access;
use FX\CommunityOps\Domain\Contract;
use FX\CommunityOps\Domain\Refused;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.1.4';
const ROLES_VERSION = '1';
define( __NAMESPACE__ . '\DIR', __DIR__ );

require __DIR__ . '/src/Domain/Domain.php';
require __DIR__ . '/src/Application/Ports.php';
require __DIR__ . '/src/Application/Engine.php';
require __DIR__ . '/src/Adapters/Wp/Wp.php';

function contract(): Contract {
	static $c = null;
	return $c ?? ( $c = Contract::load( __DIR__ . '/contract.json' ) );
}

function engine(): Engine {
	static $e = null;
	if ( null === $e ) {
		Tables::install();
		$e = new Engine( contract(), array( 'post' => new ContentStore( 'post' ), 'event' => new ContentStore( 'event' ), 'listing' => new ListingStore(), 'deal' => new DealStore(), 'donation' => new DonationStore() ),
			new ApprovalsSubmissions(), new WpChangeLog(), new WpOutbox( contract()->c['alerts'] ), new Tables(),
			static function () { return current_time( 'Y-m-d' ); },
			function_exists( 'wpcg_appr_config' ) && 'site' !== wpcg_appr_config( 'publish.to' ) ? 'draft' : 'site' );
	}
	return $e;
}

/** Staging only: a test committee role that holds WPCG admin tools but is not the approvals committee (keeps PR 6's one-person committee). */
function is_staging(): bool {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return (bool) apply_filters( 'fx_co_is_staging', false !== strpos( $host, 'hostingersite.com' ) || false !== strpos( $host, 'staging.' ) );
}

/** The caller's design roles (design/community-ops/access.yaml), from the WordPress user. */
function design_roles( ?\WP_User $u = null ): array {
	$u = $u ?? wp_get_current_user();
	if ( ! $u || ! $u->exists() ) {
		return array( 'visitor' );
	}
	$wp  = (array) $u->roles;
	$out = array();
	if ( in_array( 'administrator', $wp, true ) ) {
		$out[] = 'administrator';
	}
	if ( in_array( 'wpcg_committee', $wp, true ) || ( is_staging() && in_array( 'fx_test_wpcg_admin', $wp, true ) ) ) {
		$out[] = 'wpcg_admin';
	}
	foreach ( array( 'wpcg_assistant', 'pnc_admin', 'pnc_assistant' ) as $r ) {
		if ( in_array( $r, $wp, true ) ) {
			$out[] = $r;
		}
	}
	if ( ! $out || array_intersect( $out, array( 'administrator', 'wpcg_admin' ) ) ) {
		$member = function_exists( 'wpcg_appr_member_plan' ) && null !== wpcg_appr_member_plan( $u->ID );
		$out[]  = $member ? 'wpcg_member' : ( $out ? null : 'wpcg_user' );
	}
	return array_values( array_filter( array_unique( $out ) ) );
}

/** The roles that open tools: none for an account the site's settings don't name (tools.accounts, AC-G7). */
function tool_roles( ?\WP_User $u = null ): array {
	$u = $u ?? wp_get_current_user();
	$named = function_exists( 'wpcg_appr_config' ) ? (array) wpcg_appr_config( 'tools.accounts' ) : array();
	if ( $named ) {
		$named = (array) wpcg_appr_secret( 'tools.accounts' );
		$named = $named ? $named : array( '@nobody' );       // named, and no value here: nobody, not everybody
	}
	return Access::named( design_roles( $u ), $u ? (string) $u->user_email : '', $named );
}

function caller(): Caller {
	$u = wp_get_current_user();
	return new Caller( (int) $u->ID, (string) $u->user_login, tool_roles( $u ) );
}

/* ---------------- Roles, the P&C tag and tables ---------------- */

add_action(
	'init',
	static function () {
		if ( ROLES_VERSION !== get_option( 'fx_co_roles' ) ) {
			add_role( 'pnc_admin', 'P&C admin', array( 'read' => true ) );
			add_role( 'pnc_assistant', 'P&C assistant (AI)', array( 'read' => true ) );
			add_role( 'wpcg_assistant', 'WPCG assistant (AI)', array( 'read' => true ) );
			if ( is_staging() ) {
				add_role( 'fx_test_wpcg_admin', 'WPCG admin (staging test)', array( 'read' => true ) );
			}
			update_option( 'fx_co_roles', ROLES_VERSION, false );
		}
		if ( taxonomy_exists( 'wpcg_owner' ) && ! term_exists( 'pnc', 'wpcg_owner' ) ) {
			wp_insert_term( 'P&C hub', 'wpcg_owner', array( 'slug' => 'pnc' ) );
		}
	},
	30
);

// The listing tiers abilities (PR 12) let the WPCG assistant manage tiers: pass-through, provisioned here.
add_filter( 'wpcg_lt_manager_roles', static function ( $roles ) {
	return array_values( array_unique( array_merge( (array) $roles, array( 'wpcg_assistant', 'fx_test_wpcg_admin' ) ) ) );
} );

/* ---------------- Which server a call came in on, and assistant key scope (AC-T1, AC-T3) ---------------- */

function route_tenant( ?string $set = null ): ?string {
	static $tenant = null;
	if ( null !== $set ) {
		$tenant = '' === $set ? null : $set;
	}
	return $tenant;
}

add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		$route = (string) $request->get_route();
		$t     = null;
		foreach ( contract()->servers() as $tenant => $s ) {
			if ( 0 === strpos( $route, preg_replace( '#^/wp-json#', '', $s['route'] ) ) ) {
				$t = $tenant;
			}
		}
		route_tenant( $t ?? '' );
		$scope = Access::key_scope( design_roles(), contract()->roles() );
		if ( null !== $scope && $scope !== $t && is_user_logged_in() ) {
			return new \WP_Error( 'fx_key_scope', 'This assistant key opens only its own MCP server.', array( 'status' => 403 ) );
		}
		return $result;
	},
	5,
	3
);

add_filter(
	'wp_authenticate_application_password_errors',
	static function ( $error, $user ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && null !== Access::key_scope( design_roles( $user ), contract()->roles() ) ) {
			$error->add( 'fx_key_scope', 'This assistant key opens only its own MCP server.' );
		}
		return $error;
	},
	10,
	2
);

add_action( 'admin_init', static function () {
	if ( ! wp_doing_ajax() && null !== Access::key_scope( design_roles(), contract()->roles() ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
}, 1 );

/* ---------------- Abilities, one per contract tool ---------------- */

add_action( 'wp_abilities_api_categories_init', static function () {
	foreach ( contract()->servers() as $tenant => $s ) {
		wp_register_ability_category( $s['category'], array( 'label' => strtoupper( $tenant ) . ' admin', 'description' => 'Community operations tools for ' . contract()->tenant( $tenant )['title'] ) );
	}
} );

function to_error( Refused $e ): \WP_Error {
	$status = array( 'forbidden' => 403, 'wrong_tenant' => 403, 'not_owned' => 403, 'not_member' => 403, 'not_committee' => 403, 'not_found' => 404 );
	return new \WP_Error( $e->code_name, $e->getMessage(), array( 'status' => $status[ $e->code_name ] ?? 400 ) );
}

add_action( 'wp_abilities_api_init', static function () {
	foreach ( contract()->tools() as $tool ) {
		$schema = $tool['input_schema'];
		if ( empty( $schema['properties'] ) ) {
			$schema['properties'] = new \stdClass();
		}
		if ( empty( $schema['required'] ) ) {
			unset( $schema['required'] );
		}
		wp_register_ability(
			$tool['ability'],
			array(
				'label'               => ucfirst( str_replace( '-', ' ', $tool['name'] ) ) . ' (' . strtoupper( $tool['server'] ) . ')',
				'description'         => sprintf( '%s %s for %s.%s', ucfirst( $tool['kind'] ), $tool['item'], contract()->tenant( $tool['server'] )['title'],
					$tool['writes'] ? ' Answers a preview of the changes and saves nothing unless called again with confirm: true. Show the preview to the person and ask before confirming.' : '' ),
				'category'            => contract()->servers()[ $tool['server'] ]['category'],
				'input_schema'        => $schema,
				'execute_callback'    => static function ( $input = null ) use ( $tool ) {
					try {
						return engine()->run( $tool, is_array( $input ) ? $input : array(), caller(), route_tenant() );
					} catch ( Refused $e ) {
						return to_error( $e );
					}
				},
				'permission_callback' => static function ( $input = null ) use ( $tool ) {
					try {
						return Access::check( $tool, tool_roles(), route_tenant() );
					} catch ( Refused $e ) {
						return to_error( $e );
					}
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => ! $tool['writes'], 'destructive' => in_array( $tool['kind'], array( 'trash', 'end' ), true ), 'idempotent' => ! $tool['writes'] ),
					'mcp'          => array( 'public' => false ),
				),
			)
		);
	}
} );

/* ---------------- Two MCP servers, one per tenant (AC-P1, AC-G1) ---------------- */

add_action( 'mcp_adapter_init', static function ( $adapter ) {
	if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) ) {
		return;
	}
	$all = array_column( contract()->tools(), 'ability' );   // every tool on both servers: a call to the other tenant's tool is refused as wrong_tenant, and the list is filtered per caller
	foreach ( contract()->servers() as $tenant => $s ) {
		$parts = explode( '/', trim( preg_replace( '#^/wp-json#', '', $s['route'] ), '/' ) );
		$adapter->create_server(
			'fx-co-' . $tenant, $parts[0], $parts[1] ?? 'mcp', contract()->tenant( $tenant )['title'] . ' admin', 'Community operations tools for ' . contract()->tenant( $tenant )['title'] . '. Every change is previewed first.',
			VERSION, array( \WP\MCP\Transport\HttpTransport::class ), null, null, $all, array(), array(),
			static function () {
				return is_user_logged_in();
			}
		);
	}
} );

add_filter( 'mcp_adapter_tools_list', static function ( $tools, $server ) {
	$id = method_exists( $server, 'get_server_id' ) ? $server->get_server_id() : '';
	if ( 0 !== strpos( (string) $id, 'fx-co-' ) ) {
		return $tools;
	}
	$tenant = substr( $id, 6 );
	$roles  = tool_roles();
	return array_values( array_filter( (array) $tools, static function ( $t ) use ( $tenant, $roles ) {
		$name = is_object( $t ) && method_exists( $t, 'getName' ) ? $t->getName() : ( is_array( $t ) ? ( $t['name'] ?? '' ) : '' );
		foreach ( contract()->tools() as $tool ) {
			if ( str_replace( '/', '-', $tool['ability'] ) === $name ) {
				return Access::allows( $tool, $roles, $tenant );
			}
		}
		return false;
	} ) );
}, 10, 2 );

/* ---------------- The app's Manage screen (AC-U1, AC-U3): the wireframe file itself ---------------- */

add_action( 'init', static function () {
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
	if ( ! preg_match( '#^/(pnc-)?app/manage/?$#', $path, $m ) ) {
		return;
	}
	$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$tenant = ( ! empty( $m[1] ) || 0 === strpos( (string) ( $_SERVER['HTTP_HOST'] ?? '' ), 'pnc.' ) ) ? 'pnc' : 'wpcg'; // phpcs:ignore
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( home_url( $path ) ) );
		exit;
	}
	if ( ! tool_roles() ) {
		return;       // the screen isn't theirs: the address answers as it does without this plugin
	}
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	$cfg  = wp_json_encode( array( 'tenant' => $tenant, 'nonce' => wp_create_nonce( 'wp_rest' ), 'root' => esc_url_raw( rest_url() ) ) );
	$html = (string) file_get_contents( __DIR__ . '/assets/manage.html' );
	echo str_replace( '<script>', '<script>window.fxManage = ' . $cfg . ";\n", $html ); // phpcs:ignore
	exit;
}, 0 );

/* ---------------- The notification leaf (R-N1, AC-N1, AC-N3) ---------------- */

/** Cancel an item's pending ledger rows of the given kinds. Returns the number of rows stopped. */
function fx_co_notice_cancel( int $item_id, array $kinds ): int {
	global $wpdb;
	if ( ! function_exists( 'wpcg_notice_table' ) || ! $item_id || ! $kinds ) {
		return 0;
	}
	$in = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
	return (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . wpcg_notice_table() . " SET status = 'cancelled' WHERE item_id = %d AND status = 'pending' AND kind IN ({$in})", array_merge( array( $item_id ), $kinds ) ) ); // phpcs:ignore
}

add_action( 'fx_community_event', static function ( $event, $tenant, $item_type, $item_id, $alert ) {
	if ( ! function_exists( 'wpcg_notice_add' ) ) {
		return;
	}
	// The notice ledger counts only Community News posts as news, so a P&C post's alert is raised here, from its
	// event, with the ledger's own row shape and key (idempotent). Events, deals and listings: the ledger's sync.
	if ( 'news_new' === $alert && 'post' === $item_type && ( $post = get_post( (int) $item_id ) ) ) {
		$now = new \DateTimeImmutable( 'now', function_exists( 'wpcg_notice_zone' ) ? wpcg_notice_zone() : wp_timezone() );
		$txt = function_exists( 'wpcg_app_home_text' ) ? 'wpcg_app_home_text' : 'wp_strip_all_tags';
		wpcg_notice_add( array( 'notice_key' => 'news_new:' . (int) $item_id, 'kind' => 'news_new', 'item_id' => (int) $item_id,
			'title' => 'News: ' . $txt( get_the_title( $post ) ), 'message' => mb_substr( $txt( wp_strip_all_tags( get_the_excerpt( $post ) ) ), 0, 140 ),
			'link' => (string) get_permalink( $post ), 'send_at' => $now->format( 'Y-m-d H:i:s' ), 'expires_at' => $now->modify( '+3 days' )->format( 'Y-m-d H:i:s' ) ) );
	} elseif ( $alert && function_exists( 'wpcg_notice_sync' ) ) {
		wpcg_notice_sync();
	}
	// Journey ends that take an item away cancel its pending alerts (found on staging, 22 Dec: an ended deal kept them).
	// The ledger (PR 8 notify.php) has no cancel function; status "cancelled" is its documented stop, so set it here.
	if ( 'community.deal.ended' === $event ) {
		fx_co_notice_cancel( (int) $item_id, array( 'deal_new', 'deal_ending' ) );
	} elseif ( 'community.item.binned' === $event ) {
		fx_co_notice_cancel( (int) $item_id, array( 'news_new', 'event_new', 'event_reminder', 'event_today', 'event_changed' ) );
	}
}, 10, 5 );

// R-N2: P&C phones get only the P&C's alert kinds (needs the wpcg_notice_for_app filter in wpcg-app notify.php).
add_filter( 'wpcg_notice_for_app', static function ( $ok, $row, $app, $brand ) {
	if ( ! $ok || 'pnc' !== $brand ) {
		return $ok;
	}
	return in_array( (string) ( $row['kind'] ?? '' ), contract()->alerts( 'pnc' ), true );
}, 10, 4 );
