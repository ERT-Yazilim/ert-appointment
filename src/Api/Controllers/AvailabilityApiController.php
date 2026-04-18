<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

use DateTimeImmutable;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;

/**
 * REST controller for slot and calendar availability queries.
 *
 * Endpoints are split by booking mode so each has a clear semantic contract:
 *
 *  Provider-scoped  (provider_only, department_with_provider):
 *    GET /erta/v1/providers/{id}/slots?date=YYYY-MM-DD
 *    GET /erta/v1/providers/{id}/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
 *
 *  General mode (no provider, no department shown to customer):
 *    GET /erta/v1/availability/slots?date=YYYY-MM-DD
 *    GET /erta/v1/availability/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
 *
 *  Department mode (department_no_provider — Pro only):
 *    GET /erta/v1/departments/{id}/slots?date=YYYY-MM-DD
 *    GET /erta/v1/departments/{id}/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
 */
final class AvailabilityApiController {

	public function __construct(
		private readonly AvailabilityService $availabilityService,
		private readonly SettingsManager $settings
	) {}

	// -------------------------------------------------------------------------
	// Provider-scoped endpoints (provider_only / department_with_provider)
	// -------------------------------------------------------------------------

	/**
	 * GET /erta/v1/providers/{id}/slots?date=YYYY-MM-DD
	 */
	public function getSlots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$providerId = (int) $request->get_param( 'id' );
		$dateStr    = $request->get_param( 'date' );

		try {
			$date = new DateTimeImmutable( $dateStr );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		$slots  = $this->availabilityService->getAvailableSlots( $providerId, $date );
		$config = $this->settings->resolveForProvider( $providerId );

		return new WP_REST_Response(
			array(
				'date'  => $dateStr,
				'slots' => array_map( fn( $slot ) => $slot->toArray(), $slots ),
				'meta'  => $this->metaFromConfig( $config ),
			)
		);
	}

	/**
	 * GET /erta/v1/providers/{id}/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
	 */
	public function getCalendar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$providerId = (int) $request->get_param( 'id' );

		try {
			$from = new DateTimeImmutable( $request->get_param( 'from' ) );
			$to   = new DateTimeImmutable( $request->get_param( 'to' ) );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		if ( $from->diff( $to )->days > 90 ) {
			$to = $from->modify( '+90 days' );
		}

		$calendar = $this->availabilityService->getAvailabilityCalendar( $providerId, $from, $to );
		$config   = $this->settings->resolveForProvider( $providerId );

		return new WP_REST_Response(
			array(
				'provider_id'  => $providerId,
				'from'         => $from->format( 'Y-m-d' ),
				'to'           => $to->format( 'Y-m-d' ),
				'availability' => $calendar,
				'meta'         => $this->metaFromConfig( $config ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// General mode endpoints (no provider / department in the flow)
	// -------------------------------------------------------------------------

	/**
	 * GET /erta/v1/availability/slots?date=YYYY-MM-DD
	 *
	 * Used when booking_mode = 'general'. Merges available slots from all
	 * active providers; the winning provider is not exposed to the frontend.
	 */
	public function getGeneralSlots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$dateStr = $request->get_param( 'date' );

		try {
			$date = new DateTimeImmutable( $dateStr );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		$slots        = $this->availabilityService->getGeneralSlots( $date );
		$globalConfig = $this->globalConfig();

		return new WP_REST_Response(
			array(
				'date'  => $dateStr,
				'slots' => $slots, // Already arrays — getDepartmentSlots returns toArray() format.
				'meta'  => $this->metaFromConfig( $globalConfig ),
			)
		);
	}

	/**
	 * GET /erta/v1/availability/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
	 */
	public function getGeneralCalendar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$from = new DateTimeImmutable( $request->get_param( 'from' ) );
			$to   = new DateTimeImmutable( $request->get_param( 'to' ) );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		if ( $from->diff( $to )->days > 90 ) {
			$to = $from->modify( '+90 days' );
		}

		$calendar     = $this->availabilityService->getGeneralCalendar( $from, $to );
		$globalConfig = $this->globalConfig();

		return new WP_REST_Response(
			array(
				'from'         => $from->format( 'Y-m-d' ),
				'to'           => $to->format( 'Y-m-d' ),
				'availability' => $calendar,
				'meta'         => $this->metaFromConfig( $globalConfig ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Department-mode endpoints (department_no_provider — Pro only)
	// -------------------------------------------------------------------------

	/**
	 * GET /erta/v1/departments/{id}/slots?date=YYYY-MM-DD
	 *
	 * Returns merged available slots for a department. Each slot includes an
	 * internal provider_id used during booking; it is NOT shown in the UI.
	 * Requires Pro to be active (Pro registers this route via erta_rest_api_init).
	 */
	public function getDepartmentSlots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->isProActive() ) {
			return new WP_Error(
				'erta_pro_required',
				__( 'Department-based availability requires the Pro add-on.', 'ert-appointment' ),
				array( 'status' => 403 )
			);
		}

		$departmentId = (int) $request->get_param( 'id' );
		$dateStr      = $request->get_param( 'date' );

		try {
			$date = new DateTimeImmutable( $dateStr );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		$slots  = $this->availabilityService->getDepartmentSlots( $departmentId, $date );
		$config = $this->settings->resolveForDepartment( $departmentId );

		return new WP_REST_Response(
			array(
				'date'          => $dateStr,
				'department_id' => $departmentId,
				'slots'         => $slots,
				'meta'          => $this->metaFromConfig( $config ),
			)
		);
	}

	/**
	 * GET /erta/v1/departments/{id}/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
	 *
	 * Pro only — registered by ProPlugin via erta_rest_api_init.
	 */
	public function getDepartmentCalendar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->isProActive() ) {
			return new WP_Error(
				'erta_pro_required',
				__( 'Department-based availability requires the Pro add-on.', 'ert-appointment' ),
				array( 'status' => 403 )
			);
		}

		$departmentId = (int) $request->get_param( 'id' );

		try {
			$from = new DateTimeImmutable( $request->get_param( 'from' ) );
			$to   = new DateTimeImmutable( $request->get_param( 'to' ) );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid date format. Use YYYY-MM-DD.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		if ( $from->diff( $to )->days > 90 ) {
			$to = $from->modify( '+90 days' );
		}

		$calendar = $this->availabilityService->getDepartmentCalendar( $departmentId, $from, $to );
		$config   = $this->settings->resolveForDepartment( $departmentId );

		return new WP_REST_Response(
			array(
				'department_id' => $departmentId,
				'from'          => $from->format( 'Y-m-d' ),
				'to'            => $to->format( 'Y-m-d' ),
				'availability'  => $calendar,
				'meta'          => $this->metaFromConfig( $config ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function isProActive(): bool {
		return (bool) apply_filters( 'erta_is_pro_active', false );
	}

	private function globalConfig(): ResolvedConfig {
		$settings = $this->settings->getAll( 'global', null );
		return new ResolvedConfig( $settings, null );
	}

	private function metaFromConfig( ResolvedConfig $config ): array {
		return array(
			'booking_start_date'              => $config->bookingStartDate(),
			'booking_end_date'                => $config->bookingEndDate(),
			'appointment_location'            => $config->appointmentLocation(),
			'booking_form_intro'              => $config->bookingFormIntro(),
			'booking_form_intro_color'        => $config->bookingFormIntroColor(),
			'post_booking_instructions'       => $config->postBookingInstructions(),
			'post_booking_instructions_color' => $config->postBookingInstructionsColor(),
			'show_arrival_reminder'           => $config->showArrivalReminder(),
			'booking_mode'                    => $config->bookingMode(),
			'arrival_buffer'                  => $config->arrivalBuffer(),
			'allow_general_booking'           => $config->allowGeneralBooking(),
			'general_provider_id'             => $config->generalProviderId(),
		);
	}
}
