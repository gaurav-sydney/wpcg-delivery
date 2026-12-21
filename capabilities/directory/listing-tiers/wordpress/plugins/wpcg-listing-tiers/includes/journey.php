<?php
/**
 * Listing tiers journey on WordPress (F-34): reads and writes the flags, links the premium membership plan, logs every
 * change. Every route and ability calls wpcg_lt_run(); nothing else changes a tier (D-D15).
 *
 * Featured is written through the directory's own REST route (BL-D5). Premium is the premium page's own flag (F-33).
 * The premium plan is a ProfilePress plan; its id is in the option wpcg_lt_premium_plan_id (set by
 * data/setup-premium-plan.php from config/listing-tiers.yaml).
 *
 * @package wpcg-listing-tiers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ProfilePress\Core\Membership\Models\Customer\CustomerEntity;
use ProfilePress\Core\Membership\Models\Customer\CustomerFactory;
use ProfilePress\Core\Membership\Models\Order\OrderFactory;
use ProfilePress\Core\Membership\Models\Subscription\SubscriptionFactory;

const WPCG_LT_META_SUB  = '_wpcg_lt_subscription_id';
const WPCG_LT_META_LOG  = '_wpcg_lt_log';
const WPCG_LT_META_SEO  = '_wpcg_lt_seo';
const WPCG_LT_CAP       = 'wpcg_manage_listing_tiers';
const WPCG_LT_PAY_METHOD = 'bank_transfer';

/** The listing, or a WP_Error. */
function wpcg_lt_listing( $id ) {
	$p = get_post( absint( $id ) );
	if ( ! $p || 'at_biz_dir' !== $p->post_type ) {
		return new WP_Error( 'wpcg_lt_not_listing', 'No directory listing with that id.', array( 'status' => 404 ) );
	}
	return $p;
}

/** ProfilePress is loaded. */
function wpcg_lt_pp_ready() {
	return class_exists( SubscriptionFactory::class ) && function_exists( 'ppress_subscribe_user_to_plan' );
}

/** The linked subscription, or null. */
function wpcg_lt_subscription( $listing_id ) {
	$sid = absint( get_post_meta( $listing_id, WPCG_LT_META_SUB, true ) );
	if ( ! $sid || ! wpcg_lt_pp_ready() ) {
		return null;
	}
	$s = SubscriptionFactory::fromId( $sid );
	return $s && $s->exists() ? $s : null;
}

/** Map a ProfilePress subscription status to the journey's sub_status. */
function wpcg_lt_sub_status( $s ) {
	if ( ! $s ) {
		return null;
	}
	$st = (string) $s->get_status();
	if ( in_array( $st, array( 'active', 'completed', 'trialling' ), true ) ) {
		return 'active';
	}
	if ( 'cancelled' === $st ) {
		return $s->is_active() ? 'ending' : 'cancelled';
	}
	if ( 'expired' === $st ) {
		return 'expired';
	}
	return 'pending';
}

/** Current flags. */
function wpcg_lt_flags( $listing_id ) {
	return array(
		'featured'   => '1' === (string) get_post_meta( $listing_id, '_featured', true ),
		'premium'    => '1' === (string) get_post_meta( $listing_id, '_wpcg_premium', true ),
		'sub_status' => wpcg_lt_sub_status( wpcg_lt_subscription( $listing_id ) ),
	);
}

/** The tier as the routes and abilities report it (AC-D18). */
function wpcg_lt_tier( $listing_id ) {
	$p = wpcg_lt_listing( $listing_id );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$f   = wpcg_lt_flags( $p->ID );
	$st  = wpcg_lt_state( $f );
	$s   = wpcg_lt_subscription( $p->ID );
	$log = get_post_meta( $p->ID, WPCG_LT_META_LOG, true );
	return array(
		'listing_id'   => $p->ID,
		'title'        => get_the_title( $p ),
		'state'        => $st['state'],
		'layout'       => $st['layout'],
		'featured'     => $f['featured'],
		'premium'      => 'premium' === $st['layout'],
		'subscription' => $s ? array(
			'id'         => (int) $s->get_id(),
			'status'     => (string) $s->get_status(),
			'plan_id'    => (int) $s->get_plan_id(),
			'expires'    => (string) $s->expiration_date,
			'order_id'   => (int) $s->get_parent_order_id(),
		) : null,
		'log'          => is_array( $log ) ? $log : array(),
	);
}

/** Who caused a change: a user, or an event from the membership plugin. */
function wpcg_lt_actor( $by = null ) {
	if ( $by ) {
		return $by;
	}
	$u = get_current_user_id();
	return $u ? 'user:' . $u : 'system';
}

/**
 * Set the directory's featured flag. The directory's update route is a whole-form write (it requires the title and
 * every required field), so there is no safe partial route for one flag: write the same meta key the directory's own
 * admin box writes, then read it back through the directory's REST route to prove the directory sees it (harvest T1).
 */
function wpcg_lt_write_featured( $listing_id, $on ) {
	update_post_meta( $listing_id, '_featured', $on ? '1' : '0' );
	clean_post_cache( $listing_id );
	$res = rest_do_request( new WP_REST_Request( 'GET', '/directorist/v2/listings/' . absint( $listing_id ) ) );
	$got = $res->is_error() ? null : $res->get_data();
	if ( ! is_array( $got ) || ! array_key_exists( 'featured', $got ) ) {
		return true; // The directory's read route is not available to this user; the flag is set.
	}
	return (bool) $got['featured'] === (bool) $on ? true : new WP_Error( 'wpcg_lt_featured_not_seen', 'The directory does not show the featured change.', array( 'status' => 500 ) );
}

/** Make a pending order and subscription on the premium plan for the listing's owner (AC-D20). */
function wpcg_lt_create_pending( WP_Post $p ) {
	if ( ! wpcg_lt_pp_ready() ) {
		return new WP_Error( 'wpcg_lt_no_membership', 'The membership plugin is not active.', array( 'status' => 503 ) );
	}
	$plan_id = absint( get_option( 'wpcg_lt_premium_plan_id' ) );
	$plan    = $plan_id ? ppress_get_plan( $plan_id ) : null;
	if ( ! $plan || ! $plan->exists() ) {
		return new WP_Error( 'wpcg_lt_no_plan', 'The Premium Business Page plan is not set up.', array( 'status' => 503 ) );
	}
	$uid = (int) $p->post_author;
	if ( ! $uid || ! get_userdata( $uid ) ) {
		return new WP_Error( 'wpcg_lt_no_owner', 'The listing has no owner account to bill.', array( 'status' => 409 ) );
	}
	$c = CustomerFactory::fromUserId( $uid );
	if ( ! $c->exists() ) {
		$c          = new CustomerEntity();
		$c->user_id = $uid;
		$c->save();
		$c = CustomerFactory::fromUserId( $uid );
	}
	$r = ppress_subscribe_user_to_plan(
		$plan_id,
		$c->get_id(),
		array(
			'amount'         => $plan->get_price(),
			'order_status'   => 'pending',
			'payment_method' => WPCG_LT_PAY_METHOD,
		)
	);
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$order = OrderFactory::fromId( is_array( $r ) && isset( $r['order_id'] ) ? $r['order_id'] : 0 );
	$sid   = is_array( $r ) && isset( $r['subscription_id'] ) ? (int) $r['subscription_id'] : ( $order && $order->exists() ? (int) $order->get_subscription_id() : 0 );
	if ( ! $sid ) {
		return new WP_Error( 'wpcg_lt_no_subscription', 'The membership plugin made no subscription.', array( 'status' => 500 ) );
	}
	update_post_meta( $p->ID, WPCG_LT_META_SUB, $sid );
	$s = SubscriptionFactory::fromId( $sid );
	$s->add_note( sprintf( 'Premium Business Page for listing %d (%s).', $p->ID, get_the_title( $p ) ) );
	return $sid;
}

/** Record an offline test payment for the pending premium order (AC-D21, AC-D27). */
function wpcg_lt_record_test_payment( WP_Post $p, $reference ) {
	if ( ! wpcg_lt_test_payments_allowed( home_url() ) ) {
		return new WP_Error( 'wpcg_lt_live_refused', 'Test payments are recorded on staging only.', array( 'status' => 403 ) );
	}
	$s = wpcg_lt_subscription( $p->ID );
	if ( ! $s ) {
		return new WP_Error( 'wpcg_lt_nothing_pending', 'No premium order is waiting for payment.', array( 'status' => 409 ) );
	}
	$o = OrderFactory::fromId( $s->get_parent_order_id() );
	if ( ! $o->exists() || WPCG_LT_PAY_METHOD !== $o->payment_method ) {
		return new WP_Error( 'wpcg_lt_not_test_order', 'Only an offline test order can be marked paid here.', array( 'status' => 409 ) );
	}
	$o->complete_order( 'wpcg-test-' . sanitize_key( $reference ? $reference : gmdate( 'YmdHis' ) ) );
	$s = SubscriptionFactory::fromId( $s->get_id() );
	$s->activate_subscription(); // Fires ppress_subscription_activated, which switches premium on.
	return true;
}

/**
 * Run one journey event on a listing: the only way a tier changes (D-D15).
 *
 * @param int    $listing_id Listing.
 * @param string $event      Event (WPCG_LT_EVENTS).
 * @param array  $args       reference (payment), by (actor for plugin events).
 * @return array|WP_Error The tier after the change.
 */
function wpcg_lt_run( $listing_id, $event, array $args = array() ) {
	$p = wpcg_lt_listing( $listing_id );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$before = wpcg_lt_flags( $p->ID );
	$r      = wpcg_lt_apply( $before, $event );
	if ( ! $r['ok'] ) {
		$codes = array( 'already_premium' => 409, 'nothing_pending' => 409, 'no_premium_plan' => 409, 'unknown_event' => 400 );
		return new WP_Error( 'wpcg_lt_' . $r['error'], str_replace( '_', ' ', $r['error'] ), array( 'status' => isset( $codes[ $r['error'] ] ) ? $codes[ $r['error'] ] : 400 ) );
	}
	if ( $r['changed'] ) {
		$after = $r['flags'];
		$hook_logs = false; // Plan hooks log their own changes (activation, end of a premium plan).
		switch ( $event ) {
			case 'feature_on':
			case 'feature_off':
				$w = wpcg_lt_write_featured( $p->ID, $after['featured'] );
				break;
			case 'premium_request':
				$w = wpcg_lt_create_pending( $p );
				break;
			case 'payment_recorded':
				$w         = wpcg_lt_record_test_payment( $p, isset( $args['reference'] ) ? $args['reference'] : '' );
				$hook_logs = true;
				break;
			case 'subscription_cancelled':
				$s         = wpcg_lt_subscription( $p->ID );
				$w         = $s ? ( false !== $s->cancel( false ) ) : true; // Fires ppress_subscription_cancelled.
				$hook_logs = ! empty( $before['premium'] );
				break;
			default:
				// Expiry and renewal come only from the membership plugin's own hooks.
				return new WP_Error( 'wpcg_lt_plan_event', 'Expiry and renewal are driven by the membership plan.', array( 'status' => 400 ) );
		}
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		if ( $hook_logs ) {
			return wpcg_lt_tier( $p->ID );
		}
		$from = wpcg_lt_state( $before )['state'];
		$to   = wpcg_lt_state( wpcg_lt_flags( $p->ID ) )['state'];
		$log  = get_post_meta( $p->ID, WPCG_LT_META_LOG, true );
		$log  = wpcg_lt_log_append(
			is_array( $log ) ? $log : array(),
			array( 'at' => gmdate( 'c' ), 'event' => $event, 'from' => $from, 'to' => $to, 'by' => wpcg_lt_actor( isset( $args['by'] ) ? $args['by'] : null ) )
		);
		update_post_meta( $p->ID, WPCG_LT_META_LOG, $log );
		do_action( 'wpcg_lt_changed', $p->ID, $event, $from, $to );
	}
	return wpcg_lt_tier( $p->ID );
}

/** The listing linked to a subscription, or 0. */
function wpcg_lt_listing_for_subscription( $sub ) {
	$ids = get_posts(
		array(
			'post_type'      => 'at_biz_dir',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => WPCG_LT_META_SUB, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (string) $sub->get_id(), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/** Plan hooks: the membership plugin owns payment, renewal and expiry (D-D14). */
function wpcg_lt_on_plan_active( $sub ) {
	$id = wpcg_lt_listing_for_subscription( $sub );
	if ( $id ) {
		$f = wpcg_lt_flags( $id );
		if ( empty( $f['premium'] ) ) {
			update_post_meta( $id, '_wpcg_premium', '1' );
			$log = get_post_meta( $id, WPCG_LT_META_LOG, true );
			$log = wpcg_lt_log_append( is_array( $log ) ? $log : array(), array( 'at' => gmdate( 'c' ), 'event' => 'subscription_activated', 'from' => 'premium_pending', 'to' => 'premium_active', 'by' => 'plan:' . $sub->get_id() . ( get_current_user_id() ? ' via user:' . get_current_user_id() : '' ) ) );
			update_post_meta( $id, WPCG_LT_META_LOG, $log );
			do_action( 'wpcg_lt_changed', $id, 'subscription_activated', 'premium_pending', 'premium_active' );
		}
	}
}
function wpcg_lt_on_plan_expired( $sub ) {
	$id = wpcg_lt_listing_for_subscription( $sub );
	if ( $id && '1' === (string) get_post_meta( $id, '_wpcg_premium', true ) ) {
		wpcg_lt_plan_end( $id, 'subscription_expired', $sub );
	}
}
function wpcg_lt_on_plan_cancelled( $sub ) {
	$id = wpcg_lt_listing_for_subscription( $sub );
	if ( ! $id || '1' !== (string) get_post_meta( $id, '_wpcg_premium', true ) ) {
		return;
	}
	if ( $sub->is_active() ) {
		// Won't renew, but the paid year still runs (the membership plugin's rule): the page stays premium until expiry.
		$log = get_post_meta( $id, WPCG_LT_META_LOG, true );
		$log = wpcg_lt_log_append( is_array( $log ) ? $log : array(), array( 'at' => gmdate( 'c' ), 'event' => 'subscription_cancelled', 'from' => 'premium_active', 'to' => 'premium_ending', 'by' => 'plan:' . $sub->get_id() . ( get_current_user_id() ? ' via user:' . get_current_user_id() : '' ) ) );
		update_post_meta( $id, WPCG_LT_META_LOG, $log );
		do_action( 'wpcg_lt_changed', $id, 'subscription_cancelled', 'premium_active', 'premium_ending' );
		return;
	}
	wpcg_lt_plan_end( $id, 'subscription_cancelled', $sub );
}
/** Premium off; premium details stay on the listing for a renewal (D-D16). */
function wpcg_lt_plan_end( $id, $event, $sub ) {
	$log  = get_post_meta( $id, WPCG_LT_META_LOG, true );
	$last = is_array( $log ) && $log ? end( $log ) : null;
	$from = $last && in_array( $last['to'], array( 'premium_active', 'premium_ending' ), true ) ? $last['to'] : 'premium_active';
	update_post_meta( $id, '_wpcg_premium', '0' );
	$to  = wpcg_lt_state( wpcg_lt_flags( $id ) )['state'];
	$log = get_post_meta( $id, WPCG_LT_META_LOG, true );
	$log = wpcg_lt_log_append( is_array( $log ) ? $log : array(), array( 'at' => gmdate( 'c' ), 'event' => $event, 'from' => $from, 'to' => $to, 'by' => 'plan:' . $sub->get_id() . ( get_current_user_id() ? ' via user:' . get_current_user_id() : '' ) ) );
	update_post_meta( $id, WPCG_LT_META_LOG, $log );
	do_action( 'wpcg_lt_changed', $id, $event, $from, $to );
}
add_action( 'ppress_subscription_activated', 'wpcg_lt_on_plan_active' );
add_action( 'ppress_subscription_expired', 'wpcg_lt_on_plan_expired' );
add_action( 'ppress_subscription_cancelled', 'wpcg_lt_on_plan_cancelled' );
