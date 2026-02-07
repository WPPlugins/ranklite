<?php
/**
 * RankLite Migration – Admin Controller
 *
 * Adds the "Migration" admin page and wires Dry Run / Apply actions
 * to the RankLite_Import_Service.
 *
 * @package RankLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Import_Controller' ) ) :

class RankLite_Import_Controller {

	/**
	 * Boot: register menu and admin-post handlers.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ranklite_import_run', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_ranklite_import_dry_run', array( __CLASS__, 'handle_dry_run' ) );
	}

	/**
	 * Register the Migration submenu under the existing RankLite parent.
	 * Parent slug matches your menu() setup: 'ranklite-dashboard'.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'ranklite-dashboard',                 // parent slug.
			__( 'Migration', 'ranklite' ),        // page title.
			__( 'Migration', 'ranklite' ),        // menu title.
			'manage_options',                     // capability.
			'ranklite-migration',                 // page slug.
			array( __CLASS__, 'render' )          // callback.
		);
	}

	/**
	 * Render the Migration page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Fetch last summary (from dry run or apply).
		$last  = get_transient( 'ranklite_last_import_summary' );
		$nonce = wp_create_nonce( 'ranklite_import_nonce' );

		echo '<div class="wrap ranklite-wrap">';

		// Shared header + nav (highlights Migration tab).
		if ( class_exists( 'RankLite_Admin' ) && method_exists( 'RankLite_Admin', 'render_header' ) ) {
			RankLite_Admin::render_header( 'ranklite-migration' );
		} else {
			echo '<h1>' . esc_html__( 'RankLite Migration', 'ranklite' ) . '</h1>';
		}

		// Card: actions (dry run / apply).
		echo '<div class="ranklite-card">';
		echo '<p class="description">' . esc_html__( 'Import titles, descriptions, robots, canonical, and social (OG) fields from popular SEO plugins into RankLite fields. Safe by default.', 'ranklite' ) . '</p>';

		// Dry run.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:16px 0;">';
		echo '<input type="hidden" name="action" value="ranklite_import_dry_run" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" />';

		echo '<label for="policy" style="margin-right:6px;">' . esc_html__( 'Conflict policy:', 'ranklite' ) . '</label>';
		echo '<select name="policy" id="policy">';
		echo '<option value="prefer_existing">' . esc_html__( 'Prefer existing RankLite (fill only empty fields)', 'ranklite' ) . '</option>';
		echo '<option value="fill_empty">' . esc_html__( 'Only fill empty (same as above)', 'ranklite' ) . '</option>';
		echo '<option value="overwrite">' . esc_html__( 'Overwrite with imported values', 'ranklite' ) . '</option>';
		echo '</select>';

		echo '<label for="max_posts" style="margin-left:10px;margin-right:6px;">' . esc_html__( 'Scan up to', 'ranklite' ) . '</label>';
		echo '<input type="number" min="50" step="50" name="max_posts" id="max_posts" value="1000" />';

		echo ' <button class="button button-secondary">' . esc_html__( 'Dry Run', 'ranklite' ) . '</button>';
		echo '</form>';

		// Apply import.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:16px 0;">';
		echo '<input type="hidden" name="action" value="ranklite_import_run" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" />';

		echo '<label for="policy2" style="margin-right:6px;">' . esc_html__( 'Conflict policy:', 'ranklite' ) . '</label>';
		echo '<select name="policy" id="policy2">';
		echo '<option value="prefer_existing">' . esc_html__( 'Prefer existing RankLite (fill only empty fields)', 'ranklite' ) . '</option>';
		echo '<option value="fill_empty">' . esc_html__( 'Only fill empty', 'ranklite' ) . '</option>';
		echo '<option value="overwrite">' . esc_html__( 'Overwrite with imported values', 'ranklite' ) . '</option>';
		echo '</select>';

		echo '<label for="limit" style="margin-left:10px;margin-right:6px;">' . esc_html__( 'Write limit (0 = all):', 'ranklite' ) . '</label>';
		echo '<input type="number" min="0" step="50" name="limit" id="limit" value="0" />';

		echo ' <button class="button button-primary">' . esc_html__( 'Apply Import', 'ranklite' ) . '</button>';
		echo '</form>';

		echo '</div>'; // .ranklite-card.

		// Summary panel (separate card).
		self::render_summary_panels( $last );

		echo '</div>'; // .wrap.ranklite-wrap.
	}

	/**
	 * Handle Dry Run (no writes).
	 *
	 * @return void
	 */
	public static function handle_dry_run() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'ranklite' ) );
	}

	check_admin_referer( 'ranklite_import_nonce', '_wpnonce' );

	$policy = isset( $_POST['policy'] )
	? sanitize_text_field( wp_unslash( $_POST['policy'] ) )
	: 'prefer_existing';

$max_posts_raw = isset( $_POST['max_posts'] )
	? sanitize_text_field( wp_unslash( $_POST['max_posts'] ) )
	: '1000';

$max_posts = max( 50, absint( $max_posts_raw ) );



	if ( ! class_exists( 'RankLite_Import_Service' ) ) {
		wp_die( esc_html__( 'Import service is not available.', 'ranklite' ) );
	}

	$service = new RankLite_Import_Service();
	$summary = $service->dry_run(
		array(
			'policy'    => $policy,
			'max_posts' => $max_posts,
		)
	);

	set_transient( 'ranklite_last_import_summary', $summary, HOUR_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=ranklite-migration' ) );
	exit;
}

	/**
	 * Handle Apply (writes according to policy).
	 *
	 * @return void
	 */
	public static function handle_run() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'ranklite' ) );
	}

	check_admin_referer( 'ranklite_import_nonce', '_wpnonce' );

	$policy = isset( $_POST['policy'] )
	? sanitize_text_field( wp_unslash( $_POST['policy'] ) )
	: 'prefer_existing';

$limit_raw = isset( $_POST['limit'] )
	? sanitize_text_field( wp_unslash( $_POST['limit'] ) )
	: '0';

$limit = max( 0, absint( $limit_raw ) );



	if ( ! class_exists( 'RankLite_Import_Service' ) ) {
		wp_die( esc_html__( 'Import service is not available.', 'ranklite' ) );
	}

	$service = new RankLite_Import_Service();
	$summary = $service->run(
		array(
			'policy' => $policy,
			'limit'  => $limit,
		)
	);

	set_transient( 'ranklite_last_import_summary', $summary, HOUR_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=ranklite-migration' ) );
	exit;
}

	/**
	 * Summary card.
	 *
	 * @param array|false $summary Summary data from transient.
	 * @return void
	 */
	protected static function render_summary_panels( $summary ) {
		if ( empty( $summary ) || ! is_array( $summary ) ) {
			return;
		}

		echo '<div class="ranklite-card" style="margin-top:20px;">';
		echo '<h2>' . esc_html__( 'Last Import Summary', 'ranklite' ) . '</h2>';

		if ( isset( $summary['error'] ) ) {
			echo '<p style="color:#b32d2e">' . esc_html( $summary['error'] ) . '</p>';
			echo '</div>';
			return;
		}

		// Mode + policy.
		echo '<p>' . esc_html__( 'Mode:', 'ranklite' ) . ' ';
		echo ! empty( $summary['dry_run'] )
			? esc_html__( 'Dry run', 'ranklite' )
			: esc_html__( 'Applied', 'ranklite' );
		echo '</p>';

		echo '<p>' . esc_html__( 'Policy:', 'ranklite' ) . ' ' . esc_html( $summary['policy'] ) . '</p>';

		// Numbers.
		if ( ! empty( $summary['dry_run'] ) ) {
	/* translators: %d is a count. */
	$scanned_template = __( 'Scanned: %d posts', 'ranklite' );

	echo '<p>' . esc_html(
		sprintf(
			$scanned_template,
			(int) $summary['scanned']
		)
	) . '</p>';

	echo '<ul>';
	foreach ( (array) $summary['changes'] as $k => $v ) {
		$label = ucfirst( str_replace( '_', ' ', (string) $k ) );
		echo '<li>' . esc_html( $label ) . ': ' . (int) $v . '</li>';
	}
	echo '</ul>';
} else {
	/* translators: 1: processed posts count, 2: unchanged posts count. */
	$processed_template = __( 'Processed: %1$d posts, Unchanged: %2$d', 'ranklite' );

	echo '<p>' . esc_html(
		sprintf(
			$processed_template,
			(int) $summary['processed'],
			(int) $summary['unchanged']
		)
	) . '</p>';

	echo '<ul>';
	foreach ( (array) $summary['applied'] as $k => $v ) {
		$label = ucfirst( str_replace( '_', ' ', (string) $k ) );
		echo '<li>' . esc_html( $label ) . ': ' . (int) $v . '</li>';
	}
	echo '</ul>';
}



		// Examples.
		if ( ! empty( $summary['examples'] ) && is_array( $summary['examples'] ) ) {
			echo '<h3>' . esc_html__( 'Examples', 'ranklite' ) . '</h3><ol>';
			foreach ( $summary['examples'] as $ex ) {
				$post_id = isset( $ex['ID'] ) ? (int) $ex['ID'] : 0;
				$title   = $post_id ? get_the_title( $post_id ) : '';
				if ( '' === $title && isset( $ex['title'] ) ) {
					$title = (string) $ex['title'];
				}

				$fields = '';
				if ( ! empty( $ex['fields'] ) ) {
					$fields_list = array_map( 'sanitize_text_field', (array) $ex['fields'] );
					$fields      = implode( ', ', $fields_list );
				}

				echo '<li>#' . (int) $post_id . ' — ' . esc_html( $title ) . ' (' . esc_html( $fields ) . ')</li>';
			}
			echo '</ol>';
		}

		echo '</div>'; // .ranklite-card.
	}
}

add_action( 'plugins_loaded', array( 'RankLite_Import_Controller', 'init' ) );

endif;
// No closing PHP tag.
