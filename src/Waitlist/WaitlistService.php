<?php

declare(strict_types=1);

namespace ERTAppointmentPro\Waitlist;

use WP_REST_Request;
use WP_REST_Response;

/**
 * Manages waitlist entries.
 * When a slot opens up (cancellation), notifies the first waitlisted customer.
 */
final class WaitlistService
{
    public function __construct() {}

    /**
     * REST: POST /erta/v1/waitlist
     * Joins the waitlist for a specific provider slot.
     */
    public function join(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;

        $providerId = (int) $request->get_param('provider_id');
        $date       = sanitize_text_field($request->get_param('date') ?? '');
        $time       = sanitize_text_field($request->get_param('time') ?? '');
        $name       = sanitize_text_field($request->get_param('customer_name') ?? '');
        $email      = sanitize_email($request->get_param('customer_email') ?? '');

        // [FIX] Required field presence check.
        if (!$providerId || !$date || !$time || !$name || !$email) {
            return new WP_REST_Response(
                ['error' => __('Missing required fields.', 'ert-appointment')],
                400
            );
        }

        // [FIX] Validate e-mail format — sanitize_email() alone does not reject
        // malformed addresses; is_email() is required for a proper check.
        if (!is_email($email)) {
            return new WP_REST_Response(
                ['error' => __('Invalid email address.', 'ert-appointment')],
                422
            );
        }

        // [FIX] Validate date format (YYYY-MM-DD).
        if (!\DateTimeImmutable::createFromFormat('Y-m-d', $date)) {
            return new WP_REST_Response(
                ['error' => __('Invalid date format. Expected YYYY-MM-DD.', 'ert-appointment')],
                422
            );
        }

        // [FIX] Validate time format (HH:MM or HH:MM:SS).
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
            return new WP_REST_Response(
                ['error' => __('Invalid time format. Expected HH:MM or HH:MM:SS.', 'ert-appointment')],
                422
            );
        }

        // [FIX] Verify that the provider actually exists to prevent orphaned rows.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- lightweight existence check.
        $providerExists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}erta_providers WHERE id = %d AND status = 'active'",
                $providerId
            )
        );

        if (!$providerExists) {
            return new WP_REST_Response(
                ['error' => __('Provider not found.', 'ert-appointment')],
                404
            );
        }

        // [FIX] Prevent duplicate waitlist entries for the same slot+email combination.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- duplicate check on plugin table.
        $alreadyWaiting = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}erta_waitlist
                 WHERE provider_id = %d AND date = %s AND time = %s
                   AND customer_email = %s AND status = 'waiting'",
                $providerId,
                $date,
                $time,
                $email
            )
        );

        if ($alreadyWaiting) {
            return new WP_REST_Response(
                ['success' => true, 'id' => (int) $alreadyWaiting, 'already_waiting' => true],
                200
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- intentional insert into plugin waitlist table.
        $wpdb->insert(
            "{$wpdb->prefix}erta_waitlist",
            [
                'provider_id'    => $providerId,
                'date'           => $date,
                'time'           => $time,
                'customer_name'  => $name,
                'customer_email' => $email,
                'status'         => 'waiting',
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s']
        );

        return new WP_REST_Response(['success' => true, 'id' => $wpdb->insert_id], 201);
    }

    /**
     * Called after an appointment is cancelled (via erta_appointment_cancelled hook).
     * Finds the first waitlisted person for that slot and notifies them by email.
     */
    public function notifyNext(int $providerId, string $date, string $time): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional queue pop on plugin table.
        $entry = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}erta_waitlist
                 WHERE provider_id = %d AND date = %s AND time = %s AND status = 'waiting'
                 ORDER BY id ASC LIMIT 1",
                $providerId,
                $date,
                $time
            ),
            ARRAY_A
        );

        if (!$entry) {
            return;
        }

        $siteName   = get_bloginfo('name');
        $bookingUrl = home_url('/');

        $subject = $siteName . ' — ' . __('A slot just opened up!', 'ert-appointment');

        /* translators: 1: customer name 2: date 3: time 4: booking URL */
        $body = sprintf(
            __(
                "Hi %1\$s,\n\nA slot you were waiting for is now available:\n\nDate: %2\$s\nTime: %3\$s\n\nBook now: %4\$s",
                'ert-appointment'
            ),
            $entry['customer_name'],
            $entry['date'],
            $entry['time'],
            $bookingUrl
        );

        wp_mail($entry['customer_email'], $subject, $body);

        // Mark as notified so the next person gets the next cancellation.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional status update on plugin waitlist table.
        $wpdb->update(
            "{$wpdb->prefix}erta_waitlist",
            ['status' => 'notified', 'notified_at' => current_time('mysql')],
            ['id' => (int) $entry['id']],
            ['%s', '%s'],
            ['%d']
        );
    }
}
