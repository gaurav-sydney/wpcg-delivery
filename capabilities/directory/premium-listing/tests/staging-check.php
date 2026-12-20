<?php
/**
 * Staging check for the premium listing page (AC-D9, AC-D11, AC-D16). Reads the pages over HTTP as a visitor would.
 * Run on staging: wp eval-file staging-check.php [premium-slug] [plain-slug]   (prints PASS/FAIL, last line a total)
 */

$premium = $args[0] ?? 'little-rainbow-makers';
$plain   = $args[1] ?? 'barber-dept';
$fail    = 0;
$check   = function ( $id, $ok, $note = '' ) use ( &$fail ) {
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $id . ( $note ? ": {$note}" : '' ) . "\n";
};
$get = function ( $slug ) {
	$p = get_page_by_path( $slug, OBJECT, 'at_biz_dir' );
	if ( ! $p ) {
		return array( null, '' );
	}
	$r = wp_remote_get( add_query_arg( 'nocache', time(), get_permalink( $p ) ), array( 'timeout' => 20, 'sslverify' => false ) );
	return array( $p, is_wp_error( $r ) ? '' : wp_remote_retrieve_body( $r ) );
};

list( $p, $html ) = $get( $premium );
$check( 'S-1 premium listing exists and is published', $p && 'publish' === $p->post_status );
$check( 'S-2 premium flag on', $p && wpcg_pl_is_premium( $p->ID ) );
$check( 'S-3 premium layout renders (AC-D9)', false !== strpos( $html, 'id="wpcg-premium"' ) );
preg_match_all( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m );
$types = array();
$biz   = null;
foreach ( $m[1] as $json ) {
	$j = json_decode( $json, true );
	foreach ( ( $j['@graph'] ?? array( $j ) ) as $node ) {
		$t       = is_array( $node['@type'] ?? null ) ? implode( ',', $node['@type'] ) : ( $node['@type'] ?? '' );
		$types[] = $t;
		if ( isset( $node['@id'] ) && false !== strpos( $node['@id'], '#business' ) ) {
			$biz = $node;
		}
	}
}
$check( 'S-4 exactly one business block, ours (AC-D11)', 1 === count( array_filter( $types, function ( $t ) { return false !== strpos( $t, 'LocalBusiness' ) || 'ChildCare' === $t; } ) ) && $biz, implode( ' ', $types ) );
$check( 'S-5 phone in E.164 (AC-D11)', $biz && '+61480147972' === ( $biz['telephone'] ?? '' ), $biz['telephone'] ?? 'none' );
$check( 'S-6 FAQPage present (AC-D12)', in_array( 'FAQPage', $types, true ) );
$hide = $p && '1' === get_post_meta( $p->ID, '_wpcg_premium_hide_street', true );
$check( 'S-7 suburb-only: no street in schema or page (AC-D4)', ! $hide || ( ! isset( $biz['address']['streetAddress'] ) && false === stripos( wp_strip_all_tags( $html ), 'Wentworth Place' ) ) );
$check( 'S-8 one meta description', 1 === preg_match_all( '#<meta name="description"#', $html ) );

list( $q, $html2 ) = $get( $plain );
$check( 'S-9 a listing without premium keeps the directory layout (AC-D9)', $q && false === strpos( $html2, 'id="wpcg-premium"' ) && false !== strpos( $html2, 'directorist-' ) );

echo $fail ? "{$fail} failed\n" : "all passed\n";
