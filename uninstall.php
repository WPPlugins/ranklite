<?php
/**
 * Uninstall handler for RankLite.
 *
 * - Always removes core options and transients/locks.
 * - If ranklite_options['wipe_on_uninstall'] is truthy, also wipes all
 *   RankLite post/term meta.
 * - Handles network (multisite) uninstalls per site.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Per-site cleanup.
 *
 * @param bool $do_full_wipe Whether to delete post/term meta.
 */
function ranklite_do_uninstall_site( $do_full_wipe ) {

	// Always remove options and any known transients/locks.
	delete_option( 'ranklite_options' );   // Main settings container.
	delete_option( 'ranklite_version' );   // Stored plugin version, if used.
	delete_transient( 'ranklite_migrate_lock' );

	if ( ! $do_full_wipe ) {
		return;
	}

	// ---- Danger zone: wipe RankLite meta.
	$post_meta_keys = array(
		'_ranklite_title',
		'_ranklite_description',
		'_ranklite_desc',
		'_ranklite_canonical_override',
		'_ranklite_robots',
		'_ranklite_exclude_sitemap',
	);

	$term_meta_keys = array(
		'_ranklite_title',
		'_ranklite_description',
		'_ranklite_og_image',
	);

	// Delete selected post meta keys using the WordPress metadata API.
	if ( ! empty( $post_meta_keys ) ) {
		$post_meta_keys = array_map( 'trim', (array) $post_meta_keys );

		foreach ( $post_meta_keys as $ranklite_meta_key ) {
			if ( '' === $ranklite_meta_key ) {
				continue;
			}

			// Delete this meta key for all posts.
			delete_metadata( 'post', 0, $ranklite_meta_key, '', true );
		}
	}

	// Delete selected term meta keys using the WordPress metadata API.
	if ( ! empty( $term_meta_keys ) ) {
		$term_meta_keys = array_map( 'trim', (array) $term_meta_keys );

		foreach ( $term_meta_keys as $ranklite_term_meta_key ) {
			if ( '' === $ranklite_term_meta_key ) {
				continue;
			}

			// Delete this meta key for all terms.
			delete_metadata( 'term', 0, $ranklite_term_meta_key, '', true );
		}
	}
}

/**
 * ranklite_should_wipe_current_site – helper used during uninstall.
 *
 * @since 1.0.0
 * @return bool Whether to wipe RankLite meta on this site.
 */
function ranklite_should_wipe_current_site() {
	$opts = get_option( 'ranklite_options', array() );
	return ! empty( $opts['wipe_on_uninstall'] );
}

if ( is_multisite() ) {
	// Network uninstall: iterate each site and apply its own preference.
	$ranklite_site_ids = get_sites(
	array(
		'fields' => 'ids', // We only need IDs.
	)
);

foreach ( (array) $ranklite_site_ids as $ranklite_site_id ) {
	switch_to_blog( (int) $ranklite_site_id );
	ranklite_do_uninstall_site( ranklite_should_wipe_current_site() );
	restore_current_blog();
}

} else {
	// Single site.
	ranklite_do_uninstall_site( ranklite_should_wipe_current_site() );
}
