<?php
/**
 * WPCG app: the privacy fence, in PHP for the WordPress binding. Plain functions with no WordPress calls, so the
 * evals can run them on the test index and compare them with the TypeScript fence they copy
 * (worker/src/privacy.ts and template/adapters/privacy.ts). Change both together.
 */

if ( ! defined( 'WPCG_APP_FILTER' ) ) {
	define( 'WPCG_APP_FILTER', 1 );

	/** Collection => the only fields kept (worker/src/privacy.ts FIELDS). A collection not listed is dropped. */
	function wpcg_app_fields() {
		return array(
			'events'             => array( 'id', 'name', 'url', 'start', 'end', 'venue', 'cost', 'categories', 'summary', 'image' ),
			'venues'             => array( 'id', 'name', 'url', 'address' ),
			'listings'           => array( 'id', 'name', 'url', 'category', 'area', 'tags', 'website', 'summary', 'image' ),
			'partner_offers'     => array( 'id', 'name', 'url', 'business', 'offer', 'discount', 'deal_type', 'category', 'details', 'starts', 'ends', 'status' ),
			'plans'              => array( 'id', 'name', 'price', 'price_label', 'period', 'checkout_url', 'url' ),
			'event_categories'   => array( 'id', 'name', 'url', 'description' ),
			'listing_categories' => array( 'id', 'name', 'url', 'description' ),
			'news_categories'    => array( 'id', 'name', 'url', 'description' ),
		);
	}

	/** Email addresses, Australian phone numbers and mailto:/tel: links out of free text. */
	function wpcg_app_scrub( $text ) {
		// JavaScript's \S stops at Unicode spaces; PCRE's does not, so they are listed.
		$not_space = '[^\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
		$out       = preg_replace( '/\b(?:mailto|tel):' . $not_space . '*/iu', '', (string) $text );
		$out       = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu', '(on the website)', $out );
		$out       = preg_replace( '/(?:\+?61[\s-]?\(?0?|\(?0)[2-478]\)?(?:[\s-]?\d){8}\b|\b1[38]00(?:[\s-]?\d){6}\b/u', '(on the website)', $out );
		return $out;
	}

	function wpcg_app_truthy( $v ) {
		return ! ( null === $v || false === $v || '' === $v || 0 === $v || 0.0 === $v );
	}

	function wpcg_app_clean( $value ) {
		if ( is_string( $value ) ) {
			return wpcg_app_scrub( $value );
		}
		if ( is_array( $value ) && array_is_list( $value ) ) {
			return array_map( 'wpcg_app_clean', $value );
		}
		return $value;
	}

	function wpcg_app_page( $p ) {
		$p   = is_array( $p ) ? $p : array();
		$out = array(
			'url'   => $p['url'] ?? null,
			'title' => wpcg_app_scrub( (string) ( $p['title'] ?? '' ) ),
		);
		foreach ( array( 'kind', 'updated', 'published' ) as $k ) {
			if ( wpcg_app_truthy( $p[ $k ] ?? null ) ) {
				$out[ $k ] = $p[ $k ];
			}
		}
		$out['text'] = wpcg_app_scrub( (string) ( $p['text'] ?? '' ) );
		return $out;
	}

	/**
	 * The index the app serves: known record types with their allowed fields, page text scrubbed
	 * (publicIndex in worker/src/privacy.ts). $index is json_decode( ..., true ).
	 */
	function wpcg_app_public_index( array $index ) {
		$out = array();
		foreach ( array( 'source', 'site', 'fetchedAt', 'generator' ) as $k ) {
			if ( array_key_exists( $k, $index ) ) {
				$out[ $k ] = $index[ $k ];
			}
		}
		$out['contact'] = $index['contact'] ?? null;
		$out['links']   = (object) ( $index['links'] ?? array() );
		$out['pages']   = array_map( 'wpcg_app_page', $index['pages'] ?? array() );
		$records        = array();
		foreach ( wpcg_app_fields() as $collection => $fields ) {
			$rows = array();
			foreach ( ( $index['records'][ $collection ] ?? array() ) as $row ) {
				$row  = is_array( $row ) ? $row : array();
				$kept = array();
				foreach ( $fields as $f ) {
					// JavaScript drops only missing fields and "", so null is kept.
					if ( array_key_exists( $f, $row ) && '' !== $row[ $f ] ) {
						$kept[ $f ] = wpcg_app_clean( $row[ $f ] );
					}
				}
				$rows[] = (object) $kept;
			}
			$records[ $collection ] = $rows;
		}
		$out['records'] = (object) $records;
		return $out;
	}

	/** The partner index's news only (filter() in worker/src/wpcg.ts), or null. */
	function wpcg_app_partner_news( $partner ) {
		$news = is_array( $partner ) ? ( $partner['collections']['news'] ?? null ) : null;
		if ( ! is_array( $news ) && ! wpcg_app_truthy( $news ) ) { // JavaScript: an empty list still counts.
			return null;
		}
		return array(
			'generated'   => $partner['generated'] ?? null,
			'collections' => array( 'news' => $news ),
		);
	}

	/** True when the index has the parts the screens need (checkIndex in worker/src/wpcg.ts). */
	function wpcg_app_index_ok( $index ) {
		return is_array( $index ) && isset( $index['pages'] ) && is_array( $index['pages'] ) && isset( $index['records'] ) && is_array( $index['records'] );
	}

	/** The home-page block's lists => the only fields kept (HOME_FIELDS in worker/src/privacy.ts). */
	function wpcg_app_home_fields() {
		return array(
			'stats'    => array( 'id', 'label', 'count', 'note', 'url' ),
			'events'   => array( 'id', 'name', 'url', 'start', 'end', 'venue', 'address', 'cost', 'image', 'body' ),
			'classes'  => array( 'id', 'name', 'url', 'start', 'end', 'venue', 'address', 'cost', 'image', 'body' ),
			'deals'    => array( 'id', 'title', 'business', 'category', 'discount', 'ends', 'url', 'website', 'image', 'body', 'claim' ),
			'featured' => array( 'id', 'name', 'url', 'category', 'address', 'website', 'image', 'body' ),
			'news'     => array( 'title', 'url', 'date', 'image', 'body' ),
			'guide'    => array( 'title', 'url', 'icon' ),
			'actions'  => array( 'label', 'url' ),
			'pictures' => array( 'url', 'image' ),
		);
	}

	/** Only http(s) addresses pass; anything else becomes "". */
	function wpcg_app_web_url( $value ) {
		$value = trim( (string) $value );
		return preg_match( '#^https?://[^\s"<>]+$#i', $value ) ? $value : '';
	}

	function wpcg_app_home_value( $field, $value ) {
		if ( 'count' === $field ) {
			return is_numeric( $value ) ? (int) $value : 0;
		}
		if ( in_array( $field, array( 'url', 'image', 'archive', 'website' ), true ) ) {
			return wpcg_app_web_url( $value );
		}
		return wpcg_app_scrub( (string) $value );
	}

	/**
	 * What the home page features (wpcg-app/home.php), fenced like the records: listed lists and fields only, text
	 * scrubbed, addresses http(s) only. Null when there is none.
	 */
	function wpcg_app_public_home( $home ) {
		if ( ! is_array( $home ) ) {
			return null;
		}
		$out = array();
		foreach ( wpcg_app_home_fields() as $list => $fields ) {
			$rows = array();
			foreach ( ( is_array( $home[ $list ] ?? null ) ? $home[ $list ] : array() ) as $row ) {
				$row  = is_array( $row ) ? $row : array();
				$kept = array();
				foreach ( $fields as $f ) {
					$kept[ $f ] = wpcg_app_home_value( $f, $row[ $f ] ?? '' );
				}
				$rows[] = $kept;
			}
			$out[ $list ] = $rows;
		}
		$n                 = is_array( $home['newsletter'] ?? null ) ? $home['newsletter'] : null;
		$out['newsletter'] = $n ? array(
			'title'   => wpcg_app_home_value( 'title', $n['title'] ?? '' ),
			'url'     => wpcg_app_home_value( 'url', $n['url'] ?? '' ),
			'image'   => wpcg_app_home_value( 'image', $n['image'] ?? '' ),
			'archive' => wpcg_app_home_value( 'archive', $n['archive'] ?? '' ),
		) : null;
		return $out;
	}

	/** What /app/api/index serves: the filtered index with the partner's news (and the home page's picks) beside it. */
	function wpcg_app_served_json( array $index, $partner, $home = null ) {
		$served            = wpcg_app_public_index( $index );
		$served['partner'] = wpcg_app_partner_news( $partner );
		$public_home       = wpcg_app_public_home( $home );
		if ( null !== $public_home ) {
			$served['home'] = $public_home;
		}
		return wpcg_app_json( $served );
	}

	function wpcg_app_json( $value ) {
		return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
	}
}
