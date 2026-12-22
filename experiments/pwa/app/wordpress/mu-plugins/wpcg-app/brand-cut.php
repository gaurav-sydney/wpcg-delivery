<?php
/**
 * WPCG app, brand apps (21 Dec 2026): the pure part. A brand app (the P&C app) is the WPCG app with its own name,
 * colours and logo, showing only the items that belong to that brand. This cuts the WPCG app's served index
 * (what /app/api/index serves, already through the privacy fence in filter.php) down to those items.
 * Plain functions with no WordPress calls, so the evals can run them on the test index (evals/brand-cut.php).
 */

if ( ! defined( 'WPCG_BRAND_CUT' ) ) {
	define( 'WPCG_BRAND_CUT', 1 );

	/** An address reduced to compare: no scheme, no www., no query, no trailing slash, lower case. */
	function wpcg_brand_url_key( $url ) {
		$url = strtolower( trim( (string) $url ) );
		$url = preg_replace( array( '#^https?://#', '#^www\.#', '#[?\#].*$#' ), '', $url );
		return rtrim( $url, '/' );
	}

	/**
	 * Whether an item is a test item (its title starts "[TEST]", as the staging checks name what they publish).
	 * A brand app never shows one (the P&C app's walk, 22 Dec 2026: three "[TEST] P&C notice check" posts led Latest news).
	 */
	function wpcg_brand_is_test( $title ) {
		return 1 === preg_match( '/^\s*\[TEST\]/i', html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Whether to build a brand's index now. The apps' api/index is answered at init priority 0, before The Events
	 * Calendar registers its post types; a build there finds none of the brand's events (the P&C app then said "No
	 * events yet"). So while events are not readable, the brand keeps the index it has; it builds anyway when it has none.
	 */
	function wpcg_brand_should_build( $events_ready, $have_index ) {
		return (bool) $events_ready || ! $have_index;
	}

	/**
	 * The served index cut down to one brand.
	 *
	 * @param array      $served The WPCG app's served index (decoded).
	 * @param array      $owned  array( 'ids' => post ids, 'urls' => their addresses ) of the brand's items.
	 * @param array      $brand  array( 'site' => name, 'contact' => array( 'title', 'url' ) or null, 'plans' => the
	 *                           brand's own plans in the index's plan shape (optional) ).
	 * @param array|null $home   The brand's own home block (events and news it picked); its other lists are cut
	 *                           from the WPCG home block. Null: every list is cut from the WPCG home block.
	 */
	function wpcg_brand_cut( array $served, array $owned, array $brand, $home = null ) {
		$ids  = array_flip( array_map( 'strval', (array) ( $owned['ids'] ?? array() ) ) );
		$urls = array_flip( array_map( 'wpcg_brand_url_key', (array) ( $owned['urls'] ?? array() ) ) );
		$own  = static function ( $row ) use ( $ids, $urls ) {
			if ( ! is_array( $row ) || wpcg_brand_is_test( $row['title'] ?? $row['name'] ?? '' ) ) {
				return false;
			}
			if ( isset( $row['id'] ) && '' !== (string) $row['id'] && isset( $ids[ (string) $row['id'] ] ) ) {
				return true;
			}
			return isset( $row['url'] ) && '' !== (string) $row['url'] && isset( $urls[ wpcg_brand_url_key( $row['url'] ) ] );
		};
		$keep = static function ( $rows ) use ( $own ) {
			return array_values( array_filter( is_array( $rows ) ? $rows : array(), $own ) );
		};
		// The brand's own home lists are its own picks, so only test items come out of them.
		$real = static function ( $rows ) {
			return array_values(
				array_filter(
					is_array( $rows ) ? $rows : array(),
					static function ( $row ) {
						return is_array( $row ) && ! wpcg_brand_is_test( $row['title'] ?? $row['name'] ?? '' );
					}
				)
			);
		};

		$out            = $served;
		$out['site']    = (string) ( $brand['site'] ?? '' );
		$out['contact'] = $brand['contact'] ?? null;
		unset( $out['links'] ); // the WPCG website's own Events and Directory pages
		$out['pages'] = $keep( $served['pages'] ?? array() );

		$records = is_array( $served['records'] ?? null ) ? $served['records'] : array();
		$cut     = array();
		foreach ( $records as $name => $rows ) {
			if ( in_array( $name, array( 'events', 'listings', 'partner_offers' ), true ) ) {
				$cut[ $name ] = $keep( $rows );
			} elseif ( 'plans' === $name ) {
				continue; // WPCG's membership plans are not the brand's; the brand's own come below
			} else {
				$cut[ $name ] = is_array( $rows ) ? array_values( $rows ) : array();
			}
		}
		// The brand's own plans (the P&C Donation, issue #35), already in the index's plan shape; none if it has none.
		$cut['plans'] = array_values( (array) ( $brand['plans'] ?? array() ) );
		// Venues only where the brand's events are.
		$venues = array();
		foreach ( $cut['events'] ?? array() as $e ) {
			if ( ! empty( $e['venue'] ) ) {
				$venues[ strtolower( (string) $e['venue'] ) ] = true;
			}
		}
		if ( isset( $cut['venues'] ) ) {
			$cut['venues'] = array_values(
				array_filter(
					$cut['venues'],
					static function ( $v ) use ( $venues, $own ) {
						return $own( $v ) || isset( $venues[ strtolower( (string) ( $v['name'] ?? '' ) ) ] );
					}
				)
			);
		}
		$out['records'] = (object) $cut;

		if ( isset( $served['partner']['collections']['news'] ) ) {
			$out['partner']['collections']['news'] = $keep( $served['partner']['collections']['news'] );
		}

		$wpcg_home = is_array( $served['home'] ?? null ) ? $served['home'] : null;
		if ( null !== $wpcg_home || is_array( $home ) ) {
			$home = is_array( $home ) ? $home : array();
			$h    = array(
				'stats'      => array(), // the WPCG home page's totals count WPCG's items
				'events'     => isset( $home['events'] ) ? $real( $home['events'] ) : $keep( $wpcg_home['events'] ?? array() ),
				'classes'    => isset( $home['classes'] ) ? $real( $home['classes'] ) : $keep( $wpcg_home['classes'] ?? array() ),
				'deals'      => isset( $home['deals'] ) ? $real( $home['deals'] ) : $keep( $wpcg_home['deals'] ?? array() ),
				'featured'   => isset( $home['featured'] ) ? $real( $home['featured'] ) : $keep( $wpcg_home['featured'] ?? array() ),
				'news'       => isset( $home['news'] ) ? $real( $home['news'] ) : $keep( $wpcg_home['news'] ?? array() ),
				'newsletter' => null, // WPCG's newsletter
				'guide'      => array(), // the WPCG home page's Local Guide tiles
				'actions'    => array(), // the WPCG home page's quick actions
				'pictures'   => $keep( $wpcg_home['pictures'] ?? array() ),
			);
			$out['home'] = $h;
		}
		return $out;
	}

	/** Counts for the brand's health line: what its app shows. */
	function wpcg_brand_counts( array $cut ) {
		$r = (array) ( $cut['records'] ?? array() );
		$h = (array) ( $cut['home'] ?? array() );
		return array(
			'events'   => count( (array) ( $r['events'] ?? array() ) ),
			'listings' => count( (array) ( $r['listings'] ?? array() ) ),
			'deals'    => count( (array) ( $r['partner_offers'] ?? array() ) ),
			'pages'    => count( (array) ( $cut['pages'] ?? array() ) ),
			'news'     => count( (array) ( $cut['partner']['collections']['news'] ?? array() ) ),
			'home_events' => count( (array) ( $h['events'] ?? array() ) ),
			'home_news'   => count( (array) ( $h['news'] ?? array() ) ),
		);
	}
}
