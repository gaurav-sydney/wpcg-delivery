<?php
/**
 * Check a WordPress site against a compiled client package. Read-only.
 *
 *   wp eval-file verify-package.php /path/package.json
 *
 * Prints PASS, FAIL, WARN or SKIP per check and exits non-zero on any FAIL. Content findings (template, banned text,
 * menu items, details record) are WARN, never FAIL (FE-106). Deploy it beside apply-package.php.
 * Status: IDEA. Exercised against stubbed WordPress functions only. Not run on a site.
 */

if ( ! defined( 'FX_NO_AUTORUN' ) ) {
	define( 'FX_NO_AUTORUN', true );
	define( 'FX_VERIFY_AUTORUN', true );
}
// wp eval-file may not resolve __DIR__ to this folder, so fall back to the folder holding package.json.
require_once ( is_file( __DIR__ . '/apply-package.php' ) ? __DIR__ : dirname( $args[0] ?? '' ) ) . '/apply-package.php';

function fx_menu_count( $items ) {
	$n = count( $items );
	foreach ( $items as $i ) {
		$n += fx_menu_count( $i['children'] );
	}
	return $n;
}

function fx_verify_main( $args ) {
	$GLOBALS['fx_fail'] = 0;
	$pkg                = fx_load_package( $args );
	if ( $pkg ) {
		$mk = $pkg['identity_meta_key'];
		foreach ( $pkg['media'] as $m ) {
			fx_line( fx_find( $mk, $m['key'], 'attachment' ) ? 'PASS' : 'FAIL', "{$m['key']} in the Media Library" );
		}
		$banned = array_map( 'strtolower', (array) ( $pkg['acceptance']['must_not_contain'] ?? array() ) );
		foreach ( $pkg['pages'] as $p ) {
			$id = fx_find( $mk, $p['key'], 'page' );
			if ( ! $id ) {
				fx_line( 'FAIL', "{$p['key']} exists" );
				continue;
			}
			$post = get_post( $id );
			fx_line( 'publish' === $post->post_status && $post->post_name === $p['slug'] ? 'PASS' : 'FAIL', "{$p['key']} published with slug {$p['slug']}" );
			if ( $p['template'] ) {
				fx_line( get_post_meta( $id, '_wp_page_template', true ) === $p['template'] ? 'PASS' : 'WARN', "{$p['key']} uses template {$p['template']}" );
			}
			if ( $p['front_page'] ) {
				fx_line( (int) get_option( 'page_on_front' ) === $id ? 'PASS' : 'FAIL', "{$p['key']} is the front page" );
			}
			foreach ( $banned as $text ) {
				fx_line( false === strpos( strtolower( $post->post_content ), $text ) ? 'PASS' : 'WARN', "{$p['key']} does not contain \"$text\"" );
			}
		}
		foreach ( $pkg['menus'] as $m ) {
			$menu = wp_get_nav_menu_object( $m['name'] );
			$have = $menu ? count( (array) wp_get_nav_menu_items( $menu->term_id ) ) : -1;
			fx_line( fx_menu_count( $m['items'] ) === $have ? 'PASS' : 'WARN', "menu {$m['name']} has " . fx_menu_count( $m['items'] ) . " items (found $have)" );
			if ( $m['location'] ) {
				$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
				fx_line( $menu && (int) ( $locations[ $m['location'] ] ?? 0 ) === (int) $menu->term_id ? 'PASS' : 'WARN', "menu {$m['name']} is at {$m['location']}" );
			}
		}
		foreach ( $pkg['posts'] as $p ) {
			fx_line( fx_find( $mk, $p['key'], 'post' ) ? 'PASS' : 'FAIL', "{$p['key']} exists" );
		}
		foreach ( $pkg['records'] as $r ) {
			fx_line( fx_find( $mk, $r['key'], $r['post_type'] ) ? 'PASS' : 'FAIL', "{$r['key']} exists" );
		}
		if ( $pkg['details'] && $pkg['details_option'] ) {
			fx_line( false !== get_option( $pkg['details_option'], false ) ? 'PASS' : 'WARN', "details record {$pkg['details_option']} exists" );
		}
		foreach ( $pkg['placeholders'] as $item ) {
			fx_line( 'SKIP', "$item is not final (blocks promote)" );
		}
	}
	echo ( $GLOBALS['fx_fail'] ? 'VERIFY_FAILED' : 'VERIFY_OK' ) . ' fail=' . $GLOBALS['fx_fail'] . "\n";
	return $GLOBALS['fx_fail'];
}

if ( defined( 'FX_VERIFY_AUTORUN' ) ) {
	if ( fx_verify_main( $args ?? array() ) ) {
		class_exists( 'WP_CLI' ) ? WP_CLI::halt( 1 ) : exit( 1 );
	}
}
