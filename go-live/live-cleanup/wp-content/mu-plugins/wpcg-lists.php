<?php
/**
 * Plugin Name: WPCG lists from wpDataTables
 * Description: Renders the partner, newsletter-issue and venue cards from three wpDataTables tables ("WPCG partners",
 *              "WPCG newsletter issues", "WPCG venues"), so these lists are edited in WP admin → wpDataTables instead
 *              of in page HTML. A row shows only when its "On site" column is Yes; other rows are kept but hidden.
 * Version: 1.0.0
 *
 * Source: wpcg-delivery go-live/live-cleanup (12 Dec 2026). Install as wp-content/mu-plugins/wpcg-lists.php.
 * Shortcodes (used inside the pages' existing HTML blocks, so the page CSS still styles the cards):
 *   [wpcg_partners section="community"]   community partner cards (home, /community-partners/)
 *   [wpcg_partners section="exclusive" layout="featured"]   exclusive partner cards (/community-partners/)
 *   [wpcg_newsletters]   previous newsletter issues (/newsletters/)
 *   [wpcg_venues]        venue cards (/venues/)
 */

defined('ABSPATH') || exit;

/**
 * Rows of a wpDataTables manual table, found by its title, keyed by the columns' display headers in lower case.
 * Only rows whose "On site" is Yes, ordered by "Sort". Empty when wpDataTables or the table is missing.
 */
function wpcg_lists_rows($title)
{
    static $cache = array();
    if (isset($cache[$title])) {
        return $cache[$title];
    }
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $table = $wpdb->get_row($wpdb->prepare(
        "SELECT id, mysql_table_name FROM {$wpdb->prefix}wpdatatables WHERE title = %s AND table_type = 'manual' ORDER BY id LIMIT 1",
        $title
    ));
    $rows = array();
    if ($table && preg_match('/^[A-Za-z0-9_]+$/', $table->mysql_table_name)) {
        $map = array();
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT orig_header, display_header FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id = %d",
            $table->id
        )) as $col) {
            $map[$col->orig_header] = strtolower(trim($col->display_header));
        }
        foreach ((array) $wpdb->get_results("SELECT * FROM `{$table->mysql_table_name}`", ARRAY_A) as $raw) {
            $row = array();
            foreach ($raw as $key => $value) {
                $row[isset($map[$key]) ? $map[$key] : $key] = is_string($value) ? trim($value) : $value;
            }
            if (in_array(strtolower((string) ($row['on site'] ?? '')), array('yes', 'y', '1', 'true'), true)) {
                $rows[] = $row;
            }
        }
        usort($rows, static function ($a, $b) {
            return (int) ($a['sort'] ?? 0) <=> (int) ($b['sort'] ?? 0);
        });
    }
    $wpdb->suppress_errors($suppress);
    return $cache[$title] = $rows;
}

/** A URL from a cell; wpDataTables image and link cells may hold "url||label" or "thumb||full". */
function wpcg_lists_url($value)
{
    $value = explode('||', (string) $value)[0];
    return $value === '' ? '' : esc_url($value);
}

/** target/rel for links that leave the site. */
function wpcg_lists_target($url)
{
    $host = wp_parse_url($url, PHP_URL_HOST);
    return ($host && $host !== wp_parse_url(home_url(), PHP_URL_HOST)) ? ' target="_blank" rel="noopener"' : '';
}

add_shortcode('wpcg_partners', static function ($atts) {
    $atts = shortcode_atts(array('section' => 'community', 'layout' => 'cards'), $atts);
    $out = '';
    foreach (wpcg_lists_rows('WPCG partners') as $p) {
        if (strtolower($p['section'] ?? '') !== strtolower($atts['section'])) {
            continue;
        }
        $name = esc_html($p['name'] ?? '');
        $link = wpcg_lists_url($p['link'] ?? '');
        $logo = wpcg_lists_url($p['logo'] ?? '');
        $label = esc_html(($p['link label'] ?? '') !== '' ? $p['link label'] : 'View community offer');
        if ($atts['layout'] === 'featured') {
            $out .= '<article class="wpcg-partner-card"><div class="wpcg-partner-logo-area">'
                . ($logo ? '<img src="' . $logo . '" alt="' . $name . '" class="wpcg-partner-logo">' : '<span class="wpcg-logo-placeholder">' . $name . '</span>')
                . '</div><div class="wpcg-partner-content"><div class="wpcg-partner-category">' . esc_html($p['category'] ?? '') . '</div>'
                . '<h3>' . $name . '</h3><p>' . esc_html($p['blurb'] ?? '') . '</p>'
                . ($link ? '<a href="' . $link . '" class="wpcg-sponsor-link"' . wpcg_lists_target($link) . '>' . $label . ' <span aria-hidden="true">→</span></a>' : '')
                . '</div></article>';
            continue;
        }
        $tag = $link ? 'a href="' . $link . '"' . wpcg_lists_target($link) : 'div';
        $out .= '<' . $tag . ' class="wpcg-paid-partner-card">'
            . '<span class="wpcg-partner-tier">' . esc_html(($p['tier'] ?? '') !== '' ? $p['tier'] : 'Community Partner') . '</span>'
            . '<div class="wpcg-paid-partner-logo">'
            . ($logo ? '<img src="' . $logo . '" alt="' . $name . '">' : '<span class="wpcg-logo-placeholder">' . $name . '</span>')
            . '</div><div class="wpcg-paid-partner-meta"><strong>' . $name . '</strong><span>' . esc_html($p['category'] ?? '') . '</span></div>'
            . ($link ? '<span class="wpcg-paid-partner-arrow">→</span>' : '')
            . '</' . ($link ? 'a' : 'div') . '>';
    }
    return $out;
});

add_shortcode('wpcg_newsletters', static function () {
    $out = '';
    foreach (wpcg_lists_rows('WPCG newsletter issues') as $n) {
        $issue = esc_html($n['issue'] ?? '');
        $pdf = wpcg_lists_url($n['pdf'] ?? '');
        $cover = wpcg_lists_url($n['cover'] ?? '');
        $out .= '<article class="wpcg-news-issue">'
            . ($cover ? ($pdf ? '<a class="wpcg-news-issue-cover" href="' . $pdf . '" target="_blank" rel="noopener">' : '<div class="wpcg-news-issue-cover">')
                . '<img src="' . $cover . '" alt="OurPlace ' . $issue . '">' . ($pdf ? '</a>' : '</div>') : '')
            . '<div class="wpcg-news-issue-meta">COMMUNITY NEWSLETTER</div><h3>' . $issue . '</h3>'
            . ($pdf ? '<a class="wpcg-news-issue-link" href="' . $pdf . '" target="_blank" rel="noopener">View issue →</a>' : '')
            . '</article>';
    }
    return $out;
});

add_shortcode('wpcg_venues', static function () {
    $out = '';
    foreach (wpcg_lists_rows('WPCG venues') as $v) {
        $name = esc_html($v['name'] ?? '');
        $image = wpcg_lists_url($v['image'] ?? '');
        $link = wpcg_lists_url($v['link'] ?? '');
        $out .= '<article class="wpcg-venue-card">'
            . ($image ? '<div class="wpcg-venue-image"><img src="' . $image . '" alt="' . esc_attr(($v['image alt'] ?? '') !== '' ? $v['image alt'] : $v['name']) . '"></div>' : '')
            . '<div class="wpcg-venue-content"><span>' . esc_html($v['category'] ?? '') . '</span><h3>' . $name . '</h3>'
            . '<p>' . esc_html($v['blurb'] ?? '') . '</p>'
            . ($link ? '<a href="' . $link . '"' . wpcg_lists_target($link) . '>' . esc_html(($v['link label'] ?? '') !== '' ? $v['link label'] : 'Find out more') . ' →</a>' : '')
            . '</div></article>';
    }
    return $out;
});
