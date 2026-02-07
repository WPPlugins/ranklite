<?php
/**
 * RankLite Exclusivity Template Wrapper
 *
 * Buffers the theme template output in a single scoped flow, then filters JSON-LD.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RankLite_Exclusivity' ) ) {
	return;
}

$ranklite_template = RankLite_Exclusivity::get_original_template();

if ( ! is_string( $ranklite_template ) || '' === $ranklite_template || ! file_exists( $ranklite_template ) ) {
	return;
}

ob_start();
include $ranklite_template;
$ranklite_html = ob_get_clean();

echo RankLite_Exclusivity::filter_html( $ranklite_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
