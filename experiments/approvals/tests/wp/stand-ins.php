<?php
// What the site has around the engine, as small stand-ins: the events type, the staging guard, a mailbox and a phone.
function fx_staging_guard_active() { return true; }
add_action( 'init', static function () {
	register_post_type( 'tribe_events', array( 'public' => true, 'label' => 'Events', 'rewrite' => array( 'slug' => 'event' ), 'supports' => array( 'title', 'editor', 'author' ) ) );
	if ( ! get_option( 'fx_rules' ) ) { flush_rewrite_rules( false ); update_option( 'fx_rules', 1 ); }
}, 1 );
function fx_note( $what, $row ) { file_put_contents( getenv( 'WPCG_RUN' ) . "/{$what}.jsonl", json_encode( $row ) . "\n", FILE_APPEND | LOCK_EX ); }
add_filter( 'pre_wp_mail', static function ( $r, $m ) { fx_note( 'mail', array( 'to' => $m['to'], 'subject' => $m['subject'], 'message' => $m['message'] ) ); return true; }, 10, 2 );
// A no-theme page: the post's own words, or a 404, which is what a visitor's status depends on.
add_filter( 'template_include', static function () { return getenv( 'WPCG_RUN' ) . '/page.php'; } );
if ( ! is_file( getenv( 'WPCG_RUN' ) . '/page.php' ) ) { file_put_contents( getenv( 'WPCG_RUN' ) . '/page.php', '<?php if ( is_404() ) { echo "not found"; } else { while ( have_posts() ) { the_post(); echo "<h1>"; the_title(); echo "</h1>"; echo get_the_content(); } }' ); }
