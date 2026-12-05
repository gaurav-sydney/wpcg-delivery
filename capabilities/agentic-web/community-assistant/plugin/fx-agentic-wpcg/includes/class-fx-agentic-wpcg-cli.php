<?php
/**
 * WP-CLI: wp fx-agentic index build [--incremental] | wp fx-agentic index status
 */

if (!defined('ABSPATH')) {
    exit;
}

class FX_Agentic_WPCG_CLI
{
    /**
     * Build or inspect the assistant's site index.
     *
     * ## OPTIONS
     *
     * <action>
     * : "build" or "status".
     *
     * [--incremental]
     * : Reuse unchanged single posts from the last build.
     *
     * [--verbose]
     * : Print each page as it is indexed.
     *
     * ## EXAMPLES
     *
     *     wp fx-agentic index build
     *     wp fx-agentic index status
     *
     * @param array $args
     * @param array $assoc
     */
    public function index($args, $assoc)
    {
        $action = $args[0] ?? 'status';
        if ($action === 'build') {
            $verbose = !empty($assoc['verbose']);
            $summary = FX_Agentic_WPCG_Index::build(empty($assoc['incremental']), function ($line) use ($verbose) {
                if ($verbose) {
                    WP_CLI::log($line);
                }
            });
            WP_CLI::log(wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            WP_CLI::log('File: ' . FX_Agentic_WPCG_Index::file_url());
            if (empty($summary['ok'])) {
                WP_CLI::error('Index build failed.');
            }
            WP_CLI::success('Index built.');
            return;
        }
        if ($action === 'status') {
            $last = get_option(FX_Agentic_WPCG_Index::OPTION_LAST);
            WP_CLI::log(wp_json_encode($last ?: array('ok' => false, 'reason' => 'never built'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            WP_CLI::log('Next full rebuild: ' . gmdate('c', (int) wp_next_scheduled(FX_Agentic_WPCG_Index::CRON_FULL)));
            return;
        }
        WP_CLI::error('Use "build" or "status".');
    }
}
