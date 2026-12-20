<?php
/**
 * Uninstall script — runs when the plugin is deleted from WP admin.
 * This file is executed directly by WordPress, not through the plugin's autoloader.
 */

declare(strict_types=1);

// WordPress uninstall safety check.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-off cleanup of the plugin's own tables and options.

global $wpdb;

// Scheduled events and capabilities never outlive the plugin.
wp_clear_scheduled_hook( 'erta_send_reminders' );
wp_clear_scheduled_hook( 'erta_cleanup_logs' );

$erta_admin_role = get_role( 'administrator' );
if ( $erta_admin_role ) {
	$erta_admin_role->remove_cap( 'erta_manage_all' );
	$erta_admin_role->remove_cap( 'erta_manage_settings' );
}

// Cached settings and time slots.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_erta_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_erta_' ) . '%'
	)
);

// Appointment data is removed only if the admin opted in under
// Settings → General ("Delete all data when the plugin is deleted").
$erta_settings_table = $wpdb->prefix . 'erta_settings';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $erta_settings_table ) ) ) !== $erta_settings_table ) {
	return;
}

$erta_remove_data = $wpdb->get_var(
	$wpdb->prepare(
		'SELECT setting_value FROM %i WHERE setting_key = %s',
		$erta_settings_table,
		'remove_data_on_uninstall'
	)
);
if ( ! in_array( strtolower( (string) $erta_remove_data ), array( '1', 'true', 'yes' ), true ) ) {
	return;
}

foreach (
	array(
		'erta_notification_logs',
		'erta_notification_templates',
		'erta_appointments',
		'erta_forms',
		'erta_special_days',
		'erta_breaks',
		'erta_working_hours',
		'erta_settings',
	) as $erta_table
) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $erta_table ) );
}

delete_option( 'erta_db_version' );
delete_option( 'erta_activated_at' );

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
