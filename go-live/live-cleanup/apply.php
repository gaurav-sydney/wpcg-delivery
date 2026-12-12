<?php
/**
 * WPCG live clean-up, 12 Dec 2026 (Gaurav: hide or unpublish sample and placeholder content, don't delete; real partner
 * links where found; partner and other fixed lists through wpDataTables).
 *
 * Run from the site folder:  wp eval-file apply.php            (dry run: prints what it would do)
 *                            FX_APPLY=1 wp eval-file apply.php (does it)
 * Needs: wpDataTables active, wp-content/mu-plugins/wpcg-lists.php in place.
 * Safe to re-run: every step checks the current state first. Before-states go to the option wpcg_cleanup_20261212_undo;
 * page edits also leave a normal WordPress revision.
 */

defined('ABSPATH') || exit;
kses_remove_filters(); // WP-CLI runs with no user: without this, saving would strip the pages' <style> blocks.

$apply = getenv('FX_APPLY') === '1';
$undo = get_option('wpcg_cleanup_20261212_undo', array());
$log = array();
$say = static function ($line) use (&$log) {
    $log[] = $line;
    echo $line, "\n";
};
$remember = static function ($key, $value) use (&$undo) {
    if (!array_key_exists($key, $undo)) {
        $undo[$key] = $value;
    }
};
echo $apply ? "== APPLY ==\n" : "== DRY RUN (set FX_APPLY=1 to apply) ==\n";

/* ---------- 1. wpDataTables tables ---------- */

$tables = array(
    'WPCG partners' => array(
        'description' => 'Partner cards on the home page and /community-partners/. Section: community or exclusive. On site: Yes shows the row, No keeps it hidden.',
        'columns' => array('Name', 'Section', 'Tier', 'Category', 'Logo', 'Link', 'Link label', 'Blurb', 'Sort', 'On site', 'Note'),
        'rows' => array(
            array('Metro Global Property', 'exclusive', '', 'PROPERTY & REAL ESTATE', '/wp-content/uploads/2026/09/PNG-01_1.png', '/partner-offers/metro-global-property-offer/', 'View community offer', 'A boutique, family-run real estate agency providing personalised property management and sales services.', 1, 'Yes', 'Link was /community-partners/metro-global/ (404); now the partner offer page.'),
            array('Oracle Services', 'exclusive', '', 'PEST CONTROL & HYGIENE', '/wp-content/uploads/2026/09/Oracle_logo_full_color-scaled.png', '/partner-offers/oracle-pest-control-offer/', 'View community offer', 'Providing pest control and hygiene solutions for residential and commercial properties, with a focus on quality service and sustainable solutions.', 2, 'Yes', 'Link was /community-partners/oracle-services/ (404); now the partner offer page.'),
            array('Billbergia', 'community', 'Community Partner', 'Real Estate Development', '/wp-content/uploads/2026/04/billbergia_logo.png', 'https://www.billbergia.com.au/', '', '', 1, 'Yes', 'Link was /partners/billbergia/ (404); now their website.'),
            array('CHIDIAC', 'community', 'Community Partner', 'Real Estate', '', '', '', '', 2, 'No', 'Hidden: no real link found, and the home page swapped this card for a "NEXT PARTNER" placeholder on 30 Aug 2026. Add a link and set On site to Yes if still a partner.'),
            array('Leaf Cafe', 'community', 'Community Partner', 'Café & Dining', '', '/directory/business/leaf-cafe-co-wentworth-point/', '', '', 3, 'No', 'Hidden: the home page swapped this card for a "NEXT PARTNER" placeholder on 30 Aug 2026. Real link (directory listing) is filled in; set On site to Yes if still a partner.'),
            array('Bosphorus Turkish Food', 'community', 'Community Partner', 'Restaurant & Dining', '', '/directory/business/bosphorus-turkish-street-food/', '', '', 4, 'No', 'Hidden: the home page swapped this card for a "NEXT PARTNER" placeholder on 30 Aug 2026. Real link (directory listing) is filled in; set On site to Yes if still a partner.'),
        ),
    ),
    'WPCG newsletter issues' => array(
        'description' => 'Previous issues on /newsletters/. On site: Yes shows the row.',
        'columns' => array('Issue', 'Cover', 'PDF', 'Sort', 'On site', 'Note'),
        'rows' => array(
            array('August 2026', '/wp-content/uploads/2026/08/AugustNewsletterCover.png', '/wp-content/uploads/2026/08/OurPlace-August2026FINAL.pdf', 1, 'Yes', ''),
            array('May 2026', '', '', 2, 'No', 'Hidden: cover and PDF are not in the media library (page had MAY_2026_*_URL placeholders). Upload them, fill in, set On site to Yes.'),
            array('November 2025', '', '', 3, 'No', 'Hidden: cover and PDF are not in the media library (page had NOVEMBER_2025_*_URL placeholders). Upload them, fill in, set On site to Yes.'),
        ),
    ),
    'WPCG venues' => array(
        'description' => 'Venue cards on /venues/. On site: Yes shows the row. An empty Image shows the card without a photo.',
        'columns' => array('Name', 'Category', 'Blurb', 'Image', 'Image alt', 'Link', 'Link label', 'Sort', 'On site', 'Note'),
        'rows' => array(
            array('Community Centre', 'COMMUNITY SPACE', 'Community spaces suitable for meetings, workshops, classes and local activities.', '/wp-content/uploads/2025/03/WWPlibrary.jpg', 'Wentworth Point Community Centre', 'https://wptitanssportsclub.com.au/bookings', 'View booking information', 1, 'Yes', 'Image was REPLACE_COMMUNITY_CENTRE_IMAGE_URL; now the Community Centre & Library photo from the media library.'),
            array('Sports Facilities', 'SPORT & RECREATION', 'Explore booking information for sport, recreation, training and community activities.', '', 'Wentworth Point sports facilities', 'https://wptitanssportsclub.com.au/bookings', 'Check sports bookings', 2, 'Yes', 'Image was REPLACE_SPORTS_IMAGE_URL; no usable photo yet (sports-centre.jpg is a 535x122 strip of renders). Add one here.'),
            array('Library & Community Spaces', 'COMMUNITY FACILITY', 'Find practical information about the Wentworth Point Community Centre and Library, including facilities and access.', '/wp-content/uploads/2025/03/WWPlibrary.jpg', 'Wentworth Point Community Centre and Library', '/wentworth-point-library/', 'View library guide', 3, 'Yes', 'Image was REPLACE_LIBRARY_IMAGE_URL; now the Community Centre & Library photo.'),
        ),
    ),
);

global $wpdb;
if (!class_exists('wpDataTableConstructor')) {
    $say('STOP: wpDataTables is not active.');
    return;
}
foreach ($tables as $title => $spec) {
    $table = $wpdb->get_row($wpdb->prepare("SELECT id, mysql_table_name FROM {$wpdb->prefix}wpdatatables WHERE title = %s AND table_type = 'manual' ORDER BY id LIMIT 1", $title));
    if (!$table) {
        $say("table '$title': create (" . count($spec['columns']) . ' columns)');
        if (!$apply) {
            continue;
        }
        $columns = array();
        foreach ($spec['columns'] as $col) {
            $columns[] = array('name' => $col, 'type' => $col === 'Sort' ? 'int' : 'string', 'possible_values' => '', 'default_value' => '');
        }
        $id = (new wpDataTableConstructor(''))->generateManualTable(array(
            'name' => $title, 'connection' => '', 'name_in_database' => '', 'is_used_prefix_for_db_name' => 0,
            'table_description' => $spec['description'], 'columns' => $columns,
        ));
        if (!is_scalar($id)) {
            $say('  FAILED: ' . (is_object($id) && method_exists($id, 'getMessage') ? $id->getMessage() : 'unknown'));
            continue;
        }
        $table = $wpdb->get_row($wpdb->prepare("SELECT id, mysql_table_name FROM {$wpdb->prefix}wpdatatables WHERE id = %s", $id));
        $say("  created id {$table->id} ({$table->mysql_table_name})");
    }
    $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table->mysql_table_name}`");
    if ($count > 0) {
        $say("table '$title' (id {$table->id}): has $count rows, left as is");
        continue;
    }
    $map = $wpdb->get_results($wpdb->prepare("SELECT display_header, orig_header FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id = %d", $table->id), OBJECT_K);
    foreach ($spec['rows'] as $row) {
        $data = array('wdt_created_by' => 'WPCG clean-up 12 Dec 2026', 'wdt_created_at' => current_time('mysql'));
        foreach ($spec['columns'] as $i => $col) {
            $data[$map[$col]->orig_header] = $row[$i];
        }
        $say("  row: {$row[0]} (On site: " . $row[array_search('On site', $spec['columns'], true)] . ')');
        if ($apply) {
            $wpdb->insert($table->mysql_table_name, $data);
        }
    }
}

/* ---------- 2. Page content ---------- */

/** Offsets [start of inner HTML, end of inner HTML] of the first <div> whose opening tag contains $marker. */
$inner = static function ($html, $marker) {
    $open = strpos($html, $marker);
    if ($open === false) {
        return null;
    }
    $start = strpos($html, '>', $open) + 1;
    $depth = 1;
    preg_match_all('#<div\b|</div>#i', $html, $m, PREG_OFFSET_CAPTURE, $start);
    foreach ($m[0] as $tag) {
        $depth += (strtolower($tag[0]) === '</div>') ? -1 : 1;
        if ($depth === 0) {
            return array($start, $tag[1]);
        }
    }
    return null;
};
$set_inner = static function ($html, $marker, $new) use ($inner) {
    $r = $inner($html, $marker);
    if (!$r || trim(substr($html, $r[0], $r[1] - $r[0])) === $new) {
        return $html;
    }
    return substr($html, 0, $r[0]) . "\n" . $new . "\n" . substr($html, $r[1]);
};
/** Remove the HTML block (<!-- wp:html --> ... <!-- /wp:html -->) that contains $needle. */
$drop_html_block = static function ($html, $needle) {
    $at = strpos($html, $needle);
    if ($at === false) {
        return $html;
    }
    $start = strrpos(substr($html, 0, $at), '<!-- wp:html -->');
    $end = strpos($html, '<!-- /wp:html -->', $at);
    if ($start === false || $end === false) {
        return $html;
    }
    return substr($html, 0, $start) . substr($html, $end + strlen('<!-- /wp:html -->'));
};

$edits = array(
    1699 => static function ($c) use ($set_inner) { // home
        $c = $set_inner($c, '<div class="wpcg-paid-partners-grid">', '[wpcg_partners section="community"]');
        $c = str_replace('<a href="/partners/" class="wpcg-paid-partners-link">', '<a href="/community-partners/" class="wpcg-paid-partners-link">', $c);
        return preg_replace('#\s*<a href="/partner-with-wpcg/">.*?</a>#s', '', $c);
    },
    1887 => static function ($c) use ($set_inner, $drop_html_block) { // community partners
        $c = $set_inner($c, '<div class="wpcg-paid-partners-grid">', '[wpcg_partners section="community"]');
        $c = $set_inner($c, '<div class="wpcg-partner-grid">', '[wpcg_partners section="exclusive" layout="featured"]');
        $c = preg_replace('#\s*<a href="/partners/" class="wpcg-paid-partners-link">.*?</a>#s', '', $c); // linked to this page itself
        $c = preg_replace('#\s*<a href="/partner-with-wpcg/">.*?</a>#s', '', $c);
        return $drop_html_block($c, 'YOUR-EOI-FORM-URL'); // "Express interest in partnering" CTA: no partner form exists
    },
    1838 => static function ($c) use ($set_inner) { // newsletters
        return $set_inner($c, '<div class="wpcg-news-archive-grid">', '[wpcg_newsletters]');
    },
    96 => static function ($c) use ($set_inner) { // venues
        return $set_inner($c, '<div class="wpcg-venue-grid">', '[wpcg_venues]');
    },
    1657 => static function ($c) { // community services: "Offer a Class or Activity" card has no form
        return preg_replace('#\s*<a class="wpcg-service-card"\s+href="REPLACE_OFFER_ACTIVITY_FORM_URL">.*?</a>#s', '', $c);
    },
    1672 => static function ($c) {
        return str_replace('/local-guide/transport-parking/', '/local-guide/getting-around/', $c);
    },
    1883 => static function ($c) {
        return str_replace('/local-guide/transport-parking/', '/local-guide/getting-around/', $c);
    },
    2173 => static function ($c) { // Carols event: the Marina Square page is gone (404); drop the "More details at" pointer
        return preg_replace('#\s*More details at https://marinasquare\.com\.au/carols-in-the-park-2026/?#', '', $c);
    },
    743 => static function ($c) { // image file is gone from uploads
        return preg_replace('#<img [^>]*AB5caB8R_g5Vkwgew[^>]*/?>\s*#', '', $c);
    },
);
foreach ($edits as $id => $fn) {
    $post = get_post($id);
    $new = $fn($post->post_content);
    if ($new === $post->post_content) {
        $say("post $id: content already done");
        continue;
    }
    $say("post $id ({$post->post_name}): content " . strlen($post->post_content) . ' -> ' . strlen($new) . ' bytes');
    if ($apply) {
        $remember("content_$id", 'revision before ' . current_time('mysql'));
        wp_update_post(wp_slash(array('ID' => $id, 'post_content' => $new)));
    }
}

/* ---------- 3. Titles, slugs ---------- */

foreach (array(1676 => 'Family & Education in Wentworth Point') as $id => $title) {
    if (get_post($id)->post_title === $title) {
        continue;
    }
    $say("post $id: title -> '$title'");
    if ($apply) {
        $remember("title_$id", get_post($id)->post_title);
        wp_update_post(wp_slash(array('ID' => $id, 'post_title' => $title)));
    }
}
if (get_post(948)->post_name === '948') {
    $say("event 948: slug '948' -> 'lets-talk-local-with-the-lord-mayor' (old URL redirects)");
    if ($apply) {
        $remember('slug_948', '948');
        wp_update_post(array('ID' => 948, 'post_name' => 'lets-talk-local-with-the-lord-mayor'));
    }
}

/* ---------- 4. Hide (draft) sample, placeholder and starter content ---------- */

$hide = array(
    98 => 'starter-template FAQ', 99 => 'starter-template Our Mission', 100 => 'starter-template Services',
    101 => 'starter-template Reviews (made-up testimonials)', 102 => 'starter-template Pricing',
    2209 => 'Local Jobs: "sample listings"', 2210 => 'Volunteering: "Under testing"',
    2213 => 'menu item Local Jobs', 2214 => 'menu item Volunteering',
    1441 => 'empty "Member Event"', 756 => 'past "Easter Egg hunt - TBC"',
    1098 => 'duplicate organiser Cambridge Markets (events moved to 934)', 1775 => 'duplicate organiser Little Rainbow Makers (unused)',
    851 => 'duplicate venue Wentworth Point Town Centre (events moved to 846)',
);
$moves = array( // [meta key, from id, to id]
    array('_EventOrganizerID', 1098, 934),
    array('_EventVenueID', 851, 846),
);
foreach ($moves as list($key, $from, $to)) {
    $uses = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, $from));
    foreach ($uses as $event) {
        $say("event $event: $key $from -> $to");
        if ($apply) {
            $remember("move_{$key}_{$event}", $from);
            $wpdb->update($wpdb->postmeta, array('meta_value' => $to), array('post_id' => $event, 'meta_key' => $key, 'meta_value' => $from));
            clean_post_cache($event);
        }
    }
}
foreach ($hide as $id => $why) {
    $post = get_post($id);
    if (!$post || $post->post_status !== 'publish') {
        $say("hide $id ($why): already " . ($post ? $post->post_status : 'missing'));
        continue;
    }
    $say("hide $id ($why): publish -> draft");
    if ($apply) {
        $remember("status_$id", 'publish');
        if ($post->post_type === 'nav_menu_item') {
            $wpdb->update($wpdb->posts, array('post_status' => 'draft'), array('ID' => $id)); // keeps the item, menus show only published items
            clean_post_cache($id);
        } else {
            wp_update_post(array('ID' => $id, 'post_status' => 'draft'));
        }
    }
}

/* ---------- 5. Listing website fields that go nowhere useful ---------- */

$websites = array(
    612 => 'Outlook "safelinks" wrapper to a review site (revu.website), not their website',
    736 => 'santoorindian.com.au does not answer',
);
foreach ($websites as $id => $why) {
    $url = get_post_meta($id, '_website', true);
    if ($url === '') {
        continue;
    }
    $say("listing $id: hide website ($why); kept in _wpcg_hidden_website");
    if ($apply) {
        update_post_meta($id, '_wpcg_hidden_website', $url);
        update_post_meta($id, '_website', '');
    }
}

$event_url = get_post_meta(2173, '_EventURL', true);
if (strpos($event_url, 'marinasquare.com.au/carols-in-the-park-2026') !== false) {
    $say('event 2173: hide event website (Marina Square page 404); kept in _wpcg_hidden_event_url');
    if ($apply) {
        update_post_meta(2173, '_wpcg_hidden_event_url', $event_url);
        update_post_meta(2173, '_EventURL', '');
    }
}

/* ---------- 6. Home page browser title, assistant inbox ---------- */

$row = $wpdb->get_row("SELECT id, title FROM {$wpdb->prefix}aioseo_posts WHERE post_id = 1699");
if ($row && $row->title !== '#site_title') {
    $say("AIOSEO home title: " . var_export($row->title, true) . " -> '#site_title' (was 'Name - Name')");
    if ($apply) {
        $remember('aioseo_1699_title', $row->title);
        $wpdb->update("{$wpdb->prefix}aioseo_posts", array('title' => '#site_title'), array('id' => $row->id));
    }
}
$inbox = 'wentworthpointcg@gmail.com'; // WPCG's public address, from the Contact page
foreach (array('fx_agentic_wpcg_lead_to', 'agentify_recipient') as $opt) {
    if (get_option($opt) !== $inbox) {
        $say("option $opt -> WPCG inbox (Contact page address)");
        if ($apply) {
            $remember("option_$opt", get_option($opt));
            update_option($opt, $inbox);
        }
    }
}

if ($apply) {
    update_option('wpcg_cleanup_20261212_undo', $undo, false);
    if (function_exists('do_action')) {
        do_action('litespeed_purge_all');
    }
}
echo "\n", count($log), " lines\n";
