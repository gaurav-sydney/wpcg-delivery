<?php
/**
 * Plugin Name: FX Agentic WPCG Assistant
 * Description: Read-only WPCG Assistant to the Open Agentic Web spec. Answers from a search index of the community group's public pages and records (events, directory listings, partner offers, news), cites the page, and falls back to the Contact page.
 * Version: 0.1.3
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: FRACTEDGE
 * License: Apache-2.0
 *
 * Source: gaurav-sydney/wpcg-delivery, capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg.
 * Linear: FE-156 (spec compliance, WPCG half). Port of fx-agentic-wpsc 0.2.2 (wpsc-delivery).
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FX_AGENTIC_WPCG_VERSION', '0.1.3');
define('FX_AGENTIC_WPCG_FILE', __FILE__);
define('FX_AGENTIC_WPCG_DIR', plugin_dir_path(__FILE__));
define('FX_AGENTIC_WPCG_URL', plugin_dir_url(__FILE__));

require_once FX_AGENTIC_WPCG_DIR . 'includes/class-fx-agentic-wpcg-index.php';
require_once FX_AGENTIC_WPCG_DIR . 'includes/class-fx-agentic-wpcg-mount.php';

FX_Agentic_WPCG_Index::init();
FX_Agentic_WPCG_Mount::init();

if (defined('WP_CLI') && WP_CLI) {
    require_once FX_AGENTIC_WPCG_DIR . 'includes/class-fx-agentic-wpcg-cli.php';
    WP_CLI::add_command('fx-agentic', 'FX_Agentic_WPCG_CLI');
}

register_activation_hook(__FILE__, array('FX_Agentic_WPCG_Index', 'activate'));
register_deactivation_hook(__FILE__, array('FX_Agentic_WPCG_Index', 'deactivate'));
