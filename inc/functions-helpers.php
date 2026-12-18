<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RankLite – Helper functions & defaults
 *
 * - Defines sane, filterable defaults that match Admin/Meta classes
 * - Lightweight array merge util for deep merges
 * - Tokenizer for title templates
 * - Canonical/current URL helpers
 * - Sitemap pings
 * - XSL stylesheet URL helper
 *
 * @package RankLite
 */

/**
 * Plugin defaults (filterable).
 *
 * Keep this in sync with:
 * - RankLite_Admin::sanitize_options()
 * - RankLite_Meta::output_* / schema / analytics
 * - RankLite_Sitemaps usage
 *
 * @since 1.0.0
 *
 * @return array
 */
function ranklite_default_options() {
	return apply_filters(
		'ranklite_default_options',
		array(

			// Basic site identity bits.
			'site_identity' => array(
				'tagline'    => get_bloginfo( 'description' ),
				'default_og' => 0, // attachment ID used as OG fallback.
			),

			// Social / Open Graph defaults.
			'social' => array(
				'og_enabled'        => 1,
				'twitter_enabled'   => 1,
				'twitter_card'      => 'summary_large_image',
				'default_title'     => '', // sitewide fallback (optional).
				'default_desc'      => '', // sitewide fallback (optional).
				'fallback_image_id' => 0,  // attachment ID for global fallback image.
			),

			// Homepage explicit overrides (leave blank to fall back to templates).
			'home_override' => array(
				'title' => '',
				'desc'  => '',
			),

			// Title templates.
			'templates' => array(
				'post' => array( 'title' => '%post_title% %sep% %site_name%' ),
				'page' => array( 'title' => '%post_title% %sep% %site_name%' ),
				'home' => array( 'title' => '%site_name% %sep% %tagline%' ),
			),

			// Indexing rules (archive/special pages).
			'indexing_rules' => array(
				'home_index'           => 1,
				'author_index'         => 0,
				'date_index'           => 0,
				'search_index'         => 0,
				'notfound_index'       => 0,
				'paginate_index'       => 0,
				'attachments_redirect' => 1, // redirect attachment pages to parent.
			),

			// Sitemaps.
			'sitemaps' => array(
				'enabled'        => 1,
				'use_core'       => 0,   // defer to /wp-sitemap.xml when 1.
				'simple'         => 0,   // one-file mode vs index-of-parts.
				'simple_limit'   => 200, // 0 = no cap in simple mode.
				'include'        => array( 'post' => 1, 'page' => 1, 'category' => 0, 'post_tag' => 0, ),
				'include_images' => 0,   // add featured image <image:image>.
				'ping_google'    => 0,
				'ping_bing'      => 0,
			),

			// Schema.org (JSON-LD).
			'schema' => array(
				'enabled'        => 1,                // master toggle.
				'website'        => 1,                // WebSite on home.
				'breadcrumbs'    => 1,                // BreadcrumbList.
				'article'        => 1,                // Article on posts.
				'org_type'       => 'Organization',   // Organization|Person.
				'org_name'       => '',               // fallback: site title.
				'logo_id'        => 0,                // attachment ID.
				'search_enabled' => 1,                // WebSite SearchAction.
				'search_param'   => 's',              // search query var.
				'exclusive'      => 0,                // Only RankLite schema checkbox.
			),

			// Analytics & site verifications.
			'analytics' => array(

				// GA4 / GTM.
				'ga4_id'           => '', // e.g. G-XXXXXXXXXX.
				'ga4_anonymize_ip' => 1,  // GDPR-friendly default.
				'gtm_id'           => '', // e.g. GTM-XXXXXXX.

				// Site verification meta (paste content only).
				'gsc_verification'             => '',
				'bing_verification'            => '',
				'pinterest_verification'       => '',
				'facebook_domain_verification' => '',

				// Consent Mode v2 defaults (updated by banner or your CMP).
				'consent_mode' => array(
					'enabled' => 0,          // turn on Consent Mode signals.
					'preset'  => 'deny_ads', // deny_all | deny_ads.
				),

				// Built-in lightweight consent banner (shown only if consent_mode.enabled=1).
				'consent_banner' => array(
					'enabled'      => 0,
					'message'      => 'We use cookies to improve your experience. You can accept or reject analytics and advertising cookies.',
					'accept_label' => 'Accept',
					'reject_label' => 'Reject',
					'manage_label' => 'Manage cookies',
				),
			),

			// robots.txt (virtual). When empty, we output safe defaults.
			'robots_txt' => '',
		)
	);
}

/**
 * Deep merge $b into $a (arrays only).
 * Later keys from $b overwrite earlier values in $a.
 *
 * @since 1.0.0
 *
 * @param array $a Base array.
 * @param array $b Overlay array.
 * @return array
 */
function ranklite_array_deep_merge( $a, $b ) {
	foreach ( (array) $b as $k => $v ) {
		if ( is_array( $v ) ) {
			$a[ $k ] = ranklite_array_deep_merge(
				isset( $a[ $k ] ) && is_array( $a[ $k ] ) ? $a[ $k ] : array(),
				$v
			);
		} else {
			$a[ $k ] = $v;
		}
	}
	return $a;
}

/**
 * Retrieve merged options (defaults → saved).
 *
 * @since 1.0.0
 *
 * @return array
 */
function ranklite_get_options() {
	$defs = ranklite_default_options();
	$opt  = get_option( 'ranklite_options', array() );
	if ( ! is_array( $opt ) ) {
		$opt = array();
	}
	return ranklite_array_deep_merge( $defs, $opt );
}

/**
 * Replace tokens in title templates.
 * Supported: %site_name%, %tagline%, %sep%, %post_title%.
 *
 * @since 1.0.0
 *
 * @param string $template Template string.
 * @param array  $args     Additional args (e.g. post_title).
 * @return string
 */
function ranklite_tokenize( $template, $args = array() ) {
	$site_name = get_bloginfo( 'name' );
	$site_tag  = get_bloginfo( 'description' );
	$sep       = '–'; // visual separator.

	$map = array(
		'%site_name%' => $site_name,
		'%tagline%'   => $site_tag,
		'%sep%'       => $sep,
	);

	if ( isset( $args['post_title'] ) ) {
		$map['%post_title%'] = $args['post_title'];
	}

	return trim( str_replace( array_keys( $map ), array_values( $map ), (string) $template ) );
}

/**
 * Sanitize meta description for safe <meta> output.
 *
 * @since 1.0.0
 *
 * @param string $text Raw description.
 * @return string
 */
function ranklite_sanitize_desc( $text ) {
	$text = wp_strip_all_tags( (string) $text, true );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	return $text;
}

/**
 * Best-effort current URL (frontend).
 *
 * @since 1.0.0
 *
 * @return string
 */
function ranklite_current_url() {
	$scheme = is_ssl() ? 'https://' : 'http://';

	// Prefer HTTP_HOST, fall back to site host.
	$host = isset( $_SERVER['HTTP_HOST'] )
		? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) )
		: wp_parse_url( home_url(), PHP_URL_HOST );

	$req = isset( $_SERVER['REQUEST_URI'] )
		? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
		: '/';

	return $scheme . $host . $req;
}

/**
 * Canonical URL for current request or a given post.
 *
 * @since 1.0.0
 *
 * @param int $post_id Optional post ID.
 * @return string
 */
function ranklite_saved_description( $post_id ) {
	$value = get_post_meta( $post_id, '_ranklite_description', true );
	if ( '' === $value && ! metadata_exists( 'post', $post_id, '_ranklite_description' ) ) {
		$value = get_post_meta( $post_id, '_ranklite_desc', true );
	}
	return is_string( $value ) ? $value : '';
}

/** Validate a manually chosen HTTP(S) canonical, without requesting the URL. */
function ranklite_clean_canonical( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '~^https?://~i', trim( $value ) ) || preg_match( '/[\x00-\x20\x7F]/', trim( $value ) ) ) {
		return '';
	}
	$url = esc_url_raw( trim( $value ), array( 'https', 'http' ) );
	$parts = wp_parse_url( $url );
	if ( empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true )
		|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
		return '';
	}
	return $url;
}

/** Canonical for the current query. */
function ranklite_canonical_url( $post_id = 0 ) {
	if ( is_singular() ) {
		$pid = $post_id ? (int) $post_id : (int) get_queried_object_id();
		if ( $pid ) {
			$custom = ranklite_clean_canonical( get_post_meta( $pid, '_ranklite_canonical_override', true ) );
			return '' !== $custom ? $custom : get_permalink( $pid );
		}
	}

	if ( is_home() || is_front_page() ) {
		return home_url( '/' );
	}

	// Archives & others.
	return ranklite_current_url();
}

/** Retained for compatibility. Google and Bing retired anonymous sitemap pings. */
function ranklite_ping_search_engines() {}

/**
 * Helper for XSL stylesheet URLs used by sitemap XML.
 * Adds a cache-busting version query param.
 *
 * @since 1.0.0
 *
 * @param string $type 'index'|'urlset'.
 * @return string
 */
function ranklite_sitemap_stylesheet_url( $type = 'index' ) {
    $file = ( 'index' === $type ) ? 'sitemap-index.xsl' : 'sitemap-urlset.xsl';

    
    $plugin_file = defined( 'RANKLITE_FILE' ) ? RANKLITE_FILE : dirname( __DIR__ ) . '/ranklite.php';
    $base        = defined( 'RANKLITE_URL' ) ? RANKLITE_URL : plugin_dir_url( $plugin_file );
    $url         = trailingslashit( $base ) . 'assets/sitemaps/' . $file;

    $ver = defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : time();
    return add_query_arg( 'v', $ver, $url );
}


/**
 * Trim and clamp a string to a max length, preserving word-ish boundaries.
 *
 * @since 1.0.0
 *
 * @param string $s   String.
 * @param int    $max Max length.
 * @return string
 */
if ( ! function_exists( 'ranklite_clamp' ) ) {
	function ranklite_clamp( string $s, int $max ): string {
		$s = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $s ) ) );
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		return rtrim( mb_substr( $s, 0, $max - 1 ) ) . '…';
	}
}

/**
 * Build SEO <title> following Google-aligned best practices.
 *
 * Rules:
 * - NEWS:     Force equality with on-page headline (H1).
 * - BLOG/PAGE: Keep close to H1; allow brand suffix if space remains.
 * - PRODUCT:  Product name first, then brand/model/attrs (if available).
 *
 * Filters:
 * - ranklite_meta_title_type       (string) Detected type: 'news'|'product'|'default'.
 * - ranklite_meta_title_parts      (array)  Parts used by the template.
 * - ranklite_meta_title_max_length (int)    Default 60 chars.
 * - ranklite_meta_title_final      (string) Final string.
 *
 * @since 1.0.0
 *
 * @param WP_Post|null $post Post object (or null).
 * @return string
 */
if ( ! function_exists( 'ranklite_build_meta_title' ) ) {
	function ranklite_build_meta_title( ?WP_Post $post ): string {
		$site_name = get_bloginfo( 'name' );
		$max       = (int) apply_filters( 'ranklite_meta_title_max_length', 60 );

		// Resolve H1-like headline (editor title is the canonical H1).
		$h1 = '';
		if ( $post ) {
			$custom = get_post_meta( $post->ID, '_ranklite_title', true );
			$h1     = '' !== $custom ? $custom : get_the_title( $post );
		}

		// Detect "type": news / product / default (can be refined via filter).
		$type = 'default';
		if ( $post ) {
			if ( 'news' === $post->post_type ) {
				$type = 'news';
			} elseif ( 'product' === $post->post_type ) {
				$type = 'product';
			} else {
				// If any taxonomy has a "news-ish" term, treat as news.
				$taxes = get_object_taxonomies( $post->post_type );
				foreach ( $taxes as $tx ) {
					$terms = wp_get_post_terms(
						$post->ID,
						$tx,
						array(
							'fields' => 'slugs',
						)
					);
					if ( is_wp_error( $terms ) ) {
						continue;
					}
					$slugs = array_map( 'strtolower', (array) $terms );
					if ( array_intersect( $slugs, array( 'news', 'top-stories', 'breaking' ) ) ) {
						$type = 'news';
						break;
					}
				}
			}
		}

		$type = (string) apply_filters( 'ranklite_meta_title_type', $type, $post );

		// Parts (used in templates).
		$parts = array(
			'h1'        => $h1,
			'site_name' => $site_name,
			'brand'     => '',
			'model'     => '',
			'attrs'     => array(), // up to 2 attributes.
		);

		// Enrich products with brand/model/attrs if Woo is present.
		if ( 'product' === $type && $post && function_exists( 'wc_get_product' ) ) {
			$prod = wc_get_product( $post->ID );
			if ( $prod ) {
				// Brand via common sources.
				$brand       = '';
				$brand_terms = wp_get_post_terms( $post->ID, 'product_brand', array( 'fields' => 'names' ) );
				if ( ! is_wp_error( $brand_terms ) && ! empty( $brand_terms ) ) {
					$brand = $brand_terms[0];
				}
				if ( ! $brand ) {
					$brand = $prod->get_attribute( 'pa_brand' );
				}

				$model = $prod->get_attribute( 'pa_model' );

				// Two useful attributes (color/size/variant etc.).
				$candidate_keys = array( 'pa_color', 'pa_size', 'pa_variant', 'pa_edition' );
				$attrs          = array();
				foreach ( $candidate_keys as $k ) {
					$val = $prod->get_attribute( $k );
					if ( $val ) {
						$attrs[] = $val;
					}
					if ( count( $attrs ) >= 2 ) {
						break;
					}
				}

				$parts['brand'] = $brand ? sanitize_text_field( $brand ) : '';
				$parts['model'] = $model ? sanitize_text_field( $model ) : '';
				$parts['attrs'] = array_values(
					array_filter(
						array_map( 'sanitize_text_field', $attrs )
					)
				);
			}
		}

		$parts = (array) apply_filters( 'ranklite_meta_title_parts', $parts, $post, $type );

		// ----- TEMPLATES -----
		$title = '';

		if ( 'news' === $type ) {
			// Strict headline match: no brand injection.
			$title = $parts['h1'];
		} elseif ( 'product' === $type ) {
			// Product: H1 first; then brand/model/attrs (at most 3 items), no stuffing.
			$bits = array();
			if ( $parts['brand'] ) {
				$bits[] = $parts['brand'];
			}
			if ( $parts['model'] ) {
				$bits[] = $parts['model'];
			}
			foreach ( $parts['attrs'] as $a ) {
				$bits[] = $a;
			}

			$suffix = '';
			if ( ! empty( $bits ) ) {
				$suffix = ' – ' . implode( ', ', array_slice( $bits, 0, 3 ) );
			}
			$title = $parts['h1'] . $suffix;

			// If still short, allow site branding.
			if ( mb_strlen( $title ) <= 50 && $site_name ) {
				$title = $title . ' | ' . $site_name;
			}
		} else {
			// Default/blog/page: close to H1; add site brand only if space remains.
			$base = $parts['h1'] ? $parts['h1'] : $site_name;
			if ( $site_name && mb_strlen( $base ) <= 50 ) {
				$title = $base . ' | ' . $site_name;
			} else {
				$title = $base;
			}
		}

		// Clamp and finalize.
		$title = ranklite_clamp( (string) $title, $max );
		$title = (string) apply_filters( 'ranklite_meta_title_final', $title, $parts, $post, $type );

		return $title ? $title : $site_name;
	}
}

/**
 * Detect if current request is a sitemap (RankLite or core).
 *
 * @since 1.0.0
 *
 * @return bool
 */
if ( ! function_exists( 'ranklite_is_sitemap_request' ) ) {
	function ranklite_is_sitemap_request(): bool {

		// If our query var is set, definitely a sitemap.
		if ( get_query_var( 'ranklite_sitemap' ) ) {
			return true;
		}

		// Fallback detection via query param, using a sanitizing filter.
		$fallback = filter_input( INPUT_GET, 'ranklite_sitemap', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( null !== $fallback && '' !== $fallback ) {
			return true;
		}

		// Read request URI in a sanitized way.
		$uri = '';
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$uri = sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) );
		}

		if ( '' === $uri ) {
			return false;
		}

		// Work on path component only if a full URL sneaks in.
		$path = $uri;
		if ( false !== strpos( $uri, '://' ) ) {
			$parts = wp_parse_url( $uri );
			$path  = isset( $parts['path'] ) ? $parts['path'] : '';
		}

		if ( '' === $path ) {
			return false;
		}

		// Match common sitemap patterns:
		// - /sitemap.xml
		// - /sitemap_index.xml
		// - /wp-sitemap.xml
		// - /sitemap-post-1.xml etc.
		return (bool) preg_match(
			'#/(?:sitemap(?:_index)?|wp-sitemap|sitemap-(?:post|page|news|video))\.xml(?:$|\?)#i',
			$path
		);
	}
}

