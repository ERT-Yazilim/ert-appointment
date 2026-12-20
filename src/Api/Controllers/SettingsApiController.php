<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Core\Installer;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Settings\SettingsManager;

/**
 * Admin REST endpoints for plugin settings.
 *
 * Routes:
 *  GET  /erta/v1/admin/settings
 *  POST /erta/v1/admin/settings  { settings: {...} }
 */
final class SettingsApiController {

	/**
	 * Setting keys the endpoint accepts; everything else is ignored.
	 * Add-ons that keep their settings in the same table add their keys
	 * through the `erta_settings_allowed_keys` filter.
	 */
	private const CORE_KEYS = array(
		// Scheduling
		'slot_duration_minutes',
		'buffer_after_minutes',
		'min_notice_hours',
		'max_advance_days',
		'auto_confirm',
		'arrival_buffer',
		'booking_start_date',
		'booking_end_date',
		'date_input_format_mode',
		'show_arrival_reminder',
		'appointment_location',
		'booking_form_intro',
		'booking_form_intro_color',
		'post_booking_instructions',
		'post_booking_instructions_color',

		// E-mail notifications
		'admin_email',
		'email_from_name',
		'email_from_address',

		// Customer changes
		'cancellation_allowed',
		'cancellation_policy_hours',
		'rescheduling_allowed',

		// Data
		'remove_data_on_uninstall',
	);

	public function __construct(
		private readonly SettingsManager $settingsManager,
		private readonly Installer $installer,
		private readonly AvailabilityService $availabilityService
	) {}

	// ── GET ───────────────────────────────────────────────────────────────

	public function get( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'settings'     => $this->settingsManager->all(),
				'installation' => $this->installer->getInstallationChecklist(),
			)
		);
	}

	// ── POST (save) ───────────────────────────────────────────────────────

	public function save( WP_REST_Request $request ): WP_REST_Response {
		$incoming = $request->get_param( 'settings' );

		if ( ! is_array( $incoming ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Settings must be an object.', 'ert-appointment' ) ), 400 );
		}

		// Filter to allowed keys only.
		$filtered = array_intersect_key( $incoming, array_flip( $this->allowedKeys() ) );

		// Sanitize values.
		$sanitized = self::sanitize( $filtered );

		$this->settingsManager->setMany( $sanitized );
		$this->availabilityService->clearCache();

		return new WP_REST_Response(
			array(
				'success' => true,
				'saved'   => count( $sanitized ),
			)
		);
	}

	public function repair( WP_REST_Request $request ): WP_REST_Response {
		$this->installer->repairInstallation();

		return new WP_REST_Response(
			array(
				'success'      => true,
				'installation' => $this->installer->getInstallationChecklist(),
			)
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────

	/**
	 * @return string[]
	 */
	private function allowedKeys(): array {
		return array_values( array_unique( (array) apply_filters( 'erta_settings_allowed_keys', self::CORE_KEYS ) ) );
	}

	/**
	 * Sanitizes setting values by key.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( ! is_scalar( $value ) && $value !== null ) {
				continue;
			}
			// Key-specific rules first, so they also apply to numeric/boolean input.
			$out[ $key ] = match ( true ) {
				$key === 'slot_duration_minutes'
					=> max( 5, min( 1440, (int) $value ) ),
				in_array( $key, array( 'buffer_after_minutes', 'arrival_buffer' ), true )
					=> max( 0, min( 1440, (int) $value ) ),
				$key === 'min_notice_hours'
					=> max( 0, min( 8760, (int) $value ) ),
				$key === 'max_advance_days'
					=> max( 0, min( 3650, (int) $value ) ),
				in_array( $key, array( 'booking_start_date', 'booking_end_date' ), true )
					=> self::sanitizeDate( (string) $value ),
				in_array( $key, array( 'booking_form_intro', 'post_booking_instructions' ), true )
					=> sanitize_textarea_field( (string) $value ),
				in_array( $key, array( 'admin_email', 'email_from_address' ), true )
					=> sanitize_email( (string) $value ),
				$key === 'email_from_name'
					=> trim( str_replace( array( '"', '<', '>' ), '', sanitize_text_field( (string) $value ) ) ),
				$key === 'cancellation_policy_hours'
					=> max( 0, min( 8760, (int) $value ) ),
				in_array( $key, array( 'cancellation_allowed', 'rescheduling_allowed' ), true )
					=> rest_sanitize_boolean( $value ),
				is_bool( $value )                                         => (bool) $value,
				is_int( $value )                                          => (int) $value,
				is_float( $value )                                        => (float) $value,
				in_array( $key, array( 'booking_form_intro_color', 'post_booking_instructions_color' ), true )
					=> self::sanitizeColor( (string) $value ),
				default                                                 => sanitize_text_field( (string) $value ),
			};
		}
		return $out;
	}

	private static function sanitizeDate( string $value ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) === 1 ? $value : '';
	}

	private static function sanitizeColor( string $value ): string {
		$normalized = \sanitize_hex_color( $value );

		return $normalized ?: '';
	}
}
