<?php
/**
 * WPCG app, brand apps (Gaurav, 21 Dec 2026): "the first task is to just white label that same app, put it on a new
 * subdomain ... theme the app with PNC logo colors and use their logo for the app ... no new feature to be added,
 * just the same data points, just filtering on the data and a new presentation layer".
 *
 * A brand is the same app built with its own pack (pack/<brand>.json: name, colours, logo, tabs, wording) and served
 * from its own folder and subdomain (wpcg-app.php). Here, in WordPress:
 * - each 15-minute build writes uploads/wpcg-app/<brand>-index.json, the WPCG served index cut to the brand's items
 *   (brand-cut.php), with its own revision for ETags;
 * - the brand's app icons are drawn from its logo in the media library (GD), so no logo file is copied into code;
 * - a hidden "App owner" tag (taxonomy wpcg_owner) lets an editor add any post, event, business or deal to a brand
 *   by hand. It shows only in the admin: no public page, archive or feed changes.
 * Reads posts; writes only its own files in uploads/wpcg-app/, its own options and the tag's one term per brand.
 * Undo: delete this file and pnc.php (with brand-cut.php), uploads/wpcg-app/pnc-index.json, uploads/wpcg-app/brand/
 * and the option wpcg_app_pnc_build (README, "Brand apps").
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/brand-cut.php';

/**
 * The brands besides WPCG. owned and home are functions that read WordPress (pnc.php); logo is a path from the site
 * root; contact replaces the WPCG contact page in the brand's index.
 */
function wpcg_brands() {
	return array(
		'pnc' => array(
			'site'    => 'Wentworth Point Public School P&C',
			'contact' => array(
				'title' => 'P&C Association',
				// The school's own page about its P&C (public, NSW Department of Education): the P&C section and the
				// Secretary's contact details. The old supporting-our-students address is a 404 since the school's new site.
				'url'   => 'https://wentworthpointpublic.schools.nsw.gov.au/school-life/community-involvement',
			),
			'owned'   => 'wpcg_pnc_owned',
			'home'    => 'wpcg_pnc_home',
			'plans'   => 'wpcg_pnc_plans', // the P&C Donation (issue #35)
			'logo'    => 'wp-content/uploads/2026/04/WWPS_PC_Logo.png',
			'term'    => 'P&C hub',
		),
	);
}

function wpcg_brand_index_file( $brand ) {
	return wpcg_app_data_dir() . sanitize_key( $brand ) . '-index.json';
}

function wpcg_brand_option( $brand ) {
	return 'wpcg_app_' . sanitize_key( $brand ) . '_build';
}

/** Builds every brand's index from the WPCG served index. Never stops the WPCG build. */
function wpcg_brand_build_all( $served ) {
	if ( ! is_array( $served ) ) {
		return;
	}
	foreach ( array_keys( wpcg_brands() ) as $brand ) {
		// Too early in the request to read events (see wpcg_brand_should_build): keep the brand's last index.
		if ( ! wpcg_brand_should_build( post_type_exists( 'tribe_events' ), is_readable( wpcg_brand_index_file( $brand ) ) ) ) {
			continue;
		}
		try {
			wpcg_brand_build( $brand, $served );
		} catch ( Throwable $e ) {
			$last = get_option( wpcg_brand_option( $brand ) );
			$err  = array( 'ok' => false, 'error' => 'Brand build failed: ' . $e->getMessage(), 'checked_at' => gmdate( 'c' ) );
			update_option( wpcg_brand_option( $brand ), is_array( $last ) ? array_merge( $last, array( 'last_error' => $err ) ) : $err, false );
		}
	}
}

function wpcg_brand_build( $brand, array $served ) {
	$cfg   = wpcg_brands()[ $brand ];
	$owned = call_user_func( $cfg['owned'] );
	$home  = call_user_func( $cfg['home'], $owned );
	// The brand's own lists go through the same fence as the WPCG home block (filter.php); only the lists it gave.
	$fence = wpcg_app_public_home( $home );
	$home  = is_array( $fence ) ? array_intersect_key( $fence, (array) $home ) : null;
	$plans = isset( $cfg['plans'] ) ? (array) call_user_func( $cfg['plans'] ) : array();
	$cut   = wpcg_brand_cut( $served, $owned, array( 'site' => $cfg['site'], 'contact' => $cfg['contact'], 'plans' => $plans ), $home );
	$json  = wpcg_app_json( $cut );
	$rev   = substr( sha1( $json ), 0, 16 );
	$file  = wpcg_brand_index_file( $brand );
	$last  = get_option( wpcg_brand_option( $brand ) );
	$wrote = false;
	if ( ! is_array( $last ) || ( $last['rev'] ?? '' ) !== $rev || ! is_readable( $file ) ) {
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file . '.tmp', $json );
		rename( $file . '.tmp', $file );
		$wrote = true;
	}
	$summary = array(
		'ok'         => true,
		'brand'      => $brand,
		'rev'        => $rev,
		'built_at'   => ( $wrote || empty( $last['built_at'] ) ) ? gmdate( 'c' ) : $last['built_at'],
		'checked_at' => gmdate( 'c' ),
		'bytes'      => strlen( $json ),
		'counts'     => wpcg_brand_counts( json_decode( $json, true ) ),
		'rule'       => $owned['rule'] ?? '',
		'shape'      => WPCG_APP_VERSION,
	);
	update_option( wpcg_brand_option( $brand ), $summary, false );
	wpcg_brand_icons( $brand );
	return $summary;
}

/** Whether every brand has its index file (the WPCG build is redone when one is missing). */
function wpcg_brand_files_ready() {
	foreach ( array_keys( wpcg_brands() ) as $brand ) {
		if ( ! is_readable( wpcg_brand_index_file( $brand ) ) ) {
			return false;
		}
	}
	return true;
}

/** The brand's build summary and index file, after making sure the WPCG build is fresh. */
function wpcg_brand_current( $brand ) {
	wpcg_app_current();
	return array( (array) get_option( wpcg_brand_option( $brand ) ), wpcg_brand_index_file( $brand ) );
}

/* ---------- Icons, drawn from the brand's logo ---------- */

/** File name => array( size, padding share ). The same four files the WPCG app ships. */
function wpcg_brand_icon_specs() {
	return array(
		'icon-192.png'          => array( 192, 0.08 ),
		'icon-512.png'          => array( 512, 0.08 ),
		'icon-maskable-512.png' => array( 512, 0.2 ), // the safe zone of a maskable icon is the middle 80%
		'apple-touch-icon.png'  => array( 180, 0.08 ),
	);
}

function wpcg_brand_icon_dir( $brand ) {
	return wpcg_app_data_dir() . 'brand/' . sanitize_key( $brand ) . '/';
}

/** Draws the brand's icons from its logo, centred on white, when the logo changed or they are missing. */
function wpcg_brand_icons( $brand ) {
	$cfg  = wpcg_brands()[ $brand ] ?? null;
	$logo = $cfg ? ABSPATH . $cfg['logo'] : '';
	if ( ! $cfg || ! is_readable( $logo ) || ! function_exists( 'imagecreatetruecolor' ) ) {
		return false;
	}
	$dir   = wpcg_brand_icon_dir( $brand );
	$stamp = sha1_file( $logo ) . '.2';
	if ( is_readable( $dir . 'logo.sha1' ) && trim( (string) file_get_contents( $dir . 'logo.sha1' ) ) === $stamp ) {
		return true;
	}
	$src = @imagecreatefromstring( (string) file_get_contents( $logo ) );
	if ( ! $src ) {
		return false;
	}
	wp_mkdir_p( $dir );
	$w = imagesx( $src );
	$h = imagesy( $src );
	foreach ( wpcg_brand_icon_specs() as $name => list( $size, $pad ) ) {
		$canvas = imagecreatetruecolor( $size, $size );
		imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 255, 255, 255 ) );
		$room  = $size * ( 1 - 2 * $pad );
		$scale = min( $room / $w, $room / $h );
		$dw    = (int) round( $w * $scale );
		$dh    = (int) round( $h * $scale );
		imagealphablending( $canvas, true );
		imagecopyresampled( $canvas, $src, (int) ( ( $size - $dw ) / 2 ), (int) ( ( $size - $dh ) / 2 ), 0, 0, $dw, $dh, $w, $h );
		imagepng( $canvas, $dir . $name, 9 );
		imagedestroy( $canvas );
	}
	imagedestroy( $src );
	file_put_contents( $dir . 'logo.sha1', $stamp );
	return true;
}

/** The drawn icon for a brand app's icon file, or null (then the app's own built file is served). */
function wpcg_brand_icon_file( $brand, $rel ) {
	if ( 'wpcg' === $brand || ! isset( wpcg_brand_icon_specs()[ $rel ] ) || ! isset( wpcg_brands()[ $brand ] ) ) {
		return null;
	}
	$file = wpcg_brand_icon_dir( $brand ) . $rel;
	if ( ! is_readable( $file ) ) {
		wpcg_brand_icons( $brand );
	}
	return is_readable( $file ) ? realpath( $file ) : null;
}

/* ---------- The hidden "App owner" tag ---------- */

add_action(
	'init',
	static function () {
		$types = array_values( array_filter( array( 'post', 'tribe_events', defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir', 'wpcg_partner_offer' ), 'post_type_exists' ) );
		register_taxonomy(
			'wpcg_owner',
			$types,
			array(
				'labels'             => array(
					'name'          => 'App owner',
					'singular_name' => 'App owner',
					'menu_name'     => 'App owner',
				),
				'description'        => 'Adds an item to a brand app (for example the P&C app) besides the WPCG app. Not shown on the website.',
				'hierarchical'       => true, // a list of checkboxes, so nobody types a new owner by mistake
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => false,
				'show_in_nav_menus'  => false,
				'show_tagcloud'      => false,
				'show_in_quick_edit' => true,
				'show_admin_column'  => true,
				'show_in_rest'       => true, // the block editor's sidebar
				'rewrite'            => false,
				'query_var'          => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	},
	20
);

// One term per brand, made once, in the admin.
add_action(
	'admin_init',
	static function () {
		foreach ( wpcg_brands() as $brand => $cfg ) {
			if ( taxonomy_exists( 'wpcg_owner' ) && ! term_exists( $brand, 'wpcg_owner' ) ) {
				wp_insert_term( $cfg['term'], 'wpcg_owner', array( 'slug' => $brand ) );
			}
		}
	}
);

// A change to an item's owner tag rebuilds the brand index on the next request.
add_action(
	'set_object_terms',
	static function ( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 'wpcg_owner' === $taxonomy ) {
			$last = get_option( WPCG_APP_OPTION );
			if ( is_array( $last ) ) {
				$last['checked_at'] = '1970-01-01T00:00:00+00:00';
				update_option( WPCG_APP_OPTION, $last, false );
			}
		}
	},
	10,
	4
);
