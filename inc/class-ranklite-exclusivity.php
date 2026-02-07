<?php
/**
 * RankLite Exclusivity
 *
 * Ensures only RankLite (and RankLite Pro) JSON-LD schema blocks are kept
 * when exclusivity is enabled in the free plugin settings.
 *
 * @package RankLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Exclusivity' ) ) :

final class RankLite_Exclusivity {

	/**
	 * Whether exclusivity is enabled for the current request.
	 *
	 * @var bool
	 */
	private static $enabled = false;

	/**
	 * Store the original resolved theme template path.
	 *
	 * @var string
	 */
	private static $original_template = '';

	/**
	 * Initialize exclusivity checks and hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		// Run early on the front-end to decide whether to set up filtering.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_setup' ), 0 );
	}

	/**
	 * Decide whether exclusivity should run and, if so, wrap template output.
	 *
	 * IMPORTANT:
	 * We do NOT buffer wp_head/wp_footer anymore.
	 * Instead we buffer the template include in a single, scoped flow: ob_start() + ob_get_clean()
	 * happens within the same execution path (our template wrapper file).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_setup() {
		if ( is_admin() ) {
			return;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return;
		}

		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return;
		}

		if ( function_exists( 'is_robots' ) && is_robots() ) {
			return;
		}

		// Read Free options.
		if ( ! function_exists( 'ranklite_get_options' ) ) {
			return;
		}

		$options = ranklite_get_options();
		$schema  = ( isset( $options['schema'] ) && is_array( $options['schema'] ) ) ? $options['schema'] : array();

		if ( empty( $schema['exclusive'] ) ) {
			return;
		}

		self::$enabled = true;

		// If Free exclusive mode is on, force RankLite Pro to output Product schema.
		add_filter( 'ranklite_pro/schema/allow_product', '__return_true', 99 );

		// Wrap the chosen template output in a scoped buffer.
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 0 );
	}

	/**
	 * Swap the resolved template with our wrapper template.
	 *
	 * @param string $template Template path resolved by WordPress.
	 * @return string
	 */
	public static function template_include( $template ) {
		if ( ! self::$enabled ) {
			return $template;
		}

		// Prevent recursion if something already points to our wrapper.
		if ( is_string( $template ) && false !== strpos( $template, 'ranklite-exclusivity-template.php' ) ) {
			return $template;
		}

		self::$original_template = (string) $template;

		$wrapper = __DIR__ . '/ranklite-exclusivity-template.php';
		if ( file_exists( $wrapper ) ) {
			return $wrapper;
		}

		// Fallback: if wrapper is missing for any reason, do not break the front-end.
		return $template;
	}

	/**
	 * Provide access to the original template path for the wrapper.
	 *
	 * @return string
	 */
	public static function get_original_template() {
		return (string) self::$original_template;
	}

	/**
	 * Keep only JSON-LD blocks that are preceded by our comments:
	 *  - <!-- RankLite schema: ... -->
	 *  - <!-- RankLite Pro schema: ... -->
	 *
	 * Notes:
	 *  - We first replace those “comment + script” sequences with tokens,
	 *    then strip all remaining JSON-LD scripts, then restore our tokens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML to filter.
	 * @return string Filtered HTML.
	 */
	public static function filter_html( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		$kept = array();

		// 1) Protect RankLite blocks (comment immediately followed by our JSON-LD).
		$html = preg_replace_callback(
			'#<!--\s*RankLite(?: Pro)?\s+schema:.*?-->\s*<script[^>]+type=["\']application/ld\+json["\'][^>]*>.*?</script>#is',
			function ( $matches ) use ( &$kept ) {
				$token          = '%%RANKLITE_JSONLD_' . count( $kept ) . '%%';
				$kept[ $token ] = $matches[0];
				return $token;
			},
			$html
		);

		// 2) Remove any remaining JSON-LD <script> tags (not ours).
		$html = preg_replace(
			'#<script[^>]+type=["\']application/ld\+json["\'][^>]*>.*?</script>#is',
			'',
			$html
		);

		// 3) Restore our protected blocks.
		if ( ! empty( $kept ) ) {
			$html = strtr( $html, $kept );
		}

		return $html;
	}
}

endif;
