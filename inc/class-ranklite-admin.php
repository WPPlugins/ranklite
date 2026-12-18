<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Main RankLite admin UI controller.
 *
 * Handles:
 * - Settings registration + sanitization
 * - Admin pages (Dashboard, General, Sitemaps, Schema, Analytics, Tools, Help, About/PRO)
 * - Admin navigation header and assets
 * - Sitemaps health notices
 *
 * @since 1.0.0
 */
class RankLite_Admin {
  
  
    /**
     * Register settings, sections, fields and enqueue hooks.
     */
    public static function init(){
        // Register main option with sanitizer
        register_setting( 'ranklite', 'ranklite_options', [ __CLASS__, 'sanitize_options' ] );

        // GENERAL
        add_settings_section( 'ranklite_search_appearance', __( 'Search Appearance', 'ranklite' ), '__return_false', 'ranklite_general' );
        add_settings_field( 'ranklite_home', __( 'Homepage Title & Description', 'ranklite' ), [ __CLASS__, 'field_home' ], 'ranklite_general', 'ranklite_search_appearance' );
        add_settings_field( 'ranklite_templates', __( 'Title Templates', 'ranklite' ), [ __CLASS__, 'field_templates' ], 'ranklite_general', 'ranklite_search_appearance' );
      

        add_settings_section( 'ranklite_indexing', __( 'Indexing Rules', 'ranklite' ), '__return_false', 'ranklite_general' );
        add_settings_field( 'ranklite_indexing_rules', __( 'Archives & Special Pages', 'ranklite' ), [ __CLASS__, 'field_indexing' ], 'ranklite_general', 'ranklite_indexing' );

        // SITEMAPS
        add_settings_section( 'ranklite_sitemaps', __( 'XML Sitemaps', 'ranklite' ), '__return_false', 'ranklite_sitemaps' );
        add_settings_field( 'ranklite_sitemaps_field', __( 'Sitemap Settings', 'ranklite' ), [ __CLASS__, 'field_sitemaps' ], 'ranklite_sitemaps', 'ranklite_sitemaps' );

        // SCHEMA
        add_settings_section( 'ranklite_schema', __( 'Schema (JSON-LD)', 'ranklite' ), '__return_false', 'ranklite_schema' );
        add_settings_field( 'ranklite_schema_field', __( 'Schema Settings', 'ranklite' ), [ __CLASS__, 'field_schema' ], 'ranklite_schema', 'ranklite_schema' );

     
        // ANALYTICS
        add_settings_section( 'ranklite_analytics', __( 'Analytics & Consoles', 'ranklite' ), '__return_false', 'ranklite_analytics' );
        add_settings_field( 'ranklite_analytics_field', __( 'Connections', 'ranklite' ), [ __CLASS__, 'field_analytics' ], 'ranklite_analytics', 'ranklite_analytics' );

        // TOOLS
        add_settings_section( 'ranklite_tools', __( 'Tools', 'ranklite' ), '__return_false', 'ranklite_tools' );
        add_settings_field( 'ranklite_robots', __( 'robots.txt (virtual)', 'ranklite' ), [ __CLASS__, 'field_robots' ], 'ranklite_tools', 'ranklite_tools' );
        
     	

        // Assets for our admin screens
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
    }

    /**
     * Creates WP Admin menu & submenus.
     */
    public static function menu(){
        add_menu_page(
            'RankLite',
            'RankLite',
            'manage_options',
            'ranklite-dashboard',
            [ __CLASS__, 'render_dashboard' ],
            'dashicons-chart-line',
            58
        );

        add_submenu_page( 'ranklite-dashboard', __( 'Dashboard','ranklite' ), __( 'Dashboard','ranklite' ), 'manage_options', 'ranklite-dashboard', [ __CLASS__, 'render_dashboard' ] );
        add_submenu_page( 'ranklite-dashboard', __( 'General Settings','ranklite' ), __( 'General','ranklite' ), 'manage_options', 'ranklite-general', [ __CLASS__, 'render_general' ] );
        add_submenu_page( 'ranklite-dashboard', __( 'Sitemaps','ranklite' ), __( 'Sitemaps','ranklite' ), 'manage_options', 'ranklite-sitemaps', [ __CLASS__, 'render_sitemaps' ] );
        add_submenu_page( 'ranklite-dashboard', __( 'Analytics & Consoles','ranklite' ), __( 'Analytics & Consoles','ranklite' ), 'manage_options', 'ranklite-analytics', [ __CLASS__, 'render_analytics' ] );
        add_submenu_page( 'ranklite-dashboard', __( 'Tools','ranklite' ), __( 'Tools','ranklite' ), 'manage_options', 'ranklite-tools', [ __CLASS__, 'render_tools' ] );
        add_submenu_page( 'ranklite-dashboard', __( 'Help','ranklite' ), __( 'Help','ranklite' ), 'manage_options', 'ranklite-help', [ __CLASS__, 'render_help' ] );

        // About/Support page (always)
        add_submenu_page(
            'ranklite-dashboard',
            __( 'About & Support', 'ranklite' ),
            __( 'About & Support', 'ranklite' ),
            'manage_options',
            'ranklite-about',
            [ __CLASS__, 'render_about' ]
        );

        // PRO upsell is shown only for the free build
        if ( ! defined('RANKLITE_PRO') || ! RANKLITE_PRO ) {
            add_submenu_page(
  'ranklite-dashboard',
  __( 'PRO', 'ranklite' ),
  __( 'PRO ★', 'ranklite' ),
  'manage_options',
  'ranklite-pro',
  [ __CLASS__, 'render_pro' ]
);
        }
      
      


        // Separate Schema tab (quick access)
        add_submenu_page(
            'ranklite-dashboard',
            __( 'Schema', 'ranklite' ),
            __( 'Schema', 'ranklite' ),
            'manage_options',
            'ranklite-schema',
            [ __CLASS__, 'render_schema' ]
        );
    }

    /**
     * Sanitize and merge options from all settings pages.
     *
     * @param array $input Partial tree from settings form postbacks.
     * @return array Clean, merged options.
     */
    public static function sanitize_options( $input ){
        if ( ! is_array( $input ) ) { $input = array(); }

        // Start from defaults → existing option to preserve fields from other pages
        $defs  = ranklite_default_options();
        $old   = get_option( 'ranklite_options', array() );
        if ( ! is_array( $old ) ) $old = array();
        $clean = ranklite_array_deep_merge( $defs, $old );

        // SOCIAL
        if ( isset( $input['social'] ) && is_array( $input['social'] ) ) {
            $in = $input['social'];
            $clean['social']['og_enabled']      = empty($in['og_enabled']) ? 0 : 1;
            $clean['social']['twitter_enabled'] = empty($in['twitter_enabled']) ? 0 : 1;
            $tc = isset($in['twitter_card']) ? strtolower((string) $in['twitter_card']) : 'summary_large_image';
$clean['social']['twitter_card'] = in_array($tc, ['summary','summary_large_image'], true) ? $tc : 'summary_large_image';

          
          // NEW: defaults + fallback image
    $clean['social']['default_title'] = isset($in['default_title']) ? trim(sanitize_text_field($in['default_title'])) : '';
	$clean['social']['default_desc']  = isset($in['default_desc'])  ? trim(wp_kses_post($in['default_desc'])) : '';

    $id = isset( $in['fallback_image_id'] ) ? (int) $in['fallback_image_id'] : 0;
if ( $id > 0 && 0 === strpos( (string) get_post_mime_type( $id ), 'image/' ) ) {
    $clean['social']['fallback_image_id'] = $id;
} else {
    $clean['social']['fallback_image_id'] = 0;
}

        }

        // INDEXING
        if ( isset( $input['indexing_rules'] ) && is_array( $input['indexing_rules'] ) ) {
            $in = $input['indexing_rules'];
            foreach ( $defs['indexing_rules'] as $k => $defv ){
                $clean['indexing_rules'][$k] = empty($in[$k]) ? 0 : 1;
            }
        }

		// TITLE TEMPLATES
	if ( isset( $input['templates'] ) && is_array( $input['templates'] ) ) {
    $tpl_in = $input['templates'];

    foreach ( array( 'post', 'page', 'home' ) as $ctx ) {
        if ( isset( $tpl_in[ $ctx ]['title'] ) ) {
            $clean['templates'][ $ctx ]['title'] = sanitize_text_field( $tpl_in[ $ctx ]['title'] );
        }
    }
}


        // SITEMAPS
        if ( isset( $input['sitemaps'] ) && is_array( $input['sitemaps'] ) ) {
            $in = $input['sitemaps'];
            $clean['sitemaps']['enabled']        = empty($in['enabled']) ? 0 : 1;
            $clean['sitemaps']['use_core']       = empty($in['use_core']) ? 0 : 1;
            $clean['sitemaps']['include_images'] = empty($in['include_images']) ? 0 : 1;

            $clean['sitemaps']['simple'] = empty($in['simple']) ? 0 : 1;
            $lim = isset($in['simple_limit']) ? (int) $in['simple_limit'] : ($clean['sitemaps']['simple_limit'] ?? 200);
            $clean['sitemaps']['simple_limit'] = max(0, $lim);

            $inc = isset($in['include']) && is_array($in['include']) ? $in['include'] : array();
            $clean['sitemaps']['include'] = array(
                'post' => empty($inc['post']) ? 0 : 1,
                'page' => empty($inc['page']) ? 0 : 1,
              	'category' => empty($inc['category']) ? 0 : 1,
              	'post_tag' => empty($inc['post_tag']) ? 0 : 1,
            );

            // One-time legacy migration
            if ( isset($in['mode']) && $in['mode'] === 'rolling' ) {
                $clean['sitemaps']['simple'] = 1;
                if ( isset($in['rolling_limit']) ) {
                    $clean['sitemaps']['simple_limit'] = max(0, (int) $in['rolling_limit']);
                }
            }
            unset($clean['sitemaps']['mode'], $clean['sitemaps']['rolling_limit']);
        }

        // SCHEMA
        
if ( isset( $input['schema'] ) && is_array( $input['schema'] ) ) {
    $in = $input['schema'];

    $clean['schema']['enabled']      = empty( $in['enabled'] ) ? 0 : 1;
    $clean['schema']['website']      = empty( $in['website'] ) ? 0 : 1;
    $clean['schema']['breadcrumbs']  = empty( $in['breadcrumbs'] ) ? 0 : 1;
    $clean['schema']['article']      = empty( $in['article'] ) ? 0 : 1;

    $t = isset($in['org_type']) ? $in['org_type'] : 'Organization';
    $clean['schema']['org_type']     = in_array( $t, ['Organization','Person'], true ) ? $t : 'Organization';
    $clean['schema']['org_name']     = isset($in['org_name']) ? sanitize_text_field( $in['org_name'] ) : '';
 

    $id = isset($in['logo_id']) ? (int) $in['logo_id'] : 0;
    $clean['schema']['logo_id']      = ( $id > 0 && 0 === strpos( (string) get_post_mime_type( $id ), 'image/' ) ) ? $id : 0;

    $clean['schema']['search_enabled'] = empty( $in['search_enabled'] ) ? 0 : 1;
    $param = isset($in['search_param']) ? sanitize_key( $in['search_param'] ) : 's';
    $clean['schema']['search_param']   = $param ?: 's';

    // NEW: sameAs (URLs only)
    $sameas = isset($in['sameas']) && is_array($in['sameas']) ? $in['sameas'] : [];
    $sameas = array_map('trim', $sameas);
    $sameas = array_filter($sameas, function($u){
        return (bool) filter_var($u, FILTER_VALIDATE_URL);
    });
    $clean['schema']['sameas'] = array_values($sameas);
  
  	// Only RankLite schema toggle
  	$clean['schema']['exclusive']      = empty( $in['exclusive'] ) ? 0 : 1;
}




        // === ANALYTICS (tracking + verifications) ===
if ( isset($input['analytics']) && is_array($input['analytics']) ) {
    $in = $input['analytics'];

    // helper: accept raw token OR full <meta ... content="...">
    $extract_token = static function($raw) : string {
        $s = trim((string)$raw);
        if ($s === '') return '';
        if (stripos($s, '<meta') !== false) {
            if (preg_match('/content\s*=\s*([\'"])(.*?)\1/i', $s, $m)) {
                $s = $m[2];
            }
        }
        $s = wp_strip_all_tags($s);
        $s = preg_replace('/\s+/u',' ', $s);
        $s = trim($s);
        // allow common token chars (keep '=' too)
        $s = preg_replace('/[^A-Za-z0-9_\-.:\/=]/', '', $s);
        if (strlen($s) > 256) $s = substr($s, 0, 256);
        return $s;
    };

    // GA4 / GTM
    $ga4 = isset($in['ga4_id']) ? strtoupper(trim((string)$in['ga4_id'])) : ($clean['analytics']['ga4_id'] ?? '');
    // Be permissive but normalize common formats (G-XXXXXXXXXX)
    if ($ga4 !== '') $ga4 = preg_replace('/[^A-Z0-9\-]/', '', $ga4);
    $clean['analytics']['ga4_id'] = $ga4;

    $gtm = isset($in['gtm_id']) ? strtoupper(trim((string)$in['gtm_id'])) : ($clean['analytics']['gtm_id'] ?? '');
    if ($gtm !== '') $gtm = preg_replace('/[^A-Z0-9\-]/', '', $gtm); // e.g., GTM-XXXXX
    $clean['analytics']['gtm_id'] = $gtm;

    $clean['analytics']['ga4_anonymize_ip'] = empty($in['ga4_anonymize_ip']) ? 0 : 1;

    // Site verifications (accept token or full meta tag)
    $clean['analytics']['gsc_verification']             = isset($in['gsc_verification'])             ? $extract_token($in['gsc_verification'])             : '';
    $clean['analytics']['bing_verification']            = isset($in['bing_verification'])            ? $extract_token($in['bing_verification'])            : '';
    $clean['analytics']['pinterest_verification']       = isset($in['pinterest_verification'])       ? $extract_token($in['pinterest_verification'])       : '';
    $clean['analytics']['facebook_domain_verification'] = isset($in['facebook_domain_verification']) ? $extract_token($in['facebook_domain_verification']) : '';

    // Consent Mode v2
    if ( isset($in['consent_mode']) && is_array($in['consent_mode']) ) {
        $cm = $in['consent_mode'];
        $clean['analytics']['consent_mode']['enabled'] = empty($cm['enabled']) ? 0 : 1;
        $preset = isset($cm['preset']) ? (string)$cm['preset'] : ($clean['analytics']['consent_mode']['preset'] ?? 'deny_ads');
        $clean['analytics']['consent_mode']['preset'] =
            in_array($preset, ['deny_all','deny_ads'], true) ? $preset : 'deny_ads';
    } else {
        // If the subsection isn't posted at all, keep previous values already present in $clean
    }

    // Consent banner
    if ( isset($in['consent_banner']) && is_array($in['consent_banner']) ) {
        $cb = $in['consent_banner'];
        $clean['analytics']['consent_banner']['enabled']      = empty($cb['enabled']) ? 0 : 1;
        $clean['analytics']['consent_banner']['message']      = isset($cb['message']) ? wp_kses_post( $cb['message'] ) : '';
        $clean['analytics']['consent_banner']['accept_label'] = isset($cb['accept_label']) ? sanitize_text_field($cb['accept_label']) : 'Accept';
        $clean['analytics']['consent_banner']['reject_label'] = isset($cb['reject_label']) ? sanitize_text_field($cb['reject_label']) : 'Reject';
        $clean['analytics']['consent_banner']['manage_label'] = isset($cb['manage_label']) ? sanitize_text_field($cb['manage_label']) : 'Manage cookies';
    }
}

        // robots.txt
        if ( array_key_exists( 'robots_txt', $input ) ) {
            $clean['robots_txt'] = wp_kses_post( (string) $input['robots_txt'] );
        }

        // Homepage overrides
        if ( isset( $input['home_override'] ) && is_array( $input['home_override'] ) ) {
            $in = $input['home_override'];
            $clean['home_override']['title'] = isset($in['title']) ? sanitize_text_field( $in['title'] ) : '';
            $clean['home_override']['desc']  = isset($in['desc'])  ? ranklite_sanitize_desc( $in['desc'] ) : '';
        }
// Uninstall wipe flag (under main options tree)
if ( isset( $input['wipe_on_uninstall'] ) ) {
    $clean['wipe_on_uninstall'] = empty( $input['wipe_on_uninstall'] ) ? 0 : 1;
} else {
    // when checkbox is unchecked it won’t be posted
    $clean['wipe_on_uninstall'] = 0;
}

        return $clean;
    }

    /**
     * Admin header + primary navigation for all plugin screens.
     */
    public static function render_header( $active ) {
    $version = defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : '';
    echo '<div class="ranklite-header"><h1>RankLite</h1><span class="ranklite-badge">v' . esc_html( $version ) . '</span></div>';
    echo '<nav class="ranklite-nav">';

    $tabs = array(
        'ranklite-dashboard' => __( 'Dashboard', 'ranklite' ),
        'ranklite-general'   => __( 'General', 'ranklite' ),
        'ranklite-sitemaps'  => __( 'Sitemaps', 'ranklite' ),
        'ranklite-schema'    => __( 'Schema', 'ranklite' ),
        'ranklite-analytics' => __( 'Analytics & Consoles', 'ranklite' ),
        'ranklite-tools'     => __( 'Tools', 'ranklite' ),
        'ranklite-help'      => __( 'Help', 'ranklite' ),
        'ranklite-migration' => __( 'Migration', 'ranklite' ),
        'ranklite-about'     => __( 'About & Support', 'ranklite' ),
        'ranklite-bulk'      => __( 'Bulk Editor', 'ranklite' ),
        'ranklite-redirects' => __( 'Redirects', 'ranklite' ),
    );

    // Let Pro (or add-ons) inject additional tabs.
    $tabs = apply_filters( 'ranklite/admin/header_tabs', $tabs, $active );

    if ( ! defined( 'RANKLITE_PRO' ) || ! RANKLITE_PRO ) {
        $tabs['ranklite-pro'] = __( 'PRO ★', 'ranklite' );
    }

    foreach ( $tabs as $slug => $label ) {
        $class = ( $slug === $active ) ? 'is-active' : '';
        echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $label ) . '</a>';
    }

    echo '</nav>';
}


    /**
     * Enqueue plugin admin CSS (and media on schema page).
     */
    public static function enqueue( $hook ) {
    // Detect our own admin pages via ?page=ranklite-...
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

    $is_ranklite_page = ( $page && strpos( $page, 'ranklite-' ) === 0 );

    if ( $is_ranklite_page ) {
        // Main admin CSS + JS
        wp_enqueue_style(
            'ranklite-admin',
            RANKLITE_URL . 'assets/admin.css',
            array(),
            RANKLITE_VERSION
        );

        wp_enqueue_script(
            'ranklite-admin',
            RANKLITE_URL . 'assets/admin.js',
            array( 'jquery' ),
            RANKLITE_VERSION,
            true
        );

        // Localized strings for admin.js
        $l10n = array(
            'confirm_home_index_off'    => __( 'Turning OFF "Index homepage" can remove your homepage from search results. Continue?', 'ranklite' ),
            'confirm_search_index_on'   => __( 'Indexing "Search results pages" is usually not recommended. Continue?', 'ranklite' ),
            'confirm_notfound_index_on' => __( 'Indexing 404 pages is not recommended. Continue?', 'ranklite' ),
            'confirm_schema_disable'    => __( 'Disable all RankLite JSON-LD schema output?', 'ranklite' ),
            'confirm_logo_remove'       => __( 'Remove logo?', 'ranklite' ),
            'copied'                    => __( 'Copied!', 'ranklite' ),
            'label_remove'              => __( 'Remove', 'ranklite' ),
            'media_logo_title'          => __( 'Select a logo', 'ranklite' ),
            'media_logo_button'         => __( 'Use this logo', 'ranklite' ),
        );

        wp_localize_script( 'ranklite-admin', 'rankliteAdminL10n', $l10n );

        // Schema page needs Media Library
        if ( $page === 'ranklite-schema' ) {
            wp_enqueue_media();
        }
    }

    // Post editor assets (leave as you had them)
    if ( $hook === 'post.php' || $hook === 'post-new.php' ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && $screen->post_type !== 'product' ) {
            // enqueue editor-side assets here if needed
        }
    }
}


    /**
     * GENERAL page shell.
     */
    public static function render_general(){
        if ( ! current_user_can('manage_options') ) return;
        echo '<div class="wrap ranklite-wrap">';
        self::render_header('ranklite-general');
        echo '<form method="post" action="options.php" class="ranklite-card">';
        settings_fields( 'ranklite' );
        do_settings_sections( 'ranklite_general' );
        submit_button();
        echo '</form></div>';
    }

    /**
     * DASHBOARD overview (health, quick actions, content hints).
     */
    public static function render_dashboard(){
        if ( ! current_user_can('manage_options') ) return;

        $opts        = ranklite_get_options();
        $site_name   = get_bloginfo('name');
        $schema_on   = !empty($opts['schema']['enabled']);
        $sitemaps_on = !empty($opts['sitemaps']['enabled']);
        $use_core    = !empty($opts['sitemaps']['use_core']);
        $prettyPerm  = (bool) get_option('permalink_structure');
        global $wp_version;
        $theme = wp_get_theme();

        // Detect potential conflicts
        $conflicts = array();
        if ( defined('WPSEO_VERSION') ) $conflicts[] = 'Yoast SEO';
        if ( defined('RANK_MATH_VERSION') ) $conflicts[] = 'Rank Math';
        if ( defined('SEOPRESS_VERSION') )  $conflicts[] = 'SEOPress';
        if ( defined('AIOSEO_VERSION') )    $conflicts[] = 'AIOSEO';

        // Check sitemap reachability
        $pretty_url  = home_url('/sitemap.xml');
        $fallback_url= add_query_arg( 'ranklite_sitemap', 'index', home_url('/') );
        $core_url    = home_url('/wp-sitemap.xml');
        $check_url   = $use_core ? $core_url : $pretty_url;
        $resp        = wp_remote_head( $check_url, array('timeout'=>3) );
        $code        = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
        $sitemap_ok  = ($code === 200);

        // Lightweight hygiene checks (counts only)
        $missing_title_count = 0; $missing_desc_count = 0; $noindex_count = 0;

        $q1 = new WP_Query(array(
            'post_type'      => array('post','page'),
            'post_status'    => 'publish',
            /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query */
            'meta_query'     => array(array('key'=>'_ranklite_title','compare'=>'NOT EXISTS')),
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => false,
        ));
        $missing_title_count = (int) $q1->found_posts;

        $q2 = new WP_Query(array(
            'post_type'      => array('post','page'),
            'post_status'    => 'publish',
            /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query */
            'meta_query'     => array(array('key'=>'_ranklite_description','compare'=>'NOT EXISTS')),
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => false,
        ));
        $missing_desc_count = (int) $q2->found_posts;

        $q3 = new WP_Query(array(
            'post_type'      => array('post','page'),
            'post_status'    => 'publish',
            /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query */
            'meta_query'     => array(array('key'=>'_ranklite_robots','value'=>'noindex','compare'=>'LIKE')),
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => false,
        ));
        $noindex_count = (int) $q3->found_posts;

        echo '<div class="wrap ranklite-wrap">';
        self::render_header('ranklite-dashboard');
        echo '<div class="ranklite-card"><h2>' . esc_html__( 'Start with the essentials', 'ranklite' ) . '</h2>';
        echo '<ol>';
        echo '<li>' . esc_html__( 'Moving from another SEO plugin? Back up your site and preview what RankLite can copy.', 'ranklite' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ranklite-migration' ) ) . '">' . esc_html__( 'Preview migration', 'ranklite' ) . '</a></li>';
        echo '<li>' . esc_html__( 'Give your key pages a distinct title and a useful search description.', 'ranklite' ) . ' <a href="https://ranklite.org/docs/quick-start-titles-meta/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Titles and descriptions', 'ranklite' ) . '</a></li>';
        echo '<li>' . esc_html__( 'Check that your sitemap opens and lists the pages you want search engines to find.', 'ranklite' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ranklite-sitemaps' ) ) . '">' . esc_html__( 'Sitemap settings', 'ranklite' ) . '</a></li>';
        echo '</ol><p><a href="https://ranklite.org/docs/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Browse RankLite SEO guides', 'ranklite' ) . '</a></p></div>';


        // Quick Overview
        echo '<div class="ranklite-card">';
        echo '<h2>'.esc_html__('Quick Overview','ranklite').'</h2>';
        echo '<div class="ranklite-grid">';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('Site','ranklite').'</strong><span>'.esc_html($site_name).'</span></div>';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('WordPress','ranklite').'</strong><span>'.esc_html($wp_version).'</span></div>';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('Theme','ranklite').'</strong><span>'.esc_html($theme->get('Name').' '.$theme->get('Version')).'</span></div>';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('Permalinks','ranklite').'</strong><span>'.($prettyPerm ? esc_html__('Pretty','ranklite') : esc_html__('Plain (fix)','ranklite')).'</span></div>';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('Sitemaps','ranklite').'</strong><span>'.($sitemaps_on ? esc_html__('Enabled','ranklite') : esc_html__('Disabled','ranklite')).'</span></div>';
        echo '<div class="ranklite-kv"><strong>'.esc_html__('Schema','ranklite').'</strong><span>'.($schema_on ? esc_html__('Enabled','ranklite') : esc_html__('Disabled','ranklite')).'</span></div>';
        echo '<div class="ranklite-kv"><strong>' . esc_html__( 'Other SEO plugins', 'ranklite' ) . '</strong><span>' . esc_html( $conflicts ? implode( ', ', $conflicts ) : __( 'None', 'ranklite' ) ) . '</span></div>';
        echo '</div>';

        // Health & Recommendations
        $issues = array();
        if ( !$prettyPerm ){
            $issues[] = array(
                'sev' => 'error',
                'msg' => __('Permalinks are set to Plain. Pretty permalinks are required for /sitemap.xml and clean URLs.','ranklite'),
                'fix' => admin_url('options-permalink.php'),
                'fix_label' => __('Open Permalink Settings','ranklite'),
            );
        }
        if ( $sitemaps_on && !$sitemap_ok ){
            $label = $use_core ? '/wp-sitemap.xml' : '/sitemap.xml';
            $issues[] = array(
                'sev' => 'warn',
                /* translators: 1: Sitemap path (/wp-sitemap.xml or /sitemap.xml); 2: HTTP status code. */
'msg' => sprintf( __( 'Sitemap not reachable at %1$s (HTTP %2$d).', 'ranklite' ), esc_html( $label ), $code ),
                'fix' => $use_core ? esc_url($core_url) : esc_url($pretty_url),
                'fix_label' => __('Try opening sitemap','ranklite'),
            );
        }
        if ( $conflicts ){
            $issues[] = array(
                'sev' => 'warn',
                'msg' => __('Another SEO plugin is active. Disable overlapping features (titles, meta, schema, sitemap) to avoid duplicates.','ranklite'),
                'fix' => admin_url('plugins.php'),
                'fix_label' => __('Manage Plugins','ranklite'),
            );
        }
        if ( $missing_title_count > 0 ){
            $issues[] = array(
                'sev' => 'info',
                'msg' => __('Some posts/pages don’t have a custom SEO title. Using templates is fine, but consider adding titles to key pages.','ranklite'),
                'fix' => admin_url('edit.php'),
                'fix_label' => __('View Posts','ranklite'),
            );
        }
        if ( $missing_desc_count > 0 ){
            $issues[] = array(
                'sev' => 'info',
                'msg' => __('Some posts/pages don’t have a custom meta description. We fallback automatically, but manual summaries can improve CTR.','ranklite'),
                'fix' => admin_url('edit.php'),
                'fix_label' => __('View Posts','ranklite'),
            );
        }
        if ( $noindex_count > 0 ){
            $issues[] = array(
                'sev' => 'info',
                'msg' => __('You have content set to noindex. Make sure that’s intentional.','ranklite'),
                'fix' => admin_url('edit.php'),
                'fix_label' => __('View Posts','ranklite'),
            );
        }

        if ( ! empty($issues) ){
            echo '<div class="ranklite-health"><h3>'.esc_html__('Health & Recommendations','ranklite').'</h3><ul class="ranklite-issues">';
            foreach ( $issues as $i ){
                $cls = 'is-'.$i['sev']; // error|warn|info
                echo '<li class="'.esc_attr( $cls ).'"><span class="dot"></span> '.esc_html( $i['msg'] );
                if ( ! empty($i['fix']) ){
                    echo ' <a class="button button-small" style="margin-left:8px" href="'.esc_url($i['fix']).'">'.esc_html($i['fix_label']).'</a>';
                }
                echo '</li>';
            }
            echo '</ul></div>';
        }

        // Quick actions
        echo '<h3 style="margin-top:18px">'.esc_html__('Quick Actions','ranklite').'</h3><p>';
        echo '<a class="button button-primary" href="'.esc_url( admin_url('admin.php?page=ranklite-general') ).'">'.esc_html__('General Settings','ranklite').'</a> ';
        echo '<a class="button" href="'.esc_url( admin_url('admin.php?page=ranklite-sitemaps') ).'">'.esc_html__('Sitemaps','ranklite').'</a> ';
        echo '<a class="button" href="'.esc_url( admin_url('admin.php?page=ranklite-schema') ).'">'.esc_html__('Schema','ranklite').'</a> ';
        echo '<a class="button" href="'.esc_url( admin_url('admin.php?page=ranklite-tools') ).'">'.esc_html__('Tools','ranklite').'</a> ';
        echo '<a class="button" href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalink Settings', 'ranklite' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=ranklite-migration' ) ) . '">' . esc_html__( 'Migration Wizard', 'ranklite' ) . '</a>';
        echo '</p>';

        // Active sitemap link + copy helper
        if ( $sitemaps_on ){
            $active_url = $use_core ? $core_url : $pretty_url;
            echo '<div class="ranklite-note" style="margin-top:8px">';
            echo '<strong>'.esc_html__('Sitemap:','ranklite').'</strong> <code>'.esc_html($active_url).'</code> ';
            echo '<button type="button" class="button rl-copy" data-clip="' . esc_attr( $active_url ) . '">'
     . esc_html__( 'Copy', 'ranklite' ) .
     '</button>';

            if ( !$use_core && $prettyPerm === false ){
                echo ' <span class="description">'.esc_html__('Pretty permalinks are off; use fallback: ','ranklite').'<code>'.esc_html($fallback_url).'</code></span>';
            }
            echo '</div>';
            
        }

        // Content to review – latest 5 without meta description
        echo '<h3 style="margin-top:18px">'.esc_html__('Content to Review','ranklite').'</h3>';
        $missing_desc = new WP_Query(array(
            'post_type'      => array('post','page'),
            'post_status'    => 'publish',
            'posts_per_page' => 5,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
            /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query */
            'meta_query'     => array(
                'relation' => 'OR',
                array('key'=>'_ranklite_description','compare'=>'NOT EXISTS'),
                array('key'=>'_ranklite_description','value'=>'','compare'=>'='),
            ),
        ));
        if ( $missing_desc->have_posts() ) {
            echo '<div class="ranklite-card-sub"><h4 style="margin:6px 0">'.esc_html__('Latest without Meta Description','ranklite').'</h4>';
            echo '<table class="widefat striped" style="max-width:940px"><thead><tr><th>'.esc_html__('Title','ranklite').'</th><th style="width:120px">'.esc_html__('Type','ranklite').'</th><th style="width:120px">'.esc_html__('Date','ranklite').'</th><th style="width:100px">'.esc_html__('Action','ranklite').'</th></tr></thead><tbody>';
            foreach ( $missing_desc->posts as $pid ){
                $type  = get_post_type( $pid );
                $edit  = get_edit_post_link( $pid );
                $date  = get_the_date( get_option('date_format'), $pid );
                $title = get_the_title( $pid );
                if ( ! $title ) {
                    /* translators: 1: Post ID. */
                    $title = sprintf( __( '(no title) #%1$d', 'ranklite' ), $pid );
                }
                echo '<tr>';
                echo '<td><a href="'.esc_url( get_permalink($pid) ).'" target="_blank">'.esc_html( $title ).'</a></td>';
                echo '<td>'.esc_html( $type ).'</td>';
                echo '<td>'.esc_html( $date ).'</td>';
                echo '<td><a class="button button-small" href="'.esc_url( $edit ).'">'.esc_html__('Edit','ranklite').'</a></td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        } else {
            echo '<p class="description">'.esc_html__('Nice! No recently published items are missing a meta description.','ranklite').'</p>';
        }

        // Latest 5 without custom SEO title
        $missing_title = new WP_Query(array(
            'post_type'      => array('post','page'),
            'post_status'    => 'publish',
            'posts_per_page' => 5,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
            /* phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query */
            'meta_query'     => array(
                'relation' => 'OR',
                array('key'=>'_ranklite_title','compare'=>'NOT EXISTS'),
                array('key'=>'_ranklite_title','value'=>'','compare'=>'='),
            ),
        ));
        if ( $missing_title->have_posts() ) {
            echo '<div class="ranklite-card-sub" style="margin-top:12px">';
            echo '<h4 style="margin:6px 0">'.esc_html__('Latest without Custom SEO Title','ranklite').'</h4>';
            echo '<table class="widefat striped" style="max-width:940px"><thead><tr><th>'.esc_html__('Title','ranklite').'</th><th style="width:120px">'.esc_html__('Type','ranklite').'</th><th style="width:120px">'.esc_html__('Date','ranklite').'</th><th style="width:100px">'.esc_html__('Action','ranklite').'</th></tr></thead><tbody>';
            foreach ( $missing_title->posts as $pid ){
                $type  = get_post_type( $pid );
                $edit  = get_edit_post_link( $pid );
                $date  = get_the_date( get_option('date_format'), $pid );
                $title = get_the_title( $pid );
                if ( ! $title ) {
                    /* translators: 1: Post ID. */
                    $title = sprintf( __( '(no title) #%1$d', 'ranklite' ), $pid );
                }
                echo '<tr>';
                echo '<td><a href="'.esc_url( get_permalink($pid) ).'" target="_blank">'.esc_html( $title ).'</a></td>';
                echo '<td>'.esc_html( $type ).'</td>';
                echo '<td>'.esc_html( $date ).'</td>';
                echo '<td><a class="button button-small" href="'.esc_url( $edit ).'">'.esc_html__('Edit','ranklite').'</a></td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }

        echo '</div>'; // .ranklite-card
        echo '</div>'; // .wrap
    }

    /**
 * About & Support screen (docs/support links + upsell tip card).
 */
public static function render_about() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $is_pro        = defined( 'RANKLITE_PRO' ) && RANKLITE_PRO;
    $pro_url       = 'https://ranklite.org/pro';
    $docs_url      = 'https://ranklite.org/docs';
    $support_url   = 'https://ranklite.org/support';
    $pricing_url   = 'https://ranklite.org/pricing';

    $site_url        = home_url('/');
    $sitemap_pretty  = home_url('/sitemap.xml');
    $sitemap_core    = home_url('/wp-sitemap.xml');
    $wp_version      = get_bloginfo('version');
    $plugin_version  = defined('RANKLITE_VERSION') ? RANKLITE_VERSION : '';

    echo '<div class="wrap ranklite-wrap" id="ranklite-about">';
    self::render_header( 'ranklite-about' );

    

    // --- HERO ---
    echo '<div class="rl-card rl-hero">';
      echo '<div>';
        echo '<h2>' . esc_html__( 'About RankLite', 'ranklite' ) . '</h2>';
        echo '<p class="rl-muted">' .
             esc_html__( 'We built RankLite to help sites rank higher without sacrificing speed — essentials done right: titles, meta, sitemaps, schema, and clean integrations.', 'ranklite' ) .
             '</p>';
      echo '</div>';
      echo '<div class="rl-links">';
        echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $docs_url ) . '">' . esc_html__( 'Documentation', 'ranklite' ) . '</a>';
        echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $support_url ) . '">' . esc_html__( 'Support', 'ranklite' ) . '</a>';
        if ( ! $is_pro ) {
            echo '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( $pro_url ) . '">' . esc_html__( 'Get PRO', 'ranklite' ) . '</a>';
        }
      echo '</div>';
    echo '</div>';

    // --- Columns ---
    echo '<div class="rl-columns">';

      // LEFT
      echo '<div>';
        echo '<div class="rl-box rl-prose">';
          echo '<h4>' . esc_html__( 'Quick Start', 'ranklite' ) . '</h4>';
          echo '<ol class="rl-list">';
            echo '<li>' . esc_html__( 'Set Pretty permalinks (Settings → Permalinks).', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Configure Homepage Title & Description (RankLite → General).', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Enable XML Sitemaps (RankLite → Sitemaps).', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Optional: Schema, Analytics & Consent.', 'ranklite' ) . '</li>';
          echo '</ol>';
        echo '</div>';

        echo '<div class="rl-box rl-prose" style="margin-top:12px">';
          echo '<h4>' . esc_html__( 'FAQ (common fixes)', 'ranklite' ) . '</h4>';
          echo '<ul class="rl-list">';
            echo '<li>' . esc_html__( 'Sitemap 404? Save Permalinks or use the core sitemap URL below.', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Duplicate meta tags? Disable overlapping features in other SEO plugins.', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Title not changing? Ensure theme supports title-tag or let RankLite print it.', 'ranklite' ) . '</li>';
            echo '<li>' . esc_html__( 'Consent banner not showing? Enable both Consent Mode and the Banner in Analytics settings.', 'ranklite' ) . '</li>';
          echo '</ul>';
        echo '</div>';
      echo '</div>';

      // RIGHT
      echo '<div>';
        echo '<div class="rl-box">';
          echo '<h4>' . esc_html__( 'Helpful links & snippets', 'ranklite' ) . '</h4>';
          echo '<dl class="rl-kv">';
            echo '<dt>' . esc_html__( 'Sitemap (pretty)', 'ranklite' ) . '</dt>';
            echo '<dd><span class="rl-code">' . esc_html( $sitemap_pretty ) . '</span></dd>';


            echo '<dt>' . esc_html__( 'Manage cookies link', 'ranklite' ) . '</dt>';
            echo '<dd><span class="rl-code">javascript:window.RankLiteConsent && RankLiteConsent.open()</span></dd>';
          echo '</dl>';
        echo '</div>';

        if ( ! $is_pro ) {
          echo '<div class="rl-box" style="margin-top:12px">';
            echo '<h4>' . esc_html__( 'Go PRO', 'ranklite' ) . ' ★</h4>';
            echo '<p class="rl-muted" style="margin:.25rem 0 0">' .
                  esc_html__( 'Unlock AI title/description/alt rewriter (single & bulk), article generator, advanced Local/Video/Product schema, Video/News/Products sitemaps, 404 monitor & auto 301, and more.', 'ranklite' ) .
                 '</p>';
            echo '<p style="margin-top:8px"><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( $pro_url ) . '">' . esc_html__( 'Upgrade to PRO', 'ranklite' ) . '</a> ';
            echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $pricing_url ) . '">' . esc_html__( 'Pricing', 'ranklite' ) . '</a></p>';
          echo '</div>';
        }
      echo '</div>';

    echo '</div>'; // columns

    // --- System info ---
    echo '<div class="rl-card">';
      echo '<h3>' . esc_html__( 'System info', 'ranklite' ) . '</h3>';
      echo '<div class="rl-badges">';
        if ( $plugin_version ) {
          echo '<span class="rl-badge">' . esc_html__( 'RankLite', 'ranklite' ) . ': <strong>' . esc_html( $plugin_version ) . '</strong></span>';
        }
        echo '<span class="rl-badge">' . esc_html__( 'WordPress', 'ranklite' ) . ': <strong>' . esc_html( $wp_version ) . '</strong></span>';
        echo '<span class="rl-badge">' . esc_html__( 'Site', 'ranklite' ) . ': <span class="rl-code">' . esc_html( $site_url ) . '</span></span>';
      echo '</div>';
    echo '</div>';

    echo '</div>'; // wrap
}

    /**
 * Sitemaps settings page shell.
 */
public static function render_sitemaps(){
    if ( ! current_user_can('manage_options') ) return;

    echo '<div class="wrap ranklite-wrap">';

    self::render_header('ranklite-sitemaps');

    // --- Free settings card -------------------------------------------------
    echo '<div class="ranklite-card">';
    echo '  <form method="post" action="options.php">';
             settings_fields('ranklite');
             do_settings_sections('ranklite_sitemaps');
             submit_button();
    echo '  </form>';
    echo '</div>';

    // --- PRO-only block inside the Free Sitemaps screen --------------------
if ( defined( 'RANKLITE_PRO' ) && RANKLITE_PRO && class_exists( '\RankLitePro\Data\Options' ) ) {

    $pro_opts   = \RankLitePro\Data\Options::get();
    $key        = \RankLitePro\Data\Options::KEY; // no esc_attr here, use it only when echoing.
    $public_pts = get_post_types( array( 'public' => true ), 'objects' );

    echo '<div class="ranklite-card" >';
    echo '  <h2>' . esc_html__( 'Advanced Sitemaps (Pro)', 'ranklite' ) . '</h2>';
    echo '  <p class="description">' . esc_html__( 'Extra sitemap types are provided by RankLite Pro and appear only when Pro is active.', 'ranklite' ) . '</p>';

    echo '  <form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
             settings_fields( 'ranklite_pro' ); // must match Pro's register_setting group

    // --- Video sitemap toggle
    echo '    <p><label>';
    echo '      <input type="checkbox" name="' . esc_attr( $key ) . '[video_sitemap_enabled]" value="1" ' .
                      checked( ! empty( $pro_opts['video_sitemap_enabled'] ), true, false ) . ' /> ';
    echo           esc_html__( 'Enable Video sitemap at /sitemap-video.xml', 'ranklite' );
    echo '    </label></p>';

    // --- News sitemap (Pro)
    $news_enabled = ! empty( $pro_opts['news_sitemap_enabled'] );
    $news_name    = isset( $pro_opts['news_publication_name'] ) ? (string) $pro_opts['news_publication_name'] : '';
    $news_lang    = isset( $pro_opts['news_publication_lang'] ) ? (string) $pro_opts['news_publication_lang'] : 'en';
    $news_pts     = isset( $pro_opts['news_post_types'] ) && is_array( $pro_opts['news_post_types'] ) ? $pro_opts['news_post_types'] : array( 'post' );

    echo '    <hr class="ranklite-sep" style="margin:14px 0" />';
    echo '    <h3 style="margin-top:0;">' . esc_html__( 'News Sitemap (Pro)', 'ranklite' ) . '</h3>';
    echo '    <p class="description">' . esc_html__( 'Google News sitemap at /sitemap-news.xml. Includes only items from the last 48 hours (max 1000).', 'ranklite' ) . '</p>';

    // Enable toggle
    echo '    <p><label style="display:flex;gap:.5rem;align-items:center;">';
    echo '      <input type="checkbox" name="' . esc_attr( $key ) . '[news_sitemap_enabled]" value="1" ' . checked( $news_enabled, true, false ) . ' /> ';
    echo '      <span>' . esc_html__( 'Enable News sitemap at /sitemap-news.xml', 'ranklite' ) . '</span>';
    echo '    </label></p>';

    // 2-column inputs: Publication Name + Language
    echo '    <div style="display:grid;gap:.75rem;grid-template-columns:1fr 1fr;max-width:880px;">';

    // Publication Name
    echo '      <div>';
    echo '        <label><strong>' . esc_html__( 'Publication Name', 'ranklite' ) . '</strong><br/>';
    echo '          <input type="text" class="regular-text" ' .
                         'name="' . esc_attr( $key ) . '[news_publication_name]" ' .
                         'value="' . esc_attr( $news_name ) . '" ' .
                         'placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '" />';
    echo '        </label>';
    echo '        <p class="description">' . esc_html__( 'Leave empty to use the Site Title.', 'ranklite' ) . '</p>';
    echo '      </div>';

    // Language
    echo '      <div>';
    echo '        <label><strong>' . esc_html__( 'Language (ISO 639-1)', 'ranklite' ) . '</strong><br/>';
    echo '          <input type="text" class="small-text" ' .
                         'name="' . esc_attr( $key ) . '[news_publication_lang]" ' .
                         'value="' . esc_attr( $news_lang ) . '" placeholder="en" />';
    echo '        </label>';
    echo '        <p class="description">' . esc_html__( 'Use 2-letter codes like "en", "fr", "de". If you enter "en-US", only "en" will be used.', 'ranklite' ) . '</p>';
    echo '      </div>';

    echo '    </div>'; // grid end

    // Post types (News)
    echo '    <div style="margin-top:.75rem;">';
    echo '      <strong>' . esc_html__( 'Post types to include', 'ranklite' ) . '</strong>';
    echo '      <div style="display:flex;flex-wrap:wrap;gap:1rem;margin-top:.5rem;">';
    foreach ( $public_pts as $pt => $obj ) {
        $label = $obj->labels->name ?? $pt;
        echo '        <label style="display:flex;gap:.4rem;align-items:center;">';
        echo '          <input type="checkbox" name="' . esc_attr( $key ) . '[news_post_types][]" value="' . esc_attr( $pt ) . '" ' .
                             checked( in_array( $pt, $news_pts, true ), true, false ) . ' />';
        echo '          <span>' . esc_html( $label ) . '</span>';
        echo '        </label>';
    }
    echo '      </div>';
    echo '      <p class="description">' . esc_html__( 'Only public, publicly queryable types are listed.', 'ranklite' ) . '</p>';
    echo '    </div>';

    // --- Product sitemap (Pro)
    $prod_enabled  = ! empty( $pro_opts['product_sitemap_enabled'] );
    $prod_imgs_on  = ! empty( $pro_opts['product_include_images'] );
    $prod_pts      = isset( $pro_opts['product_post_types'] ) && is_array( $pro_opts['product_post_types'] )
        ? $pro_opts['product_post_types']
        : array( 'product' );

    echo '    <hr class="ranklite-sep" style="margin:14px 0" />';
    echo '    <h3 style="margin-top:0;">' . esc_html__( 'Product Sitemap (Pro)', 'ranklite' ) . '</h3>';
    echo '    <p class="description">' . esc_html__( 'WooCommerce product URLs at /sitemap-products.xml. Embeds product images (featured + gallery) when enabled.', 'ranklite' ) . '</p>';

    // Enable toggle
    echo '    <p><label style="display:flex;gap:.5rem;align-items:center;">';
    echo '      <input type="checkbox" name="' . esc_attr( $key ) . '[product_sitemap_enabled]" value="1" ' . checked( $prod_enabled, true, false ) . ' /> ';
    echo '      <span>' . esc_html__( 'Enable Product sitemap at /sitemap-products.xml', 'ranklite' ) . '</span>';
    echo '    </label></p>';

    // Include images toggle (with hidden 0)
    echo '    <p><label style="display:flex;gap:.5rem;align-items:center;">';
    echo '      <input type="hidden" name="' . esc_attr( $key ) . '[product_include_images]" value="0" />';
    echo '      <input type="checkbox" name="' . esc_attr( $key ) . '[product_include_images]" value="1" ' .
                         checked( $prod_imgs_on, true, false ) . ' /> ';
    echo '      <span>' . esc_html__( 'Include product images (<image:image>)', 'ranklite' ) . '</span>';
    echo '    </label></p>';

    // Post types (Products)
    echo '    <div style="margin-top:.5rem;">';
    echo '      <strong>' . esc_html__( 'Post types to include', 'ranklite' ) . '</strong>';
    echo '      <div style="display:flex;flex-wrap:wrap;gap:1rem;margin-top:.5rem;">';
    foreach ( $public_pts as $pt => $obj ) {
        $label = $obj->labels->name ?? $pt;
        echo '        <label style="display:flex;gap:.4rem;align-items:center;">';
        echo '          <input type="checkbox" name="' . esc_attr( $key ) . '[product_post_types][]" value="' . esc_attr( $pt ) . '" ' .
                             checked( in_array( $pt, $prod_pts, true ), true, false ) . ' />';
        echo '          <span>' . esc_html( $label ) . '</span>';
        echo '        </label>';
    }
    echo '      </div>';
    echo '      <p class="description">' . esc_html__( 'Default is WooCommerce "product". Only public, publicly queryable types are listed.', 'ranklite' ) . '</p>';
    echo '    </div>';

    submit_button( __( 'Save Pro Sitemaps', 'ranklite' ), 'primary' );
    echo '  </form>';
    echo '</div>'; // .ranklite-card (Pro)
}


    // --- Footer helpers / notices -----------------------------------------
    $pretty = esc_url( home_url('/sitemap.xml') );
    $query  = esc_url( add_query_arg( 'ranklite_sitemap', 'index', home_url('/') ) );

    if ( ! get_option('permalink_structure') ){
        echo '<div class="notice notice-warning" style="margin-top:12px">';
        echo '  <p><strong>'.esc_html__('Permalinks are set to Plain.','ranklite').'</strong> '.esc_html__('Pretty permalinks are required for /sitemap.xml to work.','ranklite').'</p>';
        echo '  <p>'.esc_html__('Use this fallback URL:','ranklite').' <code>'.esc_html( $query ).'</code></p>';
        echo '</div>';
    }

    echo '<p class="ranklite-help">'.esc_html__('Sitemap URL:','ranklite').' <code>'.esc_html( $pretty ).'</code> · <code>'.esc_html( $query ).'</code></p>';
    echo '<p>';
    echo '  <a class="button" target="_blank" href="' . esc_url( $pretty ) . '">'.esc_html__('Open /sitemap.xml','ranklite').'</a> ';
    echo '  <a class="button" target="_blank" href="'.esc_url( $query ).'">'.esc_html__('Open Fallback URL','ranklite').'</a>';
    echo '</p>';

    echo '</div>'; // .wrap
}


    /**
 * Schema settings page shell.
 */
public static function render_schema(){
    if ( ! current_user_can('manage_options') ) return;
    echo '<div class="wrap ranklite-wrap">';
    self::render_header('ranklite-schema');

    // FREE form (unchanged)
    echo '<form method="post" action="options.php" class="ranklite-card">';
    settings_fields( 'ranklite' );
    do_settings_sections( 'ranklite_schema' );
    submit_button();
    echo '</form>';

    // --- PRO-only block: shown only if RankLite Pro is active and its UI class is loaded
    if ( defined('RANKLITE_PRO') && RANKLITE_PRO && class_exists('\RankLitePro\Admin\SchemaUI') ) {
        echo '<div class="ranklite-card" >';
        echo '<h2>' . esc_html__('Advanced Schema (Pro)', 'ranklite') . '</h2>';
        echo '<p class="description">' . esc_html__('These advanced schema types are provided by RankLite Pro and appear only when Pro is active.', 'ranklite') . '</p>';

        // Separate Pro form that posts to options.php for the ranklite_pro settings group
        echo '<form method="post" action="' . esc_url( admin_url('options.php') ) . '">';

        // Pro plugin registers this settings group and fields in \RankLitePro\Admin\SchemaUI::register()
        settings_fields('ranklite_pro');

        // Render the whole Pro section (toggles + LocalBusiness details)
        do_settings_sections('ranklite_pro');

        submit_button( __('Save Pro Schema', 'ranklite'), 'primary' );
        echo '</form>';
        echo '</div>';
    }

    echo '</div>';
}



    /**
     * Analytics settings page shell.
     */
    public static function render_analytics(){
        if ( ! current_user_can('manage_options') ) return;
        echo '<div class="wrap ranklite-wrap">';
        self::render_header('ranklite-analytics');
        echo '<form method="post" action="options.php" class="ranklite-card">';
        settings_fields( 'ranklite' );
        do_settings_sections( 'ranklite_analytics' );
        submit_button();
        echo '</form></div>';
    }

    /**
 * PRO marketing page (only visible on free build).
 */
public static function render_pro(){
    if ( ! current_user_can('manage_options') ) return;

    echo '<div class="wrap ranklite-wrap">';
    self::render_header( 'ranklite-pro' );

    

    // --- HERO ---
    echo '<div class="ranklite-card ranklite-pro-hero">';
      echo '<div>';
        echo '<h2 class="ranklite-pro-title">RankLite <span class="rl-pro-pill">PRO</span></h2>';
        echo '<p class="ranklite-help">' . esc_html__( 'Advanced AI automations, richer schema, specialized sitemaps, and hands-off optimization workflows.', 'ranklite' ) . '</p>';
      echo '</div>';
      echo '<div>';
        echo '<a class="button button-primary ranklite-pro-cta" target="_blank" rel="noopener" href="' . esc_url( 'https://ranklite.org/pro' ) . '">' . esc_html__( 'Get PRO', 'ranklite' ) . '</a> ';
        echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( 'https://ranklite.org/demo' ) . '">' . esc_html__( 'See demo', 'ranklite' ) . '</a>';
      echo '</div>';
    echo '</div>';

    // --- WHAT YOU GET (roomy cards) ---
    echo '<div class="ranklite-card"><h3>' . esc_html__( 'What you get in PRO', 'ranklite' ) . '</h3>';
    echo '<div class="rl-pro-cards">';

    $features = [
        [
            'icon'  => '✨',
            'title' => __('AI tools: Titles, Descriptions, Image ALTs','ranklite'),
            'desc'  => __('Generate or rewrite on the fly, in editor or bulk—review before applying.','ranklite'),
            'items' => [ __('Inline editor actions','ranklite'), __('Bulk queue & filters','ranklite'), __('Context-aware prompts','ranklite') ],
        ],
        [
            'icon'  => '📝',
            'title' => __('AI Article Generator','ranklite'),
            'desc'  => __('700–1000 word drafts with headings and insert-to-post workflow.','ranklite'),
            'items' => [ __('Tone & audience controls','ranklite'), __('Automatic outline','ranklite'), __('Internal link suggestions','ranklite') ],
        ],
        [
            'icon'  => '📦',
            'title' => __('Advanced Schema','ranklite'),
            'desc'  => __('LocalBusiness, Video, and Product JSON-LD with smart defaults.','ranklite'),
            'items' => [ __('LocalBusiness (hours, geo, contact)','ranklite'), __('VideoObject','ranklite'), __('Product (price, availability)','ranklite') ],
        ],
        [
            'icon'  => '🗺️',
            'title' => __('Extra Sitemaps','ranklite'),
            'desc'  => __('Dedicated sitemaps for verticals to boost discovery.','ranklite'),
            'items' => [ __('Video sitemap','ranklite'), __('News sitemap','ranklite'), __('Products sitemap','ranklite') ],
        ],
        [
            'icon'  => '🧭',
            'title' => __('404 Monitor & Auto 301s','ranklite'),
            'desc'  => __('Catch broken hits and recover equity with smart patterns.','ranklite'),
            'items' => [ __('Hit logs & counts','ranklite'), __('Pattern rules','ranklite'), __('One-click 301/410','ranklite') ],
        ],
        [
            'icon'  => '⚙️',
            'title' => __('Quality-of-life automations','ranklite'),
            'desc'  => __('Crawl pings, hygiene checks, and safe defaults.','ranklite'),
            'items' => [ __('Changefreq/priority rules','ranklite'), __('Robots per-env controls','ranklite'), __('Priority support & updates','ranklite') ],
        ],
    ];

    foreach ( $features as $f ) {
        $id = sanitize_title( $f['title'] );
        echo '<article class="rl-card" role="group" aria-labelledby="'.esc_attr($id).'">';
          echo '<div class="rl-card__icon" aria-hidden="true">'.esc_html($f['icon']).'</div>';
          echo '<div class="rl-card__body">';
            echo '<h4 id="'.esc_attr($id).'" class="rl-card__title">'.esc_html($f['title']).'</h4>';
            echo '<p class="rl-card__desc">'.esc_html($f['desc']).'</p>';
            if ( ! empty( $f['items'] ) ) {
              echo '<ul class="rl-card__list">';
                foreach ( $f['items'] as $li ) echo '<li>'.esc_html($li).'</li>';
              echo '</ul>';
            }
          echo '</div>';
        echo '</article>';
    }
    echo '</div></div>';

    // --- FREE vs PRO ---
    echo '<div class="ranklite-card"><h3>' . esc_html__( 'Free vs PRO', 'ranklite' ) . '</h3>';
    echo '<table class="widefat striped ranklite-pro-table"><thead><tr><th>' . esc_html__( 'Feature', 'ranklite' ) . '</th><th>' . esc_html__( 'Free', 'ranklite' ) . '</th><th>' . esc_html__( 'PRO', 'ranklite' ) . '</th></tr></thead><tbody>';

    $cmp = [
        [ __( 'AI Rewriter (Titles, Descriptions, ALTs)', 'ranklite' ), '—', __( 'Included (single + bulk)', 'ranklite' ) ],
        [ __( 'AI Article Generator', 'ranklite' ), '—', __( 'Included', 'ranklite' ) ],
        [ __( 'Titles & Metas Editor', 'ranklite' ), __( 'Included', 'ranklite' ), __( 'Enhanced (bulk + suggestions)', 'ranklite' ) ],
        [ __( 'Sitemaps', 'ranklite' ), __( 'Basic index', 'ranklite' ), __( 'Video, News, Products', 'ranklite' ) ],
       
        
        
        [ __( 'Advanced schema (Local/Video/Product)', 'ranklite' ), '—', __( 'Included', 'ranklite' ) ],
        [ __( '404 monitor & redirects', 'ranklite' ), '—', __( 'Included (auto 301/410)', 'ranklite' ) ],
        
    ];

    foreach ( $cmp as $c ){
        echo '<tr><td><strong>' . esc_html( $c[0] ) . '</strong></td><td>' . esc_html( $c[1] ) . '</td><td>' . esc_html( $c[2] ) . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<p class="rl-cta-row"><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( 'https://ranklite.org/pro' ) . '">'.esc_html__( 'Upgrade to PRO', 'ranklite' ).'</a></p>';
    echo '</div>';

    // --- Pricing & Credits (concise) ---
    echo '<div class="ranklite-card"><h3>' . esc_html__( 'Pricing & credits (how the AI actions work)', 'ranklite' ) . '</h3>';
    echo '<div class="rl-pricing">';

      // Actions / credit costs
      echo '<div class="rl-box">';
        echo '<h4>' . esc_html__( 'Per-action credit costs', 'ranklite' ) . '</h4>';
        echo '<p class="rl-subtle">' . esc_html__( 'Your plan drips monthly credits. Each AI action consumes a small amount:', 'ranklite' ) . '</p>';
        echo '<div class="rl-badges">';
          echo '<span class="rl-badge">🏷️ ' . esc_html__( 'Title = 1 credit', 'ranklite' ) . '</span>';
          echo '<span class="rl-badge">🖼️ ' . esc_html__( 'Image ALT = 1 credit', 'ranklite' ) . '</span>';
          echo '<span class="rl-badge">📝 ' . esc_html__( 'Description = 2 credits', 'ranklite' ) . '</span>';
          echo '<span class="rl-badge">📄 ' . esc_html__( 'Article = 20 credits', 'ranklite' ) . '</span>';
        echo '</div>';
        echo '<p class="rl-subtle" style="margin-top:8px;">' . esc_html__( 'Credits roll over up to a cap; when you hit 0, you can top up or upgrade. ', 'ranklite' ) . '</p>';
      echo '</div>';

      // Plans
      echo '<div class="rl-box">';
        echo '<h4>' . esc_html__( 'Plans (monthly credit drip)', 'ranklite' ) . '</h4>';
        echo '<div class="rl-plan-grid">';
          echo '<div class="rl-plan">';
            echo '<h5>' . esc_html__( 'Solo', 'ranklite' ) . '</h5>';
            echo '<div class="rl-credits">' . esc_html__( '400 credits / mo', 'ranklite' ) . '</div>';
            echo '<div class="rl-note">' . esc_html__( 'Best for one site', 'ranklite' ) . '</div>';
          echo '</div>';
          echo '<div class="rl-plan">';
            echo '<h5>' . esc_html__( 'Studio', 'ranklite' ) . '</h5>';
            echo '<div class="rl-credits">' . esc_html__( '1000 credits / mo', 'ranklite' ) . '</div>';
            echo '<div class="rl-note">' . esc_html__( 'Great for small teams', 'ranklite' ) . '</div>';
          echo '</div>';
          echo '<div class="rl-plan">';
            echo '<h5>' . esc_html__( 'Agency', 'ranklite' ) . '</h5>';
            echo '<div class="rl-credits">' . esc_html__( '2500 credits / mo', 'ranklite' ) . '</div>';
            echo '<div class="rl-note">' . esc_html__( 'Unlimited sites', 'ranklite' ) . '</div>';
          echo '</div>';
        echo '</div>';
        echo '<p class="rl-cta-row"><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( 'https://ranklite.org/pricing' ) . '">' . esc_html__( 'See full pricing', 'ranklite' ) . '</a></p>';
      echo '</div>';

    echo '</div>'; // .rl-pricing
    echo '</div>'; // .ranklite-card

    echo '</div>'; // .wrap
}


    /**
     * TOOLS page shell.
     */
    public static function render_tools(){
    if ( ! current_user_can('manage_options') ) return;

    // Load saved options
    $opts = get_option( 'ranklite_options', array() );

    echo '<div class="wrap ranklite-wrap">';
    self::render_header('ranklite-tools');

    // ===== Card 1: Options (saved via options.php) =====
    echo '<form method="post" action="options.php" class="ranklite-card">';
        settings_fields( 'ranklite' );                 // option group
        do_settings_sections( 'ranklite_tools' );      // any Tools sections you register

        // --- Uninstall behavior block (persistent option) ---
        echo '<hr style="margin:16px 0">';
        echo '<h4 style="margin:0 0 8px">'.esc_html__('Uninstall Behavior','ranklite').'</h4>';
        echo '<p class="description" style="margin:6px 0">'
            .esc_html__('By default, uninstall keeps RankLite post/term meta to avoid data loss. You can opt into a full wipe below. This setting is saved when you click “Save Changes”.','ranklite')
            .'</p>';

        echo '<p><label>';
        echo '<input type="checkbox" name="ranklite_options[wipe_on_uninstall]" value="1" '
            . checked( 1, ! empty( $opts['wipe_on_uninstall'] ?? 0 ), false )
            . ' />';
        echo ' <strong>'.esc_html__('On uninstall, also delete all RankLite data (post & term meta). This is permanent.','ranklite').'</strong>';
        echo '</label></p>';

        submit_button(); // saves via options.php
    echo '</form>';

    // ===== Card 2: Settings Export / Import (separate forms) =====
    echo '<div class="ranklite-card" >';
        echo '<h2>'.esc_html__('Settings Export / Import','ranklite').'</h2>';
        echo '<p class="description">'.esc_html__('Export your RankLite settings to a JSON file, or import from one.','ranklite').'</p>';

        echo '<div style="display:flex;gap:16px;flex-wrap:wrap;">';

            // Minimal export (only ranklite_options)
            echo '<form method="post" action="'.esc_url( admin_url('admin-post.php') ).'">';
                wp_nonce_field( 'ranklite_settings_transfer' );
                echo '<input type="hidden" name="action" value="ranklite_export_settings">';
                echo '<input type="hidden" name="format" value="options">'; // minimal
                echo '<button class="button">'.esc_html__('Export RankLite Options (JSON)','ranklite').'</button>';
            echo '</form>';

            // (Optional) Full export (with metadata)
            echo '<form method="post" action="'.esc_url( admin_url('admin-post.php') ).'">';
                wp_nonce_field( 'ranklite_settings_transfer' );
                echo '<input type="hidden" name="action" value="ranklite_export_settings">';
                echo '<input type="hidden" name="format" value="full">';
                echo '<button class="button">'.esc_html__('Export Settings (with metadata)','ranklite').'</button>';
            echo '</form>';

            // Import form (file upload)
            echo '<form method="post" action="'.esc_url( admin_url('admin-post.php') ).'" enctype="multipart/form-data">';
                wp_nonce_field( 'ranklite_settings_transfer' );
                echo '<input type="hidden" name="action" value="ranklite_import_settings">';
                echo '<label class="screen-reader-text" for="ranklite_import_file">'.esc_html__('Choose JSON file','ranklite').'</label>';
                echo '<input type="file" id="ranklite_import_file" name="ranklite_settings_file" accept="application/json,.json" required>';


                echo ' <label style="margin-left:10px;">'.esc_html__('Policy:','ranklite').' ';
                echo '<select name="ranklite_import_policy">';
                echo '<option value="merge">'.esc_html__('Merge (keep existing when in doubt)','ranklite').'</option>';
                echo '<option value="overwrite">'.esc_html__('Overwrite (replace with file)','ranklite').'</option>';
                echo '</select></label> ';

                echo '<button class="button button-primary">'.esc_html__('Import Settings','ranklite').'</button>';
            echo '</form>';

        echo '</div>'; // flex
    echo '</div>'; // card

    echo '</div>'; // .wrap
}



    /**
 * HELP page (quick links + FAQs) — styled & organized.
 */
public static function render_help(){
    if ( ! current_user_can('manage_options') ) return;

    $pretty   = esc_url( home_url('/sitemap.xml') );
    $fallback = esc_url( add_query_arg( 'ranklite_sitemap', 'index', home_url('/') ) );
    $core     = esc_url( home_url('/wp-sitemap.xml') );
    $robots   = esc_url( home_url('/robots.txt') );

    echo '<div class="wrap ranklite-wrap" id="ranklite-help">';
    self::render_header('ranklite-help');

    

    // --- Title + quick open buttons ---
    echo '<div class="rl-card rl-hero">';
        echo '<h2>' . esc_html__('Help & Documentation','ranklite') . '</h2>';
        echo '<p class="rl-muted">' . esc_html__('Quick links, setup steps, and common fixes for RankLite.','ranklite') . '</p>';
        echo '<div class="rl-btnrow">';
            echo '<a class="button" target="_blank" href="' . esc_url( $pretty ) . '">'.esc_html__('Open /sitemap.xml','ranklite').'</a>';
            echo '<a class="button" target="_blank" href="' . esc_url( $fallback ) . '">'.esc_html__('Open fallback sitemap','ranklite').'</a>';
            echo '<a class="button" target="_blank" href="' . esc_url( $core ) . '">'.esc_html__('Open core wp-sitemap.xml','ranklite').'</a>';
            echo '<a class="button" target="_blank" href="' . esc_url( $robots ) . '">'.esc_html__('Open robots.txt','ranklite').'</a>';
        echo '</div>';
    echo '</div>';

    // --- Content grid ---
    echo '<div class="rl-grid">';

        // Column A
        echo '<div class="rl-span-6">';
            // Quick Start
            echo '<div class="rl-box">';
                echo '<h3>'.esc_html__('Quick Start','ranklite').'</h3>';
                echo '<ol class="rl-list">';
                    echo '<li>'.esc_html__('Set permalinks to a Pretty structure (Settings → Permalinks).','ranklite').'</li>';
                    echo '<li>'.esc_html__('In RankLite → General, set your Homepage Title & Description.','ranklite').'</li>';
                    echo '<li>'.esc_html__('In RankLite → Sitemaps, enable XML sitemaps and choose simple single-file or index.','ranklite').'</li>';
                    echo '<li>'.esc_html__('(Optional) Enable virtual robots.txt and adjust on Tools.','ranklite').'</li>';
                    echo '<li>'.esc_html__('(Optional) Analytics & Consent: add GA4/GTM and enable Consent Mode / banner.','ranklite').'</li>';
                echo '</ol>';
            echo '</div>';

            // Titles & Meta
            echo '<div class="rl-box" style="margin-top:12px">';
                echo '<h3>'.esc_html__('Titles & Meta','ranklite').'</h3>';
                echo '<p>'.esc_html__('Use templates in General → Title Templates. Override per post with the RankLite SEO metabox.','ranklite').'</p>';
                echo '<p>';
                    echo '<span class="rl-code">%post_title%</span> ';
                    echo '<span class="rl-code">%site_name%</span> ';
                    echo '<span class="rl-code">%tagline%</span> ';
                    echo '<span class="rl-code">%sep%</span>';
                echo '</p>';
            echo '</div>';

            // Robots & Indexing
            echo '<div class="rl-box" style="margin-top:12px">';
                echo '<h3>'.esc_html__('Robots & Indexing','ranklite').'</h3>';
                echo '<p>'.esc_html__('Archive noindex rules live in General → Indexing Rules. Per-post robots are in the metabox.','ranklite').'</p>';
                echo '<p>'.esc_html__('Attachment pages can be redirected to parent for cleaner indexing.','ranklite').'</p>';
            echo '</div>';
        echo '</div>';

        // Column B
        echo '<div class="rl-span-6">';
            // Sitemaps & Permalinks
            echo '<div class="rl-box">';
                echo '<h3>'.esc_html__('Sitemaps & Permalinks','ranklite').'</h3>';
                echo '<p>'.esc_html__('Pretty permalinks are required for /sitemap.xml. If your server does not route it, use the fallback query URL.','ranklite').'</p>';
                echo '<dl class="rl-kv">';
                    echo '<dt>'.esc_html__('Pretty sitemap','ranklite').'</dt>';
                    echo '<dd><span class="rl-code">'.esc_html($pretty).'</span> <button class="rl-copy" data-clip="'.esc_attr($pretty).'">'.esc_html__('Copy','ranklite').'</button></dd>';
                    echo '<dt>'.esc_html__('Fallback sitemap','ranklite').'</dt>';
                    echo '<dd><span class="rl-code">'.esc_html($fallback).'</span> <button class="rl-copy" data-clip="'.esc_attr($fallback).'">'.esc_html__('Copy','ranklite').'</button></dd>';
                    echo '<dt>'.esc_html__('Core sitemap','ranklite').'</dt>';
                    echo '<dd><span class="rl-code">'.esc_html($core).'</span> <button class="rl-copy" data-clip="'.esc_attr($core).'">'.esc_html__('Copy','ranklite').'</button></dd>';
                echo '</dl>';
            echo '</div>';

            // Analytics & Consent
            echo '<div class="rl-box" style="margin-top:12px">';
                echo '<h3>'.esc_html__('Analytics & Consent','ranklite').'</h3>';
                echo '<p>'.esc_html__('Enter GA4/GTM IDs and (optionally) enable Consent Mode v2 and the built-in consent banner.','ranklite').'</p>';
                $manage_js = 'javascript:window.RankLiteConsent && RankLiteConsent.open()';
                echo '<p>'.esc_html__('Reopen the banner anywhere with:','ranklite').' ';
                echo '<span class="rl-code">'.esc_html($manage_js).'</span> ';
                echo '<button class="rl-copy" data-clip="'.esc_attr($manage_js).'">'.esc_html__('Copy','ranklite').'</button>';
                echo '</p>';
            echo '</div>';

            // Migration
            echo '<div class="rl-box" style="margin-top:12px">';
                echo '<h3>'.esc_html__('Migration from other SEO plugins','ranklite').'</h3>';
                echo '<p>'.esc_html__('Open RankLite → Migration to preview and copy supported post metadata. Global templates and redirects are not imported.','ranklite').'</p>';
                echo '<p>'.esc_html__('Try Dry-Run first, then Run Full Migration. Safe & non-destructive.','ranklite').'</p>';
            echo '</div>';

            // Troubleshooting
            echo '<div class="rl-box" style="margin-top:12px">';
                echo '<h3>'.esc_html__('Troubleshooting','ranklite').'</h3>';
                echo '<ul class="rl-list">';
                    echo '<li><strong>'.esc_html__('Sitemap 404:','ranklite').'</strong> '.esc_html__('Flush permalinks (save Permalinks), or use fallback URL, or switch to core sitemap.','ranklite').'</li>';
                    echo '<li><strong>'.esc_html__('Duplicate meta tags:','ranklite').'</strong> '.esc_html__('Disable overlapping features in other SEO plugins/theme.','ranklite').'</li>';
                    echo '<li><strong>'.esc_html__('Title not changing:','ranklite').'</strong> '.esc_html__('Some themes hardcode <title>. Enable “title-tag” support or let RankLite print the tag.','ranklite').'</li>';
                echo '</ul>';
            echo '</div>';
        echo '</div>';

    echo '</div>'; // grid

    

    echo '</div>'; // wrap
}


    /* ===========================
     * FIELDS (form renderers)
     * ===========================
     */

    /** Homepage overrides (title/description). */
    public static function field_home(){
    $opts  = ranklite_get_options();
    $title = $opts['home_override']['title'] ?? '';
    $desc  = $opts['home_override']['desc']  ?? '';
    ?>
    <p><label><strong><?php esc_html_e('Homepage Title','ranklite');?></strong><br>
        <input type="text"
               name="ranklite_options[home_override][title]"
               class="regular-text"
               value="<?php echo esc_attr( $title ); ?>"
               maxlength="300">
        <span class="ranklite-counter" id="rlc-home-title"></span>
    </label></p>

    <p><label><strong><?php esc_html_e('Homepage Meta Description','ranklite');?></strong><br>
        <textarea name="ranklite_options[home_override][desc]"
                  rows="3"
                  class="large-text"
                  maxlength="500"><?php
            echo esc_textarea( $desc );
        ?></textarea>
        <span class="ranklite-counter" id="rlc-home-desc"></span>
    </label></p>

        <p class="description"><?php esc_html_e('These override the homepage only. Leave blank to fall back to the template below.','ranklite');?></p>

        
        <?php
    }

    /** Title template fields. */
    public static function field_templates(){
    $opts       = ranklite_get_options();
    $title_post = $opts['templates']['post']['title'] ?? '';
    $title_page = $opts['templates']['page']['title'] ?? '';
    $title_home = $opts['templates']['home']['title'] ?? '';
    ?>
    <p><label><strong><?php esc_html_e('Post Title Template','ranklite');?></strong><br>
        <input type="text"
               name="ranklite_options[templates][post][title]"
               class="regular-text"
               value="<?php echo esc_attr( $title_post ); ?>"
               placeholder="%post_title% | %site_name%">
    </label></p>
    <p><label><strong><?php esc_html_e('Page Title Template','ranklite');?></strong><br>
        <input type="text"
               name="ranklite_options[templates][page][title]"
               class="regular-text"
               value="<?php echo esc_attr( $title_page ); ?>"
               placeholder="%post_title% | %site_name%">
    </label></p>
    <p><label><strong><?php esc_html_e('Homepage Title Template','ranklite');?></strong><br>
        <input type="text"
               name="ranklite_options[templates][home][title]"
               class="regular-text"
               value="<?php echo esc_attr( $title_home ); ?>"
               placeholder="%site_name% | %tagline%">
    </label></p>
        <p class="description">
    <?php
    printf(
        /* translators: 1: post title token, 2: site name token, 3: tagline token, 4: separator token */
        esc_html__( 'Tokens: %1$s, %2$s, %3$s, %4$s', 'ranklite' ),
        '%post_title%',
        '%site_name%',
        '%tagline%',
        '%sep%'
    );
    ?>
</p>


        <?php
    }


    /** Indexing rules checkboxes. */
    public static function field_indexing(){
        $opts = ranklite_get_options();
        $idx  = isset($opts['indexing_rules']) && is_array($opts['indexing_rules']) ? $opts['indexing_rules'] : [];

        $fields = array(
            'home_index'           => __('Index homepage','ranklite'),
            'author_index'         => __('Index author archives','ranklite'),
            'date_index'           => __('Index date archives','ranklite'),
            'search_index'         => __('Index search results pages','ranklite'),
            'notfound_index'       => __('Index 404 pages','ranklite'),
            'paginate_index'       => __('Index pagination pages (/page/2+)','ranklite'),
            'attachments_redirect' => __('Redirect attachment pages to parent','ranklite'),
        );
        foreach ( $fields as $key => $label ){
            $val = ! empty( $idx[$key] ) ? 1 : 0;
            echo '<label style="display:block;margin-bottom:6px"><input type="checkbox" name="ranklite_options[indexing_rules]['.esc_attr($key).']" value="1" '.checked(1,$val,false).'> '.esc_html($label).'</label>';
        } ?>
        

        <?php
    }

/**
 * Render the Sitemaps settings field group (enable/disable and mode).
 */
public static function field_sitemaps() {
    $opts  = (array) ranklite_get_options();
    $value = isset( $opts['sitemaps']['simple_limit'] ) ? (int) $opts['sitemaps']['simple_limit'] : 200;
    ?>
    <label>
        <input type="checkbox"
               name="ranklite_options[sitemaps][enabled]"
               value="1"
            <?php checked( 1, ! empty( $opts['sitemaps']['enabled'] ) ); ?>>
        <?php esc_html_e( 'Enable XML sitemaps for this site', 'ranklite' ); ?>
    </label>

    <p style="margin-top:8px">
        <label>
            <input type="radio"
                   name="ranklite_options[sitemaps][use_core]"
                   value="0"
                <?php checked( 0, (int) ( $opts['sitemaps']['use_core'] ?? 0 ) ); ?>>
            <?php esc_html_e( 'Use RankLite sitemaps (custom, pretty /sitemap.xml)', 'ranklite' ); ?>
        </label><br>
        <label>
            <input type="radio"
                   name="ranklite_options[sitemaps][use_core]"
                   value="1"
                <?php checked( 1, (int) ( $opts['sitemaps']['use_core'] ?? 0 ) ); ?>>
            <?php esc_html_e( 'Use WordPress core sitemap (wp-sitemap.xml)', 'ranklite' ); ?>
        </label>
    </p>

    <p>
        <label>
            <input type="checkbox"
                   name="ranklite_options[sitemaps][simple]"
                   value="1"
                <?php checked( 1, ! empty( $opts['sitemaps']['simple'] ) ); ?>>
            <?php esc_html_e( 'Use simple single-file sitemap (instead of index)', 'ranklite' ); ?>
        </label>
    </p>

    <div style="margin-left:1.5em">
        <label>
            <?php esc_html_e( 'Max URLs in single-file (0 = no cap):', 'ranklite' ); ?>
            <input type="number"
                   min="0"
                   step="1"
                   style="width:100px"
                   name="ranklite_options[sitemaps][simple_limit]"
                   value="<?php echo esc_attr( $value ); ?>">
        </label>
    </div>

    <p style="margin-top:12px">
        <strong><?php esc_html_e( 'Include post types', 'ranklite' ); ?></strong><br>
        <label>
            <input type="checkbox"
                   name="ranklite_options[sitemaps][include][post]"
                   value="1"
                <?php checked( 1, ! empty( $opts['sitemaps']['include']['post'] ) ); ?>>
            <?php esc_html_e( 'Posts', 'ranklite' ); ?>
        </label>
        <label>
            <input type="checkbox"
                   name="ranklite_options[sitemaps][include][page]"
                   value="1"
                <?php checked( 1, ! empty( $opts['sitemaps']['include']['page'] ) ); ?>>
            <?php esc_html_e( 'Pages', 'ranklite' ); ?>
        </label>
    </p>

<p style="margin-top:12px">
    <strong><?php esc_html_e( 'Include taxonomies', 'ranklite' ); ?></strong><br>

    <label>
        <input type="checkbox"
               name="ranklite_options[sitemaps][include][category]"
               value="1"
            <?php checked( 1, ! empty( $opts['sitemaps']['include']['category'] ) ); ?>>
        <?php esc_html_e( 'Categories', 'ranklite' ); ?>
    </label>

    <label>
        <input type="checkbox"
               name="ranklite_options[sitemaps][include][post_tag]"
               value="1"
            <?php checked( 1, ! empty( $opts['sitemaps']['include']['post_tag'] ) ); ?>>
        <?php esc_html_e( 'Tags', 'ranklite' ); ?>
    </label>
</p>

    <p>
        <label>
            <input type="checkbox"
                   name="ranklite_options[sitemaps][include_images]"
                   value="1"
                <?php checked( 1, ! empty( $opts['sitemaps']['include_images'] ) ); ?>>
            <?php esc_html_e( 'Include featured images (basic)', 'ranklite' ); ?>
        </label>
    </p>

    <p class="description">
        <?php esc_html_e( 'Submit the active sitemap in Google Search Console or Bing Webmaster Tools. It helps discovery, but does not guarantee indexing.', 'ranklite' ); ?>
        <a href="https://ranklite.org/docs/sitemaps/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the sitemap guide', 'ranklite' ); ?></a>
    </p>

    <p class="description">
        <?php esc_html_e( 'Sitemap URL: /sitemap.xml (pretty) or ?ranklite_sitemap=index (fallback). Toggle the simple mode to switch between index and single-file.', 'ranklite' ); ?>
    </p>
    <?php
}

/**
 * Render the Schema settings field group for Organization/Person and basic toggles.
 */
public static function field_schema(){
    $o = ranklite_get_options();
    $s = ( isset($o['schema']) && is_array($o['schema']) ) ? $o['schema'] : [];

    ?>
    <p>
      <label>
        <input type="checkbox" name="ranklite_options[schema][enabled]" value="1" <?php checked(1, !empty($s['enabled'])); ?>>
        <?php esc_html_e('Enable RankLite schema output (JSON-LD)','ranklite'); ?>
      </label>
    </p>

    <fieldset style="margin:10px 0 0 0;padding:10px;border:1px solid #ddd;max-width:720px">
      <legend><strong><?php esc_html_e('Blocks','ranklite'); ?></strong></legend>
      <label>
  <input type="checkbox" name="ranklite_options[schema][website]" value="1" <?php checked( 1, ! empty( $s['website'] ) ); ?>>
  <?php esc_html_e( 'WebSite', 'ranklite' ); ?>
</label><br>

<label>
  <input type="checkbox" name="ranklite_options[schema][breadcrumbs]" value="1" <?php checked( 1, ! empty( $s['breadcrumbs'] ) ); ?>>
  <?php esc_html_e( 'Breadcrumbs (singular)', 'ranklite' ); ?>
</label><br>

<label>
  <input type="checkbox" name="ranklite_options[schema][article]" value="1" <?php checked( 1, ! empty( $s['article'] ) ); ?>>
  <?php esc_html_e( 'Article (posts)', 'ranklite' ); ?>
</label>

      <p style="margin-top:10px">
  <label>
    <input type="checkbox" name="ranklite_options[schema][exclusive]" value="1" <?php checked(1, !empty($s['exclusive'])); ?>>
    <?php esc_html_e('Only RankLite schema (remove other plugins’ JSON-LD on the front-end)','ranklite'); ?>
  </label>
</p>
<p class="description">
  <?php esc_html_e('Keeps only JSON-LD blocks that are marked with “RankLite schema” or “RankLite Pro schema” comments. All other application/ld+json blocks will be removed.','ranklite'); ?>
</p>
    </fieldset>

    <fieldset style="margin:10px 0 0 0;padding:10px;border:1px solid #ddd;max-width:720px">
      <legend><strong><?php esc_html_e('Identity','ranklite'); ?></strong></legend>
      <p>
        <label><?php esc_html_e('Type','ranklite'); ?>
          <select name="ranklite_options[schema][org_type]">
            <?php foreach (['Organization','Person'] as $t): ?>
              <option value="<?php echo esc_attr($t); ?>" <?php selected($t, $s['org_type'] ?? 'Organization'); ?>><?php echo esc_html($t); ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </p>


      <p>
        <label><?php esc_html_e('Name (optional, defaults to Site Title)','ranklite'); ?>
          <input type="text" class="regular-text" name="ranklite_options[schema][org_name]" value="<?php echo esc_attr($s['org_name'] ?? ''); ?>">
        </label>
      </p>

      <?php
      // --- Social profiles (sameAs)
      $sameas = ( isset($s['sameas']) && is_array($s['sameas']) ) ? array_values(array_filter($s['sameas'])) : [''];
      ?>
      <p><strong><?php esc_html_e('Social profiles (sameAs)','ranklite'); ?></strong></p>
      <div id="ranklite-sameas-wrap">
        <?php foreach ($sameas as $url): ?>
          <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px">
            <input type="url" class="regular-text" name="ranklite_options[schema][sameas][]" value="<?php echo esc_attr($url); ?>" placeholder="https://twitter.com/your">
            <button type="button" class="button ranklite-sameas-remove"><?php esc_html_e('Remove','ranklite'); ?></button>
          </div>
        <?php endforeach; ?>
      </div>
      <p><button type="button" class="button" id="ranklite-sameas-add"><?php esc_html_e('Add profile','ranklite'); ?></button></p>
      <p class="description"><?php esc_html_e('Add full URLs to your official social profiles (Twitter/X, Instagram, LinkedIn, YouTube, etc.).','ranklite'); ?></p>
    </fieldset>
<?php
$has_faq   = function_exists('register_block_type') && \WP_Block_Type_Registry::get_instance()->is_registered( 'ranklite/faq' );
$has_howto = function_exists('register_block_type') && \WP_Block_Type_Registry::get_instance()->is_registered( 'ranklite/howto' );
?>
<div class="ranklite-note" style="margin-top:10px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:12px;">
  <strong><?php esc_html_e('FAQ & HowTo schema','ranklite'); ?> — </strong>
  <?php esc_html_e('These are generated automatically when you insert the “RankLite FAQ” or “RankLite HowTo” block in the editor. No extra settings are required here.','ranklite'); ?>
  <br>
  <span class="description">
    <?php
    if ( $has_faq || $has_howto ) {
      esc_html_e('In the post/page editor, click “+”, search for “RankLite” to add the blocks. The JSON-LD is rendered on the front-end automatically.', 'ranklite');
    } else {
      esc_html_e('Blocks not detected. Make sure RankLite blocks are loaded, then add them from the editor (“+” → search “RankLite”).', 'ranklite');
    }
    ?>
  </span>
</div>

    <?php
    $logo_id  = isset($s['logo_id']) ? (int)$s['logo_id'] : 0;
    $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
    ?>

    <fieldset style="margin:10px 0 0 0;padding:10px;border:1px solid #ddd;max-width:720px">
      <legend><strong><?php esc_html_e('Branding Logo','ranklite'); ?></strong></legend>
      <div style="display:flex;gap:12px;align-items:center;">
        <div id="ranklite-logo-preview" style="min-width:120px;min-height:120px;background:#f7f7f7;border:1px solid #ddd;display:flex;align-items:center;justify-content:center;overflow:hidden">
          <?php if ( $logo_url ): ?>
            <img src="<?php echo esc_url($logo_url); ?>" alt="" style="max-width:100%;height:auto" />
          <?php else: ?>
            <span style="opacity:.6"><?php esc_html_e('No logo selected','ranklite'); ?></span>
          <?php endif; ?>
        </div>
        <div>
          <input type="hidden" id="ranklite-logo-id" name="ranklite_options[schema][logo_id]" value="<?php echo (int) $logo_id; ?>">
          <button type="button" class="button" id="ranklite-logo-choose"><?php esc_html_e('Choose Logo','ranklite'); ?></button>
          <button type="button" class="button" id="ranklite-logo-remove" <?php disabled( $logo_id === 0 ); ?>><?php esc_html_e('Remove','ranklite'); ?></button>
          <p class="description" style="margin-top:6px"><?php esc_html_e('Pick an image from the Media Library. Optional but recommended for rich results.','ranklite'); ?></p>
        </div>
      </div>
    </fieldset>

    <fieldset style="margin:10px 0 0 0;padding:10px;border:1px solid #ddd;max-width:720px">
      <legend><strong><?php esc_html_e('Site Search','ranklite'); ?></strong></legend>
      <label><input type="checkbox" name="ranklite_options[schema][search_enabled]" value="1" <?php checked(1, !empty($s['search_enabled'])); ?>> SearchAction</label>
      <p>
        <label><?php esc_html_e('Query var','ranklite'); ?>
          <input type="text" class="small-text" name="ranklite_options[schema][search_param]" value="<?php echo esc_attr($s['search_param'] ?? 's'); ?>">
          <span class="description"><?php esc_html_e('Usually "s" unless you use a custom search route.','ranklite'); ?></span>
        </label>
      </p>
      

    </fieldset>

    
    <?php
  
}


  /**
 * Render Analytics settings (GA4, Anonymize IP, consent hint).
 */
public static function field_analytics(){
     $o = ranklite_get_options();
 	$a = ( isset($o['analytics']) && is_array($o['analytics']) ) ? $o['analytics'] : [];
    $home = home_url('/');
    ?>
    <h4 style="margin:0 0 8px"><?php esc_html_e('Tracking','ranklite'); ?></h4>
    <p>
        <label><strong><?php esc_html_e('Google Analytics 4 Measurement ID','ranklite'); ?></strong><br>
            <input type="text" class="regular-text" name="ranklite_options[analytics][ga4_id]" value="<?php echo esc_attr($a['ga4_id'] ?? ''); ?>" placeholder="G-XXXXXXXXXX">
        </label>
        <label style="margin-left:12px">
            <input type="checkbox" name="ranklite_options[analytics][ga4_anonymize_ip]" value="1" <?php checked(1, !empty($a['ga4_anonymize_ip'])); ?>>
            <?php esc_html_e('Anonymize IP','ranklite'); ?>
        </label>
    </p>
    <p>
        <label><strong><?php esc_html_e('Google Tag Manager Container ID (optional)','ranklite'); ?></strong><br>
            <input type="text" class="regular-text" name="ranklite_options[analytics][gtm_id]" value="<?php echo esc_attr($a['gtm_id'] ?? ''); ?>" placeholder="GTM-XXXXXXX">
        </label>
        <span class="description" style="margin-left:8px"><?php esc_html_e('If GTM is set, it loads in addition to GA4 (or you can manage GA inside GTM).','ranklite'); ?></span>
    </p>

    <hr style="margin:16px 0">
<h4 style="margin:0 0 8px"><?php esc_html_e('Site Verification (paste only the meta tag content)','ranklite'); ?></h4>

<div class="ranklite-card" style="max-width:920px">
  <p>
    <label><strong><?php esc_html_e('Google Search Console','ranklite'); ?></strong><br>
      <input type="text" class="regular-text"
        name="ranklite_options[analytics][gsc_verification]"
        value="<?php echo esc_attr($a['gsc_verification'] ?? ''); ?>"
        placeholder="<?php esc_attr_e('from <meta name=\"google-site-verification\" content=\"…\">','ranklite'); ?>">
    </label><br>
    <a class="button" target="_blank" rel="noopener"
       href="<?php echo esc_url( 'https://search.google.com/search-console?resource_id=' . rawurlencode( $home ) ); ?>">
      <?php esc_html_e('Open Search Console','ranklite'); ?>
    </a>
  </p>

  <p>
    <label><strong><?php esc_html_e('Bing Webmaster Tools','ranklite'); ?></strong><br>
      <input type="text" class="regular-text"
        name="ranklite_options[analytics][bing_verification]"
        value="<?php echo esc_attr($a['bing_verification'] ?? ''); ?>"
        placeholder="<?php esc_attr_e('from <meta name=\"msvalidate.01\" content=\"…\">','ranklite'); ?>">
    </label><br>
    <a class="button" target="_blank" rel="noopener"
       href="<?php echo esc_url( 'https://www.bing.com/webmasters/home' ); ?>">
      <?php esc_html_e('Open Bing Webmaster Tools','ranklite'); ?>
    </a>
  </p>

  <p>
    <label><strong><?php esc_html_e('Pinterest','ranklite'); ?></strong><br>
      <input type="text" class="regular-text"
        name="ranklite_options[analytics][pinterest_verification]"
        value="<?php echo esc_attr($a['pinterest_verification'] ?? ''); ?>"
        placeholder="<?php esc_attr_e('from <meta name=\"p:domain_verify\" content=\"…\">','ranklite'); ?>">
    </label><br>
    <a class="button" target="_blank" rel="noopener"
       href="<?php echo esc_url( 'https://www.pinterest.com/' ); ?>">
      <?php esc_html_e('Open Pinterest','ranklite'); ?>
    </a>
  </p>

  <p>
    <label><strong><?php esc_html_e('Facebook Business (Domain Verification)','ranklite'); ?></strong><br>
      <input type="text" class="regular-text"
        name="ranklite_options[analytics][facebook_domain_verification]"
        value="<?php echo esc_attr($a['facebook_domain_verification'] ?? ''); ?>"
        placeholder="<?php esc_attr_e('from <meta name=\"facebook-domain-verification\" content=\"…\">','ranklite'); ?>">
    </label><br>
    <a class="button" target="_blank" rel="noopener"
       href="<?php echo esc_url( 'https://business.facebook.com/settings/' ); ?>">
      <?php esc_html_e('Open Facebook Business','ranklite'); ?>
    </a>
  </p>

  <p class="description">
    <strong><?php esc_html_e('Tip:','ranklite'); ?></strong>
    <?php esc_html_e('Choose the HTML tag verification method and paste only the meta tag “content” value. RankLite will output the correct meta on all pages.','ranklite'); ?>
  </p>
</div>


<hr style="margin:16px 0">
<h4 style="margin:0 0 8px"><?php esc_html_e('Google Consent Mode v2','ranklite'); ?></h4>
<p>
  <label>
    <input type="checkbox" name="ranklite_options[analytics][consent_mode][enabled]" value="1"
           <?php checked(1, !empty(($a['consent_mode']['enabled'] ?? 0))); ?>>
    <?php esc_html_e('Enable Consent Mode signals (recommended for EU/EEA or when using Google Ads)','ranklite'); ?>
  </label>
</p>
<p>
  <label><strong><?php esc_html_e('Default consent preset (before user choice)','ranklite'); ?></strong><br>
    <select name="ranklite_options[analytics][consent_mode][preset]">
      <?php
      $preset = $a['consent_mode']['preset'] ?? 'deny_ads';
      foreach (['deny_all'=>__('Deny all storage (strict)','ranklite'),
                'deny_ads'=>__('Deny ads, allow analytics','ranklite')] as $k=>$label){
        echo '<option value="'.esc_attr($k).'" '.selected($k,$preset,false).'>'.esc_html($label).'</option>';
      }
      ?>
    </select>
  </label>
  <span class="description" style="margin-left:8px">
    <?php esc_html_e('This is applied until your cookie/banner tool updates consent.','ranklite'); ?>
  </span>
</p>
<hr style="margin:16px 0">
<h4 style="margin:0 0 8px"><?php esc_html_e('RankLite Consent Banner','ranklite'); ?></h4>
<p class="description" style="margin:6px 0">
  <?php esc_html_e('Lightweight popup that appears only when Consent Mode is enabled. Stores choice in the browser and updates Google Consent Mode.','ranklite'); ?>
</p>
<p>
  <label>
    <input type="checkbox" name="ranklite_options[analytics][consent_banner][enabled]" value="1"
      <?php checked(1, !empty($a['consent_banner']['enabled'] ?? 0)); ?>>
    <?php esc_html_e('Enable built-in consent banner','ranklite'); ?>
  </label>
</p>
<p>
  <label><strong><?php esc_html_e('Message','ranklite'); ?></strong><br>
    <textarea class="large-text" rows="2" name="ranklite_options[analytics][consent_banner][message]"><?php echo esc_textarea($a['consent_banner']['message'] ?? ''); ?></textarea>
  </label>
</p>
<p style="display:flex;gap:12px;flex-wrap:wrap">
  <label><strong><?php esc_html_e('Accept label','ranklite'); ?></strong><br>
    <input type="text" class="regular-text" name="ranklite_options[analytics][consent_banner][accept_label]" value="<?php echo esc_attr($a['consent_banner']['accept_label'] ?? 'Accept'); ?>">
  </label>
  <label><strong><?php esc_html_e('Reject label','ranklite'); ?></strong><br>
    <input type="text" class="regular-text" name="ranklite_options[analytics][consent_banner][reject_label]" value="<?php echo esc_attr($a['consent_banner']['reject_label'] ?? 'Reject'); ?>">
  </label>
  <label><strong><?php esc_html_e('Manage label','ranklite'); ?></strong><br>
    <input type="text" class="regular-text" name="ranklite_options[analytics][consent_banner][manage_label]" value="<?php echo esc_attr($a['consent_banner']['manage_label'] ?? 'Manage cookies'); ?>">
  </label>
</p>
<div class="ranklite-note">
  <strong><?php esc_html_e('Tip:','ranklite'); ?></strong>
  <?php esc_html_e('Add a “Manage cookies” link anywhere on your site with this URL-less action:','ranklite'); ?>
  <code>javascript:window.RankLiteConsent && RankLiteConsent.open()</code>
</div>

    <?php
}

  
  /**
 * Render robots.txt virtual output preview and toggles.
 */
public static function field_robots(){
    $opts = ranklite_get_options(); ?>
    <textarea name="ranklite_options[robots_txt]" rows="8" style="width:100%;max-width:800px" placeholder="User-agent: *
Disallow: "><?php echo esc_textarea( $opts['robots_txt'] ?? '' );?></textarea>
    <p class="description"><?php esc_html_e('Served virtually at /robots.txt. Leave blank to output safe defaults.','ranklite');?></p>
    <?php
}

 
  
  





}




add_action('admin_notices', function(){
    if ( ! current_user_can('manage_options') ) return;

    /* Reading admin page slug only; no state change.
     * phpcs:ignore WordPress.Security.NonceVerification.Recommended */
    $page = isset($_GET['page']) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page !== 'ranklite-sitemaps' ) return;

    $opts = ranklite_get_options();
    if ( empty( $opts['sitemaps']['enabled'] ) ) return;

    $pretty  = home_url('/sitemap.xml');
    $resp    = wp_remote_head( $pretty, array('timeout'=>3) );
    $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);

    if ( empty( $opts['sitemaps']['use_core'] ) ){
    if ( $code !== 200 ){
        $fallback = add_query_arg( 'ranklite_sitemap', 'index', home_url('/') );
        $message = sprintf(
            /* translators: 1: sitemap URL, 2: HTTP status code */
            __( 'Pretty sitemap URL %1$s is not reachable (HTTP %2$d).', 'ranklite' ),
            '<code>' . esc_html( $pretty ) . '</code>',
            $code
        );


$extra  = __( 'Fallback URL works in most setups.', 'ranklite' );
$hint   = __( 'If you cannot edit Nginx, switch to “Use WordPress core sitemap” below; we will redirect /sitemap.xml to /wp-sitemap.xml.', 'ranklite' );

echo '<div class="notice notice-warning"><p><strong>RankLite:</strong> ' . wp_kses_post( $message . ' ' . $extra . ' ' . $hint ) . '</p></div>';

        }
    } else {
        $core  = home_url('/wp-sitemap.xml');
        $resp2 = wp_remote_head( $core, array('timeout'=>3) );
        $code2 = is_wp_error($resp2) ? 0 : (int) wp_remote_retrieve_response_code($resp2);
        if ( $code2 !== 200 ){
            echo '<div class="notice notice-error"><p><strong>RankLite:</strong> WordPress core sitemap <code>'.esc_html($core).'</code> is not reachable (HTTP '.esc_html($code2).'). ';
            echo 'Please check permalinks and server routing.</p></div>';
        }
    }
});

   