<?php
/**
 * Mounts the WPCG Assistant launcher on public pages and tells it where the search index lives.
 *
 * Default: the front page only, as on WPSC (R4 widens it). Filter: fx_agentic_wpcg_should_mount.
 * The page keeps working if the assistant fails to load: nothing here changes page content.
 */

if (!defined('ABSPATH')) {
    exit;
}

class FX_Agentic_WPCG_Mount
{
    public static function init()
    {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'));
        add_action('wp_footer', array(__CLASS__, 'render'), 50);
    }

    public static function should_mount()
    {
        if (is_admin() || is_feed() || is_embed() || wp_doing_ajax() || isset($_GET['fx_index'])) {
            return false;
        }
        return (bool) apply_filters('fx_agentic_wpcg_should_mount', is_front_page());
    }

    public static function asset_url($path)
    {
        return FX_AGENTIC_WPCG_URL . 'assistant/' . ltrim($path, '/');
    }

    public static function enqueue()
    {
        if (!self::should_mount()) {
            return;
        }
        wp_enqueue_style('fx-agentic-wpcg', self::asset_url('assistant.css'), array(), FX_AGENTIC_WPCG_VERSION);
        if (self::mode() === 'experimental') {
            wp_enqueue_style('fx-agentic-wpcg-components', self::asset_url('components/components.css'), array('fx-agentic-wpcg'), FX_AGENTIC_WPCG_VERSION);
        }
    }

    public static function render()
    {
        if (!self::should_mount()) {
            return;
        }
        $config = array(
            'contentUrl' => add_query_arg('v', self::index_version(), FX_Agentic_WPCG_Index::file_url()),
            'version' => FX_AGENTIC_WPCG_VERSION,
            'mode' => self::mode(),
            'today' => wp_date('Y-m-d'),
            'leadUrl' => FX_Agentic_WPCG_Leads::url(),
            'formUrl' => rest_url('fx-agentic-wpcg/v1/form/'),
            'subscribeUrl' => rest_url('fx-agentic-wpcg/v1/subscribe'),
            'forms' => self::mode() === 'standard' ? (object) array() : FX_Agentic_WPCG_Forms::public_definitions(),
            'components' => array('event_card', 'listing_card', 'plan_options', 'subscribe_form', 'intake_form', 'lead_form'),
        );
        // Versioned so the CDN's image variants never serve an old logo after an update.
        $logo = esc_url(add_query_arg('v', FX_AGENTIC_WPCG_VERSION, self::asset_url('assistant-logo.png')));
        ?>
<section id="assistant" class="assistant assistant-widget" aria-labelledby="assistant-heading">
  <button type="button" class="assistant-launcher" id="assistant-launcher" aria-expanded="false" aria-controls="assistant-panel"><img class="assistant-launcher-logo" src="<?php echo $logo; ?>" alt=""><span>Ask WPCG</span></button>
  <div class="assistant-panel" id="assistant-panel" hidden>
    <header class="assistant-panel-header"><div class="assistant-brand"><img class="assistant-brand-logo" src="<?php echo $logo; ?>" alt=""><div><h2 id="assistant-heading">WPCG Assistant</h2><p>Wentworth Point Community Group</p></div></div><div class="assistant-header-actions"><button type="button" id="assistant-settings" aria-expanded="false" aria-controls="assistant-drawer" aria-label="Open AI setup">&#9881;</button><button type="button" class="assistant-close" id="assistant-close" aria-label="Close assistant">&times;</button></div></header>
    <div class="assistant-conversation">
      <div class="assistant-welcome"><span class="assistant-eyebrow">WPCG Assistant</span><h3>How can we help?</h3><p>Ask about local events, businesses and services, partner offers and community news. Answers come straight from this website, with a link to the page. No sign-in or AI key needed.</p></div>
      <p id="assistant-status" class="assistant-inline-notice" role="status">Starting the assistant…</p>
      <div class="assistant-starters" aria-label="Starter questions"><button type="button" data-starter="What events are on?">What events are on?</button><button type="button" data-starter="Find a local painter">Find a local painter</button><button type="button" data-starter="What partner offers are there?">What partner offers are there?</button></div>
      <div id="agent-app"><div data-ns-slot="header" hidden></div><div class="assistant-drawer" id="assistant-drawer" hidden><div><strong>Optional: AI model</strong><p>The assistant works without this. Add your own AI provider key for conversational answers; it stays in this browser and is only used with the provider you choose.</p></div><button type="button" id="assistant-drawer-close">Done</button><div data-ns-slot="settings"></div></div><div class="assistant-panels"><div data-ns-slot="chat"></div><div data-ns-slot="agents" hidden></div></div></div>
    </div>
  </div>
</section>
<script>window.FX_AGENTIC_WPCG = <?php echo wp_json_encode($config, JSON_UNESCAPED_SLASHES); ?>;</script>
<script type="module" src="<?php echo esc_url(add_query_arg('v', FX_AGENTIC_WPCG_VERSION, self::asset_url('site.js'))); ?>"></script>
        <?php
    }

    /**
     * Per-site mode (agent-widget D4), option fx_agentic_wpcg_mode:
     *   standard      a visitor's AI key goes to the runtime (text answers), as before 0.2.0 (default)
     *   experimental  a visitor's AI key gets one grounded model call with typed cards and forms (staging trial)
     *   retrieval     never call a model; website answers with cards by rule
     */
    public static function mode()
    {
        $mode = get_option('fx_agentic_wpcg_mode', 'standard');
        return in_array($mode, array('standard', 'experimental', 'retrieval'), true) ? $mode : 'standard';
    }

    /** Changes whenever the index is rebuilt, so browsers fetch the new one. */
    private static function index_version()
    {
        $last = get_option(FX_Agentic_WPCG_Index::OPTION_LAST);
        return is_array($last) && !empty($last['built_at']) ? rawurlencode($last['built_at']) : FX_AGENTIC_WPCG_VERSION;
    }
}
