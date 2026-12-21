<?php
/**
 * Unit checks for the premium listing page with no WordPress (F-33, AC-D4, AC-D10 to AC-D12).
 * Run: php capabilities/directory/premium-listing/tests/unit.php   (exit 0 = all pass)
 */

define( 'ABSPATH', '/tmp/not-wordpress/' );
require __DIR__ . '/../wordpress/plugins/wpcg-premium-listing/includes/core.php';

$fail = 0;
function check( $id, $got, $want ) {
	global $fail;
	$ok    = $got === $want;
	$fail += $ok ? 0 : 1;
	printf( "%s %s%s\n", $ok ? 'PASS' : 'FAIL', $id, $ok ? '' : ': got ' . var_export( $got, true ) . ', want ' . var_export( $want, true ) );
}

// Phone: the directory stores "61480147972"; its own schema printed "+161480147972". Ours must be E.164.
check( 'U-P1 stored 61 mobile', wpcg_pl_phone( '61480147972' ), array( 'e164' => '+61480147972', 'display' => '0480 147 972' ) );
check( 'U-P2 national mobile with spaces', wpcg_pl_phone( '0480 147 972' ), array( 'e164' => '+61480147972', 'display' => '0480 147 972' ) );
check( 'U-P3 landline', wpcg_pl_phone( '+61 2 9876 5432' ), array( 'e164' => '+61298765432', 'display' => '(02) 9876 5432' ) );
check( 'U-P4 junk is no phone', wpcg_pl_phone( '12345' ), null );
check( 'U-P5 empty is no phone', wpcg_pl_phone( '' ), null );

// Title: at most 65 characters, found by the on-page SEO score (F-35); drop parts from the end to fit.
check( 'U-T1 short title keeps every part', wpcg_pl_title( 'Little Rainbow Makers', 'Kids art classes' ), 'Little Rainbow Makers | Kids art classes | WPCG' );
check( 'U-T2 long tagline drops the site name first', wpcg_pl_title( 'Bayside Clay Studio (test)', 'Pottery classes for adults and kids in Wentworth Point' ), 'Bayside Clay Studio (test) | Pottery classes for adults and kids…' );
check( 'U-T3 never over 65 characters', mb_strlen( wpcg_pl_title( str_repeat( 'Long name ', 5 ), str_repeat( 'very long tagline ', 6 ) ) ) <= 65, true );
check( 'U-T4 no tagline', wpcg_pl_title( 'Barber Dept', '' ), 'Barber Dept | WPCG' );

// Address: Directorist's comma list to street, suburb, postcode.
check(
	'U-A1 address split',
	wpcg_pl_address( '17, Wentworth Place, Wentworth Point, Sydney, New South Wales, 2127, Australia', 'Wentworth Point' ),
	array( 'street' => '17 Wentworth Place', 'suburb' => 'Wentworth Point', 'postcode' => '2127' )
);

// Hours: unknown days drop out; nothing known means no hours card (AC-D10).
check( 'U-H1 no hours', wpcg_pl_hours( array() ), array() );
check( 'U-H2 unknown day dropped, closed kept', wpcg_pl_hours( array( 'monday' => '09:00-17:00', 'tuesday' => '', 'sunday' => 'closed' ) ), array( 'monday' => array( array( '09:00', '17:00' ) ), 'sunday' => array() ) );
check( 'U-H3 split shift', wpcg_pl_hours( array( 'friday' => '9:00-12:00, 13:00-17:30' ) ), array( 'friday' => array( array( '09:00', '12:00' ), array( '13:00', '17:30' ) ) ) );
check( 'U-H4 bad range ignored', wpcg_pl_hours( array( 'monday' => '17:00-09:00' ) ), array() );
$h = wpcg_pl_hours( array( 'monday' => '09:00-17:00', 'sunday' => 'closed' ) );
check( 'U-H5 open now', wpcg_pl_open_now( $h, 'monday', '10:15' ), array( 'open' => true, 'label' => 'Open now, closes 5pm' ) );
check( 'U-H6 before opening', wpcg_pl_open_now( $h, 'monday', '07:00' ), array( 'open' => false, 'label' => 'Closed now, opens 9am' ) );
check( 'U-H7 closed day', wpcg_pl_open_now( $h, 'sunday', '12:00' ), array( 'open' => false, 'label' => 'Closed now' ) );
check( 'U-H8 unknown day says nothing', wpcg_pl_open_now( $h, 'tuesday', '12:00' ), null );
check( 'U-H9 12-hour times', array( wpcg_pl_time12( '00:00' ), wpcg_pl_time12( '12:30' ), wpcg_pl_time12( '17:00' ) ), array( '12am', '12:30pm', '5pm' ) );

// FAQs: parsed from Q:/A: blocks; a question with no answer is dropped (AC-D12).
check(
	'U-F1 faq parse',
	wpcg_pl_parse_faqs( "Q: One?\nA: Yes.\n\nQ: No answer?\n\nQ: Two?\nA: First line\nsecond line" ),
	array( array( 'One?', 'Yes.' ), array( 'Two?', 'First line second line' ) )
);

$base = array(
	'name'             => 'Little Rainbow Makers',
	'url'              => 'https://staging.example/directory/business/little-rainbow-makers/',
	'summary'          => 'A local creative business.',
	'image'            => 'https://staging.example/logo.png',
	'street'           => '17 Wentworth Place',
	'suburb'           => 'Wentworth Point',
	'postcode'         => '2127',
	'locality'         => 'Wentworth Point NSW 2127',
	'hide_street'      => true,
	'geo'              => array( '-33.82', '151.07' ),
	'phone'            => wpcg_pl_phone( '61480147972' ),
	'email'            => 'hello@example.org',
	'instagram_handle' => 'thelittlerainbowmakers',
	'same_as'          => array( 'https://www.instagram.com/thelittlerainbowmakers/' ),
	'book_url'         => '',
	'book_label'       => '',
	'hours'            => array(),
	'gallery'          => array( 11 ),
	'gbp_review_url'   => '',
	'gbp_maps_url'     => '',
	'jobs'             => array(),
	'events_upcoming'  => array(),
	'events_past'      => array( array( 'Art class', 'https://x/e/', '2026-09-12 10:00:00' ) ),
	'related'          => array(),
	'nearby'           => array(),
	'demo'             => false,
	'schema_type'      => '',
	'breadcrumbs'      => array( array( 'Home', 'https://staging.example/' ), array( 'Little Rainbow Makers', 'https://staging.example/directory/business/little-rainbow-makers/' ) ),
);
$base['faqs'] = wpcg_pl_fact_faqs( $base );

// Fact FAQs never state a street for a suburb-only listing (AC-D4).
check( 'U-F2 suburb-only where', $base['faqs'][0], array( 'Where is Little Rainbow Makers based?', 'Little Rainbow Makers is based in Wentworth Point NSW 2127. Get in touch for the exact location.' ) );
check( 'U-F3 contact faq', $base['faqs'][1], array( 'How do I contact Little Rainbow Makers?', 'Call 0480 147 972, email hello@example.org or message @thelittlerainbowmakers on Instagram.' ) );
check( 'U-F4 no booking faq without a link', count( $base['faqs'] ), 2 );

// Sections: empty ones hide; in demo mode they show as samples (AC-D10).
$s = wpcg_pl_sections( $base );
check( 'U-S1 hours hide when unknown', $s['hours'], 'hide' );
check( 'U-S2 one photo is not a gallery', $s['gallery'], 'hide' );
check( 'U-S3 reviews hide without a Google link', $s['reviews'], 'hide' );
check( 'U-S4 past events show', $s['events'], 'show' );
$s = wpcg_pl_sections( array_merge( $base, array( 'demo' => true ) ) );
check( 'U-S5 demo shows samples', array( $s['hours'], $s['gallery'], $s['reviews'], $s['jobs'] ), array( 'sample', 'sample', 'sample', 'sample' ) );
check( 'U-S6 demo never invents events', wpcg_pl_sections( array_merge( $base, array( 'demo' => true, 'events_past' => array() ) ) )['events'], 'hide' );

// Schema (AC-D11): one graph, E.164 phone, no street or pin for a suburb-only listing, FAQPage matches the page.
$g   = wpcg_pl_schema( $base )['@graph'];
$biz = $g[0];
check( 'U-J1 business type', $biz['@type'], 'LocalBusiness' );
check( 'U-J2 phone e164', $biz['telephone'], '+61480147972' );
check( 'U-J3 suburb-only has no street', isset( $biz['address']['streetAddress'] ), false );
check( 'U-J4 suburb-only has no pin', isset( $biz['geo'] ), false );
check( 'U-J5 locality', $biz['address']['addressLocality'] . ' ' . $biz['address']['postalCode'], 'Wentworth Point 2127' );
check( 'U-J6 faq page mirrors faqs', count( $g[1]['mainEntity'] ), count( $base['faqs'] ) );
check( 'U-J7 breadcrumb', $g[2]['@type'] . ' ' . count( $g[2]['itemListElement'] ), 'BreadcrumbList 2' );
check( 'U-J8 no hours spec without hours', isset( $biz['openingHoursSpecification'] ), false );
$g2 = wpcg_pl_schema( array_merge( $base, array( 'hide_street' => false, 'hours' => wpcg_pl_hours( array( 'monday' => '09:00-17:00' ) ) ) ) )['@graph'][0];
check( 'U-J9 street and pin when allowed', array( $g2['address']['streetAddress'], $g2['geo']['latitude'] ), array( '17 Wentworth Place', -33.82 ) );
check( 'U-J10 hours spec', $g2['openingHoursSpecification'][0]['dayOfWeek'], 'https://schema.org/Monday' );

check( 'U-I1 instagram handle', wpcg_pl_instagram_handle( 'https://www.instagram.com/thelittlerainbowmakers/' ), 'thelittlerainbowmakers' );

echo $fail ? "\n{$fail} failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
