<?php
/**
 * Removes Sitewire's data when the plugin is deleted from WP Admin.
 *
 * The sandbox folder (wp-content/sitewire-sandbox) is left in place on purpose,
 * because it may hold code you want to keep. Delete it yourself if you do not.
 *
 * @package Sitewire
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'clients', 'tokens', 'log' ) as $sitewire_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'sitewire_' . $sitewire_table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
}

delete_option( 'sitewire_settings' );
delete_option( 'sitewire_db_version' );
delete_option( 'sitewire_sandbox_crashes' );
wp_clear_scheduled_hook( 'sitewire_daily_cleanup' );
