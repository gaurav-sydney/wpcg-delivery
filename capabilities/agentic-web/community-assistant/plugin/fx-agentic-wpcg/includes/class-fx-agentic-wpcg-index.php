<?php
/**
 * Builds site-content.json: a read-only search index of the community group's public website.
 *
 * Two parts, in the agentify-website "content snapshot" shape:
 * - pages: the main text of every public page, fetched anonymously over HTTP, so the index holds
 *   exactly what a visitor sees (block content, shortcodes and plugin templates included);
 * - records: structured facts that live in custom fields (event dates and venues, directory
 *   categories and locations, partner offer terms), each with the public page that shows it.
 *
 * Never indexed: users and members, the member directory, member and customer portals, account,
 * login, registration, ticket and payment pages, event organisers' contact details, listing owners'
 * phone and email, partner contacts, internal notes and gated offer codes, password-protected or
 * draft content, and anything a logged-out visitor cannot see. Email addresses are removed from
 * page text everywhere except the Contact page.
 */

if (!defined('ABSPATH')) {
    exit;
}

class FX_Agentic_WPCG_Index
{
    const CRON_FULL = 'fx_agentic_wpcg_full_rebuild';
    const CRON_SOON = 'fx_agentic_wpcg_rebuild_soon';
    const OPTION_CACHE = 'fx_agentic_wpcg_page_cache';
    const OPTION_LAST = 'fx_agentic_wpcg_last_build';
    const LOCK = 'fx_agentic_wpcg_building';
    const DIR = 'fx-agentic-wpcg';
    const FILE = 'site-content.json';
    const MAX_PAGE_CHARS = 20000;
    const MAX_URLS = 400;

    /** Post types whose changes trigger a rebuild. */
    const WATCHED_TYPES = array(
        'page', 'post', 'tribe_events', 'tribe_venue', 'tribe_organizer', 'at_biz_dir', 'wpcg_partner_offer',
    );

    /** Matches an email address, removed from page text outside the Contact page. */
    const EMAIL = '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i';

    public static function init()
    {
        add_action(self::CRON_FULL, array(__CLASS__, 'run_full'));
        add_action(self::CRON_SOON, array(__CLASS__, 'run_incremental'));
        add_action('save_post', array(__CLASS__, 'on_change'), 20, 2);
        add_action('deleted_post', array(__CLASS__, 'on_change'), 20, 2);
        add_action('init', array(__CLASS__, 'ensure_schedule'));
    }

    public static function activate()
    {
        self::ensure_schedule();
        wp_schedule_single_event(time() + 30, self::CRON_SOON);
    }

    public static function deactivate()
    {
        wp_clear_scheduled_hook(self::CRON_FULL);
        wp_clear_scheduled_hook(self::CRON_SOON);
    }

    public static function ensure_schedule()
    {
        if (!wp_next_scheduled(self::CRON_FULL)) {
            // 03:30 Sydney is quiet; WP-Cron runs it on the next visit after that time.
            wp_schedule_event(strtotime('tomorrow 16:30 UTC'), 'daily', self::CRON_FULL);
        }
    }

    /** Debounced rebuild after an edit to indexed content. */
    public static function on_change($post_id, $post = null)
    {
        $post = $post instanceof WP_Post ? $post : get_post($post_id);
        if (!$post || wp_is_post_revision($post) || wp_is_post_autosave($post)) {
            return;
        }
        if (!in_array($post->post_type, self::watched_types(), true)) {
            return;
        }
        if (!wp_next_scheduled(self::CRON_SOON)) {
            wp_schedule_single_event(time() + 120, self::CRON_SOON);
        }
    }

    public static function run_full()
    {
        self::build(true);
    }

    public static function run_incremental()
    {
        self::build(false);
    }

    public static function watched_types()
    {
        return apply_filters('fx_agentic_wpcg_watched_types', self::WATCHED_TYPES);
    }

    public static function file_path()
    {
        $uploads = wp_upload_dir(null, false);
        return trailingslashit($uploads['basedir']) . self::DIR . '/' . self::FILE;
    }

    public static function file_url()
    {
        $uploads = wp_upload_dir(null, false);
        return set_url_scheme(trailingslashit($uploads['baseurl']) . self::DIR . '/' . self::FILE);
    }

    /**
     * Build and write the index.
     *
     * @param bool          $full Refetch every page; otherwise reuse unchanged single posts from the cache.
     * @param callable|null $log  Receives progress lines (WP-CLI).
     * @return array Summary: counts, duration, skipped and errors.
     */
    public static function build($full = true, $log = null)
    {
        $log = is_callable($log) ? $log : function ($line) {
        };
        if (get_transient(self::LOCK)) {
            $log('Another build is running; skipped.');
            return array('ok' => false, 'reason' => 'locked');
        }
        set_transient(self::LOCK, time(), 10 * MINUTE_IN_SECONDS);
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
        $started = microtime(true);
        $cache = $full ? array() : (array) get_option(self::OPTION_CACHE, array());
        $new_cache = array();
        $pages = array();
        $skipped = array();
        $errors = array();
        $seen_hashes = array();
        $contact = self::contact();

        try {
            foreach (self::targets() as $target) {
                $key = $target['url'];
                $reuse = !$full && $target['type'] !== 'page' && isset($cache[$key])
                    && $cache[$key]['modified'] === $target['modified'];
                if ($reuse) {
                    $text = $cache[$key]['text'];
                } else {
                    $html = self::fetch($target['url']);
                    if ($html === null) {
                        $errors[] = $target['url'];
                        $log('fetch failed: ' . $target['url']);
                        continue;
                    }
                    if (self::looks_gated($html)) {
                        $skipped[] = $target['url'] . ' (login)';
                        continue;
                    }
                    $text = self::extract($html);
                }
                $new_cache[$key] = array('modified' => $target['modified'], 'text' => $text);
                // Listing, event and offer pages can show a person's email; only the Contact page keeps one.
                if (untrailingslashit($target['url']) !== untrailingslashit($contact['url'])) {
                    $text = preg_replace(self::EMAIL, '[email on the page]', $text);
                }
                if (mb_strlen(trim($text)) < 40) {
                    $skipped[] = $target['url'] . ' (empty)';
                    continue;
                }
                $hash = md5($text);
                if (isset($seen_hashes[$hash])) {
                    $skipped[] = $target['url'] . ' (same text as ' . $seen_hashes[$hash] . ')';
                    continue;
                }
                $seen_hashes[$hash] = $target['url'];
                $pages[] = array(
                    'url' => $target['url'],
                    'title' => $target['title'],
                    'kind' => $target['kind'],
                    'updated' => $target['modified'],
                    'published' => $target['published'],
                    'text' => $text,
                );
                $log('indexed: ' . $target['url']);
            }

            $snapshot = array(
                'source' => home_url('/'),
                'site' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'),
                'fetchedAt' => gmdate('c'),
                'generator' => 'fx-agentic-wpcg ' . FX_AGENTIC_WPCG_VERSION,
                'contact' => $contact,
                'links' => self::site_links(),
                'pages' => $pages,
                'records' => self::records(),
            );
            $snapshot = apply_filters('fx_agentic_wpcg_snapshot', $snapshot);
            self::write($snapshot);
            update_option(self::OPTION_CACHE, $new_cache, false);

            $counts = array();
            foreach ($snapshot['records'] as $name => $rows) {
                $counts[$name] = count($rows);
            }
            $summary = array(
                'ok' => true,
                'mode' => $full ? 'full' : 'incremental',
                'built_at' => $snapshot['fetchedAt'],
                'seconds' => round(microtime(true) - $started, 1),
                'pages' => count($pages),
                'records' => $counts,
                'bytes' => (int) @filesize(self::file_path()),
                'skipped' => $skipped,
                'errors' => $errors,
            );
        } catch (Throwable $error) {
            $summary = array('ok' => false, 'reason' => $error->getMessage());
        }
        delete_transient(self::LOCK);
        update_option(self::OPTION_LAST, $summary, false);
        return $summary;
    }

    /** Every public URL to index, with its title, kind and last change. */
    public static function targets()
    {
        $targets = array();
        $excluded_ids = array_filter(array_map('intval', array(
            get_option('woocommerce_cart_page_id'),
            get_option('woocommerce_checkout_page_id'),
            get_option('woocommerce_myaccount_page_id'),
        )));
        $excluded_ids = apply_filters('fx_agentic_wpcg_excluded_ids', $excluded_ids);
        // Member, account, payment and Directorist/ProfilePress template pages: private, empty or
        // only forms. Directory listings are indexed through their own listing pages instead.
        $excluded_paths = apply_filters('fx_agentic_wpcg_excluded_paths', array(
            '/member-directory', '/member-portal', '/customer-portal', '/registration', '/my-profile',
            '/account', '/my-account', '/reset-password', '/sign-up', '/log-in', '/sign-in', '/dashboard',
            '/donor-dashboard', '/author-profile', '/cart', '/checkout', '/order-', '/tickets-order',
            '/tickets-checkout', '/transaction-failure', '/payment-receipt', '/add-listing', '/search-result',
            '/search-home', '/single-tag', '/single-location', '/single-category', '/wpcg-business-listing-template',
            '/givewp-donation-form', '/home-v2', '/shop',
        ));
        $kinds = apply_filters('fx_agentic_wpcg_page_types', array(
            'page' => 'Page',
            'post' => 'News',
            'tribe_events' => 'Event',
            'tribe_venue' => 'Venue',
            'at_biz_dir' => 'Directory listing',
            'wpcg_partner_offer' => 'Partner offer',
        ));
        $posts = get_posts(array(
            'post_type' => array_keys($kinds),
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => self::MAX_URLS,
            'orderby' => 'modified',
            'order' => 'DESC',
            'suppress_filters' => false,
        ));
        foreach ($posts as $post) {
            if (in_array((int) $post->ID, $excluded_ids, true) || !is_post_publicly_viewable($post)) {
                continue;
            }
            if ($post->post_type === 'wpcg_partner_offer' && !self::offer_allowed($post)) {
                continue;
            }
            $url = get_permalink($post);
            if (!$url) {
                continue;
            }
            $path = wp_make_link_relative($url);
            $skip = false;
            foreach ($excluded_paths as $prefix) {
                if (strpos($path, $prefix) === 0) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }
            $targets[] = array(
                'url' => $url,
                'title' => self::clean(get_the_title($post)),
                'type' => $post->post_type,
                'kind' => $kinds[$post->post_type],
                'modified' => $post->post_modified_gmt,
                'published' => $post->post_date_gmt,
            );
        }
        return $targets;
    }

    /** Fetch a page the way a logged-out visitor sees it. */
    public static function fetch($url)
    {
        $response = wp_remote_get(add_query_arg('fx_index', '1', $url), array(
            'timeout' => 20,
            'redirection' => 3,
            'headers' => array('Cache-Control' => 'no-cache', 'User-Agent' => 'fx-agentic-wpcg-indexer'),
            'cookies' => array(),
        ));
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        return (string) wp_remote_retrieve_body($response);
    }

    public static function looks_gated($html)
    {
        return (bool) preg_match('/name=["\']pwd["\']/i', $html) && (bool) preg_match('/name=["\']log["\']/i', $html);
    }

    /** Main content text, with headings and list items on their own lines. */
    public static function extract($html)
    {
        if (trim($html) === '') {
            return '';
        }
        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);

        $drop = '//script|//style|//noscript|//svg|//iframe|//form|//nav|//header|//footer|//template|//button'
            . '|//select|//textarea|//*[@id="assistant"]|//*[@aria-hidden="true"]'
            . '|//*[@id="comments"]|//*[@id="respond"]|//*[contains(@class,"comments-area")]'
            . '|//*[contains(concat(" ", normalize-space(@class), " "), " screen-reader-text ")]'
            . '|//*[contains(concat(" ", normalize-space(@class), " "), " skip-link ")]';
        foreach (iterator_to_array($xpath->query($drop)) as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
        $root = null;
        foreach (array('//main', '//*[@id="main"]', '//*[contains(@class,"site-main")]', '//*[contains(@class,"entry-content")]', '//article', '//body') as $query) {
            $found = $xpath->query($query);
            if ($found && $found->length && trim($found->item(0)->textContent) !== '') {
                $root = $found->item(0);
                break;
            }
        }
        if (!$root) {
            return '';
        }
        $text = self::walk($root);
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = preg_replace("/ *\n */", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        $text = trim($text);
        if (mb_strlen($text) > self::MAX_PAGE_CHARS) {
            $text = mb_substr($text, 0, self::MAX_PAGE_CHARS);
        }
        return $text;
    }

    private static function walk(DOMNode $node)
    {
        static $block = array(
            'p' => 1, 'div' => 1, 'section' => 1, 'article' => 1, 'li' => 1, 'ul' => 1, 'ol' => 1, 'tr' => 1,
            'table' => 1, 'dl' => 1, 'dt' => 1, 'dd' => 1, 'figure' => 1, 'figcaption' => 1, 'blockquote' => 1,
            'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'br' => 1, 'aside' => 1,
        );
        if ($node->nodeType === XML_TEXT_NODE) {
            // A line break inside HTML text is just a space; themes that hard-wrap their markup
            // would otherwise split sentences across lines. Block elements add the real breaks.
            return preg_replace('/\s+/u', ' ', $node->nodeValue);
        }
        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }
        $name = strtolower($node->nodeName);
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::walk($child);
        }
        if ($name === 'td' || $name === 'th') {
            return $out . ' | ';
        }
        if ($name === 'li') {
            return "\n- " . trim($out) . "\n";
        }
        if (preg_match('/^h[1-4]$/', $name)) {
            return "\n## " . trim($out) . "\n";
        }
        if (isset($block[$name])) {
            return "\n" . $out . "\n";
        }
        // Inline elements next to each other ("<span>Capacity</span><span>40</span>") would glue
        // into one word; a space keeps them apart, and extra spaces are collapsed later.
        return ' ' . $out . ' ';
    }

    /** Landing pages the assistant links to: the events calendar and the business directory. */
    public static function site_links()
    {
        $links = array(
            'events' => function_exists('tribe_get_events_link') ? tribe_get_events_link() : home_url('/events/'),
            'directory' => self::page_url('all-listings'),
        );
        return apply_filters('fx_agentic_wpcg_site_links', $links);
    }

    /** The page visitors should use when the assistant has no answer. */
    public static function contact()
    {
        $page = get_page_by_path('contact');
        $contact = $page && $page->post_status === 'publish'
            ? array('title' => self::clean(get_the_title($page)), 'url' => get_permalink($page))
            : array('title' => 'Contact us', 'url' => home_url('/'));
        return apply_filters('fx_agentic_wpcg_contact', $contact);
    }

    /** Structured facts from custom fields, each with the public page that shows it. */
    /**
     * Membership plans the Membership page offers (its links to the ProfilePress checkout, ?plan=N), with price,
     * period and checkout URL. Benefits stay on the page and in its indexed text.
     */
    public static function plans()
    {
        $page = get_page_by_path('join-wpcg');
        $repo = 'ProfilePress\\Core\\Membership\\Repositories\\PlanRepository';
        if (!$page || !class_exists($repo)) {
            return array();
        }
        preg_match_all('/[?&](?:amp;)?plan=(\d+)/', (string) $page->post_content, $m);
        $periods = array('1_year' => 'year', '6_month' => '6 months', '3_month' => '3 months', 'monthly' => 'month', 'weekly' => 'week', 'lifetime' => '');
        $plans = array();
        foreach (array_unique(array_map('intval', $m[1])) as $id) {
            $plan = $repo::init()->retrieve($id);
            if (!$plan || !$plan->is_active()) {
                continue;
            }
            $price = (float) $plan->get_price();
            $plans[] = array(
                'id' => (string) $id,
                'name' => self::clean($plan->get_name()),
                'price' => number_format($price, 2, '.', ''),
                'price_label' => $price > 0 ? '$' . (floor($price) == $price ? number_format($price, 0) : number_format($price, 2)) : 'Free',
                'period' => $periods[$plan->get_billing_frequency()] ?? '',
                'checkout_url' => esc_url_raw($plan->get_checkout_url()),
                'url' => get_permalink($page),
            );
        }
        return $plans;
    }

    /** The featured image (medium size) for a card, or ''. Same-site media only. */
    public static function image($post)
    {
        $url = get_the_post_thumbnail_url($post, 'medium');
        return $url ? esc_url_raw($url) : '';
    }

    public static function records()
    {
        $records = array(
            'events' => array(),
            'venues' => array(),
            'listings' => array(),
            'partner_offers' => array(),
            'plans' => self::plans(),
            'event_categories' => self::terms('tribe_events_cat'),
            'listing_categories' => self::terms('at_biz_dir-category'),
            'news_categories' => self::terms('category'),
        );

        // The Events Calendar keeps dates in meta; organiser email and phone are never read.
        foreach (self::published('tribe_events', 300, 'date') as $post) {
            $venue_id = (int) get_post_meta($post->ID, '_EventVenueID', true);
            $organizer_id = (int) get_post_meta($post->ID, '_EventOrganizerID', true);
            $records['events'][] = self::row($post, get_permalink($post), array(
                'start' => self::meta($post, '_EventStartDate'),
                'end' => self::meta($post, '_EventEndDate'),
                'venue' => $venue_id ? self::clean(get_the_title($venue_id)) : '',
                'organiser' => $organizer_id ? self::clean(get_the_title($organizer_id)) : '',
                'cost' => self::meta($post, '_EventCost'),
                'categories' => self::post_terms($post, 'tribe_events_cat'),
                'summary' => self::excerpt($post),
                'image' => self::image($post),
            ));
        }
        foreach (self::published('tribe_venue') as $post) {
            $records['venues'][] = self::row($post, get_permalink($post), array(
                'address' => implode(', ', array_filter(array(
                    self::meta($post, '_VenueAddress'),
                    self::meta($post, '_VenueCity'),
                    self::meta($post, '_VenueStateProvince') ?: self::meta($post, '_VenueState'),
                    self::meta($post, '_VenueZip'),
                ))),
            ));
        }
        // Directorist: name, category, area and website only. Phone, email and street address can be a
        // sole trader's own, so they stay on the listing page and out of the records.
        foreach (self::published('at_biz_dir', 400) as $post) {
            if (self::meta($post, '_listing_status') === 'expired') {
                continue;
            }
            $expiry = self::meta($post, '_expiry_date');
            if (self::meta($post, '_never_expire') !== '1' && $expiry !== '' && strtotime($expiry) && strtotime($expiry) < time()) {
                continue;
            }
            $website = self::meta($post, '_website');
            $records['listings'][] = self::row($post, get_permalink($post), array(
                'category' => self::post_terms($post, 'at_biz_dir-category'),
                'area' => self::post_terms($post, 'at_biz_dir-location'),
                'tags' => self::post_terms($post, 'at_biz_dir-tags'),
                'website' => $website !== '' ? esc_url_raw($website) : '',
                'summary' => self::excerpt($post),
                'image' => self::image($post),
            ));
        }
        // Partner offers: only those the partner allowed to publish. Contact name, email and phone,
        // internal notes, source submission and the offer code (revealed on the page) stay out.
        foreach (self::published('wpcg_partner_offer') as $post) {
            if (!self::offer_allowed($post)) {
                continue;
            }
            $end = self::meta($post, '_wpcg_cpo_end_date');
            $records['partner_offers'][] = self::row($post, get_permalink($post), array(
                'business' => self::meta($post, '_wpcg_cpo_business_name'),
                'offer' => self::meta($post, '_wpcg_cpo_offer_title'),
                'discount' => self::meta($post, '_wpcg_cpo_discount_label'),
                'deal_type' => self::meta($post, '_wpcg_cpo_deal_type'),
                'category' => self::post_terms($post, 'wpcg_offer_category') ?: self::meta($post, '_wpcg_cpo_business_category'),
                'details' => wp_trim_words(self::meta($post, '_wpcg_cpo_offer_details'), 50, '…'),
                'starts' => self::meta($post, '_wpcg_cpo_start_date'),
                'ends' => $end,
                'status' => $end !== '' && strtotime($end) && strtotime($end . ' 23:59:59') < time() ? 'ended' : 'current',
            ));
        }
        return apply_filters('fx_agentic_wpcg_records', $records);
    }

    private static function published($type, $limit = 200, $orderby = 'menu_order title')
    {
        if (!post_type_exists($type)) {
            return array();
        }
        // The Events Calendar narrows tribe_events queries to upcoming events through query filters;
        // the index wants past events too, so "what was on" and "no upcoming events" can be answered.
        $is_events = $type === 'tribe_events';
        return get_posts(array(
            'post_type' => $type,
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => $limit,
            'orderby' => $orderby,
            'order' => $orderby === 'date' ? 'DESC' : 'ASC',
            'suppress_filters' => $is_events,
            'tribe_suppress_query_filters' => $is_events,
            'eventDisplay' => $is_events ? 'custom' : null,
        ));
    }

    /** A partner offer is indexed only when the partner gave permission to publish it. */
    private static function offer_allowed(WP_Post $post)
    {
        $permission = strtolower(self::meta($post, '_wpcg_cpo_publish_permission'));
        return (bool) apply_filters('fx_agentic_wpcg_offer_allowed', !in_array($permission, array('0', 'no', 'false', ''), true), $post);
    }

    private static function row(WP_Post $post, $url, array $fields)
    {
        $row = array('id' => (string) $post->ID, 'name' => self::clean(get_the_title($post)), 'url' => $url ?: home_url('/'));
        foreach ($fields as $key => $value) {
            $value = is_string($value) ? trim($value) : $value;
            if ($value !== '' && $value !== null && $value !== array()) {
                $row[$key] = $value;
            }
        }
        return $row;
    }

    private static function terms($taxonomy)
    {
        if (!taxonomy_exists($taxonomy)) {
            return array();
        }
        $rows = array();
        $terms = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
        if (is_wp_error($terms)) {
            return array();
        }
        foreach ($terms as $term) {
            $link = get_term_link($term);
            $rows[] = array(
                'id' => (string) $term->term_id,
                'name' => self::clean($term->name),
                'url' => is_wp_error($link) ? home_url('/') : $link,
                'description' => self::clean(wp_strip_all_tags($term->description)),
            );
        }
        return $rows;
    }

    private static function post_terms(WP_Post $post, $taxonomy)
    {
        $terms = get_the_terms($post, $taxonomy);
        if (!$terms || is_wp_error($terms)) {
            return '';
        }
        return self::clean(implode(', ', wp_list_pluck($terms, 'name')));
    }

    private static function meta(WP_Post $post, $key)
    {
        $value = get_post_meta($post->ID, $key, true);
        return is_scalar($value) ? self::clean((string) $value) : '';
    }

    private static function excerpt(WP_Post $post)
    {
        $text = $post->post_excerpt !== '' ? $post->post_excerpt : wp_strip_all_tags(strip_shortcodes($post->post_content));
        return self::clean(wp_trim_words($text, 60, '…'));
    }

    private static function page_url($path)
    {
        $page = get_page_by_path($path);
        return $page && $page->post_status === 'publish' ? get_permalink($page) : home_url('/');
    }

    private static function clean($text)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8')));
    }

    private static function write(array $snapshot)
    {
        $path = self::file_path();
        if (!wp_mkdir_p(dirname($path))) {
            throw new RuntimeException('Cannot create ' . dirname($path));
        }
        $json = wp_json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Cannot encode the index.');
        }
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json) === false || !rename($tmp, $path)) {
            throw new RuntimeException('Cannot write ' . $path);
        }
    }
}
