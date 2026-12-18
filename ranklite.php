<?php
/**
 * Plugin Name: RankLite – Fast, Clean SEO
 * Plugin URI:  https://ranklite.org
 * Description: Lightweight SEO plugin with titles, meta, sitemaps, schema, and simple analytics integrations.
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * Version:     1.0.5
 * Author:      RankLite
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ranklite
 * Domain Path: /languages
 */

/**
 * Bootstrap file for RankLite.
 *
 * Responsibilities:
 * - Define constants, load textdomain.
 * - Register activation/deactivation hooks.
 * - Initialize core modules (Admin, Meta, Social, Sitemaps, Schema, etc).
 *
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'RANKLITE_VERSION', '1.0.5' );
define( 'RANKLITE_FILE', __FILE__ );
define( 'RANKLITE_DIR', plugin_dir_path( __FILE__ ) );
define( 'RANKLITE_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'RankLite requires PHP 7.4 or higher.', 'ranklite' );
		echo '</p></div>';
	} );
	return;
}

global $wp_version;
if ( version_compare( $wp_version, '5.8', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'RankLite requires WordPress 5.8 or higher.', 'ranklite' );
		echo '</p></div>';
	} );
	return;
}






// Includes (ensure these file names/paths exist)
require_once RANKLITE_DIR . 'inc/functions-helpers.php';   
require_once RANKLITE_DIR . 'inc/class-ranklite-sitemaps.php';

// Ensure sitemap rewrites + routing are registered on every request.
if ( class_exists( 'RankLite_Sitemaps' ) ) {
    RankLite_Sitemaps::init();
}

require_once RANKLITE_DIR . 'inc/class-ranklite-meta.php';
require_once RANKLITE_DIR . 'inc/class-ranklite-admin.php';
require_once RANKLITE_DIR . 'inc/class-ranklite-import-service.php';

if ( is_admin() ) {
    require_once RANKLITE_DIR . 'inc/class-ranklite-import-controller.php';
    require_once RANKLITE_DIR . 'inc/class-ranklite-seo-health.php';
    RankLite_SEO_Health::init();
}

require_once RANKLITE_DIR . 'inc/class-ranklite-social.php';
RankLite_Social::init();

require_once RANKLITE_DIR . 'inc/class-ranklite-settings-transfer.php';
if ( is_admin() ) {
    RankLite_Settings_Transfer::init();
}

require_once RANKLITE_DIR . 'inc/class-ranklite-analytics-output.php';
RankLite_Analytics_Output::init();

require_once RANKLITE_DIR . 'inc/class-ranklite-meta-hygiene.php';
RankLite_Meta_Hygiene::init();

require_once RANKLITE_DIR . 'inc/class-ranklite-exclusivity.php';
RankLite_Exclusivity::init();


// Load RankLite schema (Identity, WebSite/SearchAction, Article, Breadcrumbs)
if ( ! did_action( 'ranklite_schema_bootstrapped' ) ) {
    require_once RANKLITE_DIR . 'inc/class-ranklite-schema.php';
    if ( class_exists( 'RankLite_Schema' ) ) {
        RankLite_Schema::init();
        do_action( 'ranklite_schema_bootstrapped' );
    }
}

// Load Bulk Editor
require_once plugin_dir_path(__FILE__) . 'inc/class-ranklite-bulk-editor.php';

// Load Redirect
require_once __DIR__ . '/inc/class-ranklite-redirects.php';
add_action( 'plugins_loaded', [ 'RankLite_Redirects', 'init' ] );

// FAQ HOWTO
require_once __DIR__ . '/inc/class-ranklite-blocks.php';



/** i18n
 * Since WP 4.6, plugins on WordPress.org are auto-loaded for translations.
 * Intentionally not calling load_plugin_textdomain().
 */

/** Init */
add_action( 'init',        [ 'RankLite_Sitemaps', 'init' ] );
add_action( 'init',        [ 'RankLite_Meta',     'init' ] );
add_action( 'admin_init',  [ 'RankLite_Admin',    'init' ] );
add_action( 'admin_menu',  [ 'RankLite_Admin',    'menu' ] );



/** Activation/Deactivation */
register_activation_hook( RANKLITE_FILE, function(){
	// Ensure options exist (safe idempotent)
	if ( ! get_option( 'ranklite_options' ) ) {
		add_option( 'ranklite_options', ranklite_default_options(), '', false );
	}
	// Register sitemap tags/rules then flush once
	if ( class_exists( 'RankLite_Sitemaps' ) ) {
		RankLite_Sitemaps::add_rewrite_tags();
		RankLite_Sitemaps::add_rewrites();
	}
	flush_rewrite_rules();
});

register_deactivation_hook( RANKLITE_FILE, function(){
	flush_rewrite_rules();
});



/** Flush rewrites when sitemap settings change */
add_action( 'update_option_ranklite_options', function( $old, $new ){
	$o = $old['sitemaps'] ?? [];
	$n = $new['sitemaps'] ?? [];
	foreach ( ['enabled','use_core','simple','simple_limit','include','include_images'] as $k ){
		if ( ( $o[$k] ?? null ) !== ( $n[$k] ?? null ) ){
			RankLite_Sitemaps::add_rewrite_tags();
			RankLite_Sitemaps::add_rewrites();
			flush_rewrite_rules();
			break;
		}
	}
}, 20, 2 );

/** Disable core sitemaps when RankLite is serving them */
add_filter( 'wp_sitemaps_enabled', function( $enabled ){
	$opts = ranklite_get_options();
	return ( ! empty( $opts['sitemaps']['enabled'] ) && empty( $opts['sitemaps']['use_core'] ) ) ? false : $enabled;
}, 10, 1 );

/** Redirect between /sitemap.xml and /wp-sitemap.xml based on mode */
add_action( 'template_redirect', function(){
	if ( is_admin() ) return;
	$opts = ranklite_get_options();
	if ( empty( $opts['sitemaps']['enabled'] ) ) return;

	$raw_req = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
	$req_path = wp_parse_url( home_url( $raw_req ), PHP_URL_PATH );
	$ranklite = wp_parse_url( home_url( '/sitemap.xml' ),    PHP_URL_PATH );
	$core     = wp_parse_url( home_url( '/wp-sitemap.xml' ), PHP_URL_PATH );

	if ( empty( $opts['sitemaps']['use_core'] ) ) {
		// Using RankLite → redirect core path to ours
		if ( $req_path === $core ) { wp_safe_redirect( home_url( $ranklite ), 301 ); exit; }
	} else {
		// Using core → redirect our pretty path to core
		if ( $req_path === $ranklite ) { wp_safe_redirect( home_url( $core ), 302 ); exit; }
	}
}, 1 );

/** Stop canonical redirects on our sitemap endpoints */
add_filter('redirect_canonical', function ($redirect_url, $requested) {
    if ( is_admin() ) return $redirect_url;
    $rq = (string) $requested;

    $need_skip = [
        '/sitemap.xml',
        '/wp-sitemap.xml',
        '/sitemap-post-',
        '/sitemap-page-',
        '/sitemap-video.xml',
    ];
    foreach ($need_skip as $needle) {
        if ( strpos($rq, $needle) !== false ) return false;
    }

    // plain permalink fallbacks
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset($_GET['ranklite_sitemap']) || isset($_GET['ranklite_video_sitemap']) ) return false;

    return $redirect_url;
}, 10, 2);



// RankLite Pro: Video sitemap passthrough (no rewrites needed)
add_action( 'template_redirect', function () {
    if ( is_admin() ) {
        return;
    }

    // Only proceed if the class exists.
    if ( ! class_exists( '\RankLitePro\Sitemaps\Video' ) ) {
        return;
    }

    // Let Pro decide if the feature is enabled.
    if ( method_exists( '\RankLitePro\Sitemaps\Video', 'is_enabled' ) && ! \RankLitePro\Sitemaps\Video::is_enabled() ) {
        return; // Toggle OFF → let WP handle (will 404).
    }

    // Build a robust path match (works on subdirectory installs).
    $req_raw  = isset( $_SERVER['REQUEST_URI'] )
        ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
        : '/';
    $req_path = wp_parse_url( home_url( $req_raw ), PHP_URL_PATH );
    $want     = wp_parse_url( home_url( '/sitemap-video.xml' ), PHP_URL_PATH );

    // No debug override in production builds (avoids nonce-related warnings).
$force = false;


    if ( $force || $req_path === $want ) {
        if ( method_exists( '\RankLitePro\Sitemaps\Video', 'render_and_exit' ) ) {
            \RankLitePro\Sitemaps\Video::render_and_exit();
            exit;
        }
        // Fail safe: return a clean 404 (don’t redirect to home).
        status_header( 404 );
        nocache_headers();
        exit;
    }
}, 0);





// Early router for RankLite sitemap pretty URLs (bypass rewrites/canonicals)
add_action( 'template_redirect', function () {
    if ( is_admin() ) {
        return;
    }

    $req_raw = isset( $_SERVER['REQUEST_URI'] )
        ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
        : '';
    $path    = rtrim( (string) wp_parse_url( home_url( $req_raw ), PHP_URL_PATH ), '/' );

    // Index.
    if ( '/sitemap.xml' === $path ) {
        if ( class_exists( 'RankLite_Sitemaps' ) ) {
            RankLite_Sitemaps::render_and_exit( 'index' );
        }
        status_header( 404 );
        exit;
    }

    // Parts: /sitemap-post-1.xml, /sitemap-page-2.xml, etc.
    if ( preg_match( '#^/sitemap-(post|page)-(\d+)\.xml$#', $path, $m ) ) {
        if ( class_exists( 'RankLite_Sitemaps' ) ) {
            RankLite_Sitemaps::render_and_exit( $m[1], (int) $m[2] );
        }
        status_header( 404 );
        exit;
    }
}, 0);



// Hide PRO tab in free build (optional toggle)
add_filter( 'ranklite_show_pro_tab', '__return_false' );



add_filter( 'plugin_action_links_' . plugin_basename(__FILE__), function( $links ){
    $url = admin_url( 'admin.php?page=ranklite-dashboard' );
    array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ranklite' ) . '</a>' );
    return $links;
});




// Disable the global RankLite – Meta Hygiene side metabox everywhere.
add_filter('ranklite_meta_checks_screens', function($screens){
    return []; // prevents register_box() from adding it
}, 1000);

/**
 * Enqueue RankLite meta box assets on post/product edit screens.
 *
 * @param string $hook Current admin page hook.
 */
function ranklite_enqueue_meta_assets( $hook ) {
    // Only on post edit / add-new screens.
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
    return;
}


    // Base URL for this plugin's assets.
    $asset_url = plugin_dir_url( __FILE__ );

    // CSS for meta box layout + hygiene UI.
    wp_enqueue_style(
    'ranklite-admin-meta',
    $asset_url . 'assets/admin-meta.css',
    [],
    RANKLITE_VERSION
);

    // JS for AI buttons, counters, hygiene, noindex confirm.
    wp_enqueue_script(
    'ranklite-admin-meta',
    $asset_url . 'assets/admin-meta.js',
    [ 'wp-data', 'wp-api-fetch' ],
    RANKLITE_VERSION,
    true
);

    // Localize strings for the JS.
    $i18n = array(
        'looksGood'      => __( 'Looks good!', 'ranklite' ),
        'missingTitle'   => __( 'Missing title.', 'ranklite' ),
        'titleTooLong'   => __( 'Title may be too long (60+).', 'ranklite' ),
        'missingDesc'    => __( 'Missing meta description.', 'ranklite' ),
        'descTooLong'    => __( 'Description may be too long (160+).', 'ranklite' ),
        'noH1'           => __( 'No H1 found in content.', 'ranklite' ),
        /* translators: %d is the number of H1 headings detected. */
        'multiH1'        => __( 'Multiple H1s found (%d).', 'ranklite' ),
        'confirmNoindex' => __( 'Set this page to noindex? It may be removed from search results. Continue?', 'ranklite' ),
        'confirmNoindexProduct' => __( 'Set this product to noindex? It may be removed from search results. Continue?', 'ranklite' ),
    );

    $labels = array(
        'generating'    => __( 'Generating…', 'ranklite' ),
        'generated'     => __( 'Generated ✓', 'ranklite' ),
        'failed'        => __( 'Failed ✕', 'ranklite' ),
        'noImages'      => __( 'No images found', 'ranklite' ),
        /* translators: %d is the number of images whose alt text was updated. */
        'updatedImages' => __( 'Updated %d ✓', 'ranklite' ),
    );

    wp_localize_script(
        'ranklite-admin-meta',
        'rankliteMetaL10n',
        array(
            'i18n'   => $i18n,
            'labels' => $labels,
             // Controls whether admin-meta.js wires the Pro AI buttons.
   			'aiEnabled' => ( defined( 'RANKLITE_PRO' ) && RANKLITE_PRO && apply_filters( 'ranklite_ai_available', true ) ) ? 1 : 0,

        )
    );
}
add_action( 'admin_enqueue_scripts', 'ranklite_enqueue_meta_assets' );

