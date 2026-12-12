<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Domain\Schedule\TimeSlot;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;

/**
 * REST controller for slot and calendar availability queries.
 *
 *    GET /erta/v1/availability/slots?date=YYYY-MM-DD
 *    GET /erta/v1/availability/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD
 */
final class AvailabilityApiController {

	public function __construct(
		private readonly AvailabilityService $availabilityService,
		private readonly SettingsManager $settings
	) {}

	// -------------------------------------------------------------------------
	// Booking calendar endpoints
	// -------------------------------------------------------------------------

	/**
	 * GET /erta/v1/availability/slots?date=YYYY-MM-DD
	 *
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

		// getGeneralSlots() returns TimeSlot objects; the widget needs the same
		// toArray() shape as the other slot endpoints (datetime as an ISO string).
		$slots        = array_map(
			static fn( $slot ) => $slot instanceof TimeSlot ? $slot->toArray() : $slot,
			$this->availabilityService->getGeneralSlots( $date )
		);
		$globalConfig = $this->globalConfig();

		return new WP_REST_Response(
			array(
				'date'  => $dateStr,
				'slots' => $slots,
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
				'full_days'    => $this->availabilityService->getFullDays( $calendar ),
				'meta'         => $this->metaFromConfig( $globalConfig ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function globalConfig(): ResolvedConfig {
		$settings = $this->settings->getAll( 'global', null );
		return new ResolvedConfig( $settings );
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
			'arrival_buffer'                  => $config->arrivalBuffer(),
		);
	}
}
