<?php
/**
 * Plugin Name: WPCG event photos (staging spike)
 * Description: Event photos, the first new entry point on interest-to-publish (epic #39, Memogram MVP). Any signed-in
 *              user sends up to 10 photos for an open event with the terms box ticked; originals stay in a private
 *              store outside the web root; the committee votes in the approvals engine; approved photos get a web
 *              copy in WordPress media and show in the event's gallery. Pages at /app/photos/..., API at /app/api/photos/...
 * Version: 0.1.0
 * Author: FRACTEDGE
 *
 * Source: gaurav-sydney/wpcg-delivery, capabilities/content/interest-to-publish/wordpress/ (PR 50, issues #42-#46).
 * Needs the WPCG approvals engine (wpcg-approvals, draft PR 6) and adds to it only through its wpcg_appr_types filter:
 * no engine file is changed. Until the engine knows who: signed_in (#41), this plugin stores the submission row itself
 * with the engine's table, log and mails. Undo: wp wpcg-photos undo --yes, then delete this file and its folder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_PHOTOS_VERSION', '0.2.0' );
define( 'WPCG_PHOTOS_DIR', __DIR__ . '/wpcg-event-photos/' );

require_once WPCG_PHOTOS_DIR . 'core.php';
require_once WPCG_PHOTOS_DIR . 'store.php';
require_once WPCG_PHOTOS_DIR . 'api.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPCG_PHOTOS_DIR . 'cli.php';
}
