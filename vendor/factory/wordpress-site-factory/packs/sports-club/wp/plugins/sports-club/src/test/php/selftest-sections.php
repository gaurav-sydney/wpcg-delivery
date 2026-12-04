<?php
/**
 * Sports-club pack self-test: the site sections (DP-022 W7 slice 3b; these checks were in the kit theme's stage 4
 * self-test). Read-only. Run with: wp eval-file selftest-sections.php, with the kit theme active.
 */
$check = static function ( $name, $ok, $detail = '' ) {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . ( '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
};

echo "--- pack helpers\n";
foreach ( array( 'fxsc_ladder', 'fxsc_chapters', 'fx_detail' ) as $fn ) {
	$check( 'function ' . $fn, function_exists( $fn ) );
}

echo "--- data behind the sections\n";
if ( function_exists( 'fxsc_ladder' ) ) {
	$ladder = fxsc_ladder();
	$check( 'ladder has rows', count( $ladder ) > 1, count( $ladder ) . ' clubs, table #' . fxsc_table_id() );
	if ( $ladder ) {
		echo '      top: ' . $ladder[0]['name'] . ' ' . wp_json_encode( $ladder[0]['stats'] ) . ' form ' . implode( '', fxsc_club_form( $ladder[0]['id'] ) ) . "\n";
	}
	$totals = fxsc_competition_totals();
	$check( 'competition totals', $totals['matches'] > 0, wp_json_encode( $totals ) );
	echo '      upcoming fixtures: ' . count( fxsc_upcoming_matches( 50 ) ) . ', results: ' . count( fxsc_results( 50 ) ) . "\n";
}

echo "--- sections\n";
$codes = array( 'fxsc_sponsors' => 'fxsc-partners', 'fxsc_next_match' => 'fxsc-nm', 'fxsc_ladder limit="4"' => 'fxsc-ladder', 'fxsc_fixtures type="results"' => 'fxsc-fixtures', 'fxsc_stats set="club"' => 'fxsc-stat', 'fxsc_programs' => 'fxsc-col', 'fxsc_chapters' => 'fxsc-chap', 'fxsc_timetable' => 'fxsc-timetable', 'fxsc_venues' => 'fxsc-venue', 'fxsc_people' => 'fxsc-person', 'fxsc_opportunities' => 'fxsc-col' );
foreach ( $codes as $code => $marker ) {
	$html = do_shortcode( '[' . $code . ']' );
	$check( $code, false !== strpos( $html, $marker ), strlen( $html ) . ' chars' );
}

echo "--- the pack's default pages over HTTP: their sections\n";
$urls = array( '' => 'fx-hero', 'programs' => 'fxsc-col', 'news' => 'fx-story', 'sports' => 'fxsc-chap', 'schedules' => 'fxsc-timetable', 'competition' => 'fxsc-ladder', 'shop' => 'products', 'memberships' => 'fx-plan', 'bookings' => 'fxsc-venue', 'about' => 'fxsc-person', 'contact' => 'fx-form', 'volunteer' => 'fxsc-col', 'club-desk' => 'fx-desk' );
$chapters = get_posts( array( 'post_type' => 'fxsc_chapter', 'posts_per_page' => 1 ) );
if ( $chapters ) {
	$urls[ trim( wp_parse_url( get_permalink( $chapters[0] ), PHP_URL_PATH ), '/' ) ] = 'fxsc-chapter';
}
foreach ( $urls as $path => $marker ) {
	$response = wp_remote_get( home_url( '/' . ( $path ? $path . '/' : '' ) ), array( 'timeout' => 25, 'sslverify' => false, 'redirection' => 3 ) );
	if ( is_wp_error( $response ) ) {
		echo 'SKIP  /' . $path . '  [' . $response->get_error_message() . "]\n";
		continue;
	}
	$code = wp_remote_retrieve_response_code( $response );
	$body = wp_remote_retrieve_body( $response );
	$bad  = false !== stripos( $body, 'critical error' ) || false !== stripos( $body, 'Fatal error' ) || false !== stripos( $body, 'Warning</b>' );
	$ok   = 200 === $code && ! $bad && false !== strpos( $body, $marker );
	$note = $code . ', ' . strlen( $body ) . ' bytes' . ( $bad ? ', PHP error text on page' : '' ) . ( false === strpos( $body, $marker ) ? ', section "' . $marker . '" missing' : '' );
	$check( '/' . $path, $ok, $note );
}

// 0.4.0 (DP-022 W7 slice 3d): the sections' styles ship in the pack and load after the theme's stylesheet.
echo "--- the pack's stylesheet\n";
$response = wp_remote_get( home_url( '/' ), array( 'timeout' => 25, 'sslverify' => false, 'redirection' => 3 ) );
if ( is_wp_error( $response ) ) {
	echo 'SKIP  stylesheet  [' . $response->get_error_message() . "]\n";
} else {
	$body  = wp_remote_retrieve_body( $response );
	$theme = strpos( $body, "id='fx-theme-css'" );
	$pack  = strpos( $body, "id='fx-sports-club-css'" );
	$check( 'sections.css loads after the theme stylesheet', false !== $theme && false !== $pack && $pack > $theme, ( false === $pack ? 'not on the page' : 'present' ) );
	$file = WP_PLUGIN_DIR . '/fx-sports-club/assets/sections.css';
	$check( 'sections.css has the section styles', file_exists( $file ) && false !== strpos( (string) file_get_contents( $file ), '.fxsc-ladder' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}
echo "--- done\n";
