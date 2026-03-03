<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'RankLite_Analytics_Output' ) ) :

class RankLite_Analytics_Output {

    /** Guard to avoid double banner rendering */
    private static $banner_printed = false;

    /**
     * Initialize analytics output hooks.
     */
    public static function init() {
        // Frontend only hooks
        add_action( 'wp_head',   [ __CLASS__, 'output_verifications' ], 1 );
        add_action( 'wp_head',   [ __CLASS__, 'output_consent_bootstrap' ], 2 );
        add_action( 'wp_head',   [ __CLASS__, 'output_ga4' ], 5 );
        add_action( 'wp_head',   [ __CLASS__, 'output_gtm_head' ], 6 );

        // Enqueue banner assets on the front end
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_consent_assets' ] );

        // Banner markup → footer, very late
        add_action( 'wp_footer', [ __CLASS__, 'maybe_output_consent_banner' ], 5 );

        // GTM noscript iframe at footer start
        add_action( 'wp_footer', [ __CLASS__, 'output_gtm_body' ], 0 );

        // Mark our scripts with HTML comments
        add_filter( 'script_loader_tag', [ __CLASS__, 'prepend_ranklite_comment' ], 10, 3 );
    }

    /**
     * Conditionally print the consent banner markup.
     */
    public static function maybe_output_consent_banner() {
        if ( self::$banner_printed ) {
            return;
        }
        if ( is_admin() ) {
            return;
        }

                $o  = (array) get_option( 'ranklite_options', [] );
        $cb = isset( $o['analytics']['consent_banner'] ) && is_array( $o['analytics']['consent_banner'] )
            ? $o['analytics']['consent_banner']
            : [];
        $cm = isset( $o['analytics']['consent_mode'] ) && is_array( $o['analytics']['consent_mode'] )
            ? $o['analytics']['consent_mode']
            : [];


        if ( empty( $cb['enabled'] ) || empty( $cm['enabled'] ) ) {
            return;
        }

        self::$banner_printed = true;
        self::output_consent_banner();
    }

    /**
     * Site verification meta tags.
     */
    public static function output_verifications() {
        if ( is_admin() ) {
            return;
        }

                $o = (array) get_option( 'ranklite_options', [] );
        $a = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];


        $pairs = [];
        if ( ! empty( $a['gsc_verification'] ) ) {
            $pairs[] = [
                'name'    => 'google-site-verification',
                'content' => $a['gsc_verification'],
            ];
        }
        if ( ! empty( $a['bing_verification'] ) ) {
            $pairs[] = [
                'name'    => 'msvalidate.01',
                'content' => $a['bing_verification'],
            ];
        }
        if ( ! empty( $a['pinterest_verification'] ) ) {
            $pairs[] = [
                'name'    => 'p:domain_verify',
                'content' => $a['pinterest_verification'],
            ];
        }
        if ( ! empty( $a['facebook_domain_verification'] ) ) {
            $pairs[] = [
                'name'    => 'facebook-domain-verification',
                'content' => $a['facebook_domain_verification'],
            ];
        }

                if ( empty( $pairs ) ) {
            return;
        }


        echo "\n<!-- RankLite: Site Verification -->\n";
        foreach ( $pairs as $p ) {
            echo '<meta name="' . esc_attr( $p['name'] ) . '" content="' . esc_attr( $p['content'] ) . "\">\n";
        }
    }

    /**
     * Consent Mode v2 default signal (via wp_enqueue_script/wp_add_inline_script).
     */
    public static function output_consent_bootstrap() {
        if ( is_admin() ) {
            return;
        }

                $o  = (array) get_option( 'ranklite_options', [] );
        $cm = isset( $o['analytics']['consent_mode'] ) && is_array( $o['analytics']['consent_mode'] )
            ? $o['analytics']['consent_mode']
            : [];

        if ( empty( $cm['enabled'] ) ) {
            return;
        }

        $preset = isset( $cm['preset'] ) ? (string) $cm['preset'] : 'deny_ads';
        if ( ! in_array( $preset, [ 'deny_all', 'deny_ads' ], true ) ) {
            $preset = 'deny_ads';
        }

        $defaults = [
            'ad_storage'         => 'denied',
            'ad_user_data'       => 'denied',
            'ad_personalization' => 'denied',
            'analytics_storage'  => ( 'deny_all' === $preset ? 'denied' : 'granted' ),
        ];

        $handle = 'ranklite-consent-bootstrap';

        if ( ! wp_script_is( $handle, 'enqueued' ) ) {
            $ver = defined( 'RANKLITE_VERSION' )
                ? RANKLITE_VERSION
                : ( defined( 'WP_DEBUG' ) && WP_DEBUG ? (string) time() : '1.0.0' );

            wp_register_script( $handle, '', [], $ver, false );

            $inline = ''
                . "window.dataLayer = window.dataLayer || [];\n"
                . "function gtag(){ dataLayer.push(arguments); }\n"
                . 'gtag("consent","default",' . wp_json_encode( $defaults ) . ');';

            wp_add_inline_script( $handle, $inline, 'after' );
            wp_enqueue_script( $handle );
        }
    }

    /**
     * GA4 tag via enqueue + inline snippet.
     */
    public static function output_ga4() {
        if ( is_admin() ) {
            return;
        }

                $o   = (array) get_option( 'ranklite_options', [] );
        $a   = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];

        $ga4 = isset( $a['ga4_id'] ) ? trim( (string) $a['ga4_id'] ) : '';

        if ( ! $ga4 ) {
            return;
        }

        $anon       = ! empty( $a['ga4_anonymize_ip'] );
        $ga4_handle = 'ranklite-ga4';

        if ( ! wp_script_is( $ga4_handle, 'enqueued' ) ) {
            $src = sprintf(
                'https://www.googletagmanager.com/gtag/js?id=%s',
                rawurlencode( (string) $ga4 )
            );

            $ver = defined( 'RANKLITE_VERSION' )
                ? RANKLITE_VERSION
                : ( defined( 'WP_DEBUG' ) && WP_DEBUG ? (string) time() : '1.0.0' );

            wp_enqueue_script( $ga4_handle, $src, [], $ver, false );

            $id_safe = esc_js( $ga4 );

            $inline  = "window.dataLayer = window.dataLayer || [];\n";
            $inline .= "function gtag(){ dataLayer.push(arguments); }\n";
            $inline .= "gtag('js', new Date());\n";
            $inline .= "gtag('config', '" . $id_safe . "', {\n";
            if ( $anon ) {
                $inline .= "  'anonymize_ip': true,\n";
            }
            $inline .= "  'page_path': window.location.pathname + window.location.search\n";
            $inline .= "});";

            wp_add_inline_script( $ga4_handle, $inline, 'after' );
        }
    }

    /**
     * GTM head loader via enqueue + inline snippet.
     */
    public static function output_gtm_head() {
        if ( is_admin() ) {
            return;
        }

                $o   = (array) get_option( 'ranklite_options', [] );
        $a   = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];

        $gtm = isset( $a['gtm_id'] ) ? trim( (string) $a['gtm_id'] ) : '';

        if ( ! $gtm ) {
            return;
        }

        $gtm_handle = 'ranklite-gtm-head';

        if ( ! wp_script_is( $gtm_handle, 'enqueued' ) ) {
            $ver = defined( 'RANKLITE_VERSION' )
                ? RANKLITE_VERSION
                : ( defined( 'WP_DEBUG' ) && WP_DEBUG ? (string) time() : '1.0.0' );

            wp_register_script( $gtm_handle, '', [], $ver, false );

            $inline  = "(function(w,d,s,l,i){\n";
            $inline .= "  w[l]=w[l]||[];\n";
            $inline .= "  w[l].push({'gtm.start': new Date().getTime(), event:'gtm.js'});\n";
            $inline .= "  var f=d.getElementsByTagName(s)[0], j=d.createElement(s), dl=l!='dataLayer'?'&l='+l:'';\n";
            $inline .= "  j.async=true;\n";
            $inline .= "  j.src='https://www.googletagmanager.com/gtm.js?id=' + i + dl;\n";
            $inline .= "  f.parentNode.insertBefore(j,f);\n";
            $inline .= "})(window,document,'script','dataLayer','" . esc_js( $gtm ) . "');";

            wp_add_inline_script( $gtm_handle, $inline, 'after' );
            wp_enqueue_script( $gtm_handle );
        }
    }

    /**
     * Prepend HTML comments right above our script tags.
     */
    public static function prepend_ranklite_comment( $tag, $handle, $src ) {
        switch ( $handle ) {
            case 'ranklite-consent-bootstrap':
                return "\n<!-- RankLite: Consent Mode v2 bootstrap -->\n" . $tag;
            case 'ranklite-ga4':
                return "\n<!-- RankLite: GA4 -->\n" . $tag;
            case 'ranklite-gtm-head':
                return "\n<!-- RankLite: GTM -->\n" . $tag;
            case 'ranklite-consent-banner':
                return "\n<!-- RankLite: Consent banner -->\n" . $tag;
            default:
                return $tag;
        }
    }

    /**
     * Output Google Tag Manager container (noscript iframe).
     */
    public static function output_gtm_body() {
        if ( is_admin() ) {
            return;
        }

                $o   = (array) get_option( 'ranklite_options', [] );
        $a   = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];

        $gtm = isset( $a['gtm_id'] ) ? trim( (string) $a['gtm_id'] ) : '';

        if ( ! $gtm ) {
            return;
        }

        echo "\n<!-- RankLite: GTM (noscript) -->\n";
        echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id='
            . esc_attr( $gtm )
            . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
    }

    /**
     * Enqueue CSS/JS for the consent banner using wp_enqueue_* APIs.
     */
    public static function enqueue_consent_assets() {
        if ( is_admin() ) {
            return;
        }

                $o  = (array) get_option( 'ranklite_options', [] );
        $a  = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];

        $cb = isset( $a['consent_banner'] ) && is_array( $a['consent_banner'] )
            ? $a['consent_banner']
            : [];
        $cm = isset( $a['consent_mode'] ) && is_array( $a['consent_mode'] )
            ? $a['consent_mode']
            : [];

        if ( empty( $cb['enabled'] ) || empty( $cm['enabled'] ) ) {
            return;
        }


        $ver = defined( 'RANKLITE_VERSION' )
            ? RANKLITE_VERSION
            : ( defined( 'WP_DEBUG' ) && WP_DEBUG ? (string) time() : '1.0.0' );

        // --- CSS via wp_add_inline_style() ---
        $style_handle = 'ranklite-consent-banner';

        if ( ! wp_style_is( $style_handle, 'enqueued' ) ) {
            wp_register_style( $style_handle, false, [], $ver );

            $css = '
.ranklite-consent{
  font-family: inherit;
  font-size: 13px;
  position: fixed;
  right: 16px;
  bottom: 16px;
  left: auto;
  z-index: 99999;
  background: #111;
  color: #fff;
  padding: 10px 12px;
  border-radius: 10px;
  box-shadow: 0 10px 30px rgba(0,0,0,.28);
  display: flex;
  gap: 10px;
  align-items: center;
  max-width: 420px;
  line-height: 1.45;
}
.ranklite-consent p {
  margin: 0;
}
.ranklite-consent .actions {
  margin-left: auto;
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}
.ranklite-consent button {
  font: inherit;
  font-size: 12.5px;
  line-height: 1.2;
  background: #fff;
  color: #111;
  border: 0;
  padding: 6px 10px;
  border-radius: 6px;
  cursor: pointer;
  transition: transform .04s ease, opacity .15s ease, background-color .15s ease, color .15s ease;
}
.ranklite-consent button:hover {
  transform: translateY(-1px);
}
.ranklite-consent button:active {
  transform: translateY(0);
}
.ranklite-consent .ghost {
  background: transparent;
  color: #fff;
  border: 1px solid rgba(255,255,255,.45);
  padding: 5px 9px;
  border-radius: 6px;
}
.ranklite-consent .ghost:hover {
  border-color: rgba(255,255,255,.7);
}
@media (max-width:600px){
  .ranklite-consent{
    left: 12px;
    right: 12px;
    bottom: 12px;
    max-width: none;
  }
  .ranklite-consent .actions{
    width: 100%;
    justify-content: flex-end;
  }
}
';


            wp_add_inline_style( $style_handle, $css );
            wp_enqueue_style( $style_handle );
        }

        // --- JS via wp_add_inline_script() ---
        $script_handle = 'ranklite-consent-banner';

        if ( ! wp_script_is( $script_handle, 'enqueued' ) ) {
            wp_register_script( $script_handle, '', [], $ver, true );

            $force = ! empty( $cb['force_show'] );

            $settings = [
                'force'       => (bool) $force,
                'manageAlert' => __( 'A detailed preferences panel can be added in RankLite Pro.', 'ranklite' ),
            ];

            wp_localize_script( $script_handle, 'RankLiteConsentSettings', $settings );

            $js = "(function(){
  var box = document.getElementById('rankliteConsent');
  if (!box) return;

  window.RankLiteConsent = {
    open: function(){
      try {
        localStorage.removeItem('ranklite_consent_choice');
        location.reload();
      } catch(e){}
    }
  };

  var k = 'ranklite_consent_choice';
  var force = !!(window.RankLiteConsentSettings && RankLiteConsentSettings.force);

  try {
    if (!force && localStorage.getItem(k)) {
      box.remove();
      return;
    }
  } catch(e){}

  function gtag(){
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push(arguments);
  }

  function acceptAll(){
    gtag('consent','update',{
      ad_storage: 'granted',
      ad_user_data: 'granted',
      ad_personalization: 'granted',
      analytics_storage: 'granted'
    });
    try { localStorage.setItem(k, 'accepted'); } catch(e){}
    box.remove();
  }

  function rejectAll(){
    gtag('consent','update',{
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied'
    });
    try { localStorage.setItem(k, 'rejected'); } catch(e){}
    box.remove();
  }

  var btnAccept = document.getElementById('rankliteConsentAccept');
  var btnReject = document.getElementById('rankliteConsentReject');
  var btnManage = document.getElementById('rankliteConsentManage');

  if (btnAccept) btnAccept.addEventListener('click', acceptAll);
  if (btnReject) btnReject.addEventListener('click', rejectAll);
  if (btnManage) btnManage.addEventListener('click', function(){
  
  if (window.RankLiteConsent && typeof window.RankLiteConsent.open === 'function') {
    window.RankLiteConsent.open();
    return;
  }
  if (window.RankLiteConsentSettings && RankLiteConsentSettings.manageAlert) {
    alert(RankLiteConsentSettings.manageAlert);
  }
});
})();";


            wp_add_inline_script( $script_handle, $js, 'after' );
            wp_enqueue_script( $script_handle );
        }
    }

    /**
     * Lightweight consent banner HTML markup (no inline <style>/<script>).
     */
        public static function output_consent_banner() {
        $o  = (array) get_option( 'ranklite_options', [] );
        $a  = isset( $o['analytics'] ) && is_array( $o['analytics'] ) ? $o['analytics'] : [];
        $cb = isset( $a['consent_banner'] ) && is_array( $a['consent_banner'] )
            ? $a['consent_banner']
            : [];

        $msg = $cb['message']      ?? __( 'We use cookies to improve your experience.', 'ranklite' );
        $acc = $cb['accept_label'] ?? __( 'Accept', 'ranklite' );
        $rej = $cb['reject_label'] ?? __( 'Reject', 'ranklite' );
        $man = $cb['manage_label'] ?? __( 'Manage cookies', 'ranklite' );


        ?>
        <div class="ranklite-consent" id="rankliteConsent" role="dialog" aria-live="polite">
            <p><?php echo wp_kses_post( $msg ); ?></p>
            <div class="actions">
                <button type="button" id="rankliteConsentAccept"><?php echo esc_html( $acc ); ?></button>
                <button type="button" class="ghost" id="rankliteConsentReject"><?php echo esc_html( $rej ); ?></button>
                <button type="button" class="ghost" id="rankliteConsentManage"><?php echo esc_html( $man ); ?></button>
            </div>
        </div>
        <?php
    }

}

endif;
