<?php
/**
 * RankLite migration: review a small batch before copying SEO fields.
 *
 * @package RankLite
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankLite_Import_Controller {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ranklite_import_dry_run', array( __CLASS__, 'handle_dry_run' ) );
		add_action( 'admin_post_ranklite_import_run', array( __CLASS__, 'handle_run' ) );
	}

	public static function menu() {
		add_submenu_page( 'ranklite-dashboard', __( 'Migration', 'ranklite' ), __( 'Migration', 'ranklite' ),
			'manage_options', 'ranklite-migration', array( __CLASS__, 'render' ) );
	}

	private static function state_key() {
		return 'ranklite_review_import_' . get_current_user_id();
	}

	private static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'ranklite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function return_to_page() {
		wp_safe_redirect( admin_url( 'admin.php?page=ranklite-migration' ) );
		exit;
	}

	public static function handle_dry_run() {
		self::authorize( 'ranklite_preview_migration' );
		$page = isset( $_POST['batch'] ) && is_string( $_POST['batch'] ) ? absint( wp_unslash( $_POST['batch'] ) ) : 1;
		$page = max( 1, min( 10000, $page ) );
		$preview = ( new RankLite_Import_Service() )->review_batch( $page );
		$preview['page'] = $page;
		$preview['ticket'] = wp_generate_uuid4();
		set_transient( self::state_key(), $preview, 15 * MINUTE_IN_SECONDS );
		self::return_to_page();
	}

	public static function handle_run() {
		$ticket = isset( $_POST['ticket'] ) && is_string( $_POST['ticket'] ) ? sanitize_text_field( wp_unslash( $_POST['ticket'] ) ) : '';
		self::authorize( 'ranklite_apply_migration_' . $ticket );
		$preview = get_transient( self::state_key() );
		if ( empty( $preview['ticket'] ) || empty( $preview['rows'] ) || ! hash_equals( $preview['ticket'], $ticket ) ) {
			wp_die( esc_html__( 'This preview expired or was already used. Preview the batch again.', 'ranklite' ), '', array( 'response' => 409 ) );
		}
		if ( ! delete_transient( self::state_key() ) ) {
			wp_die( esc_html__( 'The preview is no longer available.', 'ranklite' ), '', array( 'response' => 409 ) );
		}
		$result = ( new RankLite_Import_Service() )->apply_reviewed_batch( $preview['rows'] );
		set_transient( self::state_key(), array( 'page' => $preview['page'], 'scanned' => $preview['scanned'], 'result' => $result ), 15 * MINUTE_IN_SECONDS );
		self::return_to_page();
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = get_transient( self::state_key() );
		$next = ! empty( $state['page'] ) ? (int) $state['page'] : 1;
		if ( isset( $state['result'] ) || ( ! empty( $state ) && empty( $state['rows'] ) && ! empty( $state['scanned'] ) ) ) {
			if ( RankLite_Import_Service::REVIEW_BATCH === $state['scanned'] ) {
				$next++;
			}
		}
		$next = min( 10000, $next );
		$labels = array(
			'title' => __( 'SEO title', 'ranklite' ), 'desc' => __( 'Description', 'ranklite' ),
			'robots' => __( 'Search visibility directives', 'ranklite' ), 'canonical' => __( 'Preferred URL', 'ranklite' ),
			'og_title' => __( 'Social title', 'ranklite' ), 'og_desc' => __( 'Social description', 'ranklite' ),
			'og_image' => __( 'Social image URL', 'ranklite' ),
		);
		?>
		<div class="wrap ranklite-wrap">
		<?php RankLite_Admin::render_header( 'ranklite-migration' ); ?>
		<div class="ranklite-card">
			<h2><?php esc_html_e( 'Switch to RankLite', 'ranklite' ); ?></h2>
			<p><?php esc_html_e( 'Preview SEO values found in existing post metadata, then apply only the batch you reviewed. This fills empty RankLite fields. It does not overwrite existing settings, deactivate plugins, or change your content.', 'ranklite' ); ?></p>
			<p><?php esc_html_e( 'Back up your site first. This does not import global templates or redirects. If you have tried multiple SEO plugins on this site, review the values carefully; older plugin data may still be present.', 'ranklite' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ranklite_import_dry_run">
				<?php wp_nonce_field( 'ranklite_preview_migration' ); ?>
				<label for="ranklite-batch"><?php esc_html_e( 'Batch (50 posts or pages at a time)', 'ranklite' ); ?></label>
				<input type="number" name="batch" id="ranklite-batch" min="1" max="10000" required value="<?php echo esc_attr( $next ); ?>">
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Preview batch', 'ranklite' ); ?></button>
			</form>
		</div>
		<?php if ( ! empty( $state ) ) : ?>
			<div class="ranklite-card">
			<?php if ( isset( $state['result'] ) ) : ?>
				<h2><?php esc_html_e( 'Import result', 'ranklite' ); ?></h2>
				<p><?php
					/* translators: 1: number applied, 2: number skipped or not fully saved. */
					echo esc_html( sprintf( __( 'Applied to %1$d items. Skipped or not fully saved: %2$d. Preview those items again before retrying.', 'ranklite' ), $state['result']['applied'], $state['result']['skipped'] ) );
				?></p>
			<?php else : ?>
				<h2><?php esc_html_e( 'Review proposed changes', 'ranklite' ); ?></h2>
				<p><?php
					/* translators: 1: number scanned, 2: number with changes. */
					echo esc_html( sprintf( __( 'Scanned %1$d items. Proposed changes for %2$d. Nothing has been written.', 'ranklite' ), $state['scanned'], count( $state['rows'] ) ) );
				?></p>
				<?php if ( ! empty( $state['rows'] ) ) : ?>
					<ol>
					<?php foreach ( $state['rows'] as $id => $row ) : ?>
						<?php if ( ! current_user_can( 'edit_post', $id ) ) { continue; } ?>
						<li><strong><?php echo esc_html( get_the_title( $id ) ); ?></strong>
							<ul><?php foreach ( $row['values'] as $key => $value ) : ?>
								<li><?php echo esc_html( $labels[ $key ] . ': ' . ( is_array( $value ) ? implode( ', ', $value ) : $value ) ); ?></li>
							<?php endforeach; ?></ul>
						</li>
					<?php endforeach; ?>
					</ol>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ranklite_import_run">
						<input type="hidden" name="ticket" value="<?php echo esc_attr( $state['ticket'] ); ?>">
						<?php wp_nonce_field( 'ranklite_apply_migration_' . $state['ticket'] ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply reviewed batch', 'ranklite' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
			</div>
		<?php endif; ?>
		</div>
		<?php
	}
}
add_action( 'plugins_loaded', array( 'RankLite_Import_Controller', 'init' ) );
