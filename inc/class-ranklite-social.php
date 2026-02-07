<?php
/**
 * RankLite – Fast, Clean SEO
 *
 * Social meta (Open Graph & Twitter Cards): helpers and output hooks.
 *
 * @package   RankLite
 * @subpackage Social
 * @since     1.0.0
 * @author    RankLite
 * @license   GPL-2.0-or-later
 * @link      https://ranklite.org
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Social' ) ) :

class RankLite_Social {

	/**
	 * Initialize social meta hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		// Frontend.
		add_action( 'wp_head', array( __CLASS__, 'output_meta' ), 5 );

		// Admin: meta box and save + settings.
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
			add_action( 'save_post', array( __CLASS__, 'save_post' ) );

			// Settings section on General page (uses your existing Settings API group).
			add_action( 'admin_init', array( __CLASS__, 'register_settings_section' ) );

			// Media picker for fallback image on the General screen.
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
		}
	}

	/* -------------------------
	 * Admin settings (sitewide)
	 * ------------------------- */

	/**
	 * Register settings section + fields on RankLite General screen.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_settings_section() {
		// Section appears on the "General" screen that uses do_settings_sections('ranklite_general').
		add_settings_section(
			'ranklite_social_section',
			__( 'Social / Open Graph', 'ranklite' ),
			function() {
				echo '<p class="description">' . esc_html__( 'Control how your pages appear when shared on social networks.', 'ranklite' ) . '</p>';
			},
			'ranklite_general'
		);

		// Enable toggles + Twitter card select are sanitized in sanitize_options().
		add_settings_field(
			'ranklite_social_toggles',
			__( 'Enable tags', 'ranklite' ),
			array( __CLASS__, 'field_toggles' ),
			'ranklite_general',
			'ranklite_social_section'
		);

		add_settings_field(
			'ranklite_social_defaults',
			__( 'Sitewide defaults', 'ranklite' ),
			array( __CLASS__, 'field_defaults' ),
			'ranklite_general',
			'ranklite_social_section'
		);
	}

	/**
	 * Render social toggles (OG + Twitter).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function field_toggles() {
		$opts = get_option( 'ranklite_options', array() );
		$og_on = ! empty( $opts['social']['og_enabled'] );
		$tw_on = ! empty( $opts['social']['twitter_enabled'] );
		$card  = isset( $opts['social']['twitter_card'] ) ? $opts['social']['twitter_card'] : 'summary_large_image';

		echo '<label><input type="checkbox" name="ranklite_options[social][og_enabled]" value="1" ' . checked( true, $og_on, false ) . '> ' . esc_html__( 'Output Open Graph tags (Facebook / LinkedIn)', 'ranklite' ) . '</label><br>';
		echo '<label><input type="checkbox" name="ranklite_options[social][twitter_enabled]" value="1" ' . checked( true, $tw_on, false ) . '> ' . esc_html__( 'Output Twitter tags', 'ranklite' ) . '</label><br>';
		echo '<label style="display:inline-block;margin-top:6px;">' . esc_html__( 'Twitter card:', 'ranklite' ) . ' ';
		echo '<select name="ranklite_options[social][twitter_card]">';
		echo '<option value="summary" ' . selected( 'summary', $card, false ) . '>' . esc_html__( 'Summary', 'ranklite' ) . '</option>';
		echo '<option value="summary_large_image" ' . selected( 'summary_large_image', $card, false ) . '>' . esc_html__( 'Summary Large Image', 'ranklite' ) . '</option>';
		echo '</select></label>';
	}

	/**
	 * Render sitewide defaults (title/description/fallback image).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function field_defaults() {
		$opts  = get_option( 'ranklite_options', array() );
		$def   = isset( $opts['social'] ) && is_array( $opts['social'] ) ? $opts['social'] : array();
		$title = isset( $def['default_title'] ) ? $def['default_title'] : '';
		$desc  = isset( $def['default_desc'] ) ? $def['default_desc'] : '';
		$img_id = isset( $def['fallback_image_id'] ) ? (int) $def['fallback_image_id'] : 0;
		$img    = $img_id ? wp_get_attachment_image_url( $img_id, 'large' ) : '';

		echo '<p><label>' . esc_html__( 'Default OG title (optional):', 'ranklite' ) . '<br>';
		echo '<input type="text" class="regular-text" name="ranklite_options[social][default_title]" value="' . esc_attr( $title ) . '"></label></p>';

		echo '<p><label>' . esc_html__( 'Default OG description (optional):', 'ranklite' ) . '<br>';
		echo '<textarea class="large-text code" rows="4" name="ranklite_options[social][default_desc]">' . esc_textarea( $desc ) . '</textarea></label></p>';

		echo '<p><label>' . esc_html__( 'Fallback image (used when a post has no image):', 'ranklite' ) . '</label></p>';
		echo '<div style="display:flex;gap:10px;align-items:center;">';
		echo '  <input type="hidden" id="ranklite_og_fallback_id" name="ranklite_options[social][fallback_image_id]" value="' . esc_attr( (string) (int) $img_id ) . '">';
		echo '  <img id="ranklite_og_fallback_preview" src="' . esc_url( $img ?: includes_url( 'images/media/default.png' ) ) . '" style="max-width:120px;height:auto;border:1px solid #ccd0d4;background:#fff;padding:2px;">';
		echo '  <button type="button" class="button" id="ranklite_og_fallback_pick">' . esc_html__( 'Choose image', 'ranklite' ) . '</button>';
		echo '  <button type="button" class="button" id="ranklite_og_fallback_clear">' . esc_html__( 'Clear', 'ranklite' ) . '</button>';
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Recommended: 1200×630px (max 5MB).', 'ranklite' ) . '</p>';
	}

	/**
	 * Enqueue media picker script on RankLite General screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin( $hook ) {
		// Load media picker on General screen only.
		if ( 'ranklite_page_ranklite-general' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_add_inline_script(
			'jquery-core',
			"(function($){
				$(function(){
					var frame;
					$('#ranklite_og_fallback_pick').on('click', function(e){
						e.preventDefault();
						if (frame) { frame.open(); return; }
						frame = wp.media({
							title: '" . esc_js( __( 'Select fallback image', 'ranklite' ) ) . "',
							button: { text: '" . esc_js( __( 'Use image', 'ranklite' ) ) . "' },
							multiple: false
						});
						frame.on('select', function(){
							var att = frame.state().get('selection').first().toJSON();
							$('#ranklite_og_fallback_id').val(att.id);
							$('#ranklite_og_fallback_preview').attr('src', att.url);
						});
						frame.open();
					});
					$('#ranklite_og_fallback_clear').on('click', function(){
						$('#ranklite_og_fallback_id').val('0');
						$('#ranklite_og_fallback_preview').attr('src', '" . esc_js( includes_url( 'images/media/default.png' ) ) . "');
					});
				});
			})(jQuery);",
			'after'
		);
	}

	/* --------------------------
	 * Per-post meta box + save
	 * -------------------------- */

	/**
	 * Add social meta box to all public post types.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function add_meta_box() {
		$screens = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $screens as $pt ) {
			add_meta_box(
				'ranklite_social',
				__( 'RankLite — Social Preview', 'ranklite' ),
				array( __CLASS__, 'render_meta_box' ),
				$pt,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render meta box UI.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'ranklite_social_meta', 'ranklite_social_meta_nonce' );

		$og_title = get_post_meta( $post->ID, '_ranklite_og_title', true );
		$og_desc  = get_post_meta( $post->ID, '_ranklite_og_desc', true );
		$og_image = get_post_meta( $post->ID, '_ranklite_og_image', true );

		echo '<p><label>' . esc_html__( 'OG title (optional):', 'ranklite' ) . '<br>';
		echo '<input type="text" class="widefat ranklite-og-title" name="ranklite_og_title" value="' . esc_attr( $og_title ) . '"></label></p>';

		echo '<p><label>' . esc_html__( 'OG description (optional):', 'ranklite' ) . '<br>';
		echo '<textarea class="widefat ranklite-og-desc" rows="3" name="ranklite_og_desc">' . esc_textarea( $og_desc ) . '</textarea></label></p>';

		echo '<p><label>' . esc_html__( 'OG image URL (optional):', 'ranklite' ) . '<br>';
		echo '<input type="url" class="widefat ranklite-og-image" name="ranklite_og_image" value="' . esc_attr( $og_image ) . '" placeholder="https://..."></label></p>';

		// Simple preview.
		echo '<div class="ranklite-social-preview" style="border:1px solid #ccd0d4;padding:8px;background:#fff;">';
		echo '<div class="img" style="background:#f3f4f5;height:160px;display:flex;align-items:center;justify-content:center;overflow:hidden;margin-bottom:8px;">';

		$thumb = $og_image ?: '';
		if ( $thumb ) {
			echo '<img src="' . esc_url( $thumb ) . '" style="max-width:100%;max-height:100%;">';
		} else {
			echo '<span style="color:#777;">' . esc_html__( 'No image', 'ranklite' ) . '</span>';
		}

		echo '</div>';
		echo '<strong class="t">' . esc_html( $og_title ? $og_title : get_the_title( $post ) ) . '</strong>';
		echo '<p class="d" style="margin:6px 0 0;color:#555;">' . esc_html( $og_desc ? wp_html_excerpt( $og_desc, 140 ) : '' ) . '</p>';
		echo '</div>';

		// Live update.
		wp_add_inline_script(
			'jquery-core',
			"(function($){
				$(function(){
					var box = $('.ranklite-social-preview').last();
					$('.ranklite-og-title').on('input', function(){ box.find('.t').text($(this).val()); });
					$('.ranklite-og-desc').on('input', function(){ box.find('.d').text($(this).val().slice(0,140)); });
					$('.ranklite-og-image').on('input', function(){
						var v = $(this).val();
						var img = box.find('img');
						if (!v) {
							img.remove();
							box.find('.img').html('<span style=\"color:#777;\">" . esc_js( __( 'No image', 'ranklite' ) ) . "</span>');
							return;
						}
						if (!img.length) {
							box.find('.img').empty().append($('<img>').attr('style','max-width:100%;max-height:100%;'));
							img = box.find('img');
						}
						img.attr('src', v);
					});
				});
			})(jQuery);",
			'after'
		);
	}

	/**
	 * Save per-post social meta.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_post( $post_id ) {
		// Nonce + capability.
		$nonce = isset( $_POST['ranklite_social_meta_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['ranklite_social_meta_nonce'] ) )
			: '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'ranklite_social_meta' ) ) {
			return;
		}

		// Autosave / revisions: bail.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$title = isset( $_POST['ranklite_og_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ranklite_og_title'] ) ) : '';
		$desc  = isset( $_POST['ranklite_og_desc'] ) ? wp_kses_post( wp_unslash( $_POST['ranklite_og_desc'] ) ) : '';
		$img   = isset( $_POST['ranklite_og_image'] ) ? esc_url_raw( wp_unslash( $_POST['ranklite_og_image'] ) ) : '';

		update_post_meta( $post_id, '_ranklite_og_title', $title );
		update_post_meta( $post_id, '_ranklite_og_desc', $desc );
		update_post_meta( $post_id, '_ranklite_og_image', $img );
	}

	/* --------------------------
	 * Frontend output (<head>)
	 * -------------------------- */

	/**
	 * Output OG + Twitter meta tags.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function output_meta() {
		if ( is_admin() ) {
			return;
		}

		$opts   = get_option( 'ranklite_options', array() );
		$social = isset( $opts['social'] ) && is_array( $opts['social'] ) ? $opts['social'] : array();

		$on_og = ! empty( $social['og_enabled'] );
		$on_tw = ! empty( $social['twitter_enabled'] );

		if ( ! $on_og && ! $on_tw ) {
			return;
		}

		global $post;
		$is_singular = is_singular();

		$title = '';
		$desc  = '';
		$image = '';

		if ( $is_singular && $post instanceof WP_Post ) {
			// Per-post overrides.
			$title = get_post_meta( $post->ID, '_ranklite_og_title', true );
			$desc  = get_post_meta( $post->ID, '_ranklite_og_desc', true );
			$image = get_post_meta( $post->ID, '_ranklite_og_image', true );

			// Fall back to RankLite SEO title.
			if ( ! $title ) {
				$title = get_post_meta( $post->ID, '_ranklite_title', true );
			}
			if ( ! $title ) {
				$title = get_the_title( $post );
			}

			// Fall back to RankLite meta description.
			if ( ! $desc ) {
				$desc = get_post_meta( $post->ID, '_ranklite_description', true ); // FIX: key name.
			}
			if ( ! $desc ) {
				$desc = self::fallback_description_from_content( $post );
			}

			// Featured image fallback.
			if ( ! $image && has_post_thumbnail( $post ) ) {
				$img = wp_get_attachment_image_src( get_post_thumbnail_id( $post ), 'full' );
				if ( ! empty( $img[0] ) ) {
					$image = $img[0];
				}
			}
		} else {
			// Archives / home.
			$title = isset( $social['default_title'] ) && $social['default_title']
				? $social['default_title']
				: get_bloginfo( 'name' );
			$desc  = isset( $social['default_desc'] ) && $social['default_desc']
				? $social['default_desc']
				: get_bloginfo( 'description' );
		}

		// Term-level OG image override for archives (category/tag/tax).
		if ( ! $is_singular && ( is_category() || is_tag() || is_tax() ) && ! $image ) {
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) && ! empty( $term->term_id ) ) {
				$t_img_id = (int) get_term_meta( $term->term_id, '_ranklite_og_image', true );
				if ( $t_img_id ) {
					$maybe = wp_get_attachment_image_url( $t_img_id, 'full' );
					if ( $maybe ) {
						$image = $maybe;
					}
				}
			}
		}

		// Global fallback image if still empty.
		if ( ! $image ) {
			$fid = isset( $social['fallback_image_id'] ) ? (int) $social['fallback_image_id'] : 0;
			if ( $fid ) {
				$url = wp_get_attachment_image_url( $fid, 'full' );
				if ( $url ) {
					$image = $url;
				}
			}
		}

		// Also try Site Identity default OG image if still empty.
		if ( ! $image && ! empty( $opts['site_identity']['default_og'] ) ) {
			$sid = (int) $opts['site_identity']['default_og'];
			if ( $sid ) {
				$maybe = wp_get_attachment_image_url( $sid, 'full' );
				if ( $maybe ) {
					$image = $maybe;
				}
			}
		}

		// Canonical URL.
		$canonical = function_exists( 'ranklite_canonical_url' ) ? ranklite_canonical_url() : '';
		$url       = $canonical ? $canonical : ( $is_singular && $post instanceof WP_Post ? get_permalink( $post ) : home_url( '/' ) );

		// Site name.
		$site_name = get_bloginfo( 'name' );

		// Normalize / truncate before emit.
		$title   = trim( (string) $title );
		$desc    = self::truncate( wp_strip_all_tags( (string) $desc ), 300 ); // OG.
		$og_type = $is_singular ? 'article' : 'website';

		echo "\n<!-- RankLite Social -->\n";

		if ( $on_og ) {
			printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
			printf( '<meta property="og:type" content="%s" />' . "\n", esc_attr( $og_type ) );
			printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );
			printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( $site_name ) );
			if ( $image ) {
				printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
			}
		}

		if ( $on_tw ) {
			$card = isset( $social['twitter_card'] ) ? $social['twitter_card'] : 'summary_large_image';
			printf( '<meta name="twitter:card" content="%s" />' . "\n", esc_attr( $card ) );
			printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
			printf(
				'<meta name="twitter:description" content="%s" />' . "\n",
				esc_attr( self::truncate( wp_strip_all_tags( (string) $desc ), 200 ) )
			);
			if ( $image ) {
				printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image ) );
			}
		}

		echo "<!-- /RankLite Social -->\n";
	}

	/**
	 * Tiny meta helper (currently unused, kept for BC).
	 *
	 * @since 1.0.0
	 *
	 * @param string      $name    Property/name.
	 * @param string|null $content Value.
	 * @return string
	 */
	protected static function meta( $name, $content ) {
		if ( '' === $content || null === $content ) {
			return '';
		}
		$attr = strpos( $name, 'og:' ) === 0 ? 'property' : 'name';
		return '<meta ' . $attr . '="' . esc_attr( $name ) . '" content="' . esc_attr( $content ) . '">' . "\n";
	}

	/**
	 * Truncate text to $len characters with ellipsis.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @param int    $len  Max length.
	 * @return string
	 */
	protected static function truncate( $text, $len ) {
		$text = trim( (string) $text );
		if ( mb_strlen( $text ) <= $len ) {
			return $text;
		}
		return rtrim( mb_substr( $text, 0, $len - 1 ) ) . '…';
	}

	/**
	 * Build the social description value from excerpt/content.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	protected static function fallback_description_from_content( WP_Post $post ) {
		$content = get_post_field( 'post_excerpt', $post->ID );
		if ( ! $content ) {
			$content = get_post_field( 'post_content', $post->ID );
		}
		$content = wp_strip_all_tags( (string) $content );
		return self::truncate( $content, 300 );
	}
}

endif;
