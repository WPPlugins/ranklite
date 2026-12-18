<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * RankLite – Frontend Meta, Schema & Term/Post UI
 *
 * Responsibilities
 * - Post editor metabox (title/description/robots + PRO AI button)
 * - Term (category/tag) SEO fields and saving
 * - <head> output: canonical, robots, description, OG/Twitter, Schema.org
 * - Title handling via WP filters (and manual <title> if theme lacks title-tag support)
 * - Virtual robots.txt (safe defaults with optional custom content)
 * - Attachment-page redirect to parent
 * - Analytics: site verifications, GA4, GTM, Consent Mode v2
 * - Lightweight Consent banner (optional) that updates Consent Mode and sets cookie
 *
 * Security & Escaping
 * - All outputs escaped (esc_html, esc_attr, esc_url) where appropriate.
 * - Nonces on post meta and term meta.
 * - Capability checks on save.
 *
 * Performance
 * - Only runs on frontend (guards with is_admin()) for head, schema, analytics, banner.
 * - Cheap counts/queries; no heavy loops in head.
 */
class RankLite_Meta {

    /**
     * Bootstrap: hooks for editor UI and frontend output.
     */
    public static function init() {
        // Post metabox UI + persistence
        add_action( 'add_meta_boxes', [ __CLASS__, 'metabox' ] );
        add_action( 'save_post', [ __CLASS__, 'save_post' ] );

        // Head/meta/schema output (priority chosen so it wins and remains early)
        add_action( 'wp_head', [ __CLASS__, 'output_head' ], 5 );
        add_filter( 'get_canonical_url', [ __CLASS__, 'filter_core_canonical' ], 10, 2 );

        // Attachment pages → parent (optional)
        add_action( 'template_redirect', [ __CLASS__, 'attachment_redirect' ] );

        // Virtual robots.txt
        add_filter( 'robots_txt', [ __CLASS__, 'robots_txt' ], 10, 2 );

        // Term fields (cats + tags)
        add_action( 'category_add_form_fields', [ __CLASS__, 'term_add' ] );
        add_action( 'post_tag_add_form_fields', [ __CLASS__, 'term_add' ] );
        add_action( 'created_term', [ __CLASS__, 'term_save' ], 10, 3 );
        add_action( 'category_edit_form_fields', [ __CLASS__, 'term_edit' ] );
        add_action( 'post_tag_edit_form_fields', [ __CLASS__, 'term_edit' ] );
        add_action( 'edited_term', [ __CLASS__, 'term_save' ], 10, 3 );

        // Make our title logic take precedence
        add_filter( 'pre_get_document_title', [ __CLASS__, 'filter_wp_title' ], 9999 );
        add_filter( 'document_title_parts',   [ __CLASS__, 'filter_title_parts' ], 9999 );

        // If theme does not support title-tag, print <title> ourselves
        add_action( 'wp_head', [ __CLASS__, 'maybe_print_title_tag' ], 1 );
    }

    /**
     * Register RankLite metabox for all public post types + a safe Woo product box.
     */
    public static function metabox() {
        // Regular metabox for all public types except Woo products.
        foreach ( get_post_types( [ 'public' => true ] ) as $pt ) {
            if ( 'product' === $pt ) {
                continue; // handled separately below
            }
            add_meta_box(
                'ranklite_seo',
                __( 'RankLite SEO', 'ranklite' ),
                [ __CLASS__, 'render_metabox' ],
                $pt,
                'normal',
                'high'
            );
        }

        // Lightweight product metabox (side, minimal UI) to avoid Woo conflicts.
        if ( post_type_exists( 'product' ) ) {
            add_meta_box(
                'ranklite_seo_product',
                __( 'RankLite SEO', 'ranklite' ),
                [ __CLASS__, 'render_product_metabox' ],
                'product',
                'side',
                'high'
            );
        }
    }

    /**
     * Render the metabox: SEO title, description, robots, sitemap exclude, and PRO AI button.
     *
     * @param WP_Post $post Post object.
     */
    public static function render_metabox( $post ) {
        wp_nonce_field( 'ranklite_meta', 'ranklite_meta_nonce' );

        $title   = get_post_meta( $post->ID, '_ranklite_title', true );
        $desc    = ranklite_saved_description( $post->ID );
        $robots  = (array) get_post_meta( $post->ID, '_ranklite_robots', true );
        $pro_url = 'https://ranklite.org';

        $ai_enabled = ( defined( 'RANKLITE_PRO' ) && RANKLITE_PRO && apply_filters( 'ranklite_ai_available', true ) );
        ?>
        <div class="ranklite-meta-grid">
            <div class="ranklite-meta-left">
                <p class="ranklite-ai-actions" style="margin-top:10px">
                    <button
                        id="ranklite-pro-ai-title"
                        type="button"
                        class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--title"
                        data-post-id="<?php echo (int) $post->ID; ?>"
                        data-capability="rewrite_title"
                        <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                    ><?php esc_html_e( 'Generate Title with AI', 'ranklite' ); ?></button>

                    <button
                        id="ranklite-pro-ai-desc"
                        type="button"
                        class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--desc"
                        data-post-id="<?php echo (int) $post->ID; ?>"
                        data-capability="rewrite_description"
                        style="margin-left:8px"
                        <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                    ><?php esc_html_e( 'Generate Description with AI', 'ranklite' ); ?></button>

                    <button
                        id="ranklite-pro-ai-image-alts"
                        type="button"
                        class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--alts"
                        data-post-id="<?php echo (int) $post->ID; ?>"
                        style="margin-left:8px"
                        <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                    >
                        <?php esc_html_e( 'Generate Image Alts', 'ranklite' ); ?>
                    </button>

                    <?php if ( ! $ai_enabled ) : ?>
                        <a class="button-link ranklite-ai-upsell" style="margin-left:8px" target="_blank" rel="noopener noreferrer"
                           href="<?php echo esc_url( $pro_url ); ?>">
                            <?php esc_html_e( 'Unlock in PRO →', 'ranklite' ); ?>
                        </a>
                    <?php endif; ?>
                </p>

                <div id="ranklite-ai-preview" style="display:none;margin-top:8px"></div>

                <p>
                    <label>
                        <strong><?php esc_html_e( 'SEO Title', 'ranklite' ); ?></strong><br>
                        <input type="text" id="ranklite-seo-title" name="_ranklite_title" class="widefat" value="<?php echo esc_attr( $title ); ?>" maxlength="300">
                        <span class="ranklite-counter" id="rlc-title"></span>
                    </label>
                </p>

                <p>
                    <label>
                        <strong><?php esc_html_e( 'Meta Description', 'ranklite' ); ?></strong><br>
                        <textarea id="ranklite-seo-description" name="_ranklite_description" class="widefat" rows="3" maxlength="500"><?php echo esc_textarea( $desc ); ?></textarea>
                        <span class="ranklite-counter" id="rlc-desc"></span>
                    </label>
                </p>

                <p class="description"><?php esc_html_e( 'Write a distinct title and a useful summary. Character counts are guides, not ranking limits. Search engines can show a different snippet.', 'ranklite' ); ?>
                    <a href="https://ranklite.org/docs/quick-start-titles-meta/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the titles and descriptions guide', 'ranklite' ); ?></a>
                </p>
<p><label for="ranklite-canonical"><strong><?php esc_html_e( 'Preferred URL (canonical)', 'ranklite' ); ?></strong></label>
                    <input id="ranklite-canonical" type="url" class="widefat" name="_ranklite_canonical_override"
                        value="<?php echo esc_attr( ranklite_clean_canonical( get_post_meta( $post->ID, '_ranklite_canonical_override', true ) ) ); ?>"
                        aria-describedby="ranklite-canonical-tip" />
                    <span id="ranklite-canonical-tip" class="description"><?php esc_html_e( 'Leave blank to use this page’s URL. Use a full URL only when another page is the preferred version of duplicate content.', 'ranklite' ); ?></span>
                </p>
<p class="description"><?php esc_html_e( 'Noindex asks search engines not to show this page. Excluding it from a sitemap alone does not prevent indexing.', 'ranklite' ); ?>
                    <a href="https://ranklite.org/docs/sitemaps/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the sitemap guide', 'ranklite' ); ?></a>
                </p>
<p>
                    <strong><?php esc_html_e( 'Robots', 'ranklite' ); ?></strong><br>
                    <label><input type="checkbox" id="ranklite-robots-noindex" name="_ranklite_robots[]" value="noindex"  <?php checked( in_array( 'noindex', $robots, true ) ); ?>> noindex</label>
                    <label><input type="checkbox" name="_ranklite_robots[]" value="nofollow" <?php checked( in_array( 'nofollow', $robots, true ) ); ?>> nofollow</label>
                    <label><input type="checkbox" name="_ranklite_robots[]" value="noarchive" <?php checked( in_array( 'noarchive', $robots, true ) ); ?>> noarchive</label>
                    <label><input type="checkbox" name="_ranklite_robots[]" value="nosnippet" <?php checked( in_array( 'nosnippet', $robots, true ) ); ?>> nosnippet</label>
                </p>

                <p>
                    <label>
                        <input type="checkbox" name="_ranklite_exclude_sitemap" value="1"
                            <?php checked( '1', get_post_meta( $post->ID, '_ranklite_exclude_sitemap', true ) ); ?>>
                        <?php esc_html_e( 'Exclude from sitemap', 'ranklite' ); ?>
                    </label>
                </p>
            </div>

            <div class="ranklite-meta-right">
                <?php self::render_publish_check( $post ); ?>

                <div class="rl-mc" id="rl-hyg-box" data-post-id="<?php echo (int) $post->ID; ?>">
                    <strong><?php esc_html_e( 'Meta hygiene', 'ranklite' ); ?></strong>
                    <div class="row"><span><?php esc_html_e( 'Title length', 'ranklite' ); ?></span><span id="rl-hyg-title">0</span></div>
                    <div class="row"><span><?php esc_html_e( 'Description length', 'ranklite' ); ?></span><span id="rl-hyg-desc">0</span></div>
                    <div class="row"><span><?php esc_html_e( 'H1 in content', 'ranklite' ); ?></span><span id="rl-hyg-h1">0</span></div>
                    <div id="rl-hyg-chips" style="margin-top:6px"></div>
                    <p style="margin-top:8px">
                        <a href="<?php echo esc_url( get_permalink( $post ) ); ?>"
   							target="_blank"
   							rel="noopener noreferrer">
    						<?php esc_html_e( 'Preview page', 'ranklite' ); ?>
						</a>

                    </p>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * WooCommerce product metabox UI (side box).
     *
     * @param WP_Post $post Post object.
     * @return void
     */
    public static function render_product_metabox( $post ) {
        wp_nonce_field( 'ranklite_meta', 'ranklite_meta_nonce' );

        $title    = get_post_meta( $post->ID, '_ranklite_title', true );
        $desc     = ranklite_saved_description( $post->ID );
        $robots   = (array) get_post_meta( $post->ID, '_ranklite_robots', true );
        $excluded = get_post_meta( $post->ID, '_ranklite_exclude_sitemap', true ) === '1';

        $ai_enabled = ( defined( 'RANKLITE_PRO' ) && RANKLITE_PRO && apply_filters( 'ranklite_ai_available', true ) );
        $pro_url    = 'https://ranklite.org';
        ?>
        <div class="ranklite-meta-product">
            <div class="rl-btns">
                <button
                    id="ranklite-pro-ai-title"
                    type="button"
                    class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--title"
                    data-post-id="<?php echo (int) $post->ID; ?>"
                    data-capability="rewrite_title"
                    <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                ><?php esc_html_e( 'Generate Title with AI', 'ranklite' ); ?></button>

                <button
                    id="ranklite-pro-ai-desc"
                    type="button"
                    class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--desc"
                    data-post-id="<?php echo (int) $post->ID; ?>"
                    data-capability="rewrite_description"
                    <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                ><?php esc_html_e( 'Generate Description with AI', 'ranklite' ); ?></button>

                <button
                    id="ranklite-pro-ai-image-alts"
                    type="button"
                    class="button ranklite-pro-ai-btn ranklite-pro-ai-btn--alts"
                    data-post-id="<?php echo (int) $post->ID; ?>"
                    <?php echo $ai_enabled ? '' : ' disabled="disabled" aria-disabled="true"'; ?>
                ><?php esc_html_e( 'Generate Image Alts', 'ranklite' ); ?></button>

                <?php if ( ! $ai_enabled ) : ?>
                    <a class="button-link ranklite-ai-upsell" style="margin-left:8px" target="_blank" rel="noopener noreferrer"
                       href="<?php echo esc_url( $pro_url ); ?>">
                        <?php esc_html_e( 'Unlock in PRO →', 'ranklite' ); ?>
                    </a>
                <?php endif; ?>
            </div>

            <p class="ranklite-field">
                <label><strong><?php esc_html_e( 'SEO Title', 'ranklite' ); ?></strong></label>
                <input type="text" id="ranklite-seo-title" name="_ranklite_title" class="widefat" value="<?php echo esc_attr( $title ); ?>" maxlength="300">
            </p>

            <p class="ranklite-field">
                <label><strong><?php esc_html_e( 'Meta Description', 'ranklite' ); ?></strong></label>
                <textarea id="ranklite-seo-description" name="_ranklite_description" class="widefat" rows="3" maxlength="500"><?php echo esc_textarea( $desc ); ?></textarea>
            </p>

            <p class="description"><?php esc_html_e( 'Write a distinct title and a useful summary. Character counts are guides, not ranking limits. Search engines can show a different snippet.', 'ranklite' ); ?>
                    <a href="https://ranklite.org/docs/quick-start-titles-meta/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the titles and descriptions guide', 'ranklite' ); ?></a>
                </p>
<p><label for="ranklite-canonical"><strong><?php esc_html_e( 'Preferred URL (canonical)', 'ranklite' ); ?></strong></label>
                    <input id="ranklite-canonical" type="url" class="widefat" name="_ranklite_canonical_override"
                        value="<?php echo esc_attr( ranklite_clean_canonical( get_post_meta( $post->ID, '_ranklite_canonical_override', true ) ) ); ?>"
                        aria-describedby="ranklite-canonical-tip" />
                    <span id="ranklite-canonical-tip" class="description"><?php esc_html_e( 'Leave blank to use this page’s URL. Use a full URL only when another page is the preferred version of duplicate content.', 'ranklite' ); ?></span>
                </p>
<p class="description"><?php esc_html_e( 'Noindex asks search engines not to show this page. Excluding it from a sitemap alone does not prevent indexing.', 'ranklite' ); ?>
                    <a href="https://ranklite.org/docs/sitemaps/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the sitemap guide', 'ranklite' ); ?></a>
                </p>
<p class="ranklite-field">
                <strong><?php esc_html_e( 'Robots', 'ranklite' ); ?></strong><br>
                <label><input type="checkbox" id="ranklite-robots-noindex" name="_ranklite_robots[]" value="noindex"  <?php checked( in_array( 'noindex', $robots, true ) ); ?>> noindex</label><br>
                <label><input type="checkbox" name="_ranklite_robots[]" value="nofollow" <?php checked( in_array( 'nofollow', $robots, true ) ); ?>> nofollow</label><br>
                <label><input type="checkbox" name="_ranklite_robots[]" value="noarchive" <?php checked( in_array( 'noarchive', $robots, true ) ); ?>> noarchive</label><br>
                <label><input type="checkbox" name="_ranklite_robots[]" value="nosnippet" <?php checked( in_array( 'nosnippet', $robots, true ) ); ?>> nosnippet</label>
            </p>

            <p class="ranklite-field">
                <label>
                    <input type="checkbox" name="_ranklite_exclude_sitemap" value="1" <?php checked( $excluded ); ?>>
                    <?php esc_html_e( 'Exclude from sitemap', 'ranklite' ); ?>
                </label>
            </p>

            <?php self::render_publish_check( $post ); ?>

            <div class="ranklite-product-hygiene" id="ranklite-product-hygiene" data-post-id="<?php echo (int) $post->ID; ?>">
                <strong><?php esc_html_e( 'Meta hygiene', 'ranklite' ); ?></strong>
                <div class="row"><span><?php esc_html_e( 'Title length', 'ranklite' ); ?></span><span id="rlp-hyg-title">0</span></div>
                <div class="row"><span><?php esc_html_e( 'Description length', 'ranklite' ); ?></span><span id="rlp-hyg-desc">0</span></div>
                <div class="row"><span><?php esc_html_e( 'H1 in content', 'ranklite' ); ?></span><span id="rlp-hyg-h1">0</span></div>
                <div id="rlp-hyg-chips" style="margin-top:6px"></div>
            </div>
        </div>
        <?php
    }

   
/**
 * Persist metabox fields securely.
 *
 * @param int $post_id Post ID.
 */
public static function save_post( $post_id ) {
	// Nonce & capability checks.
	if ( ! isset( $_POST['ranklite_meta_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['ranklite_meta_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'ranklite_meta' ) ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	/*
	 * Text fields: strict allowlist for sanitizers.
	 */
	$fields = array(
		'_ranklite_title'       => 'sanitize_text_field',
		'_ranklite_description' => 'ranklite_sanitize_desc',
	);

	foreach ( $fields as $meta_key => $sanitizer ) {
		if ( ! isset( $_POST[ $meta_key ] ) ) {
			continue;
		}

		$raw = isset( $_POST[ $meta_key ] )
	? sanitize_text_field( wp_unslash( $_POST[ $meta_key ] ) )
	: '';


		// Only accept scalar values.
		if ( is_array( $raw ) || is_object( $raw ) ) {
			continue;
		}

		$raw = (string) $raw;

		if ( 'sanitize_text_field' === $sanitizer ) {
			$value = sanitize_text_field( $raw );
			if ( '' !== $value ) {
				$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 60 ) : substr( $value, 0, 60 );
			}
		} elseif ( 'ranklite_sanitize_desc' === $sanitizer && function_exists( 'ranklite_sanitize_desc' ) ) {
			$value = sanitize_textarea_field( $raw );
			$value = ranklite_sanitize_desc( $value );
			if ( '' !== $value ) {
				$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 160 ) : substr( $value, 0, 160 );
			}
		} else {
			$value = sanitize_text_field( $raw );
		}

		if ( '' === $value ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
		}
		if ( '_ranklite_description' === $meta_key ) {
			delete_post_meta( $post_id, '_ranklite_desc' );
		}
	}

	if ( isset( $_POST['_ranklite_canonical_override'] ) && is_string( $_POST['_ranklite_canonical_override'] ) ) {
		$value = trim( wp_unslash( $_POST['_ranklite_canonical_override'] ) );
		$canonical = ranklite_clean_canonical( $value );
		if ( '' === $value ) {
			delete_post_meta( $post_id, '_ranklite_canonical_override' );
		} elseif ( '' !== $canonical ) {
			update_post_meta( $post_id, '_ranklite_canonical_override', wp_slash( $canonical ) );
		}
	}

	/*
	 * Robots checkboxes.
	 */
	$robots = array();

	if ( isset( $_POST['_ranklite_robots'] ) && is_array( $_POST['_ranklite_robots'] ) ) {
		$robots = wp_unslash( $_POST['_ranklite_robots'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with sanitize_key below.

		$robots = array_map( 'sanitize_key', $robots );
		$robots = array_values( array_filter( $robots ) );
	}

	$allowed_robots = array(
		'noindex',
		'nofollow',
		'noarchive',
		'nosnippet',
		'noimageindex',
		'notranslate',
		'max-snippet',
		'max-image-preview',
		'max-video-preview',
	);

	if ( ! empty( $robots ) ) {
		$robots = array_values( array_intersect( $robots, $allowed_robots ) );
		$robots = array_values( array_unique( $robots ) );
	}

	if ( empty( $robots ) ) {
		delete_post_meta( $post_id, '_ranklite_robots' );
	} else {
		update_post_meta( $post_id, '_ranklite_robots', $robots );
	}

	/*
	 * Exclude from sitemap flag (checkbox).
	 */
	$exclude = isset( $_POST['_ranklite_exclude_sitemap'] )
		? absint( wp_unslash( $_POST['_ranklite_exclude_sitemap'] ) )
		: 0;

	update_post_meta(
		$post_id,
		'_ranklite_exclude_sitemap',
		$exclude ? '1' : '0'
	);
}



    /**
     * Build a context-aware meta title (used for document title + OG/Twitter).
     *
     * @return string
     */
    public static function get_meta_title_for_context() {
        $opts      = ranklite_get_options();
		$site_name = get_bloginfo( 'name' );
		$tagline   = get_bloginfo( 'description' );

if ( isset( $opts['site_identity'], $opts['site_identity']['tagline'] ) && is_string( $opts['site_identity']['tagline'] ) ) {
    $tagline = $opts['site_identity']['tagline'];
}



        // Home.
        if ( is_front_page() || is_home() ) {
            $tpl = $opts['templates']['home']['title'] ?? '%site_name% %sep% %tagline%';
            return ranklite_tokenize(
                $tpl,
                array(
                    'site_name' => $site_name,
                    'tagline'   => $tagline,
                    'sep'       => '|',
                )
            );
        }

        // Singular (posts, pages, products, etc.) → use Google-aligned builder.
        if ( is_singular() ) {
            $post = get_queried_object();
            if ( $post instanceof \WP_Post ) {
                return ranklite_build_meta_title( $post );
            }
        }

        // Terms.
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term ) {
                $t_title = get_term_meta( $term->term_id, '_ranklite_title', true );
                if ( $t_title ) {
                    return $t_title . ' – ' . $site_name;
                }
                if ( isset( $term->name ) ) {
                    return $term->name . ' – ' . $site_name;
                }
            }
        }

        // Archives / specials.
if ( is_author() ) {
	$u = get_queried_object();
	if ( $u ) {
		/* translators: 1: Author display name. */
		$author_template = __( 'Articles by %1$s', 'ranklite' );

		return sprintf(
			$author_template,
			$u->display_name
		) . ' – ' . $site_name;
	}
}

if ( is_search() ) {
	/* translators: 1: Search query. */
	$search_template = __( 'Search results for “%1$s”', 'ranklite' );

	return sprintf(
		$search_template,
		get_search_query()
	) . ' – ' . $site_name;
}

if ( is_404() ) {
	return __( 'Page not found', 'ranklite' ) . ' – ' . $site_name;
}

return $site_name;

    }

    /**
     * Force our computed meta title into the core pre_get_document_title filter.
     *
     * @param string $title Default title.
     * @return string
     */
    public static function filter_wp_title( $title ) {
        $custom = self::get_meta_title_for_context();
        return $custom ? $custom : $title;
    }

    /**
     * Adjust document_title_parts so the browser tab shows our computed title.
     *
     * @param array $parts Title parts.
     * @return array
     */
    public static function filter_title_parts( $parts ) {
        $custom = self::get_meta_title_for_context();
        if ( $custom ) {
            $parts['title'] = $custom;
        }
        return $parts;
    }

    /**
     * Output core head tags: canonical, robots, description.
     * Runs only on frontend/feed is skipped.
     */
    public static function filter_core_canonical( $url, $post ) {
        $custom = ranklite_clean_canonical( get_post_meta( $post->ID, '_ranklite_canonical_override', true ) );
        return '' !== $custom ? $custom : $url;
    }

    /**
     * Shared with the public head so saved overrides and fallbacks agree.
     */
    private static function singular_description( $post ) {
        $saved = ranklite_saved_description( $post->ID );
        return $saved ? $saved : wp_trim_words(
            wp_strip_all_tags( get_the_excerpt( $post ) ?: get_post_field( 'post_content', $post ) ),
            30,
            ''
        );
    }

    /**
     * Read-only guidance, shown on the existing metabox for saved content.
     */
    private static function render_publish_check( $post ) {
        $page_id = (int) $post->ID;
        $static_home = 'page' === get_option( 'show_on_front' );
        $front = $static_home && $page_id === (int) get_option( 'page_on_front' );
        $listing = $static_home && $page_id === (int) get_option( 'page_for_posts' );
        $special = $front || $listing;
        $robots = (array) get_post_meta( $page_id, '_ranklite_robots', true );
        $preferred = ranklite_clean_canonical( get_post_meta( $page_id, '_ranklite_canonical_override', true ) );
        $permalink = (string) get_permalink( $post );
        $own_noindex = ! $listing && in_array( 'noindex', $robots, true );
        $home_noindex = $special && ( $listing || ! $robots ) && empty( ranklite_get_options()['indexing_rules']['home_index'] );
        $different = ! $listing && '' !== $preferred && '' !== $permalink
            && html_entity_decode( $preferred, ENT_QUOTES, 'UTF-8' ) !== html_entity_decode( $permalink, ENT_QUOTES, 'UTF-8' );
        ?>
        <details class="rl-mc ranklite-publish-check">
            <summary><strong><?php esc_html_e( 'Before you publish', 'ranklite' ); ?></strong></summary>
            <p class="description"><?php esc_html_e( 'This shows RankLite’s output from saved settings, not unsaved edits or Google’s search preview. Save and reload to refresh it.', 'ranklite' ); ?></p>
            <?php if ( 'auto-draft' === $post->post_status ) : ?>
                <p><?php esc_html_e( 'Save a draft to see the checks for this page.', 'ranklite' ); ?></p>
            <?php else : ?>
                <?php if ( $special ) : ?>
                    <p><?php esc_html_e( 'This is your homepage or posts page. RankLite uses the Home title template here instead of the ordinary single-page title.', 'ranklite' ); ?>
                    <?php if ( current_user_can( 'manage_options' ) ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklite-general' ) ); ?>"><?php esc_html_e( 'Open RankLite General', 'ranklite' ); ?></a>
                    <?php endif; ?></p>
                <?php else :
                    $page_title = ranklite_build_meta_title( $post );
                    $description = self::singular_description( $post );
                    ?>
                    <p><strong><?php esc_html_e( 'SEO title:', 'ranklite' ); ?></strong>
                        <?php echo esc_html( $page_title ); ?>
                        <a href="#ranklite-seo-title"><?php esc_html_e( 'Edit title', 'ranklite' ); ?></a></p>
                    <p><strong><?php esc_html_e( 'Meta description:', 'ranklite' ); ?></strong>
                        <?php echo $description ? esc_html( $description ) : esc_html__( 'None from the saved fields or content.', 'ranklite' ); ?>
                        <a href="#ranklite-seo-description"><?php esc_html_e( 'Edit description', 'ranklite' ); ?></a></p>
                <?php endif; ?>
                <?php if ( ! (bool) get_option( 'blog_public' ) ) : ?>
                    <p><strong><?php esc_html_e( 'Search visibility:', 'ranklite' ); ?></strong>
                        <?php esc_html_e( 'WordPress is set to discourage indexing across the site.', 'ranklite' ); ?>
                        <?php if ( current_user_can( 'manage_options' ) ) : ?>
                            <a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Review Reading settings', 'ranklite' ); ?></a>
                        <?php endif; ?></p>
                <?php endif; ?>
                <?php if ( $own_noindex || $home_noindex ) : ?>
                    <p><strong><?php esc_html_e( 'Noindex is set:', 'ranklite' ); ?></strong>
                        <?php esc_html_e( 'Keep this only if this page should stay out of search.', 'ranklite' ); ?>
                        <?php if ( $own_noindex ) : ?>
                            <a href="#ranklite-robots-noindex"><?php esc_html_e( 'Review noindex', 'ranklite' ); ?></a>
                        <?php elseif ( current_user_can( 'manage_options' ) ) : ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklite-general' ) ); ?>"><?php esc_html_e( 'Review Home indexing', 'ranklite' ); ?></a>
                        <?php endif; ?></p>
                <?php endif; ?>
                <?php if ( $different ) : ?>
                    <p><strong><?php esc_html_e( 'Preferred URL points elsewhere:', 'ranklite' ); ?></strong>
                        <code style="overflow-wrap:anywhere"><?php echo esc_html( $preferred ); ?></code>
                        <a href="#ranklite-canonical"><?php esc_html_e( 'Review preferred URL', 'ranklite' ); ?></a></p>
                <?php endif; ?>
            <?php endif; ?>
            <p><a href="https://ranklite.org/docs/quick-start-titles-meta/"><?php esc_html_e( 'Titles & Meta guide', 'ranklite' ); ?></a></p>
        </details>
        <?php
    }

    public static function output_head() {
        if ( is_admin() || is_feed() ) {
            return;
        }

        global $post;
        $opts      = ranklite_get_options();
		$site_name = get_bloginfo( 'name' );
		$site_tag  = get_bloginfo( 'description' );

if ( isset( $opts['site_identity'], $opts['site_identity']['tagline'] ) && is_string( $opts['site_identity']['tagline'] ) ) {
    $site_tag = $opts['site_identity']['tagline'];
}

		$home      = $opts['home_override'] ?? array();
		$templateH = $opts['templates']['home']['title'] ?? '%site_name% %sep% %tagline%';


        // Archive robots decisions (based on Indexing Rules).
        $archive_robots = '';
        if ( is_home() || is_front_page() ) {
            if ( empty( $opts['indexing_rules']['home_index'] ) ) {
                $archive_robots = 'noindex,follow';
            }
        } elseif ( is_author() ) {
            if ( empty( $opts['indexing_rules']['author_index'] ) ) {
                $archive_robots = 'noindex,follow';
            }
        } elseif ( is_date() ) {
            if ( empty( $opts['indexing_rules']['date_index'] ) ) {
                $archive_robots = 'noindex,follow';
            }
        } elseif ( is_search() ) {
            if ( empty( $opts['indexing_rules']['search_index'] ) ) {
                $archive_robots = 'noindex,follow';
            }
        } elseif ( is_404() ) {
            if ( empty( $opts['indexing_rules']['notfound_index'] ) ) {
                $archive_robots = 'noindex,follow';
            }
        }

        if ( is_paged() && empty( $opts['indexing_rules']['paginate_index'] ) ) {
            $archive_robots = 'noindex,follow';
        }

        $canonical = ranklite_canonical_url();

        // Per-post robots overrides.
        $robots = '';
        if ( is_singular() && $post ) {
            $rf = (array) get_post_meta( $post->ID, '_ranklite_robots', true );
            if ( $rf ) {
                $robots = implode( ',', $rf );
            }
        }

        if ( $canonical && ( ! is_singular() || false === has_action( 'wp_head', 'rel_canonical' ) ) ) {
            echo "\n<link rel=\"canonical\" href=\"" . esc_url( $canonical ) . "\" />\n";
        }
        if ( $robots ) {
            echo '<meta name="robots" content="' . esc_attr( $robots ) . "\" />\n";
        } elseif ( $archive_robots ) {
            echo '<meta name="robots" content="' . esc_attr( $archive_robots ) . "\" />\n";
        }

        // Title/Description resolution (mirrors get_meta_title_for_context for parity).
        $meta_title = $site_name;
        $meta_desc  = '';

        if ( is_singular() && $post ) {
            $meta_title = get_post_meta( $post->ID, '_ranklite_title', true );
            if ( ! $meta_title ) {
                $meta_title = sprintf( '%s | %s', get_the_title( $post ), $site_name );
            }
            $meta_desc = self::singular_description( $post );
        } elseif ( is_home() || is_front_page() ) {
    if ( ! empty( $home['title'] ) ) {
        $meta_title = $home['title'];
    } else {
        $meta_title = ranklite_tokenize(
            $templateH,
            array(
                'site_name' => $site_name,
                'tagline'   => $site_tag,
                'sep'       => '|',
            )
        );
    }

    $meta_desc = ! empty( $home['desc'] ) ? $home['desc'] : $site_tag;

        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term ) {
                $t_title = get_term_meta( $term->term_id, '_ranklite_title', true );
                $t_desc  = get_term_meta( $term->term_id, '_ranklite_description', true );
                if ( $t_title ) {
                    $meta_title = $t_title . ' – ' . $site_name;
                } elseif ( isset( $term->name ) ) {
                    $meta_title = $term->name . ' – ' . $site_name;
                }
                if ( $t_desc ) {
                    $meta_desc = $t_desc;
                }
            }
        } elseif ( is_author() ) {
            $u = get_queried_object();
            if ( $u ) {
                /* translators: 1: Author display name. */
                $meta_title = sprintf( __( 'Articles by %1$s', 'ranklite' ), $u->display_name ) . ' – ' . $site_name;
            }
        } elseif ( is_search() ) {
            /* translators: 1: Search query. */
            $meta_title = sprintf( __( 'Search results for “%1$s”', 'ranklite' ), get_search_query() ) . ' – ' . $site_name;
        } elseif ( is_404() ) {
            $meta_title = __( 'Page not found', 'ranklite' ) . ' – ' . $site_name;
        }

        if ( $meta_desc ) {
            echo '<meta name="description" content="' . esc_attr( $meta_desc ) . "\" />\n";
        }

        // Ensure OG/Twitter title exactly matches our document title.
        $meta_title = $meta_title ? $meta_title : self::get_meta_title_for_context();
        // (OG/Twitter/schema output can live here or in a separate class if you prefer.)
    }

    /**
     * If enabled, redirect attachment pages to their parent for cleaner indexing.
     */
    public static function attachment_redirect() {
        $opts = ranklite_get_options();
        if ( ! empty( $opts['indexing_rules']['attachments_redirect'] ) && is_attachment() ) {
            $parent = (int) wp_get_post_parent_id( get_the_ID() );
            if ( $parent ) {
                wp_safe_redirect( get_permalink( $parent ), 301 );
                exit;
            }
        }
    }

    /**
     * Virtual robots.txt. If custom content is set in options, use it;
     * otherwise print safe defaults and include the active sitemap URL.
     *
     * @param string $output Output.
     * @param bool   $public Public flag.
     * @return string
     */
    public static function robots_txt( $output, $public ) {
    $opts = ranklite_get_options();

    if ( ! empty( $opts['robots_txt'] ) ) {
        
        return trim( (string) $opts['robots_txt'] ) . "\n";

    }



        $lines   = array();
        $lines[] = 'User-agent: *';

        if ( '0' === get_option( 'blog_public' ) ) {
            $lines[] = 'Disallow: /';
        } else {
            $lines[] = 'Disallow:';
        }

        // Include correct sitemap depending on mode.
        $use_core = ! empty( $opts['sitemaps']['use_core'] );
        $lines[]  = 'Sitemap: ' . home_url( $use_core ? '/wp-sitemap.xml' : '/sitemap.xml' );

        return implode( "\n", $lines ) . "\n";
    }

    /**
     * Helper to check if a post has explicit noindex.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function is_noindex( $post_id ) {
        $rf = (array) get_post_meta( $post_id, '_ranklite_robots', true );
        return in_array( 'noindex', $rf, true );
    }

    /**
     * TERM UI (Add): render basic SEO fields on add screens.
     */
    public static function term_add() {
        ?>
        <?php wp_nonce_field( 'ranklite_term_meta', 'ranklite_term_nonce' ); ?>
        <div class="form-field">
            <label for="ranklite_title"><?php esc_html_e( 'SEO Title', 'ranklite' ); ?></label>
            <input type="text" name="ranklite_title" id="ranklite_title" value="">
        </div>
        <div class="form-field">
            <label for="ranklite_description"><?php esc_html_e( 'Meta Description', 'ranklite' ); ?></label>
            <textarea name="ranklite_description" id="ranklite_description" rows="3"></textarea>
        </div>
        <div class="form-field">
            <label for="ranklite_og_image"><?php esc_html_e( 'OG Image (Attachment ID)', 'ranklite' ); ?></label>
            <input type="number" name="ranklite_og_image" id="ranklite_og_image" value="">
            <p class="description"><?php esc_html_e( 'Optional: leave blank to use featured/default image.', 'ranklite' ); ?></p>
        </div>
        <?php
    }

    /**
     * TERM UI (Edit): render fields with current values.
     *
     * @param WP_Term $term Term object.
     */
    public static function term_edit( $term ) {
        $title = get_term_meta( $term->term_id, '_ranklite_title', true );
        $desc  = get_term_meta( $term->term_id, '_ranklite_description', true );
        $ogimg = (int) get_term_meta( $term->term_id, '_ranklite_og_image', true );
        ?>
        <tr class="form-field">
            <th scope="row">
                <label for="ranklite_title"><?php esc_html_e( 'SEO Title', 'ranklite' ); ?></label>
            </th>
            <td>
                <input type="text" name="ranklite_title" id="ranklite_title" value="<?php echo esc_attr( $title ); ?>" class="regular-text">
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row">
                <label for="ranklite_description"><?php esc_html_e( 'Meta Description', 'ranklite' ); ?></label>
            </th>
            <td>
                <textarea name="ranklite_description" id="ranklite_description" rows="3" class="large-text"><?php echo esc_textarea( $desc ); ?></textarea>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row">
                <label for="ranklite_og_image"><?php esc_html_e( 'OG Image (Attachment ID)', 'ranklite' ); ?></label>
            </th>
            <td>
                <input type="number" name="ranklite_og_image" id="ranklite_og_image" value="<?php echo esc_attr( $ogimg ); ?>" class="small-text">
                <span class="description"><?php esc_html_e( 'Optional.', 'ranklite' ); ?></span>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"></th>
            <td><?php wp_nonce_field( 'ranklite_term_meta', 'ranklite_term_nonce' ); ?></td>
        </tr>
        <?php
    }

    /**
 * Save term meta securely.
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
public static function term_save( $term_id, $tt_id, $taxonomy ) {
	unset( $tt_id, $taxonomy );

	$nonce = isset( $_POST['ranklite_term_nonce'] )
	? sanitize_text_field( wp_unslash( $_POST['ranklite_term_nonce'] ) )
	: '';

if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'ranklite_term_meta' ) ) {
	return;
}


	
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	// Title (plain text).
	if ( isset( $_POST['ranklite_title'] ) ) {
	$title = wp_unslash( $_POST['ranklite_title'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.



		$title = is_scalar( $title ) ? sanitize_text_field( (string) $title ) : '';

		if ( '' !== $title ) {
			$title = mb_substr( $title, 0, 60 );
		}

		if ( '' === $title ) {
			delete_term_meta( $term_id, '_ranklite_title' );
		} else {
			update_term_meta( $term_id, '_ranklite_title', $title );
		}
	}

	// Description (meta description should be plain text).
	if ( isset( $_POST['ranklite_description'] ) ) {
	$desc = wp_unslash( $_POST['ranklite_description'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.



		$desc = is_scalar( $desc ) ? sanitize_textarea_field( (string) $desc ) : '';

		if ( '' !== $desc && function_exists( 'ranklite_sanitize_desc' ) ) {
			$desc = ranklite_sanitize_desc( $desc );
		}

		if ( '' !== $desc ) {
			$desc = mb_substr( $desc, 0, 160 );
		}

		if ( '' === $desc ) {
			delete_term_meta( $term_id, '_ranklite_description' );
		} else {
			update_term_meta( $term_id, '_ranklite_description', $desc );
		}
	}

	// OG Image (attachment ID).
if ( isset( $_POST['ranklite_og_image'] ) ) {
	$og_image = wp_unslash( $_POST['ranklite_og_image'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	$og_image = is_scalar( $og_image ) ? absint( $og_image ) : 0;

	if ( 0 === $og_image ) {
		delete_term_meta( $term_id, '_ranklite_og_image' );
	} else {
		update_term_meta( $term_id, '_ranklite_og_image', $og_image );
	}
}

}


    /**
     * Print a <title> tag if the theme hasn't declared support for it.
     * Keeps older themes compatible.
     */
    public static function maybe_print_title_tag() {
        if ( is_admin() ) {
            return;
        }
        if ( current_theme_supports( 'title-tag' ) ) {
            return; // theme prints <title> via core.
        }
        $title = self::get_meta_title_for_context();
        if ( $title ) {
            echo '<title>' . esc_html( $title ) . "</title>\n";
        }
    }
}
