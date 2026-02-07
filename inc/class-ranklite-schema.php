<?php
/**
 * RankLite – Fast, Clean SEO
 *
 * Schema: Identity (Organization/Person), WebSite (+SearchAction),
 * Article/BlogPosting (single posts), and Breadcrumbs JSON-LD.
 *
 * @package   RankLite
 * @subpackage Schema
 * @since     1.0.0
 * @author    RankLite
 * @license   GPL-2.0-or-later
 * @link      https://ranklite.org
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Schema' ) ) :

class RankLite_Schema {

	/**
	 * Initialize schema output hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output_identity' ), 6 );
		add_action( 'wp_head', array( __CLASS__, 'output_website_and_search' ), 6 );
		add_action( 'wp_head', array( __CLASS__, 'output_article' ), 6 );
		add_action( 'wp_head', array( __CLASS__, 'output_breadcrumbs' ), 6 );
	}

	/* --------------------------------------------------------------------- */
	/* Helpers                                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * Get schema-related options.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	protected static function get_options() {
		if ( function_exists( 'ranklite_get_options' ) ) {
			return ranklite_get_options();
		}
		$o = get_option( 'ranklite_options', array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Safe URL for schema.
	 *
	 * @since 1.0.0
	 * @param string $url URL.
	 * @return string
	 */
	protected static function esc_url_raw_maybe( $url ) {
		return $url ? esc_url_raw( $url ) : $url;
	}

	/* --------------------------------------------------------------------- */
	/* Identity                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Output Identity JSON-LD (Organization/Person).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function output_identity() {
		if ( is_admin() ) {
			return;
		}

		$opts = self::get_options();
		$sch  = ( isset( $opts['schema'] ) && is_array( $opts['schema'] ) ) ? $opts['schema'] : array();

		if ( empty( $sch['enabled'] ) ) {
			return;
		}

		$type = ( isset( $sch['org_type'] ) && in_array( $sch['org_type'], array( 'Organization', 'Person' ), true ) )
			? $sch['org_type']
			: 'Organization';

		$name = trim( (string) ( $sch['org_name'] ?? '' ) );
		if ( '' === $name ) {
			$name = get_bloginfo( 'name', 'display' );
		}

		$logo_id  = isset( $sch['logo_id'] ) ? (int) $sch['logo_id'] : 0;
		$logo_url = '';
		if ( $logo_id > 0 && 0 === strpos( (string) get_post_mime_type( $logo_id ), 'image/' ) ) {
			$logo_url = wp_get_attachment_image_url( $logo_id, 'full' );
		}

		$obj = array(
			'@context' => 'https://schema.org',
			'@type'    => $type,
			'@id'      => trailingslashit( home_url( '/' ) ) . '#ranklite-identity',
			'name'     => $name,
			'url'      => home_url( '/' ),
		);

		if ( $logo_url ) {
			$obj['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => self::esc_url_raw_maybe( $logo_url ),
			);
		}

		// Add social profiles (sameAs) if configured.
		if ( ! empty( $sch['sameas'] ) && is_array( $sch['sameas'] ) ) {
			// Options should have been sanitized on save.
			$obj['sameAs'] = array_values(
				array_unique(
					array_filter( $sch['sameas'] )
				)
			);
		}

		/** Filter: tweak identity JSON. */
		$obj  = apply_filters( 'ranklite_schema_identity_object', $obj, $opts );
		$json = wp_json_encode( $obj );

if ( $json ) {
	echo "\n<!-- RankLite schema: Identity -->\n";
	echo "\n<script type=\"application/ld+json\">\n";
	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting JSON-LD schema.
	echo "\n</script>\n";
}

	}

	/* --------------------------------------------------------------------- */
	/* WebSite (+ SearchAction)                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Output WebSite (+ SearchAction) JSON-LD on front page/home.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function output_website_and_search() {
		if ( is_admin() ) {
			return;
		}
		if ( ! ( is_front_page() || is_home() ) ) {
			return;
		}

		$opts = self::get_options();
		$sch  = ( isset( $opts['schema'] ) && is_array( $opts['schema'] ) ) ? $opts['schema'] : array();

		if ( empty( $sch['enabled'] ) || empty( $sch['website'] ) ) {
			return;
		}

		$site_name = get_bloginfo( 'name', 'display' );
		$site_url  = home_url( '/' );

		$obj = array(
			'@context' => 'https://schema.org',
			'@type'    => 'WebSite',
			'@id'      => trailingslashit( home_url( '/' ) ) . '#ranklite-website',
			'url'      => $site_url,
			'name'     => $site_name,
		);

		if ( ! empty( $sch['search_enabled'] ) ) {
			$param                 = ! empty( $sch['search_param'] ) ? sanitize_key( $sch['search_param'] ) : 's';
			$obj['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => trailingslashit( $site_url ) . '?' . $param . '={search_term_string}',
				'query-input' => 'required name=search_term_string',
			);
		}

		/** Filter: tweak website JSON. */
		$obj  = apply_filters( 'ranklite_schema_website_object', $obj, $opts );
		$json = wp_json_encode( $obj );

if ( $json ) {
	echo "\n<!-- RankLite schema: WebSite -->\n";
	echo "\n<script type=\"application/ld+json\">\n";
	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting JSON-LD schema.
	echo "\n</script>\n";
}


	}

	/* --------------------------------------------------------------------- */
	/* Article / BlogPosting                                                 */
	/* --------------------------------------------------------------------- */

	/**
	 * Output Article/BlogPosting JSON-LD for singular posts.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function output_article() {
		if ( is_admin() ) {
			return;
		}

		$post_types = apply_filters( 'ranklite_article_post_types', array( 'post' ) );
		if ( empty( $post_types ) || ! is_singular( $post_types ) ) {
			return;
		}

		$opts = self::get_options();
		$sch  = ( isset( $opts['schema'] ) && is_array( $opts['schema'] ) ) ? $opts['schema'] : array();

		if ( empty( $sch['enabled'] ) || empty( $sch['article'] ) ) {
			return;
		}

		global $post;
		if ( ! $post || empty( $post->ID ) ) {
			return;
		}

		$headline = get_post_meta( $post->ID, '_ranklite_title', true );
		if ( ! $headline ) {
			$headline = get_the_title( $post );
		}
		$headline = wp_strip_all_tags( $headline );
		if ( mb_strlen( $headline ) > 110 ) {
			$headline = mb_substr( $headline, 0, 107 ) . '…';
		}

		$desc = get_post_meta( $post->ID, '_ranklite_description', true );
		if ( ! $desc ) {
			$desc = has_excerpt( $post )
				? $post->post_excerpt
				: wp_strip_all_tags( wp_trim_words( $post->post_content, 40, '' ) );
		}
		$desc = wp_strip_all_tags( $desc );

		$image_url = '';
		if ( has_post_thumbnail( $post->ID ) ) {
			$image_url = wp_get_attachment_image_url( get_post_thumbnail_id( $post->ID ), 'full' );
		} else {
			$fb_id = (int) ( $opts['social']['fallback_image_id'] ?? 0 );
			if ( $fb_id > 0 && 0 === strpos( (string) get_post_mime_type( $fb_id ), 'image/' ) ) {
				$image_url = wp_get_attachment_image_url( $fb_id, 'full' );
			}
		}

		$date_pub = get_the_date( 'c', $post );
		$date_mod = get_the_modified_date( 'c', $post );

		$author_name = get_the_author_meta( 'display_name', $post->post_author );
		if ( ! $author_name ) {
			$author_name = get_bloginfo( 'name', 'display' );
		}

		$pub_type = ( isset( $sch['org_type'] ) && in_array( $sch['org_type'], array( 'Organization', 'Person' ), true ) )
			? $sch['org_type']
			: 'Organization';

		$pub_name = trim( (string) ( $sch['org_name'] ?? '' ) );
		if ( '' === $pub_name ) {
			$pub_name = get_bloginfo( 'name', 'display' );
		}

		$publisher = array(
			'@type' => $pub_type,
			'name'  => $pub_name,
		);

		$logo_id = isset( $sch['logo_id'] ) ? (int) $sch['logo_id'] : 0;
		if ( $logo_id > 0 && 0 === strpos( (string) get_post_mime_type( $logo_id ), 'image/' ) ) {
			$logo_url = wp_get_attachment_image_url( $logo_id, 'full' );
			if ( $logo_url ) {
				$publisher['logo'] = array(
					'@type' => 'ImageObject',
					'url'   => self::esc_url_raw_maybe( $logo_url ),
				);
			}
		}

		$sections = array();
		$cats     = get_the_category( $post->ID );
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			foreach ( $cats as $cat ) {
				$sections[] = $cat->name;
			}
		}

		$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );

		$obj = array(
			'@context'         => 'https://schema.org',
			'@type'            => array( 'Article', 'BlogPosting' ),
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post ),
			),
			'headline'         => $headline,
			'description'      => $desc,
			'datePublished'    => $date_pub,
			'dateModified'     => $date_mod,
			'author'           => array(
				'@type' => 'Person',
				'name'  => $author_name,
			),
			'publisher'        => $publisher,
			'wordCount'        => $word_count,
		);

		if ( $image_url ) {
			$obj['image'] = array( self::esc_url_raw_maybe( $image_url ) );
		}
		if ( ! empty( $sections ) ) {
			$obj['articleSection'] = array_values( array_unique( $sections ) );
		}

		$json = wp_json_encode( $obj );

if ( $json ) {
	echo "\n<!-- RankLite schema: Article -->\n";
	echo "\n<script type=\"application/ld+json\">\n";
	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting JSON-LD schema.
	echo "\n</script>\n";
}

	}

	/* --------------------------------------------------------------------- */
	/* Breadcrumbs                                                           */
	/* --------------------------------------------------------------------- */

	/**
	 * Output BreadcrumbList JSON-LD.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function output_breadcrumbs() {
		if ( is_admin() ) {
			return;
		}

		$opts = self::get_options();
		$sch  = ( isset( $opts['schema'] ) && is_array( $opts['schema'] ) ) ? $opts['schema'] : array();

		if ( empty( $sch['enabled'] ) || empty( $sch['breadcrumbs'] ) ) {
			return;
		}

		// Skip pure front page to avoid a single-item list.
		if ( is_front_page() ) {
			return;
		}

		$trail = self::build_trail();
		$trail = apply_filters( 'ranklite_breadcrumb_trail', $trail );

		// Need at least 2 items to be meaningful.
		if ( empty( $trail ) || count( $trail ) < 2 ) {
			return;
		}

		$items = array();
		$pos   = 1;

		foreach ( $trail as $node ) {
			if ( empty( $node['name'] ) ) {
				continue;
			}

			$list = array(
				'@type'    => 'ListItem',
				'position' => $pos++,
				'name'     => wp_strip_all_tags( $node['name'] ),
			);
			if ( ! empty( $node['url'] ) ) {
				$list['item'] = self::esc_url_raw_maybe( $node['url'] );
			}
			$items[] = $list;
		}

		$obj = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);

		// Allow Pro or site owner to disable breadcrumbs if needed.
		$allow = true;

		if ( defined( 'RANKLITE_PRO' ) && RANKLITE_PRO ) {
			// Let Pro (or site owner) decide; default is true.
			$allow = apply_filters( 'ranklite/schema/allow_breadcrumbs', true );
		}

		if ( ! $allow ) {
			return;
		}

		$json = wp_json_encode( $obj );

if ( $json ) {
	echo "\n<!-- RankLite schema: Breadcrumbs -->\n";
	echo "\n<script type=\"application/ld+json\">\n";
	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Outputting JSON-LD schema.
	echo "\n</script>\n";
}

	}

	/**
	 * Build a breadcrumb trail (array of [name,url]).
	 *
	 * Covers: home → archives (cat/tag/tax/date/author) → single posts/pages with parents.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	protected static function build_trail() {
		$home_name = get_bloginfo( 'name', 'display' );
		$home_url  = home_url( '/' );

		$trail   = array();
		$trail[] = array(
			'name' => $home_name,
			'url'  => $home_url,
		);

		// Search results.
if ( is_search() ) {
	$q = get_search_query();

	/* translators: %s is the search query. */
	$search_template = __( 'Search results for “%s”', 'ranklite' );

	$search_label = sprintf(
		$search_template,
		$q
	);

	$trail[] = array(
		'name' => $search_label,
		'url'  => '',
	);
	return $trail;
}



		// 404.
		if ( is_404() ) {
			$trail[] = array(
				'name' => __( 'Not Found', 'ranklite' ),
				'url'  => '',
			);
			return $trail;
		}

		// Category archive.
		if ( is_category() ) {
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) ) {
				$anc = get_ancestors( $term->term_id, 'category', 'taxonomy' );
				$anc = array_reverse( $anc );
				foreach ( $anc as $aid ) {
					$t = get_term( $aid, 'category' );
					if ( $t && ! is_wp_error( $t ) ) {
						$trail[] = array(
							'name' => $t->name,
							'url'  => get_term_link( $t ),
						);
					}
				}
				$trail[] = array(
					'name' => single_cat_title( '', false ),
					'url'  => '',
				);
			}
			return $trail;
		}

		// Tag archive.
		if ( is_tag() ) {
			$trail[] = array(
				'name' => single_tag_title( '', false ),
				'url'  => '',
			);
			return $trail;
		}

		// Custom taxonomy archive.
		if ( is_tax() ) {
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) ) {
				$tax = get_taxonomy( $term->taxonomy );
				if ( $tax && ! empty( $tax->labels->name ) ) {
					$trail[] = array(
						'name' => $tax->labels->name,
						'url'  => get_post_type_archive_link( self::guess_post_type_for_tax( $term->taxonomy ) ),
					);
				}
				// Hierarchical ancestors.
				if ( is_taxonomy_hierarchical( $term->taxonomy ) ) {
					$anc = get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' );
					$anc = array_reverse( $anc );
					foreach ( $anc as $aid ) {
						$t = get_term( $aid, $term->taxonomy );
						if ( $t && ! is_wp_error( $t ) ) {
							$trail[] = array(
								'name' => $t->name,
								'url'  => get_term_link( $t ),
							);
						}
					}
				}
				$trail[] = array(
					'name' => $term->name,
					'url'  => '',
				);
			}
			return $trail;
		}

		// Date archives.
		if ( is_date() ) {
			if ( is_year() ) {
				$trail[] = array(
					'name' => get_query_var( 'year' ),
					'url'  => '',
				);
			} elseif ( is_month() ) {
				$y       = get_query_var( 'year' );
				$m       = get_query_var( 'monthnum' );
				$trail[] = array(
					'name' => $y,
					'url'  => get_year_link( $y ),
				);
				$trail[] = array(
					'name' => mysql2date( 'F', $y . '-' . $m . '-01' ),
					'url'  => '',
				);
			} elseif ( is_day() ) {
				$y       = get_query_var( 'year' );
				$m       = get_query_var( 'monthnum' );
				$d       = get_query_var( 'day' );
				$trail[] = array(
					'name' => $y,
					'url'  => get_year_link( $y ),
				);
				$trail[] = array(
					'name' => mysql2date( 'F', $y . '-' . $m . '-01' ),
					'url'  => get_month_link( $y, $m ),
				);
				$trail[] = array(
					'name' => $d,
					'url'  => '',
				);
			}
			return $trail;
		}

		// Author archives.
if ( is_author() ) {
	$au = get_queried_object();
	if ( $au ) {
		/* translators: %s is the author's display name. */
		$author_template = __( 'Author: %s', 'ranklite' );

		$author_label = sprintf(
			$author_template,
			$au->display_name
		);

		$trail[] = array(
			'name' => $author_label,
			'url'  => '',
		);
	}
	return $trail;
}



		// Post type archive.
		if ( is_post_type_archive() ) {
			$ptype = get_queried_object();
			if ( $ptype && ! empty( $ptype->labels->name ) ) {
				$trail[] = array(
					'name' => $ptype->labels->name,
					'url'  => '',
				);
			}
			return $trail;
		}

		// Singular (posts, pages, CPT).
		if ( is_singular() ) {
			global $post;
			if ( ! $post ) {
				return $trail;
			}

			$ptype = get_post_type_object( get_post_type( $post ) );
			if ( $ptype && ! empty( $ptype->has_archive ) ) {
				$trail[] = array(
					'name' => $ptype->labels->name,
					'url'  => get_post_type_archive_link( $ptype->name ),
				);
			}

			// Parent pages for hierarchical types.
			if ( is_post_type_hierarchical( get_post_type( $post ) ) ) {
				$parents = get_post_ancestors( $post );
				$parents = array_reverse( (array) $parents );
				foreach ( $parents as $pid ) {
					$trail[] = array(
						'name' => get_the_title( $pid ),
						'url'  => get_permalink( $pid ),
					);
				}
			} else {
				// For posts: include primary category (first category) + its ancestors.
				if ( 'post' === get_post_type( $post ) ) {
					$cats = get_the_category( $post->ID );
					if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
						$cat = $cats[0];
						$anc = get_ancestors( $cat->term_id, 'category', 'taxonomy' );
						$anc = array_reverse( $anc );
						foreach ( $anc as $aid ) {
							$t = get_term( $aid, 'category' );
							if ( $t && ! is_wp_error( $t ) ) {
								$trail[] = array(
									'name' => $t->name,
									'url'  => get_term_link( $t ),
								);
							}
						}
						$trail[] = array(
							'name' => $cat->name,
							'url'  => get_term_link( $cat ),
						);
					}
				}
			}

			// Current item.
			$trail[] = array(
				'name' => get_the_title( $post ),
				'url'  => '',
			);

			// Paged (e.g., /page/2/).
if ( is_paged() ) {
	$page_num = max( 2, (int) get_query_var( 'paged' ) );

	/* translators: %d is the current pagination number. */
	$page_template = __( 'Page %d', 'ranklite' );

	$page_label = sprintf(
		$page_template,
		$page_num
	);

	$trail[] = array(
		'name' => $page_label,
		'url'  => '',
	);
}



			return $trail;
		}

		return $trail;
	}

	/**
	 * Heuristic: guess a post type for a taxonomy (best-effort).
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy name.
	 * @return string
	 */
	protected static function guess_post_type_for_tax( $taxonomy ) {
		// Developers can provide a mapping.
		$map = apply_filters( 'ranklite_tax_to_post_type', array() );
		if ( isset( $map[ $taxonomy ] ) ) {
			return $map[ $taxonomy ];
		}

		// Fallback: common cases (e.g., WooCommerce).
		if ( 'product_cat' === $taxonomy || 'product_tag' === $taxonomy ) {
			return 'product';
		}

		return 'post';
	}
}

endif;
