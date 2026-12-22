<?php
/**
 * The P&C site (P-WPCG-14, Gaurav, 21 Dec 2026): "a live site, exactly a replica of WPCG, but with PNC branding, only
 * PNC data with the same kind of hero ... if the chatbot can successfully filter the data and answer only about the
 * PNC related stuff ... Should be available on the same PNC new domain".
 *
 * pnc.<WPCG domain> points at the WPCG WordPress folder. On that host only, this file makes WordPress show:
 * - the WPCG theme with the P&C's name, logo and colours (accent green from the P&C logo);
 * - the WPCG home page's hero, events and news sections, with P&C words and a P&C photo; the sections that are
 *   WPCG's alone (partner logos, totals, classes, deals, Local Guide, quick actions, directory, partners, newsletter
 *   sign-up, pop-ups) are left out;
 * - P&C items only (pnc.php's rule) in every list of posts, events, businesses and deals; pages and items that are
 *   not the P&C's go back to the same address on the WPCG site;
 * - the site assistant answering from the P&C's own data only (the app's P&C index), with no AI-key mode;
 * - the P&C app at /app/ (wpcg-app.php), and a service worker at /sw.js that removes the copy of the app that ran at
 *   the root of pnc. on 21 Dec before it moved.
 * Search engines are asked not to index it (it repeats WPCG pages). On WPCG's own address nothing here runs.
 * On staging (a site hidden from search engines) ?wpcg_brand=pnc shows the same in this browser, ?wpcg_brand=off
 * ends it. Nothing is stored: no post, page, menu or setting is created or changed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The WPCG site's own host (stored address, without www.). */
function wpcg_pnc_main_host() {
	return strtolower( preg_replace( '#^www\.#i', '', (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ) );
}

function wpcg_pnc_site_host() {
	return 'pnc.' . wpcg_pnc_main_host();
}

/** 'host' on pnc.<domain>, 'preview' on staging with the preview cookie, '' otherwise. Worked out once. */
function wpcg_pnc_site_mode() {
	static $mode = null;
	if ( null !== $mode ) {
		return $mode;
	}
	$mode = '';
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
		return $mode;
	}
	if ( wpcg_app_request_host() === wpcg_pnc_site_host() ) {
		$mode = 'host';
	} elseif ( '0' === (string) get_option( 'blog_public' ) ) {
		$ask = isset( $_GET['wpcg_brand'] ) ? sanitize_key( wp_unslash( $_GET['wpcg_brand'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'pnc' === $ask || ( '' === $ask && 'pnc' === ( $_COOKIE['wpcg_brand'] ?? '' ) ) ) {
			$mode = 'preview';
		}
		if ( '' !== $ask && ! headers_sent() ) {
			setcookie( 'wpcg_brand', 'pnc' === $ask ? 'pnc' : '', 'pnc' === $ask ? time() + DAY_IN_SECONDS : time() - HOUR_IN_SECONDS, '/' );
		}
	}
	return $mode;
}

/** The P&C's item ids (pnc.php), once per request, kept for five minutes. Lists only read it. */
function wpcg_pnc_site_owned() {
	static $owned = null;
	if ( null === $owned ) {
		$owned = get_transient( 'wpcg_pnc_owned' );
		if ( ! is_array( $owned ) ) {
			$GLOBALS['wpcg_pnc_reading'] = true;
			$owned                       = wpcg_pnc_owned();
			$GLOBALS['wpcg_pnc_reading'] = false;
			set_transient( 'wpcg_pnc_owned', $owned, 5 * MINUTE_IN_SECONDS );
		}
	}
	return $owned;
}

/** Post types whose lists show P&C items only. */
function wpcg_pnc_site_types() {
	return array( 'post', 'tribe_events', defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir', 'wpcg_partner_offer' );
}

/* ---------- Pure parts (evals/pnc-site.php runs these outside WordPress) ---------- */

/**
 * Which of the WPCG home page's top-level sections the P&C home keeps, by what the section says about itself.
 * $class: the block's className; $anchor: its anchor; $text: its words. Returns 'hero', 'events', 'news' or ''.
 */
function wpcg_pnc_site_section( $class, $anchor, $text ) {
	$class = (string) $class;
	if ( false !== strpos( $class, 'wpcg-v2-hero' ) ) {
		return 'hero';
	}
	if ( 'whats-on' === $anchor ) {
		return 'events';
	}
	if ( false === strpos( $class, 'wpcg-v2-section' ) ) {
		return '';
	}
	// By the section's own label, which leads its words: the news section's newsletter card also mentions "upcoming events".
	$lead = strtoupper( substr( ltrim( (string) $text ), 0, 40 ) );
	if ( 0 === strpos( $lead, 'COMMUNITY NEWS' ) ) {
		return 'news';
	}
	if ( 0 === strpos( $lead, 'UPCOMING EVENTS' ) ) {
		return 'events';
	}
	return '';
}

/**
 * The P&C words for a kept section's saved markup (block comments included, so the hero picture changes too).
 * A phrase that WPCG has since reworded is simply left as it is.
 */
/**
 * Where the P&C app is for this request: /pnc-app/ in preview (staging, ?wpcg_brand=pnc, where no pnc. host exists),
 * /app/ on the P&C host. /app/ on staging is the WPCG app (wpcg-app.php instances), so a link there opens the wrong app.
 */
function wpcg_pnc_app_path( $mode ) {
	return 'preview' === $mode ? '/pnc-app/' : '/app/';
}

/**
 * Staging only: /app/...?wpcg_brand=pnc asks for the P&C app, which lives at /pnc-app/ there. Returns the path to
 * redirect to, or '' to leave the request alone (another mode, no explicit ask, or not an /app/ path).
 */
function wpcg_pnc_preview_app_redirect( $mode, $ask, $path ) {
	if ( 'preview' !== $mode || 'pnc' !== $ask || ! preg_match( '#^/app(/(.*))?$#', $path, $m ) ) {
		return '';
	}
	return '/pnc-app/' . ( $m[2] ?? '' );
}

/** init, priority 0 (before wpcg-app.php serves /app/): the staging redirect above. */
function wpcg_pnc_preview_app_route() {
	$ask = isset( $_GET['wpcg_brand'] ) ? sanitize_key( wp_unslash( $_GET['wpcg_brand'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$to  = wpcg_pnc_preview_app_redirect( wpcg_pnc_site_mode(), $ask, wpcg_app_request_path() );
	if ( '' !== $to ) {
		nocache_headers();
		wp_redirect( home_url( $to ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- same site.
		exit;
	}
}

function wpcg_pnc_site_words( $section, $markup, $main_url, $photo, $app_path = '/app/' ) {
	$swap = array();
	if ( 'hero' === $section ) {
		$swap = array(
			'WENTWORTH POINT, NSW'                                => 'WENTWORTH POINT PUBLIC SCHOOL',
			'Wentworth Point Community Hub'                       => 'Your P&amp;C Hub',
			'An initiative of Wentworth Point Community Group →' => 'Powered by Wentworth Point Community Group →',
			'Local news, events, classes, deals, services and useful community information.' => 'Events, news and fundraising for our school community, from the Wentworth Point Public School P&amp;C.',
			'Become a Member'                                     => 'Get the P&amp;C app',
		);
		// The WPCG link and the button: "about us" goes to WPCG's home, "join" to the P&C app.
		$markup = preg_replace( '#href="[^"]*/about-us/"#', 'href="' . $main_url . '"', $markup );
		$markup = preg_replace( '#href="[^"]*/join-wpcg/"#', 'href="' . $app_path . '"', $markup );
		// WPCG's own social links.
		$markup = preg_replace( '#<!-- wp:social-links.*?<!-- /wp:social-links -->#s', '', $markup );
		if ( $photo ) {
			$markup = preg_replace( '#("backgroundImage":\{"url":")([^"]+)(")#', '${1}' . $photo . '${3}', $markup );
		}
	} elseif ( 'events' === $section ) {
		$swap   = array(
			'UPCOMING EVENTS'                                                     => 'P&amp;C EVENTS',
			'What’s on in Wentworth Point'                                        => 'What’s on at our school',
			'Community events, festivals and local activities happening next.' => 'P&amp;C events at Wentworth Point Public School: what’s next, then what’s just been.',
		);
		// Upcoming WPCG events only would leave the P&C with nothing; its own cards show next, then recent.
		$markup = preg_replace( '#\[wpcg_event_cards_v2[^\]]*\]#', '[wpcg_pnc_event_cards limit="3" more_url="/events/" title=""]', $markup );
	} elseif ( 'news' === $section ) {
		$swap = array(
			'COMMUNITY NEWS'            => 'P&amp;C NEWS',
			'Latest from the peninsula' => 'Latest from the P&amp;C',
		);
		// WPCG's own newsletter card is not P&C news.
		$markup = preg_replace( '#<!-- wp:html -->\s*<section class="wpcg-latest-newsletter".*?<!-- /wp:html -->#s', '', $markup );
	}
	return strtr( $markup, $swap );
}

/** What the P&C site is, for its home page's description and share previews. */
const WPCG_PNC_SITE_ABOUT = 'Events, news and fundraising for our school community, from the Wentworth Point Public School P&C.';

/** Share tags (og:..., twitter:...) with the P&C's description in place of the one made from WPCG's home page. */
function wpcg_pnc_site_share_tags( $tags ) {
	foreach ( array( 'og:description', 'twitter:description' ) as $key ) {
		if ( is_array( $tags ) && array_key_exists( $key, $tags ) ) {
			$tags[ $key ] = WPCG_PNC_SITE_ABOUT;
		}
	}
	return $tags;
}

/** Robots directives with noindex and nofollow, so the copy of WPCG's pages is not listed (All in One SEO's list). */
function wpcg_pnc_site_robots( $attrs ) {
	$attrs             = is_array( $attrs ) ? $attrs : array();
	$attrs['noindex']  = 'noindex';
	$attrs['nofollow'] = 'nofollow';
	return $attrs;
}

/** On the front page only: other pages keep their own descriptions. */
function wpcg_pnc_site_description( $text ) {
	return is_front_page() ? WPCG_PNC_SITE_ABOUT : $text;
}

function wpcg_pnc_site_front_share_tags( $tags ) {
	return is_front_page() ? wpcg_pnc_site_share_tags( $tags ) : $tags;
}

/* ---------- WordPress parts: only when the request is for the P&C site ---------- */

add_action( 'muplugins_loaded', 'wpcg_pnc_site_boot' );
if ( did_action( 'muplugins_loaded' ) ) {
	wpcg_pnc_site_boot();
}

function wpcg_pnc_site_boot() {
	static $booted = false;
	if ( $booted ) {
		return;
	}
	$booted = true;
	$mode   = wpcg_pnc_site_mode();
	if ( '' === $mode ) {
		return;
	}
	if ( 'host' === $mode ) {
		// Links the site makes stay on pnc.; the admin and log-in stay on the WPCG address (site_url unchanged).
		add_filter(
			'home_url',
			static function ( $url ) {
				return str_replace( array( '//' . wpcg_pnc_main_host(), '//www.' . wpcg_pnc_main_host() ), '//' . wpcg_pnc_site_host(), $url );
			},
			99
		);
		add_action( 'init', 'wpcg_pnc_site_early_routes', 1 );
	}
	if ( 'preview' === $mode ) {
		add_action( 'init', 'wpcg_pnc_preview_app_route', 0 );
	}
	add_filter( 'option_blogname', static function () { return 'Wentworth Point Public School P&C'; } );
	add_filter( 'option_blogdescription', '__return_empty_string' );
	add_filter( 'theme_mod_custom_logo', 'wpcg_pnc_site_logo_id' );
	add_filter( 'option_kadence_global_palette', 'wpcg_pnc_site_palette' );
	add_filter( 'wp_robots', static function ( $r ) { $r['noindex'] = true; $r['nofollow'] = true; return $r; } );
	add_action( 'send_headers', 'wpcg_pnc_site_headers' );
	add_action( 'template_redirect', 'wpcg_pnc_site_route', 1 );
	add_action( 'pre_get_posts', 'wpcg_pnc_site_query' );
	add_filter( 'the_content', 'wpcg_pnc_site_home', 1 );
	add_filter( 'wp_nav_menu_objects', 'wpcg_pnc_site_menu', 10, 2 );
	add_filter( 'wpcg_app_promo_config', 'wpcg_pnc_site_promo' );
	add_action( 'wp_footer', 'wpcg_pnc_site_assistant', 1000 );
	// The home page's description is otherwise made from WPCG's home text (All in One SEO and Directorist both write one).
	// All in One SEO writes the robots tag itself (WordPress's wp_robots is switched off) and never noindexes a home page.
	add_filter( 'aioseo_robots_meta', 'wpcg_pnc_site_robots', 99 );
	add_filter( 'aioseo_description', 'wpcg_pnc_site_description' );
	add_filter( 'atbdp_seo_meta_description', 'wpcg_pnc_site_description' );
	add_filter( 'aioseo_facebook_tags', 'wpcg_pnc_site_front_share_tags' );
	add_filter( 'aioseo_twitter_tags', 'wpcg_pnc_site_front_share_tags' );
	add_shortcode( 'wpcg_pnc_event_cards', 'wpcg_pnc_site_event_cards' );
}

/** pnc./sw.js: removes the P&C app that ran at the root of pnc. before it moved to /app/. Log-in and admin go to WPCG. */
function wpcg_pnc_site_early_routes() {
	$path = wpcg_app_request_path();
	if ( '/sw.js' === $path ) {
		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		echo "self.addEventListener('install',function(){self.skipWaiting();});self.addEventListener('activate',function(e){e.waitUntil(caches.keys().then(function(k){return Promise.all(k.map(function(n){return caches.delete(n);}));}).then(function(){return self.registration.unregister();}).then(function(){return self.clients.matchAll({type:'window'});}).then(function(cs){cs.forEach(function(c){c.navigate(c.url);});}));});";
		exit;
	}
	if ( '/wp-login.php' === $path || ( 0 === strpos( $path, '/wp-admin' ) && false === strpos( $path, 'admin-ajax.php' ) ) ) {
		$query = isset( $_SERVER['QUERY_STRING'] ) && '' !== $_SERVER['QUERY_STRING'] ? '?' . wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		wp_redirect( 'https://' . wpcg_pnc_main_host() . $path . $query, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}
}

function wpcg_pnc_site_headers() {
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( 'preview' === wpcg_pnc_site_mode() ) {
		// The preview shares staging's address, so its pages must never land in the page cache.
		do_action( 'litespeed_control_set_nocache', 'P&C preview' );
		nocache_headers();
	}
}

function wpcg_pnc_site_logo_id( $id ) {
	static $logo = null;
	if ( null === $logo ) {
		$cfg  = wpcg_brands()['pnc'] ?? null;
		$logo = $cfg ? (int) attachment_url_to_postid( content_url( substr( $cfg['logo'], strlen( 'wp-content/' ) ) ) ) : 0;
	}
	return $logo ? $logo : $id;
}

/** The theme's accent colours from the P&C pack (logo green); the rest of WPCG's palette stays. */
function wpcg_pnc_site_palette( $value ) {
	$palette = json_decode( (string) $value, true );
	if ( ! is_array( $palette ) || empty( $palette['active'] ) || ! is_array( $palette[ $palette['active'] ] ?? null ) ) {
		return $value;
	}
	$set = array( 'palette1' => '#00733A', 'palette2' => '#005A2D' );
	foreach ( $palette[ $palette['active'] ] as &$c ) {
		if ( isset( $set[ $c['slug'] ?? '' ] ) ) {
			$c['color'] = $set[ $c['slug'] ];
		}
	}
	return wp_json_encode( $palette );
}

/** Lists of posts, events, businesses and deals: P&C items only. Pages, menus and media are untouched. */
function wpcg_pnc_site_query( $q ) {
	if ( is_admin() || ! empty( $GLOBALS['wpcg_pnc_reading'] ) ) {
		return;
	}
	$types = (array) $q->get( 'post_type' );
	$types = array_filter( $types );
	if ( ! $types ) {
		if ( $q->is_page() || $q->is_attachment() || ( $q->is_main_query() && $q->is_front_page() && 'page' === get_option( 'show_on_front' ) ) ) {
			return;
		}
		$types = array( 'post' ); // the home, category, tag, author and search lists
	}
	if ( in_array( 'any', $types, true ) ) {
		$types = wpcg_pnc_site_types();
	}
	if ( ! array_intersect( $types, wpcg_pnc_site_types() ) || array_intersect( $types, array( 'page', 'nav_menu_item', 'attachment', 'tribe_venue', 'tribe_organizer' ) ) ) {
		return;
	}
	$ids  = array_map( 'intval', wpcg_pnc_site_owned()['ids'] );
	$have = array_filter( array_map( 'intval', (array) $q->get( 'post__in' ) ) );
	$keep = $have ? array_values( array_intersect( $have, $ids ) ) : $ids;
	$q->set( 'post__in', $keep ? $keep : array( 0 ) );
	if ( $q->is_search() ) {
		$q->set( 'post_type', wpcg_pnc_site_types() );
	}
}

/**
 * Only the P&C's own pages stay on pnc.: the home page, the events calendar, the news lists, search and the P&C's
 * own items. Anything else (WPCG's join, directory, deals and other pages and items) opens on the WPCG site.
 */
function wpcg_pnc_site_route() {
	if ( is_front_page() || is_home() || is_search() || is_404() || is_feed() ) {
		return;
	}
	if ( is_post_type_archive( 'tribe_events' ) || ( function_exists( 'tribe_is_event_query' ) && tribe_is_event_query() && ! is_singular() ) ) {
		return;
	}
	if ( is_page( array( 'community-news', 'events', 'blog' ) ) || is_category( 'community-news' ) ) {
		return;
	}
	if ( is_singular( wpcg_pnc_site_types() ) && in_array( (string) get_queried_object_id(), wpcg_pnc_site_owned()['ids'], true ) ) {
		return;
	}
	if ( 'preview' === wpcg_pnc_site_mode() ) {
		return; // staging has no second address to send it to
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	wp_redirect( 'https://' . wpcg_pnc_main_host() . $uri, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect
	exit;
}

/** The P&C home: the WPCG home page's hero, events and news sections with P&C words, nothing else. */
function wpcg_pnc_site_home( $content ) {
	if ( ! is_front_page() || ! in_the_loop() || ! is_main_query() || (int) get_the_ID() !== (int) get_option( 'page_on_front' ) ) {
		return $content;
	}
	$photo = wpcg_pnc_site_photo();
	$keep  = array();
	foreach ( parse_blocks( $content ) as $block ) {
		if ( empty( $block['blockName'] ) ) {
			continue;
		}
		// The section's words in page order (block comments, styles and scripts left out).
		$text    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<!--.*?-->#s', ' ', serialize_block( $block ) ) ) ) );
		$section = wpcg_pnc_site_section( $block['attrs']['className'] ?? '', $block['attrs']['anchor'] ?? '', $text );
		if ( '' !== $section ) {
			$keep[] = wpcg_pnc_site_words( $section, serialize_block( $block ), 'https://' . wpcg_pnc_main_host() . '/', $photo, wpcg_pnc_app_path( wpcg_pnc_site_mode() ) );
		}
	}
	return $keep ? implode( "\n\n", $keep ) : $content;
}

/**
 * The hero photo Gaurav asked for on 21 Dec: a free stock photo, kept in uploads (not the media library) by
 * scripts/pnc-hero.sh, which checks it against a pinned checksum. Source and licence: experiments/pwa/PNC-SITE.md.
 */
const WPCG_PNC_SITE_HERO_FILE = 'wpcg-app/brand/pnc/hero-pexels-8457621.jpg';

/** The stock photo's address when the file is on the server, else the fallback (a P&C post's picture). */
function wpcg_pnc_site_hero_pick( $stock_exists, $uploads_url, $fallback ) {
	return $stock_exists ? rtrim( (string) $uploads_url, '/' ) . '/' . WPCG_PNC_SITE_HERO_FILE : (string) $fallback;
}

/** A P&C photo for the hero: the first picture of the P&C's newest news post that has one. */
function wpcg_pnc_site_photo() {
	$up = wp_upload_dir( null, false );
	if ( is_readable( $up['basedir'] . '/' . WPCG_PNC_SITE_HERO_FILE ) ) {
		return wpcg_pnc_site_hero_pick( true, $up['baseurl'], '' );
	}
	foreach ( wpcg_pnc_site_owned()['by']['posts'] ?? array() as $id ) {
		$img = get_the_post_thumbnail_url( $id, 'full' );
		if ( ! $img && preg_match( '/wp-image-(\d+)/', (string) get_post_field( 'post_content', $id ), $m ) ) {
			$img = wp_get_attachment_image_url( (int) $m[1], 'full' );
		}
		if ( $img ) {
			return (string) $img;
		}
	}
	return '';
}

/** [wpcg_pnc_event_cards]: the P&C's events in WPCG's event card design, next ones first, then recent ones. */
function wpcg_pnc_site_event_cards( $atts ) {
	if ( ! function_exists( 'wpcg_event_cards_v2_render_card' ) || ! function_exists( 'wpcg_event_cards_v2_normalize_atts' ) ) {
		return '';
	}
	$atts   = wpcg_event_cards_v2_normalize_atts( $atts );
	$events = array();
	foreach ( wpcg_pnc_site_owned()['by']['events'] ?? array() as $id ) {
		$p = get_post( $id );
		if ( $p && 'publish' === $p->post_status ) {
			$events[] = $p;
		}
	}
	$now   = current_time( 'Y-m-d H:i:s' );
	$start = static function ( $p ) { return (string) get_post_meta( $p->ID, '_EventStartDate', true ); };
	$end   = static function ( $p ) { return (string) get_post_meta( $p->ID, '_EventEndDate', true ); };
	$up    = array_values( array_filter( $events, static function ( $p ) use ( $end, $now ) { return $end( $p ) >= $now; } ) );
	$past  = array_values( array_filter( $events, static function ( $p ) use ( $end, $now ) { return $end( $p ) < $now; } ) );
	usort( $up, static function ( $a, $b ) use ( $start ) { return strcmp( $start( $a ), $start( $b ) ); } );
	usort( $past, static function ( $a, $b ) use ( $start ) { return strcmp( $start( $b ), $start( $a ) ); } );
	$show = array_slice( array_merge( $up, $past ), 0, max( 1, (int) $atts['limit'] ) );
	if ( ! $show ) {
		return function_exists( 'wpcg_event_cards_v2_render_notice' ) ? wpcg_event_cards_v2_render_notice( $atts, 'No P&C events yet.' ) : '';
	}
	wp_enqueue_style( 'wpcg-event-cards-v2' );
	ob_start();
	echo '<section class="' . esc_attr( wpcg_event_cards_v2_section_classes( $atts ) ) . '" aria-label="P&amp;C events">';
	wpcg_event_cards_v2_render_header( $atts, count( $events ) > count( $show ) );
	echo '<div class="wpcg-events-v2__grid">';
	foreach ( $show as $event ) {
		wpcg_event_cards_v2_render_card( $event, $atts );
	}
	echo '</div></section>';
	return ob_get_clean();
}

/** The header menu: WPCG's News and Events, then the P&C app and the WPCG website. */
function wpcg_pnc_site_menu( $items, $args ) {
	if ( ! in_array( $args->theme_location ?? '', array( 'primary', 'mobile', 'secondary' ), true ) ) {
		return $items;
	}
	$keep = array();
	$tmpl = null;
	foreach ( $items as $item ) {
		$path = trim( (string) wp_parse_url( (string) $item->url, PHP_URL_PATH ), '/' );
		if ( 0 === (int) $item->menu_item_parent && in_array( $path, array( 'community-news', 'events' ), true ) ) {
			$item->classes = array_diff( (array) $item->classes, array( 'menu-item-has-children' ) );
			$item->url     = home_url( '/' . $path . '/' ); // A menu link saved with WPCG's full address stays on this site.
			$keep[]        = $item;
			$tmpl          = $tmpl ? $tmpl : $item;
		}
	}
	if ( ! $tmpl ) {
		return $items;
	}
	$order = count( $keep );
	foreach ( array( array( 'P&C app', home_url( wpcg_pnc_app_path( wpcg_pnc_site_mode() ) ) ), array( 'WPCG website', 'https://' . wpcg_pnc_main_host() . '/' ) ) as $i => list( $title, $url ) ) {
		$add                   = clone $tmpl;
		$add->ID               = -1001 - $i;
		$add->db_id            = -1001 - $i;
		$add->title            = $title;
		$add->url              = $url;
		$add->current          = false;
		$add->classes          = array( 'menu-item', 'menu-item-type-custom' );
		$add->menu_order       = ++$order;
		$add->menu_item_parent = 0;
		$keep[]                = $add;
	}
	return $keep;
}

function wpcg_pnc_site_promo( $cfg ) {
	$cfg['name'] = 'P&C';
	$cfg['line'] = 'Reminders for P&C events.';
	if ( 'preview' === wpcg_pnc_site_mode() ) {
		$cfg['app']     = home_url( '/pnc-app/' );
		$cfg['install'] = home_url( '/pnc-app/?install=1' );
		$cfg['icon']    = home_url( '/pnc-app/icon-192.png' );
	}
	return $cfg;
}

/**
 * The site assistant on the P&C site: it reads the P&C's own index (the P&C app's data), never calls a model or other
 * sites' agents, and says it is the P&C's. Runs after the assistant's own settings and before its script.
 */
function wpcg_pnc_site_assistant() {
	$index = 'preview' === wpcg_pnc_site_mode() ? home_url( '/pnc-app/api/index' ) : 'https://' . wpcg_pnc_site_host() . '/app/api/index';
	$cfg   = array( 'contentUrl' => $index, 'mode' => 'retrieval' );
	?>
<style>#assistant-settings,#assistant-drawer{display:none!important}</style>
<script>(function(){var c=window.FX_AGENTIC_WPCG;if(!c)return;var p=<?php echo wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES ); ?>;c.contentUrl=p.contentUrl;c.mode=p.mode;c.forms={};
var t=function(s,v){var e=document.querySelector(s);if(e)e.textContent=v;};
t('#assistant-launcher span','Ask the P&C');t('#assistant-heading','P&C Assistant');t('.assistant-brand p','Wentworth Point Public School P&C');t('.assistant-welcome .assistant-eyebrow','P&C Assistant');
t('.assistant-welcome p','Ask about P&C events and news. Answers come from the P&C’s pages on this site, with a link. No sign-in or AI key needed.');
var q=["What events are on?","Tell me about the Summer Fair","Mother's Day Breakfast"];document.querySelectorAll('.assistant-starters button').forEach(function(b,i){if(q[i]){b.textContent=q[i];b.setAttribute('data-starter',q[i]);}});
var g='Hi! Ask me about P&C events and news at Wentworth Point Public School. I answer from the P&C’s pages on this site and give you the link.';
new MutationObserver(function(){var f=document.querySelector('#ns-msgs .ns-msg.bot');if(f&&f.textContent.indexOf('Wentworth Point Community Group')>-1)f.textContent=g;}).observe(document.body,{childList:true,subtree:true,characterData:true});})();</script>
	<?php
}
