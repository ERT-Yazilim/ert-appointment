<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Core\Installer;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;

/**
 * Admin REST endpoints for plugin settings.
 *
 * Settings are scope-aware: the same keys live at global / department / provider level,
 * with the lower scope overriding the upper one at runtime (see SettingsManager).
 *
 * Routes:
 *  GET  /erta/v1/admin/settings?scope=global
 *  GET  /erta/v1/admin/settings?scope=department&scope_id=5
 *  POST /erta/v1/admin/settings  { scope, scope_id?, settings: {...} }
 */
final class SettingsApiController {

	/**
	 * Setting keys core accepts; everything else is silently ignored.
	 * Add-ons extend the list through the `erta_settings_allowed_keys` filter.
	 */
	private const CORE_KEYS = array(
		// Scheduling
		'slot_duration_minutes',
		'slot_duration',
		'buffer_before_minutes',
		'buffer_before',
		'buffer_after_minutes',
		'buffer_after',
		'min_notice_hours',
		'minimum_notice',
		'max_advance_days',
		'maximum_advance',
		'auto_confirm',
		'arrival_buffer_minutes',
		'arrival_buffer',
		'booking_start_date',
		'booking_end_date',
		'date_input_format_mode',
		'show_arrival_reminder',
		'booking_mode',
		'allow_general_booking',
		'general_provider_id',
		'appointment_location',
		'booking_form_intro',
		'booking_form_intro_color',
		'post_booking_instructions',
		'post_booking_instructions_color',

		// E-mail notifications
		'admin_email',
		'email_from_name',
		'email_from_address',

		// General
		'currency',
		'date_format',
		'time_format',
		'timezone',
		'cancellation_allowed',
		'cancellation_policy_hours',
		'rescheduling_allowed',

		// Data
		'remove_data_on_uninstall',
	);

	public function __construct(
		private readonly SettingsManager $settingsManager,
		private readonly Installer $installer
	) {}

	// ── GET ───────────────────────────────────────────────────────────────

	public function get( WP_REST_Request $request ): WP_REST_Response {
		$scope   = $this->parseScope( $request );
		$rawScopeId = (int) ( $request->get_param( 'scope_id' ) ?? 0 );
		$scopeId    = $this->normalizeScopeId( $scope, $rawScopeId );

		if ( $scope !== 'global' && $scopeId === null ) {
			return new WP_REST_Response( array( 'error' => __( 'scope_id must be provided for department/provider scope.', 'ert-appointment' ) ), 400 );
		}

		$settings = $this->settingsManager->getAll( $scope, $scopeId );

		return new WP_REST_Response(
			array(
				'scope'        => $scope,
				'scope_id'     => $scopeId ?? 0,
				'settings'     => $settings,
				'installation' => $this->installer->getInstallationChecklist(),
			)
		);
	}

	// ── POST (save) ───────────────────────────────────────────────────────

	public function save( WP_REST_Request $request ): WP_REST_Response {
		$scope    = $this->parseScope( $request );
		$scopeId  = (int) ( $request->get_param( 'scope_id' ) ?? 0 );
		$scopeId  = $this->normalizeScopeId( $scope, $scopeId );
		$incoming = $request->get_param( 'settings' );

		if ( $scope !== 'global' && $scopeId === null ) {
			return new WP_REST_Response( array( 'error' => __( 'scope_id must be provided for department/provider scope.', 'ert-appointment' ) ), 400 );
		}

		if ( ! is_array( $incoming ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Settings must be an object.', 'ert-appointment' ) ), 400 );
		}

		// Filter to allowed keys only.
		$filtered = array_intersect_key( $incoming, array_flip( $this->allowedKeys() ) );

		// Drop booking modes that no active component provides.
		if ( isset( $filtered['booking_mode'] )
			&& ! in_array( (string) $filtered['booking_mode'], ResolvedConfig::availableBookingModes(), true ) ) {
			unset( $filtered['booking_mode'] );
		}

		// Sanitize values.
		$sanitized = $this->sanitize( $filtered );

		// Persist — bulkSet handles cache invalidation internally.
		$this->settingsManager->bulkSet( $scope, $scopeId, $sanitized );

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

	private function parseScope( WP_REST_Request $request ): string {
		$scope = \sanitize_key( $request->get_param( 'scope' ) ?? 'global' );
		return in_array( $scope, array( 'global', 'department', 'provider' ), true )
			? $scope
			: 'global';
	}

	private function sanitize( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			// Key-specific rules first, so they also apply to numeric/boolean input.
			$out[ $key ] = match ( true ) {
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
					=> $this->sanitizeColor( (string) $value ),
				default                                                 => sanitize_text_field( (string) $value ),
			};
		}
		return $out;
	}

	private function sanitizeColor( string $value ): string {
		$normalized = \sanitize_hex_color( $value );

		return $normalized ?: '';
	}

	private function normalizeScopeId( string $scope, int $scopeId ): ?int {
		if ( $scope === 'global' ) {
			return null;
		}

		return $scopeId > 0 ? $scopeId : null;
	}
}
