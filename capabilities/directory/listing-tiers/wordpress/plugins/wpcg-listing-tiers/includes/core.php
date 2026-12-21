<?php
/**
 * Listing tiers journey rules (F-34). Pure: no WordPress calls, so tests/unit.php runs them alone.
 *
 * Flags: featured (the directory's own featured flag, the $99 tier), premium (the premium page flag, F-33) and
 * sub_status (the linked "Premium Business Page" membership subscription: null, pending, active, ending (cancelled,
 * so it won't renew, but the paid year still runs: the membership plugin counts it as active), expired, cancelled
 * (cancelled before it was paid)).
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hosts where an offline test payment may be recorded (AC-D27). Never the live site. */
const WPCG_LT_TEST_HOSTS = array( 'darkorchid-swallow-433462.hostingersite.com' );

/** Journey events and the states they may start from (null = any). */
const WPCG_LT_EVENTS = array(
	'feature_on'             => null,
	'feature_off'            => null,
	'premium_request'        => null,
	'payment_recorded'       => array( 'pending' ),
	'subscription_activated' => null,
	'subscription_expired'   => array( 'active', 'ending', 'pending' ),
	'subscription_cancelled' => array( 'active', 'pending' ),
);

/**
 * Journey state and the page layout it gives. Premium shows only while the linked plan is active, so a premium
 * flag left on after a plan ended never counts as premium. A flag ticked by hand with no plan at all (the F-33 demo)
 * is reported as premium_manual.
 *
 * @param array $f Flags.
 * @return array{state:string,layout:string}
 */
function wpcg_lt_state( array $f ) {
	$featured = ! empty( $f['featured'] );
	$sub      = isset( $f['sub_status'] ) ? $f['sub_status'] : null;
	$fallback = $featured ? 'featured' : 'basic';
	if ( 'active' === $sub && ! empty( $f['premium'] ) ) {
		return array( 'state' => 'premium_active', 'layout' => 'premium' );
	}
	if ( 'ending' === $sub && ! empty( $f['premium'] ) ) {
		return array( 'state' => 'premium_ending', 'layout' => 'premium' );
	}
	if ( 'pending' === $sub ) {
		return array( 'state' => 'premium_pending', 'layout' => $fallback );
	}
	if ( in_array( $sub, array( 'expired', 'cancelled' ), true ) ) {
		return array( 'state' => 'expired', 'layout' => $fallback );
	}
	if ( null === $sub && ! empty( $f['premium'] ) ) {
		// Ticked by hand in the premium page box (F-33 demo), outside the paid journey.
		return array( 'state' => 'premium_manual', 'layout' => 'premium' );
	}
	return array( 'state' => $fallback, 'layout' => $fallback );
}

/**
 * Apply one journey event to the flags. Returns the new flags, whether anything changed, or an error code.
 *
 * @param array  $f     Flags.
 * @param string $event Event name (WPCG_LT_EVENTS).
 * @return array{ok:bool,flags?:array,changed?:bool,error?:string}
 */
function wpcg_lt_apply( array $f, $event ) {
	if ( ! array_key_exists( $event, WPCG_LT_EVENTS ) ) {
		return array( 'ok' => false, 'error' => 'unknown_event' );
	}
	$f   = array(
		'featured'   => ! empty( $f['featured'] ),
		'premium'    => ! empty( $f['premium'] ),
		'sub_status' => isset( $f['sub_status'] ) ? $f['sub_status'] : null,
	);
	$new = $f;
	$sub = $f['sub_status'];
	$from = WPCG_LT_EVENTS[ $event ];
	if ( null !== $from && ! in_array( $sub, $from, true ) ) {
		return array( 'ok' => false, 'error' => 'payment_recorded' === $event ? 'nothing_pending' : 'no_premium_plan' );
	}
	switch ( $event ) {
		case 'feature_on':
			$new['featured'] = true;
			break;
		case 'feature_off':
			$new['featured'] = false;
			break;
		case 'premium_request':
			if ( in_array( $sub, array( 'active', 'ending' ), true ) ) {
				return array( 'ok' => false, 'error' => 'already_premium' );
			}
			$new['sub_status'] = 'pending';
			break;
		case 'payment_recorded':
		case 'subscription_activated':
			$new['sub_status'] = 'active';
			$new['premium']    = true;
			break;
		case 'subscription_expired':
			$new['sub_status'] = 'expired';
			$new['premium']    = false;
			break;
		case 'subscription_cancelled':
			if ( 'active' === $sub ) {
				$new['sub_status'] = 'ending'; // Won't renew; the page stays until the paid year ends.
			} else {
				$new['sub_status'] = 'cancelled';
				$new['premium']    = false;
			}
			break;
	}
	return array( 'ok' => true, 'flags' => $new, 'changed' => $new !== $f );
}

/**
 * True when a log entry has every field the change log needs (AC-D24).
 *
 * @param array $e Entry.
 */
function wpcg_lt_log_entry_ok( array $e ) {
	foreach ( array( 'at', 'event', 'from', 'to', 'by' ) as $k ) {
		if ( ! isset( $e[ $k ] ) || '' === (string) $e[ $k ] ) {
			return false;
		}
	}
	return true;
}

/**
 * Append to the change log, keeping the newest $max entries.
 *
 * @param array $log   Log.
 * @param array $entry Entry.
 * @param int   $max   Limit.
 */
function wpcg_lt_log_append( array $log, array $entry, $max = 50 ) {
	if ( wpcg_lt_log_entry_ok( $entry ) ) {
		$log[] = $entry;
	}
	return array_values( array_slice( $log, -1 * max( 1, (int) $max ) ) );
}

/**
 * True only on the staging host (exact host match), so a test payment can never be recorded on live (AC-D27).
 *
 * @param string $home_url Site address.
 */
function wpcg_lt_test_payments_allowed( $home_url ) {
	$host = strtolower( (string) parse_url( (string) $home_url, PHP_URL_HOST ) );
	return in_array( $host, WPCG_LT_TEST_HOSTS, true );
}
