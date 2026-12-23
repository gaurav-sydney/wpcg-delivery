<?php
/**
 * Plugin Name: FX Staging Guard — WPCG
 * Description: Staging only. Keeps a copy of live WPCG from reaching anything real: no email leaves the site,
 *              no server-side calls to payment, mailing-list, automation or social services, and the SendFox
 *              newsletter forms in page content are switched off. Does nothing unless the site address is staging.
 * Version: 1.2.0 (1.2.0, Dec 2026: exact connector addresses in the option fx_staging_guard_http_to; 1.1.0, Dec 2026: approvals test mail may reach the addresses in the option fx_staging_guard_mail_to)
 *
 * Source: wpcg-delivery go-live/staging-guard (12 Dec 2026). Install as wp-content/mu-plugins/fx-staging-guard.php.
 */

defined('ABSPATH') || exit;

const FX_STAGING_GUARD_HOSTS = array('darkorchid-swallow-433462.hostingersite.com');

/**
 * True only on staging; on any other site (live included) the guard is inert. Checks the install folder as well as
 * the site address, so it also holds while a fresh copy of live's database still carries live's address.
 */
function fx_staging_guard_active()
{
    $host = wp_parse_url(get_option('home'), PHP_URL_HOST);
    foreach (FX_STAGING_GUARD_HOSTS as $staging) {
        if ($host === $staging || strpos(ABSPATH, '/domains/' . $staging . '/') !== false) {
            return true;
        }
    }
    return false;
}

if (!fx_staging_guard_active()) {
    return;
}

/** Hosts the site must never call from staging. Matched against the request host and its parent domains. */
function fx_staging_guard_blocked_host($host)
{
    $blocked = array(
        'stripe.com', 'paypal.com', 'squareup.com',          // payments
        'sendfox.com', 'brevo.com', 'sendinblue.com', 'mailchimp.com', 'list-manage.com', // mailing lists and email
        'n8nitro.com', 'n8n.cloud', 'windmill.dev', 'activepieces.com', 'zapier.com', 'make.com', // automations
        'robinreach.com', 'facebook.com', 'instagram.com', 'slack.com', // social and chat
        'google-analytics.com', 'analytics.google.com', 'googletagmanager.com', // analytics
    );
    $host = strtolower((string) $host);
    foreach ($blocked as $domain) {
        if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
            return true;
        }
    }
    return false;
}

// 1. No email leaves staging, with one narrow exception for the approvals trial (Dec 2026): a mail that carries the
//    approvals marker header, has no Cc or Bcc, and goes only to addresses in the option fx_staging_guard_mail_to is
//    let through. Everything else is blocked as before. The addresses live in the staging database only (set with
//    wp option update fx_staging_guard_mail_to '["a@example.org"]' --format=json), never in this file. wp_mail()
//    reports success so forms behave as normal; a short log line is kept for both.
function fx_staging_guard_mail_to()
{
    $list = get_option('fx_staging_guard_mail_to', array());
    return is_array($list) ? array_map('strtolower', array_map('trim', $list)) : array();
}

function fx_staging_guard_mail_allowed($atts)
{
    $headers = $atts['headers'] ?? array();
    $headers = is_array($headers) ? $headers : preg_split("/\r\n|\r|\n/", (string) $headers);
    $marked = false;
    foreach ($headers as $h) {
        $h = strtolower(trim((string) $h));
        if (strpos($h, 'cc:') === 0 || strpos($h, 'bcc:') === 0) {
            return false;
        }
        if ($h === 'x-wpcg-approvals: 1') {
            $marked = true;
        }
    }
    if (!$marked) {
        return false;
    }
    $to = is_array($atts['to']) ? $atts['to'] : explode(',', (string) $atts['to']);
    $to = array_filter(array_map(static function ($a) {
        return strtolower(trim(preg_replace('/^.*<([^>]+)>.*$/', '$1', (string) $a)));
    }, $to));
    if (!$to) {
        return false;
    }
    foreach ($to as $address) {
        if (!in_array($address, fx_staging_guard_mail_to(), true)) {
            return false;
        }
    }
    return true;
}

add_filter('pre_wp_mail', static function ($return, $atts) {
    $to = is_array($atts['to']) ? implode(',', $atts['to']) : (string) $atts['to'];
    $allowed = fx_staging_guard_mail_allowed($atts);
    $line = gmdate('c') . ($allowed ? ' allowed approvals test mail to ' : ' blocked mail to ') . preg_replace('/[^@,]+@/', '***@', $to) . ' subject="' . substr((string) $atts['subject'], 0, 120) . "\"\n";
    @file_put_contents(WP_CONTENT_DIR . '/fx-staging-guard-mail.log', $line, FILE_APPEND | LOCK_EX);
    return $allowed ? $return : true;
}, 1, 2);

// 2. No server-side calls to payment, mailing-list, automation, social or analytics services, with one narrow
//    exception (Dec 2026): a call to an address listed whole in the option fx_staging_guard_http_to, for a connector
//    workflow made for staging. A list, shared by the features that use one. Never a host or a prefix: the scheme,
//    host and path must all match, with no query. Redirects are checked again, because WordPress asks per request.
function fx_staging_guard_http_allowed($url)
{
    $list = get_option('fx_staging_guard_http_to', array());
    return is_array($list) && in_array((string) $url, array_map('strval', $list), true) && strpos((string) $url, 'https://') === 0;
}

add_filter('pre_http_request', static function ($pre, $args, $url) {
    if (fx_staging_guard_blocked_host(wp_parse_url($url, PHP_URL_HOST)) && !fx_staging_guard_http_allowed($url)) {
        return new WP_Error('fx_staging_guard', 'Blocked on staging: ' . wp_parse_url($url, PHP_URL_HOST));
    }
    return $pre;
}, 1, 3);

// 3. SendFox forms in content post straight from the visitor's browser to the real list: switch them off.
$fx_staging_guard_sendfox = static function ($html) {
    if (!is_string($html) || strpos($html, 'sendfox.com/form/') === false) {
        return $html;
    }
    $html = preg_replace('#https?://sendfox\.com/form/[A-Za-z0-9/]+#', '#sendfox-off-on-staging', $html);
    return str_replace('class="sendfox-form"', 'class="sendfox-form" onsubmit="alert(\'Newsletter sign-up is switched off on staging.\');return false;"', $html);
};
add_filter('the_content', $fx_staging_guard_sendfox, 999);
add_filter('render_block', $fx_staging_guard_sendfox, 999);
add_filter('widget_block_content', $fx_staging_guard_sendfox, 999);

// 4. Keep search engines out.
add_filter('pre_option_blog_public', static function () {
    return '0';
});

// 5. Say so in the admin bar, so nobody mistakes staging for live.
add_action('admin_bar_menu', static function ($bar) {
    $bar->add_node(array('id' => 'fx-staging-guard', 'title' => 'STAGING (mail and outside services off)'));
}, 1);
