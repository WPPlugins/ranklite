<?php
/**
 * RankLite Redirects
 *
 * Manual 301 redirects UI + frontend redirect handling.
 *
 * @package RankLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Redirects' ) ) :

class RankLite_Redirects {

	const OPTION = 'ranklite_redirects'; // stores the rules.
	const MAX    = 100;                  // free tier cap (manual rules UI).

	/**
	 * Initialize redirects hooks and storage.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		// Option + settings.
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		// Admin menu.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		// Admin assets for redirects page.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		// Do redirects on the frontend.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
	}

	/**
	 * Register the redirects option + a page section so options.php can save it.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'ranklite_redirects_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);

		add_settings_section(
			'ranklite_redirects_section',
			__( '301 Redirects', 'ranklite' ),
			function () {
				echo '<p class="description">' . esc_html__(
					'Add manual 301 redirects. “From” must be a relative path (e.g., /old-url). “To” may be a full URL or a relative path.',
					'ranklite'
				) . '</p>';
			},
			'ranklite_redirects'
		);

		add_settings_field(
			'ranklite_redirects_table',
			__( 'Rules', 'ranklite' ),
			array( __CLASS__, 'field_table' ),
			'ranklite_redirects',
			'ranklite_redirects_section'
		);
	}

	/**
	 * Admin submenu under RankLite.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'ranklite-dashboard',
			__( 'Redirects', 'ranklite' ),
			__( 'Redirects', 'ranklite' ),
			'manage_options',
			'ranklite-redirects',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets for the redirects page.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		// Only load on our redirects page (hook name contains the menu slug).
		if ( false === strpos( (string) $hook_suffix, 'ranklite-redirects' ) ) {
			return;
		}

		$version = defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : '1.0.0';

		wp_register_script(
			'ranklite-redirects-admin',
			false,
			array(),
			$version,
			true
		);
		wp_enqueue_script( 'ranklite-redirects-admin' );

		// Row template HTML (with __INDEX__ placeholder).
		$option_name  = self::OPTION;
		$label_on     = esc_html__( 'On', 'ranklite' );
		$label_remove = esc_html__( 'Remove', 'ranklite' );

		$template_html  = '<tr>';
		$template_html .= '<td><input type="text" class="regular-text" name="' . esc_attr( $option_name ) . '[manual][__INDEX__][from]" value="" placeholder="/old-url" /></td>';
		$template_html .= '<td><input type="text" class="regular-text" name="' . esc_attr( $option_name ) . '[manual][__INDEX__][to]" value="" placeholder="/new-url or https://example.com/new-url" /></td>';
		$template_html .= '<td style="text-align:center"><label><input type="checkbox" name="' . esc_attr( $option_name ) . '[manual][__INDEX__][on]" value="1" checked /> ' . $label_on . '</label> ';
		$template_html .= '<button type="button" class="button-link rl-remove-row" aria-label="' . $label_remove . '">&times;</button></td>';
		$template_html .= '</tr>';

		$limit_msg = __( 'Free limit reached. Upgrade to RankLite Pro for unlimited manual redirects.', 'ranklite' );

		$js = '
		(function(){
			var body = document.getElementById("rl-redirects-body");
			var btn  = document.getElementById("rl-add-row");
			if (!body || !btn) {
				return;
			}

			var ROW_TEMPLATE   = ' . wp_json_encode( $template_html ) . ';
			var FREE_LIMIT_MSG = ' . wp_json_encode( $limit_msg ) . ';

			function nextIndex() {
				var val = body.getAttribute("data-next-index") || "0";
				var n   = parseInt(val, 10);
				return isNaN(n) ? 0 : n;
			}

			function setNextIndex(n) {
				body.setAttribute("data-next-index", String(n));
			}

			function maxRows() {
				var val = body.getAttribute("data-max") || "0";
				var n   = parseInt(val, 10);
				return isNaN(n) ? 0 : n; // 0 = unlimited.
			}

			btn.addEventListener("click", function(){
				var idx = nextIndex();

				// Enforce Free cap if > 0 (Pro sets 0 via filter).
				var max = maxRows();
				if (max > 0) {
					var manualRows = body.querySelectorAll("tr").length;
					if (manualRows >= max) {
						window.alert(FREE_LIMIT_MSG);
						return;
					}
				}

				var html = ROW_TEMPLATE.replace(/__INDEX__/g, String(idx));
				body.insertAdjacentHTML("beforeend", html);
				setNextIndex(idx + 1);
			});

			body.addEventListener("click", function(e){
				var target = e.target;
				if (!target) {
					return;
				}
				var del = target.closest(".rl-remove-row");
				if (!del) {
					return;
				}
				e.preventDefault();
				var row = del.closest("tr");
				if (row) {
					row.remove();
				}
			});
		})();';

		wp_add_inline_script( 'ranklite-redirects-admin', $js );
	}

	/**
	 * Main admin page render.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap ranklite-wrap">';

		if ( class_exists( 'RankLite_Admin' ) && method_exists( 'RankLite_Admin', 'render_header' ) ) {
			RankLite_Admin::render_header( 'ranklite-redirects' );
		} else {
			echo '<h1>RankLite</h1>';
		}

		do_action( 'ranklite/redirects/top' );

		echo '<form method="post" action="options.php" class="ranklite-card">';
		settings_fields( 'ranklite_redirects_group' );
		do_action( 'ranklite/redirects/register_settings' );
		do_settings_sections( 'ranklite_redirects' );
		echo '<p class="description" style="margin-top:10px">'
			. esc_html__(
				'Free tier limit: up to 100 manual rules. RankLite Pro can automatically add 301 redirects when permalinks change. Redirects run before output and skip admin, feeds, previews, AJAX, REST, cron, and WP-CLI. Loops are prevented automatically.',
				'ranklite'
			)
			. '</p>';

		submit_button();
		echo '</form>';

		echo '<div class="ranklite-card" style="margin-top:16px">';
		echo '<h2>' . esc_html__( 'Useful links', 'ranklite' ) . '</h2>';
		echo '<a class="button" href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalink Settings', 'ranklite' ) . '</a>';
		echo '</div>';

		do_action( 'ranklite/redirects/after_ui' );

		echo '</div>';
	}

	/**
	 * The editable table of rules (manual only).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function field_table() {
		$rules = get_option( self::OPTION, array() );
		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		// Exclude Pro auto-generated rules from manual table UI.
		$manual_rules = array_values(
			array_filter(
				$rules,
				static function ( $rule ) {
					return empty( $rule['source'] ) || 'ranklite-pro:auto' !== $rule['source'];
				}
			)
		);

		// Cap only the *rendered* manual rules for Free (saving is still capped in sanitize()).
		$max_manual = (int) apply_filters( 'ranklite/redirects/max_manual', self::MAX ); // Free=100 by default.
		if ( $max_manual > 0 ) {
			$manual_rules = array_slice( $manual_rules, 0, $max_manual );
		}

		$next_index = count( $manual_rules ); // next row index for new rows.

		echo '<div id="add-redirect"></div>'; // anchor for “Add redirect” links.

		echo '<table class="widefat striped" style="max-width:900px">';
		echo '<thead><tr>';
		echo '<th style="width:40%">' . esc_html__( 'From (relative path)', 'ranklite' ) . '</th>';
		echo '<th style="width:50%">' . esc_html__( 'To (URL or path)', 'ranklite' ) . '</th>';
		echo '<th style="width:10%">' . esc_html__( 'Active', 'ranklite' ) . '</th>';
		echo '</tr></thead><tbody id="rl-redirects-body" data-next-index="' . esc_attr( (string) $next_index ) . '" data-max="' . esc_attr( (string) $max_manual ) . '">';

		// Render existing rows (manual only).
		foreach ( $manual_rules as $i => $rule ) {
			$i_safe = (string) absint( $i );
			$from   = isset( $rule['from'] ) ? (string) $rule['from'] : '';
			$to     = isset( $rule['to'] ) ? (string) $rule['to'] : '';
			$on     = ! empty( $rule['on'] ) ? 1 : 0;

			printf(
				'<tr><td><input type="text" class="regular-text" id="rl-from-%1$s" name="ranklite_redirects[manual][%1$s][from]" value="%2$s" placeholder="/old-url" /></td>',
				esc_attr( $i_safe ),
				esc_attr( $from )
			);

			printf(
				'<td><input type="text" class="regular-text" id="rl-to-%1$s" name="ranklite_redirects[manual][%1$s][to]" value="%2$s" placeholder="/new-url or https://example.com/new-url" /></td>',
				esc_attr( $i_safe ),
				esc_attr( $to )
			);

			printf(
				'<td style="text-align:center"><label><input type="checkbox" name="ranklite_redirects[manual][%1$s][on]" value="1"%2$s /> %3$s</label> ',
				esc_attr( $i_safe ),
				checked( $on, 1, false ),
				esc_html__( 'On', 'ranklite' )
			);

			printf(
				'<button type="button" class="button-link rl-remove-row" aria-label="%1$s" data-index="%2$s">&times;</button></td></tr>',
				esc_attr__( 'Remove', 'ranklite' ),
				esc_attr( $i_safe )
			);
		}

		// Render exactly ONE blank row (for new rule).
		$i      = $next_index;
		$i_safe = (string) absint( $i );

		printf(
			'<tr class="rl-blank"><td><input type="text" class="regular-text" id="rl-from-%1$s" name="ranklite_redirects[manual][%1$s][from]" value="" placeholder="/old-url" /></td>',
			esc_attr( $i_safe )
		);

		printf(
			'<td><input type="text" class="regular-text" id="rl-to-%1$s" name="ranklite_redirects[manual][%1$s][to]" value="" placeholder="/new-url or https://example.com/new-url" /></td>',
			esc_attr( $i_safe )
		);

		printf(
			'<td style="text-align:center"><label><input type="checkbox" name="ranklite_redirects[manual][%1$s][on]" value="1" checked /> %2$s</label> ',
			esc_attr( $i_safe ),
			esc_html__( 'On', 'ranklite' )
		);

		printf(
			'<button type="button" class="button-link rl-remove-row" aria-label="%1$s" data-index="%2$s">&times;</button></td></tr>',
			esc_attr__( 'Remove', 'ranklite' ),
			esc_attr( $i_safe )
		);

		echo '</tbody></table>';

		echo '<p><button type="button" class="button" id="rl-add-row">' . esc_html__( 'Add redirect', 'ranklite' ) . '</button></p>';

		echo '<p class="description" style="margin-top:8px">' . esc_html__(
			'Tip: “From” must start with a slash and cannot include a domain. “To” may be absolute or relative. Rows are added as you need them.',
			'ranklite'
		) . '</p>';
	}

	/**
 * Sanitize and cap to MAX rules (manual); preserve Pro autos.
 *
 * @since 1.0.0
 * @param array $input Posted option value.
 * @return array
 */
public static function sanitize( $input ) {
	$out = array();

	if ( ! is_array( $input ) ) {
		$input = array();
	}

	// Accept either ranklite_redirects[manual] or a flat array of rows.
	$rows = ( isset( $input['manual'] ) && is_array( $input['manual'] ) )
		? $input['manual']
		: $input;

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$from_raw = isset( $row['from'] ) ? (string) wp_unslash( $row['from'] ) : '';
		$to_raw   = isset( $row['to'] ) ? (string) wp_unslash( $row['to'] ) : '';
		$on       = empty( $row['on'] ) ? 0 : 1;

		$from_raw = sanitize_text_field( $from_raw );
		$to_raw   = trim( (string) $to_raw );

		if ( '' === $from_raw || '' === $to_raw ) {
			continue;
		}

		// ---- FROM (must be relative) ----
		$from_raw = preg_replace( '#\s+#', '', $from_raw );
		$from_raw = preg_replace( '#\#.*$#', '', $from_raw ); // strip fragment

		$from_url = wp_parse_url( $from_raw );
		if ( is_array( $from_url ) && ( ! empty( $from_url['scheme'] ) || ! empty( $from_url['host'] ) ) ) {
			continue; // reject absolute FROM
		}

		if ( '/' !== substr( $from_raw, 0, 1 ) ) {
			$from_raw = '/' . ltrim( $from_raw, '/' );
		}

		// Collapse duplicate slashes.
		$from = preg_replace( '#/{2,}#', '/', $from_raw );

		// ---- TO sanitization ----
		$to = '';

		// Reject protocol-relative URLs (//example.com).
		if ( 0 === strpos( $to_raw, '//' ) ) {
			continue;
		}

		$to_url      = wp_parse_url( $to_raw );
		$is_absolute = is_array( $to_url ) && ! empty( $to_url['scheme'] );

		if ( $is_absolute ) {
			// Absolute URL: sanitize with WP URL sanitizers.
			$to = esc_url_raw( $to_raw );
			$to = wp_sanitize_redirect( $to );
		} else {
			// Relative path: keep it relative, ensure leading slash, strip fragment.
			$to_rel = sanitize_text_field( $to_raw );
			$to_rel = preg_replace( '#\#.*$#', '', $to_rel );

			if ( '' === $to_rel ) {
				continue;
			}

			if ( '/' !== substr( $to_rel, 0, 1 ) ) {
				$to_rel = '/' . ltrim( $to_rel, '/' );
			}

			$to = wp_sanitize_redirect( $to_rel );
		}

		if ( '' === $to ) {
			continue;
		}

		// Optional status (manual UI doesn't expose it, but keep safe if passed).
		$status  = isset( $row['status'] ) ? (int) $row['status'] : 301;
		$allowed = array( 301, 302, 307, 308, 410 );
		if ( ! in_array( $status, $allowed, true ) ) {
			$status = 301;
		}

		$out[] = array(
			'from'   => $from,
			'to'     => $to,
			'on'     => $on ? 1 : 0,
			'status' => $status,
		);

		// Cap applies to MANUAL rules only.
		$cap = (int) apply_filters( 'ranklite/redirects/max_manual', self::MAX );
		if ( $cap > 0 && count( $out ) >= $cap ) {
			break;
		}
	}

	// Preserve RankLite Pro auto-generated redirects that are stored in the same option.
	$existing = get_option( self::OPTION, array() );
	if ( is_array( $existing ) ) {
		foreach ( $existing as $r ) {
			if ( isset( $r['source'] ) && 'ranklite-pro:auto' === $r['source'] ) {
				$out[] = array(
					'from'    => isset( $r['from'] ) ? (string) $r['from'] : '',
					'to'      => isset( $r['to'] ) ? (string) $r['to'] : '',
					'on'      => isset( $r['on'] ) ? (int) $r['on'] : 1,
					'status'  => isset( $r['status'] ) ? (int) $r['status'] : 301,
					'created' => isset( $r['created'] ) ? (int) $r['created'] : time(),
					'updated' => isset( $r['updated'] ) ? (int) $r['updated'] : null,
					'source'  => 'ranklite-pro:auto',
				);
			}
		}
	}

	return $out;
}


	/**
	 * Perform the actual redirect if the request path matches a rule.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_redirect() {
		// Skip sitemaps entirely.
		if ( function_exists( 'ranklite_is_sitemap_request' ) && ranklite_is_sitemap_request() ) {
			return;
		}

		// Don’t run in admin, AJAX, REST, previews, feeds, cron, or CLI.
		if ( is_admin() || is_feed() || is_preview() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || 'cli' === php_sapi_name() ) {
			return;
		}

		$rules = get_option( self::OPTION, array() );
		if ( empty( $rules ) || ! is_array( $rules ) ) {
			return;
		}

		// Current request (path + query).
		$req_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';

		if ( '' === $req_uri ) {
			return;
		}

		// Build absolute then parse, so subdirectory installs are handled.
		$parts = wp_parse_url( home_url( $req_uri ) );
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$qstr  = ( isset( $parts['query'] ) && '' !== $parts['query'] ) ? '?' . $parts['query'] : '';

		// Normalize path for comparisons.
		if ( '' === $path ) {
			$path = '/';
		}
		$path_no_slash = rtrim( $path, '/' );

		foreach ( $rules as $rule ) {
			if ( empty( $rule['on'] ) ) {
				continue;
			}

			$from = isset( $rule['from'] ) ? (string) $rule['from'] : '';
			$to   = isset( $rule['to'] ) ? (string) $rule['to'] : '';

			if ( '' === $from || '' === $to ) {
				continue;
			}

			// Slash-insensitive compare.
			$from_no_slash = rtrim( $from, '/' );
			if ( $path_no_slash !== $from_no_slash ) {
				continue;
			}

			// Absolute-ize relative destinations.
			if ( ! preg_match( '#^https?://#i', $to ) ) {
				$to = home_url( $to );
			}

			// Preserve visitor querystring if destination has none.
			if ( $qstr && false === strpos( $to, '?' ) ) {
				$to .= $qstr; // $qstr already includes leading '?'.
			}

			// Loop guard: if dest equals current absolute URL, skip.
			$current_abs = home_url( $path . $qstr );
			if ( trailingslashit( strtolower( $current_abs ) ) === trailingslashit( strtolower( $to ) ) ) {
				continue;
			}

			// Status handling (allow 301/302/307/308/410).
			$status  = isset( $rule['status'] ) ? (int) $rule['status'] : 301;
			$allowed = array( 301, 302, 307, 308, 410 );
			if ( ! in_array( $status, $allowed, true ) ) {
				$status = 301;
			}

			if ( 410 === $status ) {
				status_header( 410 );
				exit;
			}

			// Decide how to redirect (safe by default). Allow external if explicitly opted-in.
$allow_external = apply_filters( 'ranklite/redirects/allow_external', false, $to, $rule );
if ( $allow_external ) {
	$to_host = wp_parse_url( $to, PHP_URL_HOST );
	if ( $to_host && ! wp_validate_redirect( $to, false ) ) {
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $to_host ) {
				$hosts[] = $to_host;
				return array_unique( $hosts );
			}
		);
	}

	wp_safe_redirect( $to, $status );
} else {
	wp_safe_redirect( $to, $status );
}
exit;

		}
	}
}

endif;
