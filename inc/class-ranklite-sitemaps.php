<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Sitemaps' ) ) :

/**
 * RankLite XML Sitemaps
 *
 * Features:
 * - Pretty endpoints:
 *     /sitemap.xml                (index OR simple one-file based on settings)
 *     /sitemap-post-1.xml         (chunked posts)
 *     /sitemap-page-1.xml         (chunked pages)
 * - Optional handoff to WordPress Core (/wp-sitemap.xml)
 * - No-cache headers for sitemap responses
 * - Excludes password-protected and "noindex"/manually-excluded content
 * - Optional <image:image> for featured image
 *
 * Notes:
 * - We claim /wp-sitemap.xml only when *not* using Core sitemaps.
 * - XSL stylesheet URLs are provided via ranklite_sitemap_stylesheet_url() helper.
 */
class RankLite_Sitemaps {

	/**
	 * Bootstrap hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		// Register rewrite tags/rules early.
		add_action( 'init', array( __CLASS__, 'add_rewrite_tags' ), 1 );
		add_action( 'init', array( __CLASS__, 'add_rewrites' ), 2 );

		// Vars + routing.
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ) );

		// Strong no-cache on our endpoints.
		add_action( 'send_headers', array( __CLASS__, 'maybe_no_cache' ) );

		// Robots.txt integration.
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99, 2 );

		// Pings.
		add_action( 'transition_post_status', array( __CLASS__, 'maybe_ping_on_publish' ), 10, 3 );
		add_action( 'update_option_ranklite_options', array( __CLASS__, 'maybe_ping_on_settings' ), 10, 3 );
	}

	/**
	 * Declare query vars used by our endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $vars Query vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'ranklite_sitemap'; // 'index' | 'post' | 'page' | 'debug'.
		$vars[] = 'part';             // numeric chunk index.
		return $vars;
	}

	/**
	 * Add rewrite tags used in our rules.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function add_rewrite_tags() {
		add_rewrite_tag( '%ranklite_sitemap%', '([^&]+)' );
		add_rewrite_tag( '%part%', '([0-9]+)' );
	}

	/* --------------------------------------------------------------------- */
	/* Pings                                                                 */
	/* --------------------------------------------------------------------- */

	/**
	 * Ping search engines after sitemap updates (on publish).
	 *
	 * @since 1.0.0
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 * @return void
	 */
	public static function maybe_ping_on_publish( $new_status, $old_status, $post ) {
		unset( $post ); // Not used in this helper.
		if ( 'publish' === $new_status && 'publish' !== $old_status ) {
			self::maybe_ping();
		}
	}

	/**
	 * Ping search engines when sitemap is enabled via settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $old    Old options.
	 * @param array  $new    New options.
	 * @param string $option Option name.
	 * @return void
	 */
	public static function maybe_ping_on_settings( $old, $new, $option ) {
		unset( $option ); // Not used.

		$old_en = ! empty( $old['sitemaps']['enabled'] );
		$new_en = ! empty( $new['sitemaps']['enabled'] );

		if ( $new_en && $new_en !== $old_en ) {
			self::maybe_ping();
		}
	}

	/**
	 * Ping Google/Bing if pinging is enabled.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	protected static function maybe_ping() {
		$opts = function_exists( 'ranklite_get_options' ) ? ranklite_get_options() : array();
		if ( empty( $opts['sitemaps']['enabled'] ) ) {
			return;
		}

		$sitemap_url = trailingslashit( home_url() ) . 'sitemap.xml';

		if ( ! empty( $opts['sitemaps']['ping_google'] ) ) {
			wp_remote_get(
				'https://www.google.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
				array(
					'timeout' => 5,
				)
			);
		}

		if ( ! empty( $opts['sitemaps']['ping_bing'] ) ) {
			wp_remote_get(
				'https://www.bing.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
				array(
					'timeout' => 5,
				)
			);
		}
	}

	/* --------------------------------------------------------------------- */
	/* Robots.txt                                                            */
	/* --------------------------------------------------------------------- */

	/**
	 * Add sitemap URL to robots.txt output.
	 *
	 * @since 1.0.0
	 *
	 * @param string $output Robots.txt contents.
	 * @param bool   $public Whether the blog is public.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		unset( $public ); // Not used for now.

		$opts = function_exists( 'ranklite_get_options' ) ? ranklite_get_options() : array();
		if ( empty( $opts['sitemaps']['enabled'] ) ) {
			return $output;
		}

		$use_core  = ! empty( $opts['sitemaps']['use_core'] );
		$index_url = $use_core
			? trailingslashit( home_url() ) . 'wp-sitemap.xml'
			: trailingslashit( home_url() ) . 'sitemap.xml';

		// If there’s already a Sitemap: line, don’t add another.
		if ( stripos( $output, 'Sitemap:' ) === false ) {
			$output .= "\nSitemap: " . esc_url( $index_url ) . "\n";
		}

		return $output;
	}

	/* --------------------------------------------------------------------- */
	/* Rewrite rules                                                         */
	/* --------------------------------------------------------------------- */

	/**
	 * Add rewrite rules for index and parts.
	 * Claims /wp-sitemap.xml only when *not* deferring to Core.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function add_rewrites() {
		$opts     = function_exists( 'ranklite_get_options' ) ? ranklite_get_options() : array();
		$use_core = ! empty( $opts['sitemaps']['use_core'] );

		// Our canonical index.
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?ranklite_sitemap=index', 'top' );

		// Only claim core path when we serve our own sitemap.
		if ( ! $use_core ) {
			add_rewrite_rule( '^wp-sitemap\.xml$', 'index.php?ranklite_sitemap=index', 'top' );
		}

		// Chunked parts.
		add_rewrite_rule( '^sitemap-post-(\d+)\.xml$', 'index.php?ranklite_sitemap=post&part=$matches[1]', 'top' );
		add_rewrite_rule( '^sitemap-page-(\d+)\.xml$', 'index.php?ranklite_sitemap=page&part=$matches[1]', 'top' );
      	add_rewrite_rule( '^sitemap-category-(\d+)\.xml$', 'index.php?ranklite_sitemap=category&part=$matches[1]', 'top' );
		add_rewrite_rule( '^sitemap-tag-(\d+)\.xml$',      'index.php?ranklite_sitemap=tag&part=$matches[1]', 'top' );
	}

	/* --------------------------------------------------------------------- */
	/* Headers / no-cache                                                    */
	/* --------------------------------------------------------------------- */

	/**
 * Send strong no-cache headers on our endpoints (prevents stale XML).
 * Adds X-Robots noindex when in ?ranklite_sitemap=debug.
 *
 * @since 1.0.0
 * @return void
 */
public static function maybe_no_cache() {
	$kind = get_query_var( 'ranklite_sitemap' );

	// Fallback to query-string if pretty permalinks are off.
	// Public read-only endpoint; only reads value and sanitizes.
	if ( ! $kind ) {
		$fallback = filter_input( INPUT_GET, 'ranklite_sitemap', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( null !== $fallback && '' !== $fallback ) {
			$kind = $fallback;
		}
	}

	if ( $kind ) {
		header_remove( 'Last-Modified' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );

		if ( 'debug' === $kind ) {
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}
}


	/* --------------------------------------------------------------------- */
	/* Routing / main template handler                                       */
	/* --------------------------------------------------------------------- */

	/**
 * Router for our sitemap endpoints.
 * - Defers to Core when selected.
 * - Emits XML (or plain text for "debug").
 *
 * @since 1.0.0
 * @return void
 */
public static function template_redirect() {
	$kind = get_query_var( 'ranklite_sitemap' );

	// Fallback to query-string if pretty permalinks are off.
	// Public read-only endpoint; only reads value and sanitizes.
	if ( ! $kind ) {
		$fallback = filter_input( INPUT_GET, 'ranklite_sitemap', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( null !== $fallback && '' !== $fallback ) {
			$kind = $fallback;
		}
	}

	if ( ! $kind ) {
		return;
	}

	$opts = function_exists( 'ranklite_get_options' ) ? ranklite_get_options() : array();

	// Feature off → not found.
	if ( empty( $opts['sitemaps']['enabled'] ) ) {
		status_header( 404 );
		exit;
	}

	// If "Use Core" => redirect /sitemap.xml to /wp-sitemap.xml and let Core handle its endpoints.
	if ( ! empty( $opts['sitemaps']['use_core'] ) ) {
		if ( 'index' === $kind ) {
			wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 302 );
			exit;
		}
		status_header( 404 );
		exit;
	}

	// We are serving it.
	nocache_headers();

	if ( 'debug' === $kind ) {
		header( 'Content-Type: text/plain; charset=UTF-8' );
		// The debug output is a plaintext diagnostic already sanitized.
		/* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */
		echo self::debug_info( $opts );
		exit;
	}

	header( 'Content-Type: application/xml; charset=UTF-8' );

	if ( 'index' === $kind ) {
		/**
		 * Fires before RankLite echoes any sitemap XML.
		 *
		 * @param string $kind 'index' | 'post' | 'page' | 'debug'.
		 * @param array  $opts RankLite options array.
		 */
		do_action( 'ranklite_sitemap_rendering', $kind, $opts );

		// The sitemap XML is constructed with proper escaping inside render_*().
		$xml = ! empty( $opts['sitemaps']['simple'] )
			? self::render_simple( $opts )
			: self::render_index( $opts );

		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting XML sitemap.
		exit;
	}

	// Parts: post/page only.
	if ( ! in_array( $kind, array( 'post', 'page', 'category', 'tag' ), true ) ) {
		status_header( 404 );
		exit;
	}

	// $part from query var or query-string; ensure >= 1.
	$part = get_query_var( 'part' );

	if ( ! $part ) {
		$part_raw = filter_input( INPUT_GET, 'part', FILTER_SANITIZE_NUMBER_INT );
		if ( null !== $part_raw && '' !== $part_raw ) {
			$part = (int) $part_raw;
		}
	}
	$part = max( 1, absint( $part ) );

	do_action( 'ranklite_sitemap_rendering', $kind, $opts );

if ( 'category' === $kind ) {
	$xml = self::render_tax_part( $opts, 'category', $part );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

if ( 'tag' === $kind ) {
	$xml = self::render_tax_part( $opts, 'post_tag', $part );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

// default: post/page
$xml = self::render_part( $opts, $kind, $part );
echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
exit;
}


	/* --------------------------------------------------------------------- */
	/* Core renderers                                                        */
	/* --------------------------------------------------------------------- */

	/**
	 * Count published entries for a post type.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $opts Unused here, reserved for filters.
	 * @param string $type Post type.
	 * @return int
	 */
	protected static function total_for_type( $opts, $type ) {
		unset( $opts ); // Currently unused.

		$count = 0;
		$obj   = wp_count_posts( $type );
		if ( $obj && isset( $obj->publish ) ) {
			$count = (int) $obj->publish;
		}
		return max( 0, $count );
	}
  
  protected static function total_for_tax( $taxonomy ) {
	$count = wp_count_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	);

	if ( is_wp_error( $count ) ) {
		return 0;
	}

	return max( 0, (int) $count );
}
  
  protected static function render_tax_part( $opts, $taxonomy, $part ) {
	// Map taxonomy -> include key in your options.
	$include_key = ( 'post_tag' === $taxonomy ) ? 'post_tag' : 'category';

	// Taxonomy not included => 404.
	if ( empty( $opts['sitemaps']['include'][ $include_key ] ) ) {
		status_header( 404 );
		return '';
	}

	$total = self::total_for_tax( $taxonomy );
	if ( $total <= 0 ) {
		status_header( 404 );
		return '';
	}

	$ppp    = (int) apply_filters( 'ranklite_sitemap_posts_per_file', 1000 );
	$ppp    = max( 1, $ppp );
	$offset = ( $part - 1 ) * $ppp;

	if ( $offset >= $total ) {
		status_header( 404 );
		return '';
	}

	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => $ppp,
			'offset'     => $offset,
			'orderby'    => 'id',
			'order'      => 'ASC',
		)
	);

	if ( is_wp_error( $terms ) ) {
		status_header( 500 );
		return '';
	}

	$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
	$xml .= "<?xml-stylesheet type=\"text/xsl\" href=\"" . esc_url( ranklite_sitemap_stylesheet_url( 'urlset' ) ) . "\"?>\n";
	$xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

	foreach ( (array) $terms as $t ) {
		$link = get_term_link( $t );
		if ( is_wp_error( $link ) ) {
			continue;
		}

		$xml .= "  <url>\n";
		$xml .= '    <loc>' . esc_url( $link ) . "</loc>\n";
		// Terms don't have a reliable modified time in core, so omit <lastmod>.
		$xml .= "  </url>\n";
	}

	$xml .= "</urlset>";
	return $xml;
}

	/**
	 * Render the index file listing all chunk files.
	 *
	 * @since 1.0.0
	 *
	 * @param array $opts RankLite options.
	 * @return string XML.
	 */
	protected static function render_index( $opts ) {
		// Which types to include (post/page by settings; allow CPTs via filter).
		$types = array();
		if ( ! empty( $opts['sitemaps']['include']['post'] ) ) {
			$types[] = 'post';
		}
		if ( ! empty( $opts['sitemaps']['include']['page'] ) ) {
			$types[] = 'page';
		}

		$types = apply_filters( 'ranklite_sitemap_included_types_for_index', $types, $opts );
		$types = array_values( array_unique( array_filter( $types ) ) );

		// Chunk size (keep consistent with render_part()).
		$ppf = (int) apply_filters( 'ranklite_sitemap_posts_per_file', 1000 );

		$items = array();

		foreach ( $types as $type ) {
			// Count published, compute chunks.
			$total  = self::total_for_type( $opts, $type );
			$chunks = $total > 0 ? (int) ceil( $total / max( 1, $ppf ) ) : 0;
			if ( $chunks <= 0 ) {
				continue;
			}

			// Best-effort lastmod for this type (latest modified post/page).
			$lastmod = '';
			$q       = new WP_Query(
				array(
					'post_type'           => $type,
					'post_status'         => 'publish',
					'posts_per_page'      => 1,
					'orderby'             => 'modified',
					'order'               => 'DESC',
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			if ( ! empty( $q->posts ) ) {
				$pid     = (int) $q->posts[0];
				$lastmod = get_post_modified_time( 'c', true, $pid );
			}

			// Add chunk URLs.
			for ( $i = 1; $i <= $chunks; $i++ ) {
				$items[] = array(
					'loc'     => home_url( "/sitemap-{$type}-{$i}.xml" ),
					'lastmod' => $lastmod,
				);
			}
		}
      // Add taxonomy chunk sitemaps (category / tag) if enabled.
$ppf = (int) apply_filters( 'ranklite_sitemap_posts_per_file', 1000 );
$ppf = max( 1, $ppf );

if ( ! empty( $opts['sitemaps']['include']['category'] ) ) {
	$total  = self::total_for_tax( 'category' );
	$chunks = $total > 0 ? (int) ceil( $total / $ppf ) : 0;

	for ( $i = 1; $i <= $chunks; $i++ ) {
		$items[] = array(
			'loc'     => home_url( "/sitemap-category-{$i}.xml" ),
			'lastmod' => '', // no reliable lastmod for terms
		);
	}
}

if ( ! empty( $opts['sitemaps']['include']['post_tag'] ) ) {
	$total  = self::total_for_tax( 'post_tag' );
	$chunks = $total > 0 ? (int) ceil( $total / $ppf ) : 0;

	for ( $i = 1; $i <= $chunks; $i++ ) {
		$items[] = array(
			'loc'     => home_url( "/sitemap-tag-{$i}.xml" ),
			'lastmod' => '',
		);
	}
}

		// Build XML.
		$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= "<?xml-stylesheet type=\"text/xsl\" href=\"" . esc_url( ranklite_sitemap_stylesheet_url( 'index' ) ) . "\"?>\n";
		$xml .= "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

		foreach ( $items as $it ) {
			if ( empty( $it['loc'] ) ) {
				continue;
			}
			$xml .= "  <sitemap>\n";
			$xml .= '    <loc>' . esc_url( $it['loc'] ) . "</loc>\n";
			if ( ! empty( $it['lastmod'] ) ) {
				$xml .= '    <lastmod>' . esc_html( $it['lastmod'] ) . "</lastmod>\n";
			}
			$xml .= "  </sitemap>\n";
		}

		/**
		 * Allow add-ons (Pro) to append more <sitemap> entries (e.g., news/video).
		 * Each item should look like:
		 * [
		 *   'loc'     => 'https://...',
		 *   'lastmod' => '2025-10-13T12:00:00+00:00' (optional),
		 * ]
		 *
		 * @since 1.0.0
		 *
		 * @param array $extra Extra sitemap entries.
		 * @param array $opts  RankLite options.
		 */
		$extra = apply_filters( 'ranklite/sitemaps/index_items', array(), $opts );

		// Dedupe by 'loc'.
		if ( is_array( $extra ) && $extra ) {
			$seen  = array();
			$dedup = array();

			foreach ( $extra as $it ) {
				if ( empty( $it['loc'] ) ) {
					continue;
				}
				$key = rtrim( (string) $it['loc'], '/' );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$dedup[]      = array(
					'loc'     => $it['loc'],
					'lastmod' => isset( $it['lastmod'] ) ? $it['lastmod'] : '',
				);
			}
			$extra = $dedup;
		}

		if ( is_array( $extra ) ) {
			foreach ( $extra as $it ) {
				if ( empty( $it['loc'] ) ) {
					continue;
				}
				$xml .= "  <sitemap>\n";
				$xml .= '    <loc>' . esc_url( $it['loc'] ) . "</loc>\n";
				if ( ! empty( $it['lastmod'] ) ) {
					$xml .= '    <lastmod>' . esc_html( $it['lastmod'] ) . "</lastmod>\n";
				}
				$xml .= "  </sitemap>\n";
			}
		}

		$xml .= '</sitemapindex>';

		return $xml;
	}

	/**
	 * Render a single chunk file for a given post type.
	 * Applies:
	 *  - Exclude password-protected posts
	 *  - Exclude posts marked noindex or explicitly excluded from sitemap
	 *  - Optional featured image <image:image>
	 *
	 * @since 1.0.0
	 *
	 * @param array  $opts RankLite options.
	 * @param string $type Post type.
	 * @param int    $part Chunk number (1..N).
	 * @return string XML (or empty string if 404 sent).
	 */
	protected static function render_part( $opts, $type, $part ) {
		// Type not included => 404.
		if ( empty( $opts['sitemaps']['include'][ $type ] ) ) {
			status_header( 404 );
			return '';
		}

		$total = self::total_for_type( $opts, $type );
		if ( $total <= 0 ) {
			status_header( 404 );
			return '';
		}

		$ppp    = (int) apply_filters( 'ranklite_sitemap_posts_per_file', 1000 );
		$offset = ( $part - 1 ) * $ppp;

		if ( $offset >= $total ) {
			status_header( 404 );
			return '';
		}

		$q = new WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => 'publish',
				'posts_per_page'      => $ppp,
				'offset'              => $offset,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		$include_images = ! empty( $opts['sitemaps']['include_images'] );

		$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= "<?xml-stylesheet type=\"text/xsl\" href=\"" . esc_url( ranklite_sitemap_stylesheet_url( 'urlset' ) ) . "\"?>\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
		if ( $include_images ) {
			$xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
		}
		$xml .= ">\n";

		foreach ( (array) $q->posts as $pid ) {
			$pid = (int) $pid;

			// Skip protected content.
			if ( post_password_required( $pid ) ) {
				continue;
			}

			// Skip flagged content (noindex or explicit exclude).
			$is_noindex = class_exists( 'RankLite_Meta' ) ? RankLite_Meta::is_noindex( $pid ) : false;
			if ( $is_noindex || '1' === get_post_meta( $pid, '_ranklite_exclude_sitemap', true ) ) {
				continue;
			}

			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( get_permalink( $pid ) ) . "</loc>\n";
			$xml .= '    <lastmod>' . esc_html( get_post_modified_time( 'c', true, $pid ) ) . "</lastmod>\n";

			if ( $include_images && has_post_thumbnail( $pid ) ) {
				$img = wp_get_attachment_image_url( get_post_thumbnail_id( $pid ), 'full' );
				if ( $img ) {
					$xml .= "    <image:image>\n";
					$xml .= '      <image:loc>' . esc_url( $img ) . "</image:loc>\n";
					$xml .= "    </image:image>\n";
				}
			}

			$xml .= "  </url>\n";
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/**
	 * One-file "simple" sitemap (latest N posts/pages together).
	 * N is controlled by options['sitemaps']['simple_limit'] (0 = no cap).
	 *
	 * @since 1.0.0
	 *
	 * @param array $opts RankLite options.
	 * @return string XML.
	 */
	protected static function render_simple( $opts ) {
		// Build included types.
		$types = array();
		if ( ! empty( $opts['sitemaps']['include']['post'] ) ) {
			$types[] = 'post';
		}
		if ( ! empty( $opts['sitemaps']['include']['page'] ) ) {
			$types[] = 'page';
		}

		// Allow extensions to add CPTs.
		$types = apply_filters( 'ranklite_sitemap_included_types', $types, $opts );
		$types = array_values( array_unique( array_filter( $types ) ) );

		if ( empty( $types ) ) {
			status_header( 404 );
			return '';
		}

		// Limit: 0 = no cap (use a safe hard cap, filterable).
		$limit_opt = isset( $opts['sitemaps']['simple_limit'] ) ? (int) $opts['sitemaps']['simple_limit'] : 200;
		$hard_cap  = (int) apply_filters( 'ranklite_sitemap_simple_cap', 1000 );
		$ppp       = $limit_opt > 0 ? min( $limit_opt, $hard_cap ) : $hard_cap;

		$q = new WP_Query(
			array(
				'post_type'           => $types,
				'post_status'         => 'publish',
				'posts_per_page'      => $ppp,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		$include_images = ! empty( $opts['sitemaps']['include_images'] );

		// XML start.
		$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= "<?xml-stylesheet type=\"text/xsl\" href=\"" . esc_url( ranklite_sitemap_stylesheet_url( 'urlset' ) ) . "\"?>\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
		if ( $include_images ) {
			$xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
		}
		$xml .= ">\n";

		// (Optional but nice) Include homepage first with latest content lastmod.
		$latest_gmt = get_lastpostmodified( 'GMT' );
		$xml       .= "  <url>\n";
		$xml       .= '    <loc>' . esc_url( home_url( '/' ) ) . "</loc>\n";
		$xml       .= '    <lastmod>' . esc_html( $latest_gmt ? gmdate( 'c', strtotime( $latest_gmt ) ) : gmdate( 'c' ) ) . "</lastmod>\n";
		$xml       .= "  </url>\n";

		foreach ( (array) $q->posts as $pid ) {
			$pid = (int) $pid;

			if ( post_password_required( $pid ) ) {
				continue;
			}

			$is_noindex = class_exists( 'RankLite_Meta' ) ? RankLite_Meta::is_noindex( $pid ) : false;
			if ( $is_noindex || '1' === get_post_meta( $pid, '_ranklite_exclude_sitemap', true ) ) {
				continue;
			}

			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( get_permalink( $pid ) ) . "</loc>\n";
			$xml .= '    <lastmod>' . esc_html( get_post_modified_time( 'c', true, $pid ) ) . "</lastmod>\n";

			if ( $include_images && has_post_thumbnail( $pid ) ) {
				$img = wp_get_attachment_image_url( get_post_thumbnail_id( $pid ), 'full' );
				if ( $img ) {
					$xml .= "    <image:image>\n";
					$xml .= '      <image:loc>' . esc_url( $img ) . "</image:loc>\n";
					$xml .= "    </image:image>\n";
				}
			}

			$xml .= "  </url>\n";
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/* --------------------------------------------------------------------- */
	/* Direct render helper (bypasses rewrites)                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Direct renderer that bypasses rewrite/query-var routing.
	 *
	 * @since 1.0.0
	 *
	 * @param string $kind 'index' | 'post' | 'page'.
	 * @param int    $part Part number for post/page chunks.
	 * @return void
	 */
	public static function render_and_exit( $kind = 'index', $part = 1 ) {
		$opts = function_exists( 'ranklite_get_options' ) ? ranklite_get_options() : array();

		if ( empty( $opts['sitemaps']['enabled'] ) ) {
			status_header( 404 );
			exit;
		}

		// Defer to core if configured.
		if ( ! empty( $opts['sitemaps']['use_core'] ) ) {
			if ( 'index' === $kind ) {
				wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 302 );
				exit;
			}
			status_header( 404 );
			exit;
		}

		// No-cache & XML headers.
		header_remove( 'Last-Modified' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
		header( 'Content-Type: application/xml; charset=UTF-8' );

		// Mirror logic from template_redirect(), but call our internal renderers.
		if ( 'index' === $kind ) {
			do_action( 'ranklite_sitemap_rendering', 'index', $opts );
			$xml = ! empty( $opts['sitemaps']['simple'] )
				? self::render_simple( $opts )
				: self::render_index( $opts );
			echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting XML sitemap.
			exit;
		}

		if ( in_array( $kind, array( 'post', 'page' ), true ) ) {
			$part = max( 1, absint( $part ) );
			do_action( 'ranklite_sitemap_rendering', $kind, $opts );
			$xml = self::render_part( $opts, $kind, $part );
			echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting XML sitemap.
			exit;
		}
      if ( 'category' === $kind ) {
	$part = max( 1, absint( $part ) );
	do_action( 'ranklite_sitemap_rendering', 'category', $opts );
	$xml = self::render_tax_part( $opts, 'category', $part );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

if ( 'tag' === $kind ) {
	$part = max( 1, absint( $part ) );
	do_action( 'ranklite_sitemap_rendering', 'tag', $opts );
	$xml = self::render_tax_part( $opts, 'post_tag', $part );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

		status_header( 404 );
		exit;
	}

	/* --------------------------------------------------------------------- */
	/* Debug helper                                                          */
	/* --------------------------------------------------------------------- */

	/**
	 * Plain-text debug helper at ?ranklite_sitemap=debug.
	 * Useful to confirm inclusion settings & counts quickly.
	 *
	 * @since 1.0.0
	 *
	 * @param array $opts RankLite options.
	 * @return string
	 */
	protected static function debug_info( $opts ) {
		$lines   = array();
		$lines[] = 'RankLite Sitemap Debug';
		$lines[] = 'Permalinks: ' . ( get_option( 'permalink_structure' ) ? 'Pretty' : 'Plain' );
		$lines[] = 'Simple mode: ' . ( ! empty( $opts['sitemaps']['simple'] ) ? 'on' : 'off' );
		$lines[] = 'Include post: ' . ( ! empty( $opts['sitemaps']['include']['post'] ) ? '1' : '0' );
		$lines[] = 'Include page: ' . ( ! empty( $opts['sitemaps']['include']['page'] ) ? '1' : '0' );
		$pc      = wp_count_posts( 'post' );
		$pgc     = wp_count_posts( 'page' );
		$lines[] = 'Post published: ' . ( $pc && isset( $pc->publish ) ? (int) $pc->publish : 0 );
		$lines[] = 'Page published: ' . ( $pgc && isset( $pgc->publish ) ? (int) $pgc->publish : 0 );
		return implode( "\n", $lines );
	}
}

endif;
