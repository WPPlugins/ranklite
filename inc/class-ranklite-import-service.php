<?php
/**
 * RankLite Import Service
 *
 * Scans posts and imports SEO meta from other plugins (Yoast, Rank Math,
 * SEOPress, AIOSEO) into RankLite’s own meta fields.
 *
 * @package RankLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Import_Service' ) ) :

class RankLite_Import_Service {

	const POLICY_PREFER_EXISTING = 'prefer_existing'; // default.
	const POLICY_OVERWRITE       = 'overwrite';
	const POLICY_FILL_EMPTY      = 'fill_empty';

	const REVIEW_BATCH = 50;

	/** A stable, bounded page for the admin preview workflow. */
	public function review_batch( $page ) {
		$ids = $this->query_post_ids( self::REVIEW_BATCH, max( 1, (int) $page ) );
		update_meta_cache( 'post', $ids );
		$rows = array();
		foreach ( $ids as $id ) {
			$row = $this->review_row( $id );
			if ( $row ) {
				$rows[ $id ] = $row;
			}
		}
		return array( 'scanned' => count( $ids ), 'rows' => $rows );
	}

	private function review_row( $id ) {
		$status = get_post_status( $id );
		if ( ! in_array( $status, array( 'publish', 'private', 'draft', 'pending' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
			return array();
		}
		$incoming = $this->gather_from_all_sources( $id );
		foreach ( $incoming as $key => $value ) {
			if ( 'robots' === $key ) {
				continue;
			}
			if ( in_array( $key, array( 'canonical', 'og_image' ), true ) ) {
				$incoming[ $key ] = ranklite_clean_canonical( $value );
			} else {
				// Do not copy proprietary replacement variables as literal public text.
				$incoming[ $key ] = is_string( $value ) && ! preg_match( '/%%[^%]+%%|%[a-z][a-z0-9_]*(?:\([^%]*\))?%|#[a-z][a-z0-9_]*/i', $value )
					? sanitize_text_field( $value ) : '';
			}
		}

		$existing = $this->read_ranklite_meta( $id );
		$decision = $this->decide_merge( $existing, $incoming, self::POLICY_FILL_EMPTY );
		// Existing indexing instructions always win in the reviewed workflow.
		if ( metadata_exists( 'post', $id, '_ranklite_robots' ) ) {
			$decision['robots'] = $existing['robots'];
		}
		$diff = array_filter( $this->diff_changes( $existing, $decision ) );
		if ( ! $diff ) {
			return array();
		}

		$values = array_intersect_key( $decision, $diff );
		return array(
			'values' => $values,
			'fingerprint' => hash( 'sha256', (string) wp_json_encode( array( $existing, $values ) ) ),
		);
	}

	/** Revalidate reviewed values immediately before applying them. */
	public function apply_reviewed_batch( $rows ) {
		$result = array( 'applied' => 0, 'skipped' => 0 );
		foreach ( array_slice( $rows, 0, self::REVIEW_BATCH, true ) as $id => $old ) {
			$current = $this->review_row( $id );
			if ( ! $current || ! hash_equals( $old['fingerprint'], $current['fingerprint'] ) ) {
				$result['skipped']++;
				continue;
			}
			$values = $current['values'];
			$this->write_ranklite_meta( $id, $values, array_fill_keys( array_keys( $values ), true ) );
			$stored = $this->read_ranklite_meta( $id );
			if ( ! $this->has_changes( array_intersect_key( $this->diff_changes( $stored, array_merge( $stored, $values ) ), $values ) ) ) {
				$result['applied']++;
			} else {
				$result['skipped']++;
			}
		}
		return $result;
	}

	// --- PUBLIC API --------------------------------------------------------

	/**
	 * Dry-run: returns counts and sample rows without writing.
	 *
	 * @param array $args {
	 *     @type string $policy    One of self::POLICY_*.
	 *     @type int    $per_page  Posts per page.
	 *     @type int    $max_posts Max posts to scan.
	 * }
	 * @return array Summary.
	 */
	public function dry_run( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'policy'    => self::POLICY_PREFER_EXISTING,
				'per_page'  => 50,
				'max_posts' => 1000,
			)
		);

		$summary = $this->make_empty_summary( $args['policy'], true );
		$scanned = 0;
		$page    = 1;

		while ( true ) {
			$ids = $this->query_post_ids( $args['per_page'], $page );
			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $post_id ) {
				if ( $scanned >= $args['max_posts'] ) {
					break 2;
				}

				$incoming = $this->gather_from_all_sources( $post_id );
				if ( empty( $incoming ) ) {
					continue;
				}

				$existing = $this->read_ranklite_meta( $post_id );
				$decision = $this->decide_merge( $existing, $incoming, $args['policy'] );
				$diff     = $this->diff_changes( $existing, $decision );

				if ( $this->has_changes( $diff ) ) {
					$summary['changes']['title']     += (int) $diff['title'];
					$summary['changes']['desc']      += (int) $diff['desc'];
					$summary['changes']['robots']    += (int) $diff['robots'];
					$summary['changes']['canonical'] += (int) $diff['canonical'];
					$summary['changes']['og_title']  += (int) $diff['og_title'];
					$summary['changes']['og_desc']   += (int) $diff['og_desc'];
					$summary['changes']['og_image']  += (int) $diff['og_image'];

					if ( count( $summary['examples'] ) < 10 ) {
						$summary['examples'][] = array(
							'ID'     => $post_id,
							'title'  => get_the_title( $post_id ),
							'fields' => array_keys( array_filter( $diff ) ),
						);
					}
				}

				$summary['scanned']++;
			}

			$page++;
		}

		return $summary;
	}

	/**
 * Run the import (writes meta in batches). Returns final summary.
 *
 * @param array $args Arguments.
 * @return array Summary.
 */
public function run( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'policy'   => self::POLICY_PREFER_EXISTING,
			'per_page' => 50,
			'limit'    => 0,   // 0 = no limit.
			'lock_key' => 'ranklite_import_lock',
			'lock_ttl' => 600, // 10 min.
		)
	);

	if ( ! $this->acquire_lock( $args['lock_key'], $args['lock_ttl'] ) ) {
		return array(
			'error' => __( 'An import is already running. Please try again shortly.', 'ranklite' ),
		);
	}

	$summary = $this->make_empty_summary( $args['policy'], false );
	$page    = 1;
	$written = 0;

	// Performance helpers – scoped to this import only.
	$old_cache = wp_using_ext_object_cache();
	wp_suspend_cache_addition( true );

	try {
		while ( true ) {
			$ids = $this->query_post_ids( $args['per_page'], $page );
			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $post_id ) {
				if ( $args['limit'] && $written >= $args['limit'] ) {
					break 2;
				}

				$incoming = $this->gather_from_all_sources( $post_id );
				if ( empty( $incoming ) ) {
					continue;
				}

				$existing = $this->read_ranklite_meta( $post_id );
				$decision = $this->decide_merge( $existing, $incoming, $args['policy'] );
				$diff     = $this->diff_changes( $existing, $decision );

				if ( ! $this->has_changes( $diff ) ) {
					$summary['unchanged']++;
					continue;
				}

				$this->write_ranklite_meta( $post_id, $decision, $diff );
				$written++;

				$summary['applied']['title']     += (int) $diff['title'];
				$summary['applied']['desc']      += (int) $diff['desc'];
				$summary['applied']['robots']    += (int) $diff['robots'];
				$summary['applied']['canonical'] += (int) $diff['canonical'];
				$summary['applied']['og_title']  += (int) $diff['og_title'];
				$summary['applied']['og_desc']   += (int) $diff['og_desc'];
				$summary['applied']['og_image']  += (int) $diff['og_image'];

				$summary['processed']++;
			}

			$page++;
		}
	} finally {
		wp_suspend_cache_addition( $old_cache );
		$this->release_lock( $args['lock_key'] );
	}

	set_transient( 'ranklite_last_import_summary', $summary, HOUR_IN_SECONDS );

	return $summary;
}


	// --- GATHER & MERGE ----------------------------------------------------

	/**
	 * Collect normalized meta from all supported sources for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array Normalized meta or empty array.
	 */
	public function gather_from_all_sources( $post_id ) {
		$out = array(
			'title'     => null,
			'desc'      => null,
			'robots'    => array(),
			'canonical' => null,
			'og_title'  => null,
			'og_desc'   => null,
			'og_image'  => null,
		);

		// Skip statuses that don’t matter.
		$status = get_post_status( $post_id );
		if ( in_array( $status, array( 'auto-draft', 'inherit', 'trash' ), true ) ) {
			return array();
		}

		// --- Yoast ---
		$y_title    = get_post_meta( $post_id, '_yoast_wpseo_title', true );
		$y_desc     = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		$y_noindex  = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		$y_nofollow = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true );
		$y_canon    = get_post_meta( $post_id, '_yoast_wpseo_canonical', true );
		$y_ogt      = get_post_meta( $post_id, '_yoast_wpseo_opengraph-title', true );
		$y_ogd      = get_post_meta( $post_id, '_yoast_wpseo_opengraph-description', true );
		$y_ogi      = get_post_meta( $post_id, '_yoast_wpseo_opengraph-image', true );

		if ( $y_title ) {
			$out['title'] = $y_title;
		}
		if ( $y_desc ) {
			$out['desc'] = $y_desc;
		}
		if ( $y_canon ) {
			$out['canonical'] = $y_canon;
		}
		if ( $y_ogt ) {
			$out['og_title'] = $y_ogt;
		}
		if ( $y_ogd ) {
			$out['og_desc'] = $y_ogd;
		}
		if ( $y_ogi ) {
			$out['og_image'] = $y_ogi;
		}

		if ( '1' === (string) $y_noindex ) {
			$out['robots'][] = 'noindex';
		}
		if ( '1' === (string) $y_nofollow ) {
			$out['robots'][] = 'nofollow';
		}

		// --- Rank Math (new + legacy) ---
		$rm_title = get_post_meta( $post_id, 'rank_math_title', true );
		if ( ! $rm_title ) {
			$rm_title = get_post_meta( $post_id, '_rank_math_title', true );
		}
		$rm_desc = get_post_meta( $post_id, 'rank_math_description', true );
		if ( ! $rm_desc ) {
			$rm_desc = get_post_meta( $post_id, '_rank_math_description', true );
		}
		$rm_robots = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( ! $rm_robots ) {
			$rm_robots = get_post_meta( $post_id, '_rank_math_robots', true );
		}
		$rm_canon = get_post_meta( $post_id, 'rank_math_canonical_url', true );
		if ( ! $rm_canon ) {
			$rm_canon = get_post_meta( $post_id, '_rank_math_canonical_url', true );
		}

		$rm_fb_tit = get_post_meta( $post_id, 'rank_math_facebook_title', true );
		$rm_fb_des = get_post_meta( $post_id, 'rank_math_facebook_description', true );
		$rm_fb_img = get_post_meta( $post_id, 'rank_math_facebook_image', true );
		$rm_tw_tit = get_post_meta( $post_id, 'rank_math_twitter_title', true );
		$rm_tw_des = get_post_meta( $post_id, 'rank_math_twitter_description', true );
		$rm_tw_img = get_post_meta( $post_id, 'rank_math_twitter_image', true );

		if ( $rm_title ) {
			$out['title'] = $rm_title;
		}
		if ( $rm_desc ) {
			$out['desc'] = $rm_desc;
		}
		if ( $rm_canon ) {
			$out['canonical'] = $rm_canon;
		}

		// Prefer FB/OG fields, fallback to Twitter if present.
		if ( $rm_fb_tit ) {
			$out['og_title'] = $rm_fb_tit;
		} elseif ( $rm_tw_tit ) {
			$out['og_title'] = $rm_tw_tit;
		}

		if ( $rm_fb_des ) {
			$out['og_desc'] = $rm_fb_des;
		} elseif ( $rm_tw_des ) {
			$out['og_desc'] = $rm_tw_des;
		}

		if ( $rm_fb_img ) {
			$out['og_image'] = $rm_fb_img;
		} elseif ( $rm_tw_img ) {
			$out['og_image'] = $rm_tw_img;
		}

		$out['robots'] = array_merge( $out['robots'], $this->normalize_robots( $rm_robots ) );

		// --- SEOPress ---
		$sp_title = get_post_meta( $post_id, '_seopress_titles_title', true );
		$sp_desc  = get_post_meta( $post_id, '_seopress_titles_desc', true );
		$sp_idx   = get_post_meta( $post_id, '_seopress_robots_index', true );  // 1/0.
		$sp_fol   = get_post_meta( $post_id, '_seopress_robots_follow', true ); // 1/0.
		$sp_canon = get_post_meta( $post_id, '_seopress_robots_canonical', true );
		$sp_ogt   = get_post_meta( $post_id, '_seopress_social_fb_title', true );
		$sp_ogd   = get_post_meta( $post_id, '_seopress_social_fb_desc', true );
		$sp_ogi   = get_post_meta( $post_id, '_seopress_social_fb_img', true );

		if ( $sp_title ) {
			$out['title'] = $sp_title;
		}
		if ( $sp_desc ) {
			$out['desc'] = $sp_desc;
		}
		if ( $sp_canon ) {
			$out['canonical'] = $sp_canon;
		}
		if ( $sp_ogt ) {
			$out['og_title'] = $sp_ogt;
		}
		if ( $sp_ogd ) {
			$out['og_desc'] = $sp_ogd;
		}
		if ( $sp_ogi ) {
			$out['og_image'] = $sp_ogi;
		}

		if ( '0' === (string) $sp_idx ) {
			$out['robots'][] = 'noindex';
		}
		if ( '0' === (string) $sp_fol ) {
			$out['robots'][] = 'nofollow';
		}

		// --- AIOSEO ---
		$aiot    = get_post_meta( $post_id, '_aioseo_title', true );
		$aiod    = get_post_meta( $post_id, '_aioseo_description', true );
		$aioc    = get_post_meta( $post_id, '_aioseo_canonical_url', true );
		$aio_rm  = get_post_meta( $post_id, '_aioseo_robots_meta', true ); // JSON or array.
		$aio_nix = get_post_meta( $post_id, '_aioseo_noindex', true );
		$aio_nof = get_post_meta( $post_id, '_aioseo_nofollow', true );
		$aio_ogt = get_post_meta( $post_id, '_aioseo_og_title', true );
		$aio_ogd = get_post_meta( $post_id, '_aioseo_og_description', true );
		$aio_ogi = get_post_meta( $post_id, '_aioseo_og_image_custom_url', true );

		if ( $aiot ) {
			$out['title'] = $aiot;
		}
		if ( $aiod ) {
			$out['desc'] = $aiod;
		}
		if ( $aioc ) {
			$out['canonical'] = $aioc;
		}
		if ( $aio_ogt ) {
			$out['og_title'] = $aio_ogt;
		}
		if ( $aio_ogd ) {
			$out['og_desc'] = $aio_ogd;
		}
		if ( $aio_ogi ) {
			$out['og_image'] = $aio_ogi;
		}

		$out['robots'] = array_merge(
			$out['robots'],
			$this->normalize_robots(
				$this->parse_aioseo_robots( $aio_rm, $aio_nix, $aio_nof )
			)
		);

		// Final normalize.
		$out['robots'] = $this->normalize_robots( $out['robots'] );

		// Drop empty canonical or canonical equal to permalink to avoid noise.
		if ( $out['canonical'] ) {
			$permalink = get_permalink( $post_id );
			if ( $permalink && rtrim( $permalink, '/' ) === rtrim( $out['canonical'], '/' ) ) {
				$out['canonical'] = null;
			}
		}

		// Validate OG image as URL, otherwise null.
		if ( $out['og_image'] && ! filter_var( $out['og_image'], FILTER_VALIDATE_URL ) ) {
			$out['og_image'] = null;
		}

		return array_filter(
			$out,
			function ( $v ) {
				return null !== $v && '' !== $v && array() !== $v;
			}
		);
	}

	/**
	 * Merge existing RankLite meta with incoming according to policy.
	 *
	 * @param array  $existing Existing RankLite meta.
	 * @param array  $incoming Incoming meta from other plugins.
	 * @param string $policy   Policy string.
	 * @return array
	 */
	public function decide_merge( $existing, $incoming, $policy ) {
		$policy = in_array(
			$policy,
			array(
				self::POLICY_OVERWRITE,
				self::POLICY_FILL_EMPTY,
				self::POLICY_PREFER_EXISTING,
			),
			true
		) ? $policy : self::POLICY_PREFER_EXISTING;

		$fields = array( 'title', 'desc', 'robots', 'canonical', 'og_title', 'og_desc', 'og_image' );
		$out    = $existing;

		foreach ( $fields as $field ) {
			$has_existing = $this->has_value( $existing, $field );
			$has_incoming = $this->has_value( $incoming, $field );

			if ( ! $has_incoming ) {
				continue;
			}

			if ( self::POLICY_OVERWRITE === $policy ) {
				$out[ $field ] = $incoming[ $field ];
			} elseif ( self::POLICY_FILL_EMPTY === $policy ) {
				if ( ! $has_existing ) {
					$out[ $field ] = $incoming[ $field ];
				}
			} else { // prefer_existing.
				if ( ! $has_existing ) {
					$out[ $field ] = $incoming[ $field ];
				}
			}
		}

		// Robots need union semantics (never “un-noindex” by accident).
		if ( isset( $incoming['robots'] ) && is_array( $incoming['robots'] ) ) {
			$ex = isset( $existing['robots'] ) ? (array) $existing['robots'] : array();
			$in = (array) $incoming['robots'];

			if ( self::POLICY_OVERWRITE === $policy ) {
				$out['robots'] = $this->normalize_robots( $in );
			} else {
				$out['robots'] = $this->normalize_robots( array_merge( $ex, $in ) );
			}
		}

		return $out;
	}

	// --- LOW-LEVEL ---------------------------------------------------------

	/**
	 * Read RankLite meta for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public function read_ranklite_meta( $post_id ) {
		return array(
			'title'     => get_post_meta( $post_id, '_ranklite_title', true ) ?: null,
			'desc'      => ranklite_saved_description( $post_id ) ?: null,
			'robots'    => $this->normalize_robots( get_post_meta( $post_id, '_ranklite_robots', true ) ?: array() ),
			'canonical' => get_post_meta( $post_id, '_ranklite_canonical_override', true ) ?: null,
			'og_title'  => get_post_meta( $post_id, '_ranklite_og_title', true ) ?: null,
			'og_desc'   => get_post_meta( $post_id, '_ranklite_og_desc', true ) ?: null,
			'og_image'  => get_post_meta( $post_id, '_ranklite_og_image', true ) ?: null,
		);
	}

	/**
	 * Write RankLite meta for a post based on diff flags.
	 *
	 * @param int   $post_id     Post ID.
	 * @param array $decision    Final values to write.
	 * @param array $diff_flags  Which fields changed.
	 * @return void
	 */
	public function write_ranklite_meta( $post_id, $decision, $diff_flags ) {
		if ( ! empty( $diff_flags['title'] ) ) {
			update_post_meta( $post_id, '_ranklite_title', wp_slash( sanitize_text_field( $decision['title'] ) ) );
		}
		if ( ! empty( $diff_flags['desc'] ) ) {
			update_post_meta( $post_id, '_ranklite_description', wp_slash( sanitize_text_field( $decision['desc'] ) ) );
		}
		if ( ! empty( $diff_flags['robots'] ) ) {
			update_post_meta( $post_id, '_ranklite_robots', $this->normalize_robots( $decision['robots'] ) );
		}
		if ( ! empty( $diff_flags['canonical'] ) ) {
			update_post_meta( $post_id, '_ranklite_canonical_override', wp_slash( ranklite_clean_canonical( $decision['canonical'] ) ) );
		}
		if ( ! empty( $diff_flags['og_title'] ) ) {
			update_post_meta( $post_id, '_ranklite_og_title', wp_slash( sanitize_text_field( $decision['og_title'] ) ) );
		}
		if ( ! empty( $diff_flags['og_desc'] ) ) {
			update_post_meta( $post_id, '_ranklite_og_desc', wp_slash( sanitize_text_field( $decision['og_desc'] ) ) );
		}
		if ( ! empty( $diff_flags['og_image'] ) ) {
			update_post_meta( $post_id, '_ranklite_og_image', wp_slash( esc_url_raw( $decision['og_image'] ) ) );
		}

		// Optional: a small hash to skip no-ops on re-runs.
		$hash = md5( (string) wp_json_encode( $decision ) );
		update_post_meta( $post_id, '_ranklite_last_import_hash', $hash );
	}

	/**
	 * Compute which fields would change.
	 *
	 * @param array $existing Existing meta.
	 * @param array $decision New meta.
	 * @return array
	 */
	public function diff_changes( $existing, $decision ) {
		return array(
			'title'     => (int) ( $this->has_value( $decision, 'title' ) && $existing['title'] !== $decision['title'] ),
			'desc'      => (int) ( $this->has_value( $decision, 'desc' ) && $existing['desc'] !== $decision['desc'] ),
			'robots'    => (int) (
				$this->has_value( $decision, 'robots' )
				&& wp_json_encode( $this->normalize_robots( $existing['robots'] ) ) !== wp_json_encode( $this->normalize_robots( $decision['robots'] ) )
			),
			'canonical' => (int) ( $this->has_value( $decision, 'canonical' ) && $existing['canonical'] !== $decision['canonical'] ),
			'og_title'  => (int) ( $this->has_value( $decision, 'og_title' ) && $existing['og_title'] !== $decision['og_title'] ),
			'og_desc'   => (int) ( $this->has_value( $decision, 'og_desc' ) && $existing['og_desc'] !== $decision['og_desc'] ),
			'og_image'  => (int) ( $this->has_value( $decision, 'og_image' ) && $existing['og_image'] !== $decision['og_image'] ),
		);
	}

	// --- HELPERS -----------------------------------------------------------

	/**
	 * Query post IDs to process.
	 *
	 * @param int $per_page Posts per page.
	 * @param int $page     Page number.
	 * @return int[] Post IDs.
	 */
	protected function query_post_ids( $per_page, $page ) {
		$query = new WP_Query(
			array(
				'post_type'              => array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) ),
				'post_status'            => array( 'publish', 'private', 'draft', 'pending' ),
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'posts_per_page'         => max( 1, (int) $per_page ),
				'paged'                  => max( 1, (int) $page ),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		return $query->posts;
	}

	/**
	 * Parse AIOSEO robots into normalized flags.
	 *
	 * @param mixed $robots_meta Raw robots meta (JSON/array).
	 * @param mixed $noindex     Noindex flag.
	 * @param mixed $nofollow    Nofollow flag.
	 * @return array
	 */
	protected function parse_aioseo_robots( $robots_meta, $noindex, $nofollow ) {
		$flags = array();

		if ( is_string( $robots_meta ) ) {
			$decoded = json_decode( $robots_meta, true );
			if ( is_array( $decoded ) ) {
				$robots_meta = $decoded;
			}
		}

		if ( is_array( $robots_meta ) ) {
			foreach ( $robots_meta as $key => $value ) {
				if ( ! $value ) {
					continue;
				}
				$key = strtolower( (string) $key );
				if ( in_array( $key, array( 'noindex', 'nofollow', 'noarchive', 'nosnippet' ), true ) ) {
					$flags[] = $key;
				}
			}
		}

		if ( '1' === (string) $noindex ) {
			$flags[] = 'noindex';
		}
		if ( '1' === (string) $nofollow ) {
			$flags[] = 'nofollow';
		}

		return $flags;
	}

	/**
	 * Normalize robots directives into a canonical array.
	 *
	 * @param mixed $in Raw robots value.
	 * @return array
	 */
	protected function normalize_robots( $in ) {
		if ( empty( $in ) ) {
			return array();
		}

		if ( is_string( $in ) ) {
			$in = array_map( 'trim', explode( ',', strtolower( $in ) ) );
		}

		if ( is_array( $in ) ) {
			$in = array_map( 'strtolower', array_filter( $in, 'is_string' ) );
		}

		$valid = array( 'noindex', 'nofollow', 'noarchive', 'nosnippet' );

		return array_values( array_unique( array_intersect( $in, $valid ) ) );
	}

	/**
	 * Check whether an array has a meaningful value for a key.
	 *
	 * @param array  $arr Array.
	 * @param string $key Key.
	 * @return bool
	 */
	protected function has_value( $arr, $key ) {
		return isset( $arr[ $key ] ) && null !== $arr[ $key ] && '' !== $arr[ $key ] && array() !== $arr[ $key ];
	}

	/**
	 * Check if any diff flag is set.
	 *
	 * @param array $diff Diff array.
	 * @return bool
	 */
	protected function has_changes( $diff ) {
		foreach ( $diff as $value ) {
			if ( $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Make an empty summary structure.
	 *
	 * @param string $policy Policy.
	 * @param bool   $dry    Whether this is a dry run.
	 * @return array
	 */
	protected function make_empty_summary( $policy, $dry = false ) {
		return array(
			'dry_run'   => (bool) $dry,
			'policy'    => $policy,
			'scanned'   => 0,
			'processed' => 0,
			'unchanged' => 0,
			'changes'   => array(
				'title'     => 0,
				'desc'      => 0,
				'robots'    => 0,
				'canonical' => 0,
				'og_title'  => 0,
				'og_desc'   => 0,
				'og_image'  => 0,
			),
			'applied'   => array(
				'title'     => 0,
				'desc'      => 0,
				'robots'    => 0,
				'canonical' => 0,
				'og_title'  => 0,
				'og_desc'   => 0,
				'og_image'  => 0,
			),
			'examples'  => array(),
			'timestamp' => current_time( 'mysql' ),
		);
	}

	/**
	 * Acquire a simple transient-based lock.
	 *
	 * @param string $key Lock key.
	 * @param int    $ttl Lock TTL.
	 * @return bool
	 */
	protected function acquire_lock( $key, $ttl ) {
		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, (int) $ttl );

		return true;
	}

	/**
	 * Release the transient lock.
	 *
	 * @param string $key Lock key.
	 * @return void
	 */
	protected function release_lock( $key ) {
		delete_transient( $key );
	}
}

endif;
