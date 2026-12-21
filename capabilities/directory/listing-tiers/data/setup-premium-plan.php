<?php
/**
 * Set up the Premium Business Page membership plan from config/listing-tiers.yaml (F-34). Idempotent.
 * Run on STAGING only: wp eval-file setup-premium-plan.php <path to listing-tiers.yaml>
 */

if ( false === strpos( home_url(), 'hostingersite.com' ) ) {
	WP_CLI::error( 'Staging only: this site is ' . home_url() );
}
$file = isset( $args[0] ) ? $args[0] : __DIR__ . '/../config/listing-tiers.yaml';
$cfg  = array();
foreach ( file( $file ) as $line ) {
	if ( preg_match( '/^([a-z_]+):\s*(.*?)\s*(#.*)?$/', rtrim( $line ), $m ) ) {
		$cfg[ $m[1] ] = $m[2];
	}
}
if ( 'staging' !== ( $cfg['environment'] ?? '' ) ) {
	WP_CLI::error( 'Config is not marked environment: staging.' );
}

use ProfilePress\Core\Membership\Models\Plan\PlanEntity;
use ProfilePress\Core\Membership\Models\Plan\PlanFactory;

$id   = absint( get_option( 'wpcg_lt_premium_plan_id' ) );
$plan = $id ? ppress_get_plan( $id ) : null;
if ( ! $plan || ! $plan->exists() ) {
	$plan = new PlanEntity();
}
$plan->name                = $cfg['premium_plan_name'];
$plan->description         = $cfg['premium_plan_description'];
$plan->price               = ppress_sanitize_amount( $cfg['premium_plan_price'] );
$plan->billing_frequency   = $cfg['premium_plan_billing'];
$plan->subscription_length = $cfg['premium_plan_length'];
$plan->status              = 'true';
$saved = $plan->save();
if ( ! $saved ) {
	WP_CLI::error( 'The membership plugin did not save the plan.' );
}
$plan_id = $plan->exists() ? $plan->get_id() : $saved;
update_option( 'wpcg_lt_premium_plan_id', (int) $plan_id, false );
update_option( 'wpcg_lt_manager_roles', array_map( 'trim', explode( ',', $cfg['manager_roles'] ) ), false );
WP_CLI::success( sprintf( 'Plan %d "%s" at %s, %s.', $plan_id, $plan->name, $plan->price, $plan->billing_frequency ) );
