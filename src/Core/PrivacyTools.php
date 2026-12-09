<?php

declare(strict_types=1);

namespace ERTAppointment\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ERTAppointment\Domain\Appointment\AppointmentStatus;

/**
 * Connects the plugin to WordPress's privacy tools:
 *
 * - Tools → Export Personal Data: the customer's appointments;
 * - Tools → Erase Personal Data: anonymises the customer's appointments and
 *   deletes the email log entries sent to them. Upcoming pending or confirmed
 *   appointments are kept (reported as retained) until they are cancelled;
 * - Settings → Privacy: suggested text for the site's privacy policy.
 *
 * Appointments are matched on the customer email address they were booked with.
 */
final class PrivacyTools {

	private const PER_PAGE = 50;

	/** Upcoming appointments with these statuses are not erased. */
	private const KEPT_STATUS_A = 'pending';
	private const KEPT_STATUS_B = 'confirmed';

	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'addExporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'addEraser' ) );
		add_action( 'admin_init', array( $this, 'addPolicyContent' ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $exporters
	 * @return array<string, array<string, mixed>>
	 */
	public function addExporter( array $exporters ): array {
		$exporters['ert-appointment'] = array(
			'exporter_friendly_name' => __( 'Appointments', 'ert-appointment' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * @param array<string, array<string, mixed>> $erasers
	 * @return array<string, array<string, mixed>>
	 */
	public function addEraser( array $erasers ): array {
		$erasers['ert-appointment'] = array(
			'eraser_friendly_name' => __( 'Appointments', 'ert-appointment' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy export from the plugin's own table, must read live data.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, customer_name, customer_email, customer_phone, start_datetime, end_datetime,
				        status, form_data, notes, cancellation_reason, created_at
				   FROM %i WHERE customer_email = %s ORDER BY id LIMIT %d OFFSET %d',
				$wpdb->prefix . 'erta_appointments',
				$email,
				self::PER_PAGE,
				self::PER_PAGE * ( max( 1, $page ) - 1 )
			),
			ARRAY_A
		);

		$data = array();
		foreach ( (array) $rows as $row ) {
			$data[] = array(
				'group_id'    => 'ert-appointment',
				'group_label' => __( 'Appointments', 'ert-appointment' ),
				'item_id'     => 'ert-appointment-' . $row['id'],
				'data'        => $this->exportFields( $row ),
			);
		}

		return array(
			'data' => $data,
			'done' => count( (array) $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Anonymises appointments page by page. Anonymised rows no longer match
	 * the email address, so every call starts again from the first match;
	 * retained appointments are skipped by the query.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'erta_appointments';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy erasure in the plugin's own table, must read live data.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i
				  WHERE customer_email = %s
				    AND NOT ( status IN ( %s, %s ) AND end_datetime >= %s )
				  ORDER BY id LIMIT %d',
				$table,
				$email,
				self::KEPT_STATUS_A,
				self::KEPT_STATUS_B,
				$now,
				self::PER_PAGE
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy erasure in the plugin's own table, must read live data.
		$retained = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				  WHERE customer_email = %s AND status IN ( %s, %s ) AND end_datetime >= %s',
				$table,
				$email,
				self::KEPT_STATUS_A,
				self::KEPT_STATUS_B,
				$now
			)
		);

		$removed = false;
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy erasure in the plugin's own table.
			$removed = (bool) $wpdb->update(
				$table,
				array(
					'customer_name'       => wp_privacy_anonymize_data( 'text', '' ),
					'customer_email'      => wp_privacy_anonymize_data( 'email', '' ),
					'customer_phone'      => null,
					'customer_user_id'    => null,
					'form_data'           => null,
					'notes'               => null,
					'internal_notes'      => null,
					'cancellation_reason' => null,
				),
				array( 'id' => (int) $id )
			) || $removed;
		}

		$done = count( $ids ) < self::PER_PAGE;

		if ( $done ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy erasure in the plugin's own log table.
			$logs = (int) $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE recipient = %s',
					$wpdb->prefix . 'erta_notification_logs',
					$email
				)
			);
			$removed = $removed || $logs > 0;
		}

		$messages = array();
		if ( $done && $retained > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of appointments */
				_n(
					'%d upcoming appointment was kept. Cancel it, then erase the data again.',
					'%d upcoming appointments were kept. Cancel them, then erase the data again.',
					$retained,
					'ert-appointment'
				),
				$retained
			);
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $done && $retained > 0,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	public function addPolicyContent(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p class="privacy-policy-tutorial">'
			. esc_html__( 'Appointment Booking by ERT stores the data entered in the booking form in this site\'s database. It does not send it to the plugin author or to other services, does not store IP addresses and sets no cookies. Booking data stays until you delete the appointment; the email log is cleared after 90 days. Pro integrations you turn on (payments, calendar, video, SMS, WhatsApp) send the data they need to those services; list them in your policy.', 'ert-appointment' )
			. '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'ert-appointment' ) . ' </strong>'
			. esc_html__( 'When you book an appointment on this site, we store your name, email address, phone number, the answers you give in the booking form, and the date and time of your appointment. We use them to manage your appointment and to send you confirmations and reminders by email. Your data is stored on this website\'s server and is not shared with third parties, except the services we use to run bookings. You can ask us for a copy of your data or ask us to delete it at any time.', 'ert-appointment' )
			. '</p>';

		wp_add_privacy_policy_content( 'Appointment Booking by ERT', wp_kses_post( $content ) );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return list<array{name: string, value: string}>
	 */
	private function exportFields( array $row ): array {
		$fields = array(
			__( 'Name', 'ert-appointment' )                => $row['customer_name'],
			__( 'Email', 'ert-appointment' )               => $row['customer_email'],
			__( 'Phone', 'ert-appointment' )               => $row['customer_phone'],
			__( 'Start', 'ert-appointment' )               => $row['start_datetime'],
			__( 'End', 'ert-appointment' )                 => $row['end_datetime'],
			__( 'Status', 'ert-appointment' )              => AppointmentStatus::tryFrom( (string) $row['status'] )?->label() ?? $row['status'],
			__( 'Notes', 'ert-appointment' )               => $row['notes'],
			__( 'Cancellation reason', 'ert-appointment' ) => $row['cancellation_reason'],
			__( 'Booked at', 'ert-appointment' )           => $row['created_at'],
		);

		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( null !== $value && '' !== (string) $value ) {
				$out[] = array(
					'name'  => (string) $name,
					'value' => (string) $value,
				);
			}
		}

		// Extra form fields, stored as a JSON object of field => answer.
		$form = json_decode( (string) $row['form_data'], true );
		if ( is_array( $form ) ) {
			foreach ( $form as $key => $value ) {
				if ( str_starts_with( (string) $key, '_' ) ) {
					continue; // Internal values such as the booking selection.
				}
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$out[] = array(
						'name'  => (string) $key,
						'value' => (string) $value,
					);
				} elseif ( is_array( $value ) && array() !== $value ) {
					$out[] = array(
						'name'  => (string) $key,
						'value' => implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ),
					);
				}
			}
		}

		return $out;
	}
}
