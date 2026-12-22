<?php
/**
 * CustomPermalinks Uninstall
 *
 * Deletes Option, Post and Term Permalinks on uninstalling the Plugin.
 *
 * @package CustomPermalinks
 * @since 1.2.18
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_post_meta_by_key( 'custom_permalink' );
delete_metadata( 'term', 0, 'custom_permalink', '', true );
delete_post_meta_by_key( 'custom_permalink_old' );
delete_metadata( 'term', 0, 'custom_permalink_old', '', true );
delete_option( 'custom_permalink_table' );
delete_option( 'custom_permalinks_term_migration' );
delete_transient( 'custom_permalinks_term_migration_lock' );
wp_clear_scheduled_hook( 'custom_permalinks_migrate_terms' );
delete_option( 'custom_permalinks_post_types_settings' );
delete_option( 'custom_permalinks_disabled_post_types' );
delete_option( 'custom_permalinks_settings' );

$wp_role = get_role( 'administrator' );
if ( ! empty( $wp_role ) ) {
	$wp_role->remove_cap( 'cp_view_post_permalinks' );
	$wp_role->remove_cap( 'cp_view_category_permalinks' );
	$wp_role->remove_cap( 'custom_permalinks_post_settings' );
}

$wp_role = get_role( 'custom_permalinks_manager' );
if ( ! empty( $wp_role ) ) {
	$wp_role->remove_cap( 'cp_view_post_permalinks' );
	$wp_role->remove_cap( 'cp_view_category_permalinks' );
	$wp_role->remove_cap( 'custom_permalinks_post_settings' );

	remove_role( 'custom_permalinks_manager' );
}

// Clear any cached data that has been removed.
wp_cache_flush();
