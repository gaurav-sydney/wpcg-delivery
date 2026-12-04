<?php
/**
 * Apply a compiled client package to a WordPress site. Idempotent.
 *
 *   wp eval-file apply-package.php /path/package.json [dry-run]
 *
 * package.json comes from tools/client_package.py compile; media files sit beside it under media/.
 * Prints one line per object: PASS (in the wanted state), PLAN (dry-run), SKIP (left alone, with the reason)
 * or FAIL. Exits non-zero when any line is FAIL.
 *
 * Managed: page existence, slug, parent and template; menus; front page settings.
 * Seeded (created once, never updated): page title and body, posts, records, media, the details record.
 *
 * Status: IDEA. Exercised against stubbed WordPress functions only (tests/wp_stubs.php). Not run on a site.
 */

function fx_line( $status, $what ) {
	echo $status . ' ' . $what . "\n";
	if ( 'FAIL' === $status ) {
		$GLOBALS['fx_fail'] = ( $GLOBALS['fx_fail'] ?? 0 ) + 1;
	}
}

/** Id of the object this pipeline created for $key, or 0. The post type is explicit: 'any' skips non-public types. */
function fx_find( $meta_key, $key, $post_type ) {
	$ids = get_posts( array(
		'post_type'   => $post_type,
		'post_status' => 'any',
		'meta_key'    => $meta_key,
		'meta_value'  => $key,
		'numberposts' => 1,
		'fields'      => 'ids',
	) );
	return $ids ? (int) $ids[0] : 0;
}

function fx_create( $meta_key, $key, $postarr, $dry ) {
	if ( $dry ) {
		fx_line( 'PLAN', "create $key" );
		return 0;
	}
	$id = wp_insert_post( $postarr, true );
	if ( is_wp_error( $id ) ) {
		fx_line( 'FAIL', "create $key: " . $id->get_error_message() );
		return 0;
	}
	update_post_meta( $id, $meta_key, $key );
	fx_line( 'PASS', "created $key (#$id)" );
	return (int) $id;
}

function fx_apply_media( $pkg, $dir, $dry ) {
	$map = get_option( 'fx_media_map', array() );
	foreach ( $pkg['media'] as $m ) {
		$id = fx_find( $pkg['identity_meta_key'], $m['key'], 'attachment' );
		if ( $id ) {
			$map[ $m['slot'] ] = $id;
			fx_line( 'PASS', "{$m['key']} exists (#$id)" );
			continue;
		}
		if ( $dry ) {
			fx_line( 'PLAN', "import {$m['key']}" );
			continue;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		if ( 0 === strpos( $m['file'], 'https://' ) ) {
			$tmp = download_url( $m['file'] );
		} else {
			$src = $dir . '/media/' . $m['file'];
			$tmp = is_file( $src ) ? wp_tempnam( basename( $src ) ) : new WP_Error( 'fx', "file not found: $src" );
			if ( ! is_wp_error( $tmp ) ) {
				copy( $src, $tmp );
			}
		}
		$id = is_wp_error( $tmp ) ? $tmp : media_handle_sideload( array( 'name' => basename( $m['file'] ), 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $id ) ) {
			fx_line( 'FAIL', "import {$m['key']}: " . $id->get_error_message() );
			continue;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $m['alt'] );
		update_post_meta( $id, $pkg['identity_meta_key'], $m['key'] );
		$map[ $m['slot'] ] = (int) $id;
		fx_line( 'PASS', "imported {$m['key']} (#$id)" );
	}
	if ( ! $dry ) {
		update_option( 'fx_media_map', $map );
	}
	return $map;
}

function fx_apply_pages( $pkg, $dry ) {
	$mk  = $pkg['identity_meta_key'];
	$ids = array();
	foreach ( $pkg['pages'] as $p ) {
		$id     = fx_find( $mk, $p['key'], 'page' );
		$holder = get_page_by_path( $p['slug'], OBJECT, 'page' );
		if ( $holder && (int) $holder->ID !== $id && ! get_post_meta( $holder->ID, $mk, true ) ) {
			// FE-106: a plugin (WooCommerce's shop page, for one) already made this slug. Adopt that page rather than
			// make a second one with a suffixed slug; a duplicate this package made earlier goes to the trash.
			if ( $dry ) {
				fx_line( 'PLAN', "adopt existing page /{$p['slug']} (#{$holder->ID}) as {$p['key']}" );
			} else {
				if ( $id ) {
					delete_post_meta( $id, $mk );
					wp_trash_post( $id );
				}
				update_post_meta( $holder->ID, $mk, $p['key'] );
				fx_line( 'PASS', "adopted existing page /{$p['slug']} (#{$holder->ID}) as {$p['key']}" );
			}
			$id = (int) $holder->ID;
		}
		if ( ! $id ) {
			$id = fx_create( $mk, $p['key'], array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $p['title'],
				'post_name'    => $p['slug'],
				'post_content' => $p['content'],
			), $dry );
		} else {
			fx_line( 'PASS', "{$p['key']} exists (#$id); title and body left alone" );
		}
		$ids[ $p['slug'] ] = $id;
	}
	// Managed fields, second pass so parents exist.
	foreach ( $pkg['pages'] as $p ) {
		$id = $ids[ $p['slug'] ];
		if ( ! $id ) {
			continue;
		}
		$post   = get_post( $id );
		$parent = $p['parent'] ? (int) $ids[ $p['parent'] ] : 0;
		if ( $post->post_name !== $p['slug'] || (int) $post->post_parent !== $parent ) {
			if ( $dry ) {
				fx_line( 'PLAN', "set slug and parent of {$p['key']}" );
			} else {
				wp_update_post( array( 'ID' => $id, 'post_name' => $p['slug'], 'post_parent' => $parent ) );
				fx_line( 'PASS', "set slug and parent of {$p['key']}" );
			}
		}
		$template = $p['template'] ? $p['template'] : 'default';
		if ( get_post_meta( $id, '_wp_page_template', true ) !== $template && ( $p['template'] || get_post_meta( $id, '_wp_page_template', true ) ) ) {
			if ( $dry ) {
				fx_line( 'PLAN', "set template of {$p['key']} to $template" );
			} else {
				update_post_meta( $id, '_wp_page_template', $template );
				fx_line( 'PASS', "set template of {$p['key']} to $template" );
			}
		}
		foreach ( array( 'front_page' => 'page_on_front', 'posts_page' => 'page_for_posts' ) as $flag => $option ) {
			if ( $p[ $flag ] && (int) get_option( $option ) !== $id ) {
				if ( $dry ) {
					fx_line( 'PLAN', "set $option to {$p['key']}" );
				} else {
					update_option( 'show_on_front', 'page' );
					update_option( $option, $id );
					fx_line( 'PASS', "set $option to {$p['key']}" );
				}
			}
		}
	}
	return $ids;
}

function fx_menu_add( $menu_id, $items, $page_ids, $parent ) {
	foreach ( $items as $i ) {
		$args = array(
			'menu-item-title'     => $i['label'],
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => $parent,
		);
		if ( $i['page'] ) {
			$args += array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => (int) $page_ids[ $i['page'] ] );
		} else {
			$args += array( 'menu-item-type' => 'custom', 'menu-item-url' => $i['url'] );
		}
		$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );
		if ( is_wp_error( $item_id ) ) {
			fx_line( 'FAIL', "menu item {$i['label']}: " . $item_id->get_error_message() );
			continue;
		}
		fx_menu_add( $menu_id, $i['children'], $page_ids, (int) $item_id );
	}
}

function fx_apply_menus( $pkg, $page_ids, $dry ) {
	foreach ( $pkg['menus'] as $m ) {
		$menu    = wp_get_nav_menu_object( $m['name'] );
		$menu_id = $menu ? (int) $menu->term_id : 0;
		$hash    = md5( wp_json_encode( array( $m['items'], $page_ids ) ) );
		if ( $menu_id && get_term_meta( $menu_id, '_fx_menu_hash', true ) === $hash ) {
			fx_line( 'PASS', "menu {$m['name']} is current" );
		} elseif ( $dry ) {
			fx_line( 'PLAN', ( $menu_id ? 'rebuild' : 'create' ) . " menu {$m['name']}" );
			continue;
		} else {
			if ( ! $menu_id ) {
				$menu_id = wp_create_nav_menu( $m['name'] );
				if ( is_wp_error( $menu_id ) ) {
					fx_line( 'FAIL', "menu {$m['name']}: " . $menu_id->get_error_message() );
					continue;
				}
			}
			foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $old ) {
				wp_delete_post( $old->ID, true );
			}
			fx_menu_add( $menu_id, $m['items'], $page_ids, 0 );
			update_term_meta( $menu_id, '_fx_menu_hash', $hash );
			fx_line( 'PASS', "menu {$m['name']} built" );
		}
		if ( $m['location'] && $menu_id ) {
			$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
			if ( (int) ( $locations[ $m['location'] ] ?? 0 ) !== (int) $menu_id ) {
				$locations[ $m['location'] ] = (int) $menu_id;
				set_theme_mod( 'nav_menu_locations', $locations );
				fx_line( 'PASS', "menu {$m['name']} assigned to {$m['location']}" );
			}
		}
	}
}

function fx_apply_posts( $pkg, $media, $dry ) {
	$mk = $pkg['identity_meta_key'];
	foreach ( $pkg['posts'] as $p ) {
		if ( fx_find( $mk, $p['key'], 'post' ) ) {
			fx_line( 'PASS', "{$p['key']} exists; left alone" );
			continue;
		}
		$id = fx_create( $mk, $p['key'], array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => $p['title'],
			'post_name'    => $p['slug'],
			'post_date'    => $p['date'] . ' 09:00:00',
			'post_excerpt' => (string) $p['excerpt'],
			'post_content' => $p['content'],
		), $dry );
		if ( ! $id ) {
			continue;
		}
		if ( $p['category'] ) {
			$term = term_exists( $p['category'], 'category' );
			$term = $term ? $term : wp_insert_term( $p['category'], 'category' );
			if ( ! is_wp_error( $term ) ) {
				wp_set_post_terms( $id, array( (int) $term['term_id'] ), 'category' );
			}
		}
		if ( $p['featured'] && ! empty( $media[ $p['featured'] ] ) ) {
			set_post_thumbnail( $id, $media[ $p['featured'] ] );
		}
	}
}

function fx_apply_records( $pkg, $media, $dry ) {
	$mk = $pkg['identity_meta_key'];
	foreach ( $pkg['records'] as $r ) {
		if ( ! post_type_exists( $r['post_type'] ) ) {
			fx_line( 'FAIL', "{$r['key']}: post type {$r['post_type']} is not registered" );
			continue;
		}
		if ( fx_find( $mk, $r['key'], $r['post_type'] ) ) {
			fx_line( 'PASS', "{$r['key']} exists; left alone" );
			continue;
		}
		$id = fx_create( $mk, $r['key'], array( 'post_type' => $r['post_type'], 'post_status' => 'publish', 'post_title' => $r['title'] ), $dry );
		foreach ( $id ? $r['fields'] : array() as $field => $value ) {
			if ( 0 === strpos( (string) $value, 'media:' ) ) {
				$value = $media[ substr( $value, 6 ) ] ?? '';
			}
			update_post_meta( $id, $field, $value );
		}
	}
}

function fx_apply_details( $pkg, $dry ) {
	if ( ! $pkg['details'] ) {
		return;
	}
	if ( ! $pkg['details_option'] ) {
		fx_line( 'SKIP', 'details record: package.yaml details_option is not set' );
	} elseif ( false !== get_option( $pkg['details_option'], false ) ) {
		fx_line( 'PASS', "details record {$pkg['details_option']} exists; left alone" );
	} elseif ( $dry ) {
		fx_line( 'PLAN', "create details record {$pkg['details_option']}" );
	} else {
		update_option( $pkg['details_option'], $pkg['details'] );
		fx_line( 'PASS', "created details record {$pkg['details_option']}" );
	}
}

function fx_load_package( $args ) {
	$file = $args[0] ?? '';
	$pkg  = is_file( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
	if ( ! is_array( $pkg ) || 'compiled-client-package' !== ( $pkg['kind'] ?? '' ) ) {
		fx_line( 'FAIL', "not a compiled client package: $file" );
		return null;
	}
	return $pkg;
}

/** FE-106: a missing logo becomes the business name as text: the site title, with no custom_logo. */
function fx_apply_identity( $pkg, $dry ) {
	$title = $pkg['site_title'] ?? '';
	if ( '' === $title ) {
		return;
	}
	if ( get_option( 'blogname' ) === $title ) {
		fx_line( 'PASS', "site title is $title" );
	} elseif ( $dry ) {
		fx_line( 'PLAN', "set site title to $title" );
	} else {
		update_option( 'blogname', $title );
		fx_line( 'PASS', "set site title to $title" );
	}
}

function fx_apply_main( $args ) {
	$GLOBALS['fx_fail'] = 0;
	$pkg                = fx_load_package( $args );
	if ( $pkg ) {
		$dry   = 'dry-run' === ( $args[1] ?? '' );
		$media = fx_apply_media( $pkg, dirname( $args[0] ), $dry );
		$pages = fx_apply_pages( $pkg, $dry );
		fx_apply_menus( $pkg, $pages, $dry );
		fx_apply_posts( $pkg, $media, $dry );
		fx_apply_records( $pkg, $media, $dry );
		fx_apply_details( $pkg, $dry );
		fx_apply_identity( $pkg, $dry );
		foreach ( (array) ( $pkg['defaulted'] ?? array() ) as $d ) {
			fx_line( 'WARN', "defaulted {$d['item']}: {$d['default']}" );
		}
		foreach ( $pkg['placeholders'] as $item ) {
			fx_line( 'SKIP', "$item is not final (blocks promote)" );
		}
	}
	echo ( $GLOBALS['fx_fail'] ? 'APPLY_FAILED' : 'APPLY_OK' ) . ' fail=' . $GLOBALS['fx_fail'] . "\n";
	return $GLOBALS['fx_fail'];
}

if ( ! defined( 'FX_NO_AUTORUN' ) ) {
	if ( fx_apply_main( $args ?? array() ) ) {
		class_exists( 'WP_CLI' ) ? WP_CLI::halt( 1 ) : exit( 1 );
	}
}
