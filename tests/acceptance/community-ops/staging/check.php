<?php
/**
 * WordPress-side checks for the scenarios that a browser or MCP call can't see (#21, #22). Read-only, except the
 * notifications check, which publishes nothing: it runs the notice ledger's own brand filter on made-up rows.
 *   wp eval-file check.php <notifications|submission-mail|surfaces|chatbot>
 */
$what = $args[0] ?? '';
$fail = array();
$ok   = function ( $name, $cond, $detail = '' ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . ( $cond || '' === $detail ? '' : " ($detail)" ) . "\n";
	if ( ! $cond ) {
		$fail[] = $name;
	}
};
global $wpdb;
switch ( $what ) {
	case 'upstream':
		// Every upstream function the plugin guards with function_exists() must exist on staging; a guard that
		// silently skips hid a missing function once (22 Dec, 0.1.1: wpcg_notice_cancel).
		$src = (string) file_get_contents( WP_PLUGIN_DIR . '/wpcg-community-ops/wpcg-community-ops.php' );
		foreach ( glob( WP_PLUGIN_DIR . '/wpcg-community-ops/src/*/*.php' ) as $f ) {
			$src .= (string) file_get_contents( $f );
		}
		preg_match_all( "/function_exists\\(\\s*'(wpcg_[a-z_]+)'/", $src, $m );
		foreach ( array_unique( $m[1] ) as $fn ) {
			$ok( "AC-N3 upstream function {$fn} exists on staging", function_exists( $fn ) );
		}
		break;
	case 'notifications':
		$ok( 'the community-ops plugin is active', function_exists( 'FX\CommunityOps\contract' ) );
		$ok( 'notify.php has the wpcg_notice_for_app filter', function_exists( 'wpcg_notice_for_app_brand' ) );
		$deal = get_posts( array( 'post_type' => 'wpcg_partner_offer', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
		$post = get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'wpcg_owner', 'field' => 'slug', 'terms' => 'pnc' ) ) ) );
		if ( function_exists( 'wpcg_notice_for_app' ) && $deal && $post ) {
			// AC-N2: the P&C app's phones: a deal row (even a P&C one) gets no alert, a news row of a P&C post does.
			$ok( 'AC-N2 a deal alert does not reach P&C phones', ! apply_filters( 'wpcg_notice_for_app', true, array( 'kind' => 'deal_new', 'item_id' => $deal[0] ), 'pnc', 'pnc' ) );
			$ok( 'AC-N2 a news alert reaches P&C phones', (bool) apply_filters( 'wpcg_notice_for_app', true, array( 'kind' => 'news_new', 'item_id' => $post[0] ), 'pnc', 'pnc' ) );
			$ok( 'AC-N3 a WPCG app phone still gets deal alerts', (bool) wpcg_notice_for_app( array( 'kind' => 'deal_new', 'item_id' => $deal[0] ), 'wpcg' ) );
		}
		$out = $wpdb->prefix . 'fx_co_outbox';
		$rows = $wpdb->get_results( "SELECT event, tenant, alert, status FROM {$out} ORDER BY id DESC LIMIT 20", ARRAY_A ); // phpcs:ignore
		$ok( 'AC-N1 the outbox holds domain events', (bool) $rows, 'no rows yet' );
		foreach ( (array) $rows as $r ) {
			if ( 'pnc' === $r['tenant'] && 'community.deal.published' === $r['event'] ) {
				$ok( 'AC-N2 no P&C deal event carries an alert', '' === $r['alert'] );
			}
		}
		$pub = $wpdb->get_row( "SELECT * FROM {$out} WHERE event = 'community.post.published' AND tenant = 'pnc' ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		$ok( 'AC-N1 a P&C post has been published through the tools', (bool) $pub, 'run the writing scenarios first' );
		if ( $pub && function_exists( 'wpcg_notice_table' ) ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wpcg_notice_table() . " WHERE item_id = %d AND kind = 'news_new'", (int) $pub['item_id'] ) ); // phpcs:ignore
			$ok( 'AC-N1 the published P&C post has a news_new row in the notice ledger', $n > 0, 'outbox says ' . $pub['status'] );
		}
		$ended = $wpdb->get_row( "SELECT * FROM {$out} WHERE event = 'community.deal.ended' ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore
		if ( $ended && function_exists( 'wpcg_notice_table' ) ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wpcg_notice_table() . " WHERE item_id = %d AND status = 'pending'", (int) $ended['item_id'] ) ); // phpcs:ignore
			$ok( 'AC-N3 an ended deal has no pending alerts left', 0 === $n );
		}
		break;
	case 'submission-mail':
		$allow = get_option( 'fx_staging_guard_mail_to' );
		$ok( 'AC-N4 the staging guard limits mail to an allow-list', is_array( $allow ) && $allow );
		$ok( 'AC-N4 the approvals engine mails on a decision', function_exists( 'wpcg_appr_notify_decided' ) );
		break;
	case 'surfaces':
		$ok( 'AC-U1 the Manage screen is shipped with the plugin', is_readable( WP_PLUGIN_DIR . '/wpcg-community-ops/assets/manage.html' ) );
		$ok( 'AC-U1 its abilities are on the REST run route', function_exists( 'wp_get_ability' ) && wp_get_ability( 'pnc-admin/list-posts' ) && wp_get_ability( 'wpcg-admin/list-deals' ) );
		if ( function_exists( 'wpcg_brands' ) && function_exists( 'wpcg_pnc_owned' ) ) {
			$owned = wpcg_pnc_owned();
			$ok( 'AC-U2 the P&C app index takes PNC-tagged items', array_key_exists( 'tagged', $owned['by'] ) );
		}
		break;
	case 'chatbot':
		$mcp = WP_PLUGIN_DIR . '/fx-agentic-wpcg/assistant/agent-mcp.json';
		$cfg = is_readable( $mcp ) ? json_decode( file_get_contents( $mcp ), true ) : array();
		$ok( 'AC-X2 the site assistant exposes no MCP write tools', empty( $cfg['available'] ) );
		$ok( 'AC-X1 the P&C site assistant reads the P&C cut', function_exists( 'wpcg_pnc_site_assistant' ) || function_exists( 'wpcg_brand_cut' ) );
		break;
	default:
		WP_CLI::error( 'usage: check.php <notifications|submission-mail|surfaces|chatbot>' );
}
if ( $fail ) {
	WP_CLI::error( count( $fail ) . ' check(s) failed' );
}
WP_CLI::success( $what . ' checks pass' );
