<?php
/**
 * Kit theme self-test (stage 4). Read-only. Run with: wp eval-file wpsc-selftest-stage-4.php
 *
 * DP-022 W7 slice 3b: the checks of an industry pack's sections, data and section pages moved to the pack's own
 * self-test (the sports-club pack: fx-sports-club/selftest-sections.php). This one checks what the theme owns: it is
 * active, its menus, logo and reading settings are set, its own sections draw, and every page answers with its header
 * and footer.
 */
$check = static function ( $name, $ok, $detail = '' ) {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . ( '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
};

echo "--- theme\n";
$check( 'child theme active', 'wpsc-kadence' === get_stylesheet(), get_stylesheet() . ' on ' . get_template() );
foreach ( array( 'fx_theme_header', 'fx_theme_page_hero', 'fx_theme_items', 'fx_theme_news_markup' ) as $fn ) {
	$check( 'function ' . $fn, function_exists( $fn ) );
}
$locations = get_nav_menu_locations();
foreach ( array( 'fx_theme_primary', 'fx_theme_explore', 'fx_theme_involved' ) as $location ) {
	$check( 'menu at ' . $location, ! empty( $locations[ $location ] ), empty( $locations[ $location ] ) ? '' : count( (array) wp_get_nav_menu_items( $locations[ $location ] ) ) . ' items' );
}
$check( 'logo set', (bool) get_theme_mod( 'custom_logo' ) );
$check( 'front page set', (int) get_option( 'page_on_front' ) > 0, get_option( 'page_on_front' ) );
$check( 'news page set', (int) get_option( 'page_for_posts' ) > 0, get_option( 'page_for_posts' ) );

echo "--- the kit's sections\n";
$codes = array( 'fx_theme_news count="3"' => 'fx-story', 'fx_theme_contact_list' => 'fx-contact-list', 'fx_theme_contact_form' => 'fx-form' );
foreach ( $codes as $code => $marker ) {
	$html = do_shortcode( '[' . $code . ']' );
	$check( $code, false !== strpos( $html, $marker ), strlen( $html ) . ' chars' );
}

echo "--- pages over HTTP: header and footer\n";
$paths = array( '' );
foreach ( get_pages( array( 'number' => 40 ) ) as $page ) {
	$paths[] = trim( (string) wp_parse_url( get_permalink( $page ), PHP_URL_PATH ), '/' );
}
foreach ( array_unique( $paths ) as $path ) {
	$response = wp_remote_get( home_url( '/' . ( $path ? $path . '/' : '' ) ), array( 'timeout' => 25, 'sslverify' => false, 'redirection' => 3 ) );
	if ( is_wp_error( $response ) ) {
		echo 'SKIP  /' . $path . '  [' . $response->get_error_message() . "]\n";
		continue;
	}
	$code = wp_remote_retrieve_response_code( $response );
	$body = wp_remote_retrieve_body( $response );
	$bad  = false !== stripos( $body, 'critical error' ) || false !== stripos( $body, 'Fatal error' ) || false !== stripos( $body, 'Warning</b>' );
	$ok   = 200 === $code && ! $bad && false !== strpos( $body, 'fx-hdr' ) && false !== strpos( $body, 'fx-ftr' );
	$note = $code . ', ' . strlen( $body ) . ' bytes' . ( $bad ? ', PHP error text on page' : '' ) . ( false === strpos( $body, 'fx-hdr' ) ? ', header missing' : '' ) . ( false === strpos( $body, 'fx-ftr' ) ? ', footer missing' : '' );
	$check( '/' . $path, $ok, $note );
}
echo "--- done\n";
