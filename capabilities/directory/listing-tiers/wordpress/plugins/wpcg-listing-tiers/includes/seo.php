<?php
/**
 * On-page SEO score for a listing page (F-35, AC-D28). Pure: takes the page's HTML, returns named checks and a score
 * out of 100. Same checks on every page, so a basic and a premium page of one listing compare fairly.
 *
 * Checks follow Lighthouse's SEO category where it applies to one page (title, meta description, canonical,
 * indexable, image alt) and add the local-business ones the premium offer is sold on (business data, FAQs, content).
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Check id => weight. Weights add to 100. */
const WPCG_LT_SEO_CHECKS = array(
	'title'              => 8,
	'meta-description'   => 8,
	'one-h1'             => 8,
	'canonical'          => 6,
	'indexable'          => 6,
	'local-business'     => 14,
	'one-business-block' => 6,
	'faq-page'           => 8,
	'breadcrumbs'        => 6,
	'word-count'         => 10,
	'image-alt'          => 6,
	'internal-links'     => 6,
	'contact-link'       => 4,
	'section-headings'   => 4,
);

/** Schema types counted as a business block. */
const WPCG_LT_BUSINESS_TYPES = array( 'LocalBusiness', 'Store', 'ProfessionalService', 'HomeAndConstructionBusiness', 'FoodEstablishment', 'Restaurant', 'CafeOrCoffeeShop', 'HealthAndBeautyBusiness', 'SportsActivityLocation', 'EntertainmentBusiness', 'ChildCare', 'EducationalOrganization', 'MedicalBusiness', 'AutomotiveBusiness', 'LodgingBusiness', 'FinancialService', 'LegalService', 'RealEstateAgent' );

/**
 * Flatten JSON-LD blocks (including @graph) into a list of typed nodes.
 *
 * @param array $blocks Decoded JSON-LD blocks.
 */
function wpcg_lt_seo_nodes( array $blocks ) {
	$out = array();
	foreach ( $blocks as $b ) {
		if ( ! is_array( $b ) ) {
			continue;
		}
		if ( isset( $b['@graph'] ) && is_array( $b['@graph'] ) ) {
			$out = array_merge( $out, wpcg_lt_seo_nodes( $b['@graph'] ) );
			continue;
		}
		if ( isset( $b[0] ) ) {
			$out = array_merge( $out, wpcg_lt_seo_nodes( $b ) );
			continue;
		}
		if ( isset( $b['@type'] ) ) {
			$out[] = $b;
		}
	}
	return $out;
}

/**
 * Node types as a list.
 *
 * @param array $n Node.
 */
function wpcg_lt_seo_types( array $n ) {
	return array_map( 'strval', (array) $n['@type'] );
}

/**
 * Score a page.
 *
 * @param string $html Page HTML.
 * @param array  $opts host (the site's host, for internal links), sitewide_noindex (the whole site asks not to be
 *                     indexed, as staging does: reported apart, not counted against the page).
 * @return array{score:int,checks:array,sitewide_noindex:bool,words:int}
 */
function wpcg_lt_seo_score( $html, array $opts = array() ) {
	$host     = strtolower( isset( $opts['host'] ) ? (string) $opts['host'] : '' );
	$sitewide = ! empty( $opts['sitewide_noindex'] );
	$c        = array();
	$set      = function ( $id, $pass, $note ) use ( &$c ) {
		$c[ $id ] = array( 'pass' => (bool) $pass, 'weight' => WPCG_LT_SEO_CHECKS[ $id ], 'note' => $note );
	};

	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	if ( '' !== trim( (string) $html ) ) {
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
	}
	libxml_clear_errors();
	$xp = new DOMXPath( $doc );

	// Title and meta description.
	$t = $xp->query( '//head/title' );
	$title = $t->length ? trim( $t->item( 0 )->textContent ) : '';
	$tl    = mb_strlen( $title );
	$set( 'title', $tl >= 15 && $tl <= 65, $title ? "{$tl} characters" : 'no title' );
	$d    = $xp->query( '//meta[translate(@name,"DESCRIPTION","description")="description"]/@content' );
	$desc = $d->length ? trim( $d->item( 0 )->nodeValue ) : '';
	$dl   = mb_strlen( $desc );
	$set( 'meta-description', 1 === $d->length && $dl >= 70 && $dl <= 170, $d->length ? "{$d->length} tag(s), {$dl} characters" : 'none' );

	// Headings.
	$h1 = $xp->query( '//h1' )->length;
	$set( 'one-h1', 1 === $h1, "{$h1} main heading(s)" );
	$main  = $xp->query( '//main' );
	$scope = $main->length ? $main->item( 0 ) : ( $xp->query( '//body' )->length ? $xp->query( '//body' )->item( 0 ) : null );
	$h2    = $scope ? $xp->query( './/h2', $scope )->length : 0;
	$set( 'section-headings', $h2 >= 2, "{$h2} section heading(s)" );

	// Canonical.
	$can = $xp->query( '//link[@rel="canonical"]/@href' );
	$set( 'canonical', 1 === $can->length && 0 === strpos( $can->item( 0 )->nodeValue, 'http' ), $can->length ? $can->item( 0 )->nodeValue : 'none' );

	// Indexable: a page-level noindex fails; a site-wide one (staging) is reported apart.
	$robots  = strtolower( implode( ',', array_map( function ( $n ) { return $n->nodeValue; }, iterator_to_array( $xp->query( '//meta[@name="robots"]/@content' ) ) ) ) );
	$noindex = false !== strpos( $robots, 'noindex' );
	$set( 'indexable', ! $noindex || $sitewide, $noindex ? ( $sitewide ? 'site-wide noindex (staging), not counted' : 'page asks not to be indexed' ) : 'indexable' );

	// Structured data.
	$blocks = array();
	foreach ( $xp->query( '//script[@type="application/ld+json"]' ) as $s ) {
		$j = json_decode( trim( $s->textContent ), true );
		if ( is_array( $j ) ) {
			$blocks[] = $j;
		}
	}
	$nodes = wpcg_lt_seo_nodes( $blocks );
	$biz   = array();
	$faq   = null;
	$crumb = false;
	foreach ( $nodes as $n ) {
		$types = wpcg_lt_seo_types( $n );
		if ( array_intersect( $types, WPCG_LT_BUSINESS_TYPES ) ) {
			$biz[] = $n;
		}
		if ( in_array( 'FAQPage', $types, true ) ) {
			$faq = $n;
		}
		if ( in_array( 'BreadcrumbList', $types, true ) && ! empty( $n['itemListElement'] ) ) {
			$crumb = true;
		}
	}
	$b       = $biz ? $biz[0] : array();
	$phone   = isset( $b['telephone'] ) ? (string) $b['telephone'] : '';
	$addr_ok = isset( $b['address'] ) && ( is_string( $b['address'] ) ? '' !== $b['address'] : ! empty( $b['address']['addressLocality'] ) );
	$ph_ok   = (bool) preg_match( '/^\+61[2-478]\d{8}$/', preg_replace( '/[\s()-]/', '', $phone ) );
	$set( 'local-business', $b && ! empty( $b['name'] ) && $addr_ok && $ph_ok, $b ? ( $ph_ok ? ( $addr_ok ? 'name, address and +61 phone' : 'no address' ) : 'phone not in +61 form: ' . ( $phone ? $phone : 'none' ) ) : 'no business data' );
	$set( 'one-business-block', 1 === count( $biz ), count( $biz ) . ' business block(s)' );
	$qs = $faq && ! empty( $faq['mainEntity'] ) ? count( (array) $faq['mainEntity'] ) : 0;
	$set( 'faq-page', $qs > 0, $qs ? "{$qs} question(s)" : 'no FAQPage' );
	$set( 'breadcrumbs', $crumb, $crumb ? 'BreadcrumbList' : 'none' );

	// Content: words in the main content, scripts and navigation left out.
	$words = 0;
	if ( $scope ) {
		$clone = $scope->cloneNode( true );
		foreach ( array( 'script', 'style', 'nav', 'noscript' ) as $tag ) {
			$kill = array();
			foreach ( $clone->getElementsByTagName( $tag ) as $el ) {
				$kill[] = $el;
			}
			foreach ( $kill as $el ) {
				$el->parentNode->removeChild( $el );
			}
		}
		$words = count( preg_split( '/\s+/u', trim( preg_replace( '/[^\p{L}\p{N}\s\'-]+/u', ' ', $clone->textContent ) ), -1, PREG_SPLIT_NO_EMPTY ) );
	}
	$set( 'word-count', $words >= 300, "{$words} words" );

	// Images, links, contact.
	$imgs    = $scope ? $xp->query( './/img', $scope ) : array();
	$missing = 0;
	foreach ( $imgs as $img ) {
		if ( '' === trim( $img->getAttribute( 'alt' ) ) && 'presentation' !== $img->getAttribute( 'role' ) ) {
			$missing++;
		}
	}
	$ni = is_array( $imgs ) ? 0 : $imgs->length;
	$set( 'image-alt', 0 === $missing, $ni ? "{$missing} of {$ni} image(s) without alt text" : 'no images' );
	$internal = array();
	$contact  = false;
	foreach ( ( $scope ? $xp->query( './/a[@href]', $scope ) : array() ) as $a ) {
		$href = trim( $a->getAttribute( 'href' ) );
		if ( preg_match( '/^(tel|mailto):/i', $href ) ) {
			$contact = true;
			continue;
		}
		$h = strtolower( (string) parse_url( $href, PHP_URL_HOST ) );
		if ( $host && $h === $host ) {
			$internal[ strtok( $href, '#' ) ] = true;
		}
	}
	$set( 'internal-links', count( $internal ) >= 3, count( $internal ) . ' internal page link(s) in the content' );
	$set( 'contact-link', $contact, $contact ? 'tap to call or email' : 'none' );

	// Order as declared, score as the sum of passed weights.
	$ordered = array();
	$score   = 0;
	foreach ( WPCG_LT_SEO_CHECKS as $id => $w ) {
		$ordered[ $id ] = $c[ $id ];
		$score         += $c[ $id ]['pass'] ? $w : 0;
	}
	return array( 'score' => $score, 'checks' => $ordered, 'sitewide_noindex' => $sitewide && $noindex, 'words' => $words );
}
