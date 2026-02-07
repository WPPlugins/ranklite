<?php
/**
 * RankLite Settings Export / Import
 *
 * @package   RankLite
 * @subpackage Admin
 * @since     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Settings_Transfer' ) ) :

class RankLite_Settings_Transfer {

	/**
	 * Initialize settings transfer hooks and admin UI.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_ranklite_export_settings', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_ranklite_import_settings', array( __CLASS__, 'handle_import' ) );

		// Show success/error messages after redirect.
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );
	}

	/**
	 * Export settings as JSON download.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function handle_export() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied', 'ranklite' ) );
	}
	check_admin_referer( 'ranklite_settings_transfer' );

	$options = get_option( 'ranklite_options', array() );
	$options = is_array( $options ) ? $options : array();

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
$format_raw = isset( $_POST['format'] ) ? wp_unslash( $_POST['format'] ) : '';
$format_raw = is_string( $format_raw ) ? $format_raw : '';
$format     = sanitize_key( $format_raw );


	if ( 'options' === $format ) {
		$payload  = $options;
		$filename = 'ranklite-options-' . gmdate( 'Ymd-His' ) . '.json';
	} else {
		$payload = array(
			'plugin'   => 'ranklite',
			'version'  => defined( 'RANKLITE_VERSION' ) ? RANKLITE_VERSION : 'unknown',
			'exported' => current_time( 'mysql' ),
			'site'     => home_url(),
			'options'  => $options,
		);
		$filename = 'ranklite-settings-' . gmdate( 'Ymd-His' ) . '.json';
	}

	$json = wp_json_encode(
		$payload,
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
	);

	if ( ! $json ) {
		wp_die( esc_html__( 'Failed to encode settings to JSON.', 'ranklite' ) );
	}

	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=' . $filename );
	header( 'Content-Length: ' . strlen( $json ) );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo $json;
	exit;
}


	/**
	 * Import settings from uploaded JSON (merge or overwrite).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'ranklite' ) );
		}

		check_admin_referer( 'ranklite_settings_transfer' );

		$redirect = admin_url( 'admin.php?page=ranklite-tools' );

		// Expecting <input type="file" name="ranklite_settings_file" />.
$file = null;
if ( isset( $_FILES['ranklite_settings_file'] ) && is_array( $_FILES['ranklite_settings_file'] ) ) {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES is validated below.
	$file = $_FILES['ranklite_settings_file'];
}




		if ( empty( $file ) ) {
			self::set_notice( 'error', __( 'No file uploaded.', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		// Validate upload error status.
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

		if ( UPLOAD_ERR_OK !== $error ) {
			$message = __( 'Upload failed.', 'ranklite' );

			if ( UPLOAD_ERR_NO_FILE === $error ) {
				$message = __( 'No file uploaded.', 'ranklite' );
			} elseif ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
				$message = __( 'File is too large.', 'ranklite' );
			} elseif ( UPLOAD_ERR_PARTIAL === $error ) {
				$message = __( 'File upload was incomplete.', 'ranklite' );
			}

			self::set_notice( 'error', $message );
			wp_safe_redirect( $redirect );
			exit;
		}

		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size     = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$name     = isset( $file['name'] ) ? (string) $file['name'] : '';

		// Validate tmp path and upload origin.
		if ( '' === $tmp_name || 0 !== validate_file( $tmp_name ) || ! is_uploaded_file( $tmp_name ) ) {
			self::set_notice( 'error', __( 'Invalid upload.', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		// Size limit: 2MB.
		$max_size = 2 * 1024 * 1024;
		if ( $size <= 0 || $size > $max_size ) {
			self::set_notice( 'error', __( 'File size is invalid or too large (max 2MB).', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		// Allow only JSON files.
// IMPORTANT: JSON is often not in WP's allowed mime types, so we pass our own.
$mimes = array(
	'json' => 'application/json|text/plain|application/octet-stream',
);

$check = wp_check_filetype_and_ext( $tmp_name, $name, $mimes );

// Some environments still return empty ext; fall back to filename extension.
$ext = '';
if ( isset( $check['ext'] ) ) {
	$ext = strtolower( (string) $check['ext'] );
}

if ( '' === $ext ) {
	$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
}

if ( 'json' !== $ext ) {
	self::set_notice( 'error', __( 'Invalid file type. Please upload a .json file.', 'ranklite' ) );
	wp_safe_redirect( $redirect );
	exit;
}

// If WP detected a mismatch (security check), block it.
if ( ! empty( $check['proper_filename'] ) ) {
	self::set_notice( 'error', __( 'Invalid file name.', 'ranklite' ) );
	wp_safe_redirect( $redirect );
	exit;
}



		$raw = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw || '' === $raw ) {
			self::set_notice( 'error', __( 'Could not read uploaded file.', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		// Remove UTF-8 BOM if present.
		if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 );
		}

		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			self::set_notice( 'error', __( 'File encoding must be UTF-8.', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) || JSON_ERROR_NONE !== json_last_error() ) {
			self::set_notice( 'error', __( 'Invalid JSON file.', 'ranklite' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		$incoming = ( isset( $data['options'] ) && is_array( $data['options'] ) ) ? $data['options'] : $data;

		$policy_raw = isset( $_POST['ranklite_import_policy'] )
			? sanitize_text_field( wp_unslash( $_POST['ranklite_import_policy'] ) )
			: 'merge';

		$policy = ( 'overwrite' === $policy_raw ) ? 'overwrite' : 'merge';

		$existing = get_option( 'ranklite_options', array() );
		$defaults = function_exists( 'ranklite_default_options' ) ? (array) ranklite_default_options() : array();

		if ( 'overwrite' === $policy ) {
			$merged = self::deep_merge( $defaults, is_array( $incoming ) ? $incoming : array() );
		} else {
			$merged = self::deep_merge( $existing, is_array( $incoming ) ? $incoming : array() );
			$merged = self::deep_merge( $defaults, $merged );
		}

		if ( class_exists( 'RankLite_Admin' ) && method_exists( 'RankLite_Admin', 'sanitize_options' ) ) {
			$sanitized = RankLite_Admin::sanitize_options( $merged );
		} else {
			$sanitized = is_array( $merged ) ? $merged : array();
		}

		if ( ! empty( $existing ) && is_array( $existing ) ) {
			update_option(
				'ranklite_options_backup',
				array(
					'timestamp' => current_time( 'mysql' ),
					'options'   => $existing,
				),
				false
			);
		}

		update_option( 'ranklite_options', $sanitized, false );

		self::set_notice( 'success', __( 'Settings imported successfully.', 'ranklite' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Deep merge: $base ← $overlay (recursive for arrays).
	 *
	 * @since 1.0.0
	 *
	 * @param array $base    Base array.
	 * @param array $overlay Overlay array.
	 * @return array
	 */
	protected static function deep_merge( $base, $overlay ) {
		$base    = is_array( $base ) ? $base : array();
		$overlay = is_array( $overlay ) ? $overlay : array();

		foreach ( $overlay as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) ) {
				$base[ $k ] = self::deep_merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}

		return $base;
	}

	/**
	 * Store transient notice across redirect.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type    Type ('success'|'error').
	 * @param string $message Message text.
	 * @return void
	 */
	protected static function set_notice( $type, $message ) {
		set_transient(
			'ranklite_settings_transfer_notice',
			array(
				'type'    => $type,
				'message' => (string) $message,
			),
			60
		);
	}

	/**
	 * Display admin notices after redirect.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function admin_notices() {
		$notice = get_transient( 'ranklite_settings_transfer_notice' );
		if ( ! $notice ) {
			return;
		}

		delete_transient( 'ranklite_settings_transfer_notice' );

		$class = ( isset( $notice['type'] ) && 'success' === $notice['type'] ) ? 'notice-success' : 'notice-error';

		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}
}

endif;
