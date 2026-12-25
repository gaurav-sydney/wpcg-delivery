<?php
/**
 * P&C Donation plans (issue #26): pure functions, no WordPress needed, so tests/unit.php runs them in CI.
 * The WordPress side (data/setup-pnc-donation.php, data/undo-pnc-donation.php, tests/staging-check.php) uses these.
 */

const WPCG_PNC_KEYS        = array( 'monthly', 'one_time' );
const WPCG_PNC_OPTION      = 'wpcg_pnc_donation_plan_ids';
const WPCG_PNC_MARK_START  = '<!-- wpcg:pnc-donation start (made by capabilities/engagement/pnc-donation; re-run the setup, do not edit by hand) -->';
const WPCG_PNC_MARK_END    = '<!-- wpcg:pnc-donation end -->';
const WPCG_PNC_REQUIRED    = array( 'environment', 'staging_host', 'join_page_slug', 'label', 'description', 'perks', 'test_payment_method' );
const WPCG_PNC_PER_PLAN    = array( 'name', 'price', 'billing', 'length', 'heading_suffix', 'button' );
/** The same period words the app's index uses (fx-agentic-wpcg FX_Agentic_WPCG_Index::plans()). */
const WPCG_PNC_PERIODS     = array( '1_year' => 'year', '6_month' => '6 months', '3_month' => '3 months', 'monthly' => 'month', 'weekly' => 'week', 'lifetime' => '' );

/** Read the flat key: value config. Values may be quoted; a # starts a comment. */
function wpcg_pnc_parse_config( $text ) {
	$cfg = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		if ( ! preg_match( '/^([a-z_]+):\s*(.*)$/', rtrim( $line ), $m ) ) {
			continue;
		}
		$v = $m[2];
		if ( preg_match( '/^"([^"]*)"/', $v, $q ) || preg_match( "/^'([^']*)'/", $v, $q ) ) {
			$v = $q[1];
		} else {
			$v = trim( preg_replace( '/\s+#.*$/', '', $v ) );
		}
		$cfg[ $m[1] ] = $v;
	}
	return $cfg;
}

/** Every problem with a config, as a list of messages (empty when it is good). */
function wpcg_pnc_config_errors( array $cfg ) {
	$err = array();
	foreach ( WPCG_PNC_REQUIRED as $k ) {
		if ( ! isset( $cfg[ $k ] ) || '' === $cfg[ $k ] ) {
			$err[] = "missing {$k}";
		}
	}
	foreach ( WPCG_PNC_KEYS as $plan ) {
		foreach ( WPCG_PNC_PER_PLAN as $k ) {
			if ( ! isset( $cfg[ "{$plan}_{$k}" ] ) || '' === trim( $cfg[ "{$plan}_{$k}" ] ) ) {
				$err[] = "missing {$plan}_{$k}";
			}
		}
		if ( isset( $cfg[ "{$plan}_price" ] ) && ( ! is_numeric( $cfg[ "{$plan}_price" ] ) || (float) $cfg[ "{$plan}_price" ] <= 0 ) ) {
			$err[] = "{$plan}_price must be a number above 0";
		}
	}
	if ( 'staging' !== ( $cfg['environment'] ?? '' ) ) {
		$err[] = 'environment must be staging';
	}
	if ( 'monthly' !== ( $cfg['monthly_billing'] ?? '' ) ) {
		$err[] = 'monthly_billing must be monthly (a recurring monthly subscription)';
	}
	if ( 'lifetime' !== ( $cfg['one_time_billing'] ?? '' ) ) {
		$err[] = 'one_time_billing must be lifetime (ProfilePress one-time purchase)';
	}
	if ( ( $cfg['monthly_name'] ?? '' ) === ( $cfg['one_time_name'] ?? '' ) ) {
		$err[] = 'the two plans need different names';
	}
	return $err;
}

/**
 * True only when the site's address is the configured staging host, exactly. Live WPCG and every other site on the
 * hosting account are refused.
 */
function wpcg_pnc_host_allowed( $home_url, array $cfg ) {
	$host = strtolower( (string) parse_url( (string) $home_url, PHP_URL_HOST ) );
	$want = strtolower( trim( (string) ( $cfg['staging_host'] ?? '' ) ) );
	return '' !== $want && $host === $want && false !== strpos( $want, 'hostingersite.com' );
}

/** The plan fields to set in ProfilePress for one config key (monthly or one_time). */
function wpcg_pnc_plan_spec( array $cfg, $key ) {
	return array(
		'name'                => $cfg[ "{$key}_name" ],
		'description'         => $cfg['description'],
		'price'               => number_format( (float) $cfg[ "{$key}_price" ], 2, '.', '' ),
		'billing_frequency'   => $cfg[ "{$key}_billing" ],
		'subscription_length' => $cfg[ "{$key}_length" ],
		'status'              => 'true',
	);
}

/**
 * Which existing plan to update for a spec: the remembered id if it still exists, else one with the same name, else 0
 * (make a new one). This is what keeps a second run from making a duplicate.
 *
 * @param int   $remembered Plan id from the option, or 0.
 * @param array $existing   id => name of every plan ProfilePress has.
 */
function wpcg_pnc_pick_plan_id( $remembered, $name, array $existing ) {
	$remembered = (int) $remembered;
	if ( $remembered && isset( $existing[ $remembered ] ) ) {
		return $remembered;
	}
	foreach ( $existing as $id => $n ) {
		if ( (string) $n === (string) $name ) {
			return (int) $id;
		}
	}
	return 0;
}

/** Price as the app shows it ("$10", "$12.50", "Free"), the same rule as the index. */
function wpcg_pnc_price_label( $price ) {
	$price = (float) $price;
	if ( $price <= 0 ) {
		return 'Free';
	}
	return '$' . ( floor( $price ) == $price ? number_format( $price, 0 ) : number_format( $price, 2 ) );
}

/** Period word for the app's plan row ('month'; '' for a one-time payment), the same map as the index. */
function wpcg_pnc_period( $billing_frequency ) {
	return WPCG_PNC_PERIODS[ $billing_frequency ] ?? '';
}

/** Block attributes as WordPress writes them (serialize_block_attributes). */
function wpcg_pnc_block_attrs( array $attrs ) {
	$json = json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$json = preg_replace( '/--/', '\\u002d\\u002d', $json );
	$json = preg_replace( '/</', '\\u003c', $json );
	$json = preg_replace( '/>/', '\\u003e', $json );
	$json = preg_replace( '/&/', '\\u0026', $json );
	return preg_replace( '/\\\\"/', '\\u0022', $json );
}

/** A Kadence uniqueID that stays the same on every run ("<page>_<6 hex>-<2 hex>"). */
function wpcg_pnc_uid( $page_id, $seed ) {
	$h = md5( 'wpcg-pnc-donation:' . $seed );
	return (int) $page_id . '_' . substr( $h, 0, 6 ) . '-' . substr( $h, 6, 2 );
}

function wpcg_pnc_esc( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}

/**
 * One plan card, the same blocks and styles as the General Member and Local Business cards on the Membership page:
 * a bordered, rounded Kadence column with the label, the price as a heading, the description, the list and a button
 * to the plan's checkout.
 */
function wpcg_pnc_card( array $cfg, $key, $page_id, $checkout_url ) {
	$col   = wpcg_pnc_uid( $page_id, "{$key}-col" );
	$btns  = wpcg_pnc_uid( $page_id, "{$key}-btns" );
	$btn   = wpcg_pnc_uid( $page_id, "{$key}-btn" );
	$edge  = array( '#ddd8cf', '', 1 );
	$label = $cfg['label'] . ( 'monthly' === $key ? ' - MONTHLY' : ' - ONE-TIME' );
	$price = wpcg_pnc_price_label( $cfg[ "{$key}_price" ] ) . $cfg[ "{$key}_heading_suffix" ];
	$items = '';
	foreach ( array_filter( array_map( 'trim', explode( '|', $cfg['perks'] ) ) ) as $perk ) {
		$items .= "<!-- wp:list-item -->\n<li>" . wpcg_pnc_esc( $perk ) . "</li>\n<!-- /wp:list-item -->\n\n";
	}
	$items = rtrim( $items ) ;
	$col_attrs = wpcg_pnc_block_attrs( array( 'borderWidth' => array( '', '', '', '' ), 'borderRadius' => array( 15, 15, 15, 15 ), 'uniqueID' => $col, 'borderStyle' => array( array( 'top' => $edge, 'right' => $edge, 'bottom' => $edge, 'left' => $edge, 'unit' => 'px' ) ), 'kbVersion' => 2 ) );
	$btn_attrs = wpcg_pnc_block_attrs( array( 'uniqueID' => $btn, 'text' => $cfg[ "{$key}_button" ], 'link' => $checkout_url, 'inheritStyles' => 'inherit' ) );
	return "<!-- wp:kadence/column {$col_attrs} -->\n"
		. "<div class=\"wp-block-kadence-column kadence-column{$col}\"><div class=\"kt-inside-inner-col\"><!-- wp:paragraph -->\n"
		. '<p>' . wpcg_pnc_esc( $label ) . "</p>\n<!-- /wp:paragraph -->\n\n"
		. "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\"><strong>" . wpcg_pnc_esc( $price ) . "</strong></h2>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph -->\n<p>" . wpcg_pnc_esc( $cfg['description'] ) . "</p>\n<!-- /wp:paragraph -->\n\n"
		. "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$items}</ul>\n<!-- /wp:list -->\n\n"
		. '<!-- wp:kadence/advancedbtn ' . wpcg_pnc_block_attrs( array( 'hAlign' => 'left', 'uniqueID' => $btns ) ) . " -->\n"
		. "<div class=\"wp-block-kadence-advancedbtn kb-buttons-wrap kb-btns{$btns}\"><!-- wp:kadence/singlebtn {$btn_attrs} /--></div>\n"
		. "<!-- /wp:kadence/advancedbtn --></div></div>\n"
		. '<!-- /wp:kadence/column -->';
}

/**
 * The donation section: a Kadence row of two cards, styled as the row that holds the membership cards, between the
 * markers so a re-run replaces it.
 *
 * @param array $checkout_urls monthly => url, one_time => url.
 */
function wpcg_pnc_section( array $cfg, $page_id, array $checkout_urls ) {
	$edge = array( '#ddd8cf', '', '' );
	$row  = wpcg_pnc_block_attrs( array( 'uniqueID' => wpcg_pnc_uid( $page_id, 'row' ), 'colLayout' => 'equal', 'bgColor' => '#f7f4ee', 'firstColumnWidth' => 0, 'secondColumnWidth' => 0, 'thirdColumnWidth' => 0, 'fourthColumnWidth' => 0, 'fifthColumnWidth' => 0, 'sixthColumnWidth' => 0, 'borderRadius' => array( 0, 0, 0, 0 ), 'borderStyle' => array( array( 'top' => $edge, 'right' => $edge, 'bottom' => $edge, 'left' => $edge, 'unit' => 'px' ) ), 'kbVersion' => 2 ) );
	$out  = WPCG_PNC_MARK_START . "\n<!-- wp:kadence/rowlayout {$row} -->\n";
	$out .= wpcg_pnc_card( $cfg, 'monthly', $page_id, $checkout_urls['monthly'] ) . "\n\n";
	$out .= wpcg_pnc_card( $cfg, 'one_time', $page_id, $checkout_urls['one_time'] ) . "\n";
	return $out . "<!-- /wp:kadence/rowlayout -->\n" . WPCG_PNC_MARK_END;
}

/** Page content without the donation section (as it was before the setup). */
function wpcg_pnc_remove_section( $content ) {
	$re = '#\n?' . preg_quote( WPCG_PNC_MARK_START, '#' ) . '.*?' . preg_quote( WPCG_PNC_MARK_END, '#' ) . '#s';
	return preg_replace( $re, '', (string) $content );
}

/**
 * Page content with the donation section placed right after the row that holds the existing membership cards (the
 * first Kadence row to close after the last ?plan= checkout link), replacing any earlier copy. Null when the page has
 * no membership cards to sit beside.
 */
function wpcg_pnc_place_section( $content, $section ) {
	$content = wpcg_pnc_remove_section( $content );
	if ( ! preg_match_all( '/[?&](?:amp;)?plan=\d+/', $content, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$last  = end( $m[0] );
	$close = '<!-- /wp:kadence/rowlayout -->';
	$at    = strpos( $content, $close, $last[1] );
	if ( false === $at ) {
		return null;
	}
	$at += strlen( $close );
	return substr( $content, 0, $at ) . "\n" . $section . substr( $content, $at );
}

/**
 * The Membership page as the setup leaves it (issue #35): without the donation row. The donation is the P&C's, so
 * it is on the P&C surfaces (the P&C app, admin, MCP server and assistant) and not on WPCG's Membership page or in
 * WPCG's app (which lists the plans this page links to). Removes the row #26 placed; a page without it is unchanged.
 */
function wpcg_pnc_join_page_after_setup( $content ) {
	return wpcg_pnc_remove_section( $content );
}

/** The plan ids the page links to, in order (what the app's index reads). */
function wpcg_pnc_linked_plan_ids( $content ) {
	preg_match_all( '/[?&](?:amp;)?plan=(\d+)/', (string) $content, $m );
	return array_values( array_unique( array_map( 'intval', $m[1] ) ) );
}
