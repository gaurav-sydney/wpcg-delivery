<?php
/**
 * Plugin Name: WPCG approvals (experimental)
 * Description: Committee approval journey for member submissions (What's On, guest post, business listing, deal,
 *              class, EOI, proposal). Paid ProfilePress members submit from the app; the committee votes on the phone;
 *              the named voting rule decides; approved items publish. Settings: wpcg-approvals/config.json (F-116).
 * Version: 0.9.0
 * Author: FRACTEDGE
 *
 * Source: gaurav-sydney/wpcg-delivery, experiments/approvals/ (branch wpcg/approval-journey-build). Design: draft PR 5,
 * plans/committee-approval-journey.md (P-WPCG-8). Build: P-WPCG-9.
 * Decisions (Gaurav, 19 Dec Sydney): "Yes, more than half only" (no President override); only paid members
 * (General Member or Local Business) submit; the agent only fills submissions, answers with cards, runs on one hidden
 * WPCG monthly cap and hands over to the plain form at the cap ("No chat is allowed after all").
 * Undo: experiments/approvals/README.md ("Undo").
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_APPR_VERSION', '0.9.0' );
define( 'WPCG_APPR_DB', '3' );
define( 'WPCG_APPR_DIR', __DIR__ . '/wpcg-approvals/' );

require_once WPCG_APPR_DIR . 'config.php';
require_once WPCG_APPR_DIR . 'approvers.php';
require_once WPCG_APPR_DIR . 'core.php';
require_once WPCG_APPR_DIR . 'hold.php';
require_once WPCG_APPR_DIR . 'types.php';
require_once WPCG_APPR_DIR . 'notify.php';
require_once WPCG_APPR_DIR . 'agent.php';
require_once WPCG_APPR_DIR . 'api.php';
require_once WPCG_APPR_DIR . 'offer-rules.php';
require_once WPCG_APPR_DIR . 'offer-reader.php';
require_once WPCG_APPR_DIR . 'offers.php';
require_once WPCG_APPR_DIR . 'offer-schedule.php';
require_once WPCG_APPR_DIR . 'offer-privacy.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPCG_APPR_DIR . 'cli.php';
}
