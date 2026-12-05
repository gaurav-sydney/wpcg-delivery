<?php
/**
 * Lead and booking forms from the assistant (agent-widget lead_form / booking_form): one email to the group.
 *
 * POST /wp-json/fx-agentic-wpcg/v1/lead
 * The visitor must tick consent in the form; nothing is stored in the database, the details go out in one email.
 * Recipient: option fx_agentic_wpcg_lead_to (set per site with wp-cli; never in the repo), else the site admin email.
 * Protection: consent required, a honeypot field, length limits, a valid email, and at most 5 sends per hour per
 * visitor IP (hashed) and 50 per day for the site.
 */

if (!defined('ABSPATH')) {
    exit;
}

class FX_Agentic_WPCG_Leads
{
    const ROUTE_NS = 'fx-agentic-wpcg/v1';
    const OPTION_TO = 'fx_agentic_wpcg_lead_to';
    const PURPOSES = array(
        'volunteer' => 'Volunteer interest', 'enquiry' => 'Enquiry', 'join' => 'Joining enquiry',
        'partner' => 'Partnership enquiry', 'feedback' => 'Feedback', 'booking' => 'Booking request',
        'class' => 'Class enquiry', 'venue' => 'Venue enquiry', 'session' => 'Session booking',
    );
    const PER_IP_HOUR = 5;
    const PER_SITE_DAY = 50;

    public static function init()
    {
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    public static function url()
    {
        return rest_url(self::ROUTE_NS . '/lead');
    }

    public static function routes()
    {
        register_rest_route(self::ROUTE_NS, '/lead', array(
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'submit'),
        ));
    }

    private static function field($params, $name, $max)
    {
        $value = isset($params[$name]) && is_scalar($params[$name]) ? (string) $params[$name] : '';
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value));
        return mb_substr($value, 0, $max);
    }

    private static function fail($message, $status = 400)
    {
        return new WP_REST_Response(array('ok' => false, 'message' => $message), $status);
    }

    public static function submit(WP_REST_Request $request)
    {
        $p = $request->get_json_params();
        if (!is_array($p)) {
            return self::fail('Send the form as JSON.');
        }
        // A filled honeypot is a bot: answer as if sent, send nothing.
        if (self::field($p, 'website', 200) !== '') {
            return new WP_REST_Response(array('ok' => true, 'message' => 'Thanks! Your message has been sent.'), 200);
        }
        if (empty($p['consent']) || $p['consent'] !== true) {
            return self::fail('Please agree to send your details first.');
        }
        $purpose = self::field($p, 'purpose', 20);
        if (!isset(self::PURPOSES[$purpose])) {
            return self::fail('Unknown form.');
        }
        $name = sanitize_text_field(self::field($p, 'name', 100));
        $email = sanitize_email(self::field($p, 'email', 150));
        $phone = sanitize_text_field(self::field($p, 'phone', 30));
        $preferred = sanitize_text_field(self::field($p, 'preferred', 80));
        $message = sanitize_textarea_field(self::field($p, 'message', 2000));
        if ($name === '' || $message === '') {
            return self::fail('Please add your name and a message.');
        }
        if (!is_email($email)) {
            return self::fail('Please check your email address.');
        }

        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $ip_key = 'fx_wpcg_lead_' . substr(hash_hmac('sha256', $ip, wp_salt('nonce')), 0, 20);
        $day_key = 'fx_wpcg_lead_day_' . gmdate('Ymd');
        $ip_count = (int) get_transient($ip_key);
        $day_count = (int) get_transient($day_key);
        if ($ip_count >= self::PER_IP_HOUR || $day_count >= self::PER_SITE_DAY) {
            return self::fail('Too many messages right now. Please use the Contact page or try again later.', 429);
        }

        $to = get_option(self::OPTION_TO);
        $to = is_email($to) ? $to : get_option('admin_email');
        $label = self::PURPOSES[$purpose];
        $site = wp_specialchars_decode(get_bloginfo('name') ?: 'WPCG', ENT_QUOTES);
        $subject = sprintf('[%s website assistant] %s from %s', $site, $label, $name);
        $body = implode("\n", array_filter(array(
            $label . ' sent through the website assistant.',
            '',
            'Name: ' . $name,
            'Email: ' . $email,
            $phone !== '' ? 'Phone: ' . $phone : null,
            $preferred !== '' ? 'Preferred date and time: ' . $preferred : null,
            '',
            'Message:',
            $message,
            '',
            'The visitor agreed to send these details so the group can reply. Reply to this email to answer them.',
            'Sent ' . gmdate('Y-m-d H:i') . ' UTC from ' . home_url('/'),
        ), static function ($line) { return $line !== null; }));
        $headers = array('Reply-To: ' . $name . ' <' . $email . '>');
        $sent = wp_mail($to, $subject, $body, $headers);
        if (!$sent) {
            return self::fail('The website could not send email just now. Please use the Contact page.', 502);
        }
        set_transient($ip_key, $ip_count + 1, HOUR_IN_SECONDS);
        set_transient($day_key, $day_count + 1, DAY_IN_SECONDS);
        return new WP_REST_Response(array(
            'ok' => true,
            'message' => 'Thanks, ' . $name . '! Your message has been sent to the group. Someone will reply to ' . $email . '.',
        ), 200);
    }
}
