<?php
/**
 * The site's own forms, shown in the assistant like a Google Form (agent-widget intake_form), and the newsletter
 * sign-up (subscribe_form). One definition serves both sides: the widget draws it from window.FX_AGENTIC_WPCG.forms,
 * and this class checks every answer against it before anything is sent.
 *
 * POST /wp-json/fx-agentic-wpcg/v1/form/<id>   {answers: {...}, consent: true, website_hp: ""}
 * POST /wp-json/fx-agentic-wpcg/v1/subscribe   {email, first_name, consent: true}
 *
 * Submissions go out as one email to option fx_agentic_wpcg_lead_to (else the admin email); nothing is stored.
 * Newsletter: option fx_agentic_wpcg_subscribe_via = "email" (default; one email, for staging) or "sendfox" (posts
 * to the SendFox form in option fx_agentic_wpcg_sendfox_form, as the site's own newsletter form does).
 */

if (!defined('ABSPATH')) {
    exit;
}

class FX_Agentic_WPCG_Forms
{
    const ROUTE_NS = 'fx-agentic-wpcg/v1';

    public static function init()
    {
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    /**
     * The forms. `contribute` mirrors the live site's Google Form "WPCG Expression of Interest to Contribute"
     * (offer a class, submit a deal, events, guest posts, volunteering). `list_your_business` follows the directory
     * workflow's listing fields (title, description, email, phone, website, address, category).
     */
    public static function definitions()
    {
        $categories = array();
        foreach (get_terms(array('taxonomy' => 'at_biz_dir-category', 'hide_empty' => false)) ?: array() as $term) {
            if (!is_wp_error($term)) {
                $categories[] = html_entity_decode($term->name, ENT_QUOTES);
            }
        }
        return array(
            'contribute' => array(
                'title' => 'WPCG Expression of Interest to Contribute',
                'use' => 'offering a class or activity, submitting a business deal, helping with events, writing a guest post, social media, meeting minutes, volunteering or any other way to contribute',
                'intro' => 'Want to help the Wentworth Point Community Group? Tell us what you would like to contribute. The committee reviews every expression of interest and allocates a role. Nothing you submit is published until the committee approves it.',
                'submit' => 'Submit',
                'thanks' => 'Thanks! The WPCG committee reviews every expression of interest and will be in touch by email.',
                'consent' => 'I agree to send these details to the WPCG committee so they can review my offer and reply by email.',
                'sections' => array(array('questions' => array(
                    array('id' => 'name', 'label' => 'Your name', 'type' => 'short', 'required' => true, 'max' => 100),
                    array('id' => 'email', 'label' => 'Your email', 'type' => 'email', 'required' => true, 'max' => 150),
                    array('id' => 'contribute', 'label' => 'What would you like to contribute?', 'help' => 'Tick all that apply.', 'type' => 'checkboxes', 'required' => true,
                        'options' => array('Events', 'Guest post', 'Business deal', 'Class', 'Social media', 'Meeting minutes/agenda', 'Other')),
                    array('id' => 'about', 'label' => 'Tell us about your experience, or anything else you would like us to know', 'type' => 'paragraph', 'max' => 2000),
                ))),
            ),
            'list_your_business' => array(
                'title' => 'List your business',
                'use' => 'adding a business to the WPCG local directory',
                'intro' => 'Tell us about your business and WPCG will set up your listing in the local directory. Listings come with the Local Business membership ($99/year).',
                'submit' => 'Send listing request',
                'thanks' => 'Thanks! WPCG will review your listing and reply by email with the next steps.',
                'consent' => 'I agree to send these details to WPCG to set up my listing, and to be contacted by email.',
                'sections' => array(
                    array('title' => 'Your business', 'questions' => array(
                        array('id' => 'business', 'label' => 'Business name', 'type' => 'short', 'required' => true, 'max' => 120),
                        array('id' => 'category', 'label' => 'Category', 'type' => 'dropdown', 'required' => true, 'options' => $categories ?: array('Other')),
                        array('id' => 'description', 'label' => 'What does your business offer?', 'type' => 'paragraph', 'required' => true, 'max' => 2000),
                        array('id' => 'website', 'label' => 'Website', 'type' => 'url', 'placeholder' => 'https://', 'max' => 200),
                        array('id' => 'address', 'label' => 'Suburb or address', 'type' => 'short', 'max' => 200),
                    )),
                    array('title' => 'Contact', 'questions' => array(
                        array('id' => 'name', 'label' => 'Your name', 'type' => 'short', 'required' => true, 'max' => 100),
                        array('id' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'max' => 150),
                        array('id' => 'phone', 'label' => 'Phone', 'type' => 'phone', 'max' => 30),
                        array('id' => 'membership', 'label' => 'Local Business membership ($99/year)', 'type' => 'choice',
                            'options' => array('Yes, sign me up', 'Tell me more first')),
                    )),
                ),
            ),
        );
    }

    /** The definitions as the widget needs them (no server-only keys). */
    public static function public_definitions()
    {
        return self::definitions();
    }

    public static function routes()
    {
        register_rest_route(self::ROUTE_NS, '/form/(?P<id>[a-z_]{2,40})', array(
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array(__CLASS__, 'submit'),
        ));
        register_rest_route(self::ROUTE_NS, '/subscribe', array(
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array(__CLASS__, 'subscribe'),
        ));
    }

    private static function fail($message, $status = 400)
    {
        return new WP_REST_Response(array('ok' => false, 'message' => $message), $status);
    }

    private static function text($value, $max)
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value));
        return mb_substr($value, 0, $max);
    }

    /** Shared limits with the lead form: 5 per hour per visitor IP (hashed), 50 per day for the site. */
    private static function limited()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $ip_key = 'fx_wpcg_lead_' . substr(hash_hmac('sha256', $ip, wp_salt('nonce')), 0, 20);
        $day_key = 'fx_wpcg_lead_day_' . gmdate('Ymd');
        $ip_count = (int) get_transient($ip_key);
        $day_count = (int) get_transient($day_key);
        if ($ip_count >= FX_Agentic_WPCG_Leads::PER_IP_HOUR || $day_count >= FX_Agentic_WPCG_Leads::PER_SITE_DAY) {
            return null;
        }
        return function () use ($ip_key, $day_key, $ip_count, $day_count) {
            set_transient($ip_key, $ip_count + 1, HOUR_IN_SECONDS);
            set_transient($day_key, $day_count + 1, DAY_IN_SECONDS);
        };
    }

    private static function recipient()
    {
        $to = get_option(FX_Agentic_WPCG_Leads::OPTION_TO);
        return is_email($to) ? $to : get_option('admin_email');
    }

    public static function submit(WP_REST_Request $request)
    {
        $forms = self::definitions();
        $id = (string) $request['id'];
        if (!isset($forms[$id])) {
            return self::fail('Unknown form.', 404);
        }
        $def = $forms[$id];
        $p = $request->get_json_params();
        if (!is_array($p)) {
            return self::fail('Send the form as JSON.');
        }
        if (self::text($p['website_hp'] ?? '', 200) !== '') {
            return new WP_REST_Response(array('ok' => true, 'message' => $def['thanks']), 200);
        }
        if (($p['consent'] ?? null) !== true) {
            return self::fail('Please agree to send your details first.');
        }
        $in = is_array($p['answers'] ?? null) ? $p['answers'] : array();
        $lines = array();
        $reply_to = '';
        $who = '';
        foreach ($def['sections'] as $section) {
            if (!empty($section['title'])) {
                $lines[] = '';
                $lines[] = strtoupper($section['title']);
            }
            foreach ($section['questions'] as $q) {
                $raw = $in[$q['id']] ?? '';
                if ($q['type'] === 'checkboxes') {
                    $value = array_values(array_intersect($q['options'], is_array($raw) ? array_map('strval', $raw) : array()));
                    $empty = !$value;
                    $shown = implode(', ', $value);
                } else {
                    $value = self::text($raw, $q['max'] ?? 200);
                    if (in_array($q['type'], array('choice', 'dropdown'), true) && $value !== '' && !in_array($value, $q['options'], true)) {
                        return self::fail('Please choose one of the options for: ' . $q['label']);
                    }
                    if ($q['type'] === 'email' && $value !== '' && !is_email($value)) {
                        return self::fail('Please check your email address.');
                    }
                    if ($q['type'] === 'url' && $value !== '' && !wp_http_validate_url(preg_match('#^https?://#i', $value) ? $value : 'https://' . $value)) {
                        return self::fail('Please check the website address.');
                    }
                    $value = $q['type'] === 'paragraph' ? sanitize_textarea_field($value) : sanitize_text_field($value);
                    $empty = $value === '';
                    $shown = $value;
                }
                if (!empty($q['required']) && $empty) {
                    return self::fail('Please answer: ' . $q['label']);
                }
                if ($q['type'] === 'email' && !$empty && $reply_to === '') {
                    $reply_to = $shown;
                }
                if ($q['id'] === 'name' && !$empty) {
                    $who = $shown;
                }
                $lines[] = $q['label'] . ': ' . ($empty ? '—' : $shown);
            }
        }
        $done = self::limited();
        if (!$done) {
            return self::fail('Too many messages right now. Please try again later or use the Contact page.', 429);
        }
        $site = wp_specialchars_decode(get_bloginfo('name') ?: 'WPCG', ENT_QUOTES);
        $subject = sprintf('[%s website assistant] %s%s', $site, $def['title'], $who !== '' ? ' — ' . $who : '');
        $body = $def['title'] . " (sent through the website assistant)\n" . implode("\n", $lines)
            . "\n\nThe visitor agreed to send these details. Reply to this email to answer them.\nSent "
            . gmdate('Y-m-d H:i') . ' UTC from ' . home_url('/');
        $headers = $reply_to !== '' ? array('Reply-To: ' . ($who !== '' ? $who . ' ' : '') . '<' . $reply_to . '>') : array();
        if (!wp_mail(self::recipient(), $subject, $body, $headers)) {
            return self::fail('The website could not send email just now. Please use the Contact page.', 502);
        }
        $done();
        return new WP_REST_Response(array('ok' => true, 'message' => $def['thanks']), 200);
    }

    public static function subscribe(WP_REST_Request $request)
    {
        $p = $request->get_json_params();
        if (!is_array($p)) {
            return self::fail('Send the form as JSON.');
        }
        if (($p['consent'] ?? null) !== true) {
            return self::fail('Please confirm you want the newsletter.');
        }
        $email = sanitize_email(self::text($p['email'] ?? '', 150));
        $first = sanitize_text_field(self::text($p['first_name'] ?? '', 60));
        if (!is_email($email)) {
            return self::fail('Please check your email address.');
        }
        $done = self::limited();
        if (!$done) {
            return self::fail('Too many requests right now. Please try again later.', 429);
        }
        $via = get_option('fx_agentic_wpcg_subscribe_via', 'email');
        $form = get_option('fx_agentic_wpcg_sendfox_form', '');
        if ($via === 'sendfox' && $form && wp_http_validate_url($form) && strpos($form, 'https://sendfox.com/form/') === 0) {
            $resp = wp_remote_post($form, array('timeout' => 15, 'body' => array('email' => $email, 'first_name' => $first, 'gdpr' => 'on', 'a_password' => '')));
            $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
            if ($code < 200 || $code >= 400) {
                return self::fail('The newsletter service did not answer. Please try the Newsletters page.', 502);
            }
            $done();
            return new WP_REST_Response(array('ok' => true, 'message' => "You're subscribed! Check your inbox to confirm."), 200);
        }
        $site = wp_specialchars_decode(get_bloginfo('name') ?: 'WPCG', ENT_QUOTES);
        $body = "Newsletter sign-up through the website assistant.\n\nEmail: $email\nFirst name: " . ($first ?: '—')
            . "\n\nThe visitor ticked consent to receive the newsletter. Add them to the newsletter list.\nSent " . gmdate('Y-m-d H:i') . ' UTC from ' . home_url('/');
        if (!wp_mail(self::recipient(), "[$site website assistant] Newsletter sign-up — $email", $body, array('Reply-To: <' . $email . '>'))) {
            return self::fail('The website could not send email just now. Please try the Newsletters page.', 502);
        }
        $done();
        return new WP_REST_Response(array('ok' => true, 'message' => "Thanks! You'll be added to the WPCG newsletter."), 200);
    }
}
