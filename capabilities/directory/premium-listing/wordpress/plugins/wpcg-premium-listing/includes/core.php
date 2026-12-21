<?php
/**
 * Pure helpers for the premium listing page. No WordPress calls here, so tests/unit.php can run them alone.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WPCG_PL_DAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

/**
 * Australian phone number as stored by the directory (e.g. "61480147972", "0480 147 972", "+61 2 9xxx")
 * to an E.164 number and a display form. Returns null when it is not a usable number.
 *
 * @param string $raw Phone as stored.
 * @return array{e164:string,display:string}|null
 */
function wpcg_pl_phone( $raw ) {
	$digits = preg_replace( '/\D+/', '', (string) $raw );
	if ( '' === $digits ) {
		return null;
	}
	if ( 0 === strpos( $digits, '61' ) && strlen( $digits ) === 11 ) {
		$national = '0' . substr( $digits, 2 );
	} elseif ( 0 === strpos( $digits, '0' ) && strlen( $digits ) === 10 ) {
		$national = $digits;
	} elseif ( strlen( $digits ) === 9 && in_array( $digits[0], array( '2', '3', '4', '7', '8' ), true ) ) {
		$national = '0' . $digits;
	} else {
		return null;
	}
	$e164 = '+61' . substr( $national, 1 );
	if ( '04' === substr( $national, 0, 2 ) || '1' === $national[1] ) {
		$display = substr( $national, 0, 4 ) . ' ' . substr( $national, 4, 3 ) . ' ' . substr( $national, 7 );
	} else {
		$display = '(' . substr( $national, 0, 2 ) . ') ' . substr( $national, 2, 4 ) . ' ' . substr( $national, 6 );
	}
	return array(
		'e164'    => $e164,
		'display' => $display,
	);
}

/**
 * Normalise opening hours. Input is a map day => "09:00-17:00" | "closed" | "" (unknown), or a list of
 * ranges per day ("09:00-12:00,13:00-17:00"). Unknown days are dropped. Returns [] when nothing is known,
 * so the hours card hides.
 *
 * @param array $hours Raw hours.
 * @return array day => list of [open, close] pairs (empty list = closed)
 */
function wpcg_pl_hours( $hours ) {
	$out = array();
	if ( ! is_array( $hours ) ) {
		return $out;
	}
	foreach ( WPCG_PL_DAYS as $day ) {
		if ( ! isset( $hours[ $day ] ) ) {
			continue;
		}
		$v = strtolower( trim( (string) $hours[ $day ] ) );
		if ( '' === $v ) {
			continue;
		}
		if ( 'closed' === $v ) {
			$out[ $day ] = array();
			continue;
		}
		$ranges = array();
		foreach ( explode( ',', $v ) as $part ) {
			if ( preg_match( '/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-4]):([0-5]\d)\s*$/', $part, $m ) ) {
				$open  = sprintf( '%02d:%s', $m[1], $m[2] );
				$close = sprintf( '%02d:%s', $m[3], $m[4] );
				if ( $close > $open ) {
					$ranges[] = array( $open, $close );
				}
			}
		}
		if ( $ranges ) {
			$out[ $day ] = $ranges;
		}
	}
	return $out;
}

/**
 * Open or closed at a given local time. Returns null when that day's hours are unknown.
 *
 * @param array  $hours Output of wpcg_pl_hours().
 * @param string $day   Lower-case day name.
 * @param string $time  "HH:MM" local time.
 * @return array{open:bool,label:string}|null
 */
function wpcg_pl_open_now( $hours, $day, $time ) {
	if ( ! array_key_exists( $day, $hours ) ) {
		return null;
	}
	foreach ( $hours[ $day ] as $r ) {
		if ( $time >= $r[0] && $time < $r[1] ) {
			return array(
				'open'  => true,
				'label' => 'Open now, closes ' . wpcg_pl_time12( $r[1] ),
			);
		}
	}
	foreach ( $hours[ $day ] as $r ) {
		if ( $time < $r[0] ) {
			return array(
				'open'  => false,
				'label' => 'Closed now, opens ' . wpcg_pl_time12( $r[0] ),
			);
		}
	}
	return array(
		'open'  => false,
		'label' => 'Closed now',
	);
}

/**
 * "17:30" to "5:30pm", "09:00" to "9am".
 *
 * @param string $hm 24-hour time.
 * @return string
 */
function wpcg_pl_time12( $hm ) {
	list( $h, $m ) = array_map( 'intval', explode( ':', $hm ) );
	$suffix        = ( $h >= 12 && $h < 24 ) ? 'pm' : 'am';
	$h12           = $h % 12;
	$h12           = 0 === $h12 ? 12 : $h12;
	return $h12 . ( $m ? ':' . sprintf( '%02d', $m ) : '' ) . $suffix;
}

/**
 * Parse FAQ text: one question per block, "Q: ..." then "A: ..." lines. Blocks with no answer are dropped.
 *
 * @param string $text Raw FAQ text.
 * @return array list of [q, a]
 */
function wpcg_pl_parse_faqs( $text ) {
	$out = array();
	$q   = null;
	$a   = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( preg_match( '/^Q:\s*(.+)$/i', $line, $m ) ) {
			if ( null !== $q && $a ) {
				$out[] = array( $q, trim( implode( ' ', $a ) ) );
			}
			$q = $m[1];
			$a = array();
		} elseif ( preg_match( '/^A:\s*(.+)$/i', $line, $m ) && null !== $q ) {
			$a[] = $m[1];
		} elseif ( '' !== $line && null !== $q && $a ) {
			$a[] = $line;
		}
	}
	if ( null !== $q && $a ) {
		$out[] = array( $q, trim( implode( ' ', $a ) ) );
	}
	return $out;
}

/**
 * FAQs that follow from listing facts alone, so they are always true for the listing.
 *
 * @param array $d Listing data (see wpcg_pl_listing_data()).
 * @return array list of [q, a]
 */
function wpcg_pl_fact_faqs( $d ) {
	$faqs = array();
	$name = $d['name'];
	if ( ! empty( $d['locality'] ) ) {
		if ( ! empty( $d['street'] ) && empty( $d['hide_street'] ) ) {
			$faqs[] = array( "Where is {$name}?", $d['street'] . ', ' . $d['locality'] . '.' );
		} else {
			$faqs[] = array( "Where is {$name} based?", "{$name} is based in {$d['locality']}. Get in touch for the exact location." );
		}
	}
	$ways = array();
	if ( ! empty( $d['phone'] ) ) {
		$ways[] = 'call ' . $d['phone']['display'];
	}
	if ( ! empty( $d['email'] ) ) {
		$ways[] = 'email ' . $d['email'];
	}
	if ( ! empty( $d['instagram_handle'] ) ) {
		$ways[] = 'message @' . $d['instagram_handle'] . ' on Instagram';
	}
	if ( $ways ) {
		$last   = array_pop( $ways );
		$list   = $ways ? implode( ', ', $ways ) . ' or ' . $last : $last;
		$faqs[] = array( "How do I contact {$name}?", ucfirst( $list ) . '.' );
	}
	if ( ! empty( $d['book_url'] ) ) {
		$faqs[] = array( "How do I book with {$name}?", 'Use the booking link on this page: ' . ( $d['book_label'] ?: 'Book now' ) . '.' );
	}
	return $faqs;
}

/**
 * Which sections render. A section with no data hides unless demo mode is on, where it shows as a labelled sample.
 *
 * @param array $d Listing data.
 * @return array section id => 'show' | 'sample' | 'hide'
 */
function wpcg_pl_sections( $d ) {
	$demo = ! empty( $d['demo'] );
	$pick = function ( $has ) use ( $demo ) {
		return $has ? 'show' : ( $demo ? 'sample' : 'hide' );
	};
	return array(
		'about'   => 'show',
		'events'  => ( ! empty( $d['events_upcoming'] ) || ! empty( $d['events_past'] ) ) ? 'show' : 'hide',
		'gallery' => $pick( count( $d['gallery'] ) >= 2 ),
		'hours'   => $pick( ! empty( $d['hours'] ) ),
		'reviews' => $pick( ! empty( $d['gbp_review_url'] ) || ! empty( $d['gbp_maps_url'] ) ),
		'faqs'    => ( ! empty( $d['faqs'] ) ) ? 'show' : 'hide',
		'jobs'    => $pick( ! empty( $d['jobs'] ) ),
		'contact' => 'show',
		'related' => ( ! empty( $d['related'] ) || ! empty( $d['nearby'] ) ) ? 'show' : 'hide',
	);
}

/**
 * JSON-LD graph: LocalBusiness, FAQPage and BreadcrumbList. Street and coordinates are left out when the
 * listing hides its street (service-area rule, F-25).
 *
 * @param array $d Listing data.
 * @return array
 */
function wpcg_pl_schema( $d ) {
	$biz = array(
		'@type' => $d['schema_type'] ?: 'LocalBusiness',
		'@id'   => $d['url'] . '#business',
		'name'  => $d['name'],
		'url'   => $d['url'],
	);
	if ( ! empty( $d['summary'] ) ) {
		$biz['description'] = $d['summary'];
	}
	if ( ! empty( $d['image'] ) ) {
		$biz['image'] = $d['image'];
	}
	if ( ! empty( $d['phone'] ) ) {
		$biz['telephone'] = $d['phone']['e164'];
	}
	if ( ! empty( $d['email'] ) ) {
		$biz['email'] = $d['email'];
	}
	$addr = array(
		'@type'           => 'PostalAddress',
		'addressLocality' => $d['suburb'],
		'addressRegion'   => 'NSW',
		'postalCode'      => $d['postcode'],
		'addressCountry'  => 'AU',
	);
	if ( ! empty( $d['street'] ) && empty( $d['hide_street'] ) ) {
		$addr['streetAddress'] = $d['street'];
		if ( ! empty( $d['geo'] ) ) {
			$biz['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $d['geo'][0],
				'longitude' => (float) $d['geo'][1],
			);
		}
	}
	$biz['address'] = array_filter( $addr );
	if ( ! empty( $d['same_as'] ) ) {
		$biz['sameAs'] = array_values( $d['same_as'] );
	}
	if ( ! empty( $d['hours'] ) ) {
		$spec = array();
		foreach ( $d['hours'] as $day => $ranges ) {
			foreach ( $ranges as $r ) {
				$spec[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . ucfirst( $day ),
					'opens'     => $r[0],
					'closes'    => $r[1],
				);
			}
		}
		if ( $spec ) {
			$biz['openingHoursSpecification'] = $spec;
		}
	}
	$graph = array( $biz );
	if ( ! empty( $d['faqs'] ) ) {
		$qa = array();
		foreach ( $d['faqs'] as $f ) {
			$qa[] = array(
				'@type'          => 'Question',
				'name'           => $f[0],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $f[1],
				),
			);
		}
		$graph[] = array(
			'@type'      => 'FAQPage',
			'@id'        => $d['url'] . '#faq',
			'mainEntity' => $qa,
		);
	}
	if ( ! empty( $d['breadcrumbs'] ) ) {
		$items = array();
		foreach ( array_values( $d['breadcrumbs'] ) as $i => $c ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $c[0],
				'item'     => $c[1],
			);
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $d['url'] . '#breadcrumb',
			'itemListElement' => $items,
		);
	}
	return array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph,
	);
}

/**
 * Instagram handle from a profile URL, or ''.
 *
 * @param string $url URL.
 * @return string
 */
function wpcg_pl_instagram_handle( $url ) {
	if ( preg_match( '#^https?://(www\.)?instagram\.com/([A-Za-z0-9._]+)/?#', (string) $url, $m ) ) {
		return $m[2];
	}
	return '';
}

/**
 * Split a Directorist address like "17, Wentworth Place, Wentworth Point, Sydney, New South Wales, 2127, Australia"
 * into street, suburb and postcode.
 *
 * @param string $raw     Address as stored.
 * @param string $suburb  Suburb from the listing's location term, used when the address has none.
 * @return array{street:string,suburb:string,postcode:string}
 */
function wpcg_pl_address( $raw, $suburb = '' ) {
	$parts    = array_values( array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), 'strlen' ) );
	$postcode = '';
	foreach ( $parts as $i => $p ) {
		if ( preg_match( '/^\d{4}$/', $p ) ) {
			$postcode = $p;
			unset( $parts[ $i ] );
		}
	}
	$parts = array_values(
		array_filter(
			$parts,
			function ( $p ) {
				return ! in_array( strtolower( $p ), array( 'australia', 'new south wales', 'nsw', 'sydney' ), true );
			}
		)
	);
	if ( '' === $suburb && $parts ) {
		$suburb = end( $parts );
	}
	$street = array();
	foreach ( $parts as $p ) {
		if ( 0 === strcasecmp( $p, $suburb ) ) {
			break;
		}
		$street[] = $p;
	}
	// "17, Wentworth Place" was split on its comma: join a bare number with the street name.
	$street_s = preg_replace( '/^(\d+[A-Za-z]?),\s+/', '$1 ', implode( ', ', $street ) );
	return array(
		'street'   => $street_s,
		'suburb'   => $suburb,
		'postcode' => $postcode,
	);
}

/**
 * Page title for a premium page, at most $max characters: "Name | what | WPCG", dropping the site name, then
 * shortening "what" at a word, so search results show it whole (F-35 found 90-character titles).
 *
 * @param string $name Business name.
 * @param string $what Tagline or category.
 * @param int    $max  Limit.
 * @return string
 */
function wpcg_pl_title( $name, $what, $max = 65 ) {
	$name = trim( (string) $name );
	$what = trim( (string) $what );
	foreach ( array( $what ? "{$name} | {$what} | WPCG" : "{$name} | WPCG", $what ? "{$name} | {$what}" : '' ) as $t ) {
		if ( '' !== $t && mb_strlen( $t ) <= $max ) {
			return $t;
		}
	}
	$room = $max - mb_strlen( $name ) - 4; // " | " and the ellipsis.
	if ( $what && $room >= 12 ) {
		$cut  = mb_substr( $what, 0, $room );
		$next = mb_substr( $what, $room, 1 );
		if ( '' !== $next && ! preg_match( '/\s/u', $next ) ) {
			$cut = preg_replace( '/\s+\S*$/u', '', $cut ); // Don't end on half a word.
		}
		return "{$name} | " . rtrim( $cut, ' ,.;:' ) . '…';
	}
	return mb_strlen( $name ) <= $max ? $name : rtrim( mb_substr( $name, 0, $max - 1 ) ) . '…';
}
