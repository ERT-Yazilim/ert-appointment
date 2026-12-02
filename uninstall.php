<?php
/**
 * Uninstall script — runs when the plugin is deleted from WP admin.
 * This file is executed directly by WordPress, not through the plugin's autoloader.
 */

declare(strict_types=1);

// WordPress uninstall safety check.
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Scheduled events and the staff role never outlive the plugin.
wp_clear_scheduled_hook('erta_send_reminders');
wp_clear_scheduled_hook('erta_cleanup_logs');
remove_role('erta_provider');
foreach (['administrator'] as $erta_role_name) {
    $erta_role = get_role($erta_role_name);
    if ($erta_role) {
        foreach (['erta_manage_all', 'erta_view_reports', 'erta_manage_settings', 'erta_view_appointments', 'erta_manage_own_appointments'] as $erta_cap) {
            $erta_role->remove_cap($erta_cap);
        }
    }
}

// Appointment data is removed only if the admin opted in under
// Settings → General ("Delete all data when the plugin is deleted").
$erta_settings_table = $wpdb->prefix . 'erta_settings';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off read during uninstall.
$erta_remove_data = $wpdb->get_var(
    $wpdb->prepare(
        'SELECT setting_value FROM %i WHERE scope = %s AND (scope_id IS NULL OR scope_id = 0) AND setting_key = %s LIMIT 1',
        $erta_settings_table,
        'global',
        'remove_data_on_uninstall'
    )
);
// Legacy option name, honoured for sites that set it manually.
$erta_remove_data = in_array(strtolower((string) $erta_remove_data), ['1', 'true', 'yes'], true)
    || (bool) get_option('erta_remove_data_on_uninstall', false);

if (! $erta_remove_data) {
    return;
}

// Drop all plugin tables in reverse dependency order.
$erta_tables = [
    'erta_notification_logs',
    'erta_notification_templates',
    'erta_appointments',
    'erta_forms',
    'erta_special_days',
    'erta_breaks',
    'erta_working_hours',
    'erta_settings',
    'erta_provider_users',
    'erta_providers',
    'erta_departments',
    'erta_oauth_tokens',
];

foreach ($erta_tables as $erta_table) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall cleanup intentionally drops plugin tables.
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$erta_table}");
}

// Remove all options stored by the plugin.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup query.
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        'erta_%',
        '_erta_%'   // transients
    )
);

// Remove user meta added by the plugin.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup query.
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
        'erta_%'
    )
);

// Flush rewrite rules.
flush_rewrite_rules();
