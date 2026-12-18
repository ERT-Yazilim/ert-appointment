<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentService;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Domain\Appointment\BookAppointmentDTO;
use ERTAppointment\Domain\Appointment\ManageLink;
use ERTAppointment\Domain\Appointment\RescheduleDTO;
use ERTAppointment\Domain\Appointment\SlotNotAvailableException;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;

/**
 * REST controller for appointment CRUD and lifecycle transitions.
 * Route prefix: /erta/v1/appointments
 */
final class AppointmentApiController {
	public function __construct(
		private readonly AppointmentService $service,
		private readonly AppointmentRepository $repository,
		private readonly SettingsManager $settings,
	) {}

	// -------------------------------------------------------------------------
	// Public booking endpoint
	// -------------------------------------------------------------------------

	/**
	 * POST /erta/v1/appointments
	 * Creates a new appointment from the booking form submission.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data     = $request->get_json_params() ?: $request->get_body_params();
		$formData = $this->sanitizeFormData( $data['form_data'] ?? null );

		// Basic field validation.
		$required = array( 'start_datetime', 'customer_name', 'customer_email' );
		foreach ( $required as $field ) {
			if ( empty( $data[ $field ] ) ) {
				return new WP_Error(
					'erta_missing_field',
					/* translators: %s required field name */
					sprintf( __( 'Field "%s" is required.', 'ert-appointment' ), $field ),
					array( 'status' => 400 )
				);
			}
		}

		if ( ! is_email( $data['customer_email'] ) ) {
			return new WP_Error(
				'erta_invalid_email',
				__( 'Invalid email address.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		try {
			$start = new DateTimeImmutable( sanitize_text_field( (string) $data['start_datetime'] ) );
		} catch ( \Throwable ) {
			return new WP_Error(
				'erta_invalid_date',
				__( 'Invalid start_datetime format. Use ISO 8601 (e.g. 2024-04-01T09:00:00).', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		/**
		 * Filters whether a booking request is refused. Return a WP_Error to
		 * refuse it, for example from a spam check; its message is shown to
		 * the visitor.
		 *
		 * @param WP_Error|null        $error Default null.
		 * @param array<string, mixed> $data  The request body, not sanitized.
		 */
		$refused = apply_filters( 'erta_booking_request_error', null, $data );
		if ( $refused instanceof WP_Error ) {
			return $refused;
		}

		$defaultConfig = $this->settings->config();

		/**
		 * Filters the settings used for a new booking, for example a longer
		 * appointment for some forms.
		 *
		 * @param ResolvedConfig       $config The plugin settings.
		 * @param array<string, mixed> $data   The request body, not sanitized.
		 */
		$config = apply_filters( 'erta_booking_config', $defaultConfig, $data );
		if ( ! $config instanceof ResolvedConfig ) {
			$config = $defaultConfig;
		}

		$dto = new BookAppointmentDTO(
			formId: ! empty( $data['form_id'] ) ? (int) $data['form_id'] : null,
			customerUserId:       get_current_user_id() ?: null,
			customerName:         sanitize_text_field( $data['customer_name'] ),
			customerEmail:        sanitize_email( $data['customer_email'] ),
			customerPhone: ! empty( $data['customer_phone'] ) ? sanitize_text_field( $data['customer_phone'] ) : null,
			startDatetime:        $start,
			durationMinutes:      $config->slotDuration(),
			formData:             $formData,
			notes: ! empty( $data['notes'] ) ? sanitize_textarea_field( $data['notes'] ) : null,
			arrivalBufferMinutes: $config->arrivalBuffer(),
		);

		try {
			$appointment = $this->service->book( $dto );
		} catch ( SlotNotAvailableException $e ) {
			return new WP_Error( 'erta_slot_unavailable', $e->getMessage(), array( 'status' => 409 ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_booking_error', $e->getMessage(), array( 'status' => 500 ) );
		}

		$responseData = $this->formatAppointment( $appointment );

		return new WP_REST_Response( $responseData, 201 );
	}

	// -------------------------------------------------------------------------
	// Read
	// -------------------------------------------------------------------------

	public function get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$appointment = $this->repository->findById( (int) $request->get_param( 'id' ) );

		if ( $appointment === null ) {
			return new WP_Error( 'erta_not_found', __( 'Appointment not found.', 'ert-appointment' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $this->formatAppointment( $appointment ) );
	}

	// -------------------------------------------------------------------------
	// Status transitions
	// -------------------------------------------------------------------------

	public function confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$appointment = $this->service->confirm( (int) $request->get_param( 'id' ) );
			return new WP_REST_Response( $this->formatAppointment( $appointment ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_confirm_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function complete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			return new WP_REST_Response( $this->formatAppointment( $this->service->complete( (int) $request->get_param( 'id' ) ) ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_complete_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function noShow( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			return new WP_REST_Response( $this->formatAppointment( $this->service->markNoShow( (int) $request->get_param( 'id' ) ) ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_no_show_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function unconfirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$appointment = $this->service->unconfirm( (int) $request->get_param( 'id' ) );
			return new WP_REST_Response( $this->formatAppointment( $appointment ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_unconfirm_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function cancel( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$reason = sanitize_textarea_field( $request->get_param( 'reason' ) ?? '' );

		try {
			$appointment = $this->service->cancel(
				(int) $request->get_param( 'id' ),
				$reason,
				get_current_user_id(),
				$this->hasValidManageToken( $request )
			);
			return new WP_REST_Response( $this->formatAppointment( $appointment ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_cancel_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function reschedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$newDatetime = sanitize_text_field( (string) ( $request->get_param( 'new_start_datetime' ) ?? '' ) );

		if ( empty( $newDatetime ) ) {
			return new WP_Error(
				'erta_missing_field',
				__( 'new_start_datetime is required.', 'ert-appointment' ),
				array( 'status' => 400 )
			);
		}

		try {
			$dto = new RescheduleDTO(
				newStartDatetime: new DateTimeImmutable( $newDatetime ),
				notes:            null !== $request->get_param( 'notes' ) ? sanitize_textarea_field( (string) $request->get_param( 'notes' ) ) : null
			);

			$viaLink     = $this->hasValidManageToken( $request );
			$appointment = $this->service->reschedule(
				(int) $request->get_param( 'id' ),
				$dto,
				get_current_user_id(),
				$viaLink
			);

			$response = $this->formatAppointment( $appointment );
			if ( $viaLink ) {
				// The new record has its own link; hand it to the holder of the old one.
				$response['manage_token'] = ManageLink::token( $appointment );
			}

			return new WP_REST_Response( $response );
		} catch ( SlotNotAvailableException $e ) {
			return new WP_Error( 'erta_slot_unavailable', $e->getMessage(), array( 'status' => 409 ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erta_reschedule_error', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request->get_param( 'id' );

		$appointment = $this->repository->findById( $id );
		if ( ! $appointment ) {
			return new WP_Error( 'erta_not_found', __( 'Appointment not found.', 'ert-appointment' ), array( 'status' => 404 ) );
		}

		$deleted = $this->service->delete( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'erta_delete_error', __( 'Appointment could not be deleted.', 'ert-appointment' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	public function bulk( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params() ?: $request->get_body_params();
		$action = sanitize_key( (string) ( $params['action'] ?? '' ) );
		$idsRaw = is_array( $params['ids'] ?? null ) ? $params['ids'] : array();

		$ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $idsRaw ),
					static fn( int $id ): bool => $id > 0
				)
			)
		);

		if ( empty( $ids ) ) {
			return new WP_Error( 'erta_bad_request', __( 'No appointment IDs provided.', 'ert-appointment' ), array( 'status' => 400 ) );
		}

		if ( ! in_array( $action, array( 'confirm', 'reject', 'delete' ), true ) ) {
			return new WP_Error( 'erta_bad_request', __( 'Invalid bulk action.', 'ert-appointment' ), array( 'status' => 400 ) );
		}

		$done   = array();
		$failed = array();

		foreach ( $ids as $id ) {
			try {
				if ( $action === 'confirm' ) {
					$this->service->confirm( $id );
				} elseif ( $action === 'reject' ) {
					$this->service->cancel( $id, __( 'Cancelled by bulk action.', 'ert-appointment' ), get_current_user_id() );
				} elseif ( ! $this->service->delete( $id ) ) {
					throw new \RuntimeException( __( 'Delete failed.', 'ert-appointment' ) );
				}

				$done[] = $id;
			} catch ( \Throwable $e ) {
				$failed[] = array(
					'id'      => $id,
					'message' => $e->getMessage(),
				);
			}
		}

		return new WP_REST_Response(
			array(
				'action' => $action,
				'done'   => $done,
				'failed' => $failed,
			)
		);
	}

	// -------------------------------------------------------------------------
	// List endpoints
	// -------------------------------------------------------------------------

	public function myAppointments( WP_REST_Request $request ): WP_REST_Response {
		// Matched by account, not by email address: anyone could open an account
		// with another person's address on sites that do not verify it.
		$items = $this->repository->findByCustomerUserId( get_current_user_id() );

		return new WP_REST_Response(
			array(
				'items' => array_map( array( $this, 'formatAppointment' ), $items ),
			)
		);
	}

	public function adminList( WP_REST_Request $request ): WP_REST_Response {
		$page    = max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) );
		$perPage = min( 100, max( 1, (int) ( $request->get_param( 'per_page' ) ?? 20 ) ) );

		$filters = array_filter(
			array(
				'status'    => $request->get_param( 'status' ),
				'date_from' => $request->get_param( 'date_from' ),
				'date_to'   => $request->get_param( 'date_to' ),
				'search'    => $request->get_param( 'search' ),
				'order_by'  => $request->get_param( 'order_by' ),
				'order'     => $request->get_param( 'order' ),
			)
		);
		if ( isset( $filters['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'] ) === 1 ) {
			$filters['date_to'] .= ' 23:59:59'; // Include the last day.
		}

		/**
		 * Filters the conditions of the admin appointment list.
		 *
		 * @param array<string, mixed> $filters Conditions passed to AppointmentRepository::paginate().
		 * @param WP_REST_Request      $request The list request.
		 */
		$filters = (array) apply_filters( 'erta_admin_appointment_filters', $filters, $request );

		/**
		 * Short-circuits the admin appointment list query. Return an array
		 * with `items` (list<Appointment>) and `total` (int) to replace the
		 * default query, for example to apply conditions the default query
		 * does not know.
		 *
		 * @param array{items: list<Appointment>, total: int}|null $result  Default null.
		 * @param int                                              $page
		 * @param int                                              $perPage
		 * @param array<string, mixed>                             $filters
		 */
		$result = apply_filters( 'erta_admin_appointment_query', null, $page, $perPage, $filters );
		if ( ! is_array( $result ) || ! isset( $result['items'], $result['total'] ) || ! is_array( $result['items'] ) ) {
			$result = $this->repository->paginate( $page, $perPage, $filters );
		}
		$result['items'] = array_values( array_filter( $result['items'], static fn( $item ): bool => $item instanceof Appointment ) );
		$result['total'] = (int) $result['total'];

		return new WP_REST_Response(
			array(
				'items'       => array_map( array( $this, 'formatAppointment' ), $result['items'] ),
				'total'       => $result['total'],
				'page'        => $page,
				'per_page'    => $perPage,
				'total_pages' => (int) ceil( $result['total'] / $perPage ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	/**
	 * GET /appointments/{id}: administrators, the account that booked the
	 * appointment, the holder of the signed manage link, or a user an add-on
	 * granted the 'view' action. The account e-mail address is never used
	 * to decide ownership, because e-mail addresses on an account are not
	 * necessarily verified.
	 */
	public function canViewAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'view', true );
	}

	public function canManageAppointment( WP_REST_Request $request ): bool {
		return current_user_can( 'erta_manage_all' );
	}

	public function canConfirmAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'confirm', false );
	}

	public function canUnconfirmAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'unconfirm', false );
	}

	public function canCompleteAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'complete', false );
	}

	public function canMarkNoShow( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'no_show', false );
	}

	/**
	 * Cancelling: administrators, users granted the 'cancel' action, the
	 * account that booked the appointment, or the holder of the manage link.
	 * AppointmentService::cancel() checks the same rules again together with
	 * the customer cancellation settings.
	 */
	public function canCancelAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'cancel', true );
	}

	/**
	 * Rescheduling: same people as cancelling, for the 'reschedule' action.
	 */
	public function canRescheduleAppointment( WP_REST_Request $request ): bool {
		return $this->canAccess( $request, 'reschedule', true );
	}

	/**
	 * Shared check behind the permission callbacks of /appointments/{id}.
	 *
	 * @param string $action        One of view, confirm, unconfirm, complete,
	 *                              no_show, cancel, reschedule. Add-ons are
	 *                              asked about this exact action only.
	 * @param bool   $customerMayAct Whether the booking customer (their own
	 *                              account or the signed manage link) may
	 *                              take the action.
	 */
	private function canAccess( WP_REST_Request $request, string $action, bool $customerMayAct ): bool {
		if ( current_user_can( 'erta_manage_all' ) ) {
			return true;
		}

		$appointment = $this->repository->findById( (int) $request->get_param( 'id' ) );
		if ( $appointment === null ) {
			return false;
		}

		$userId = get_current_user_id();

		if ( $customerMayAct ) {
			if ( $userId > 0 && $appointment->customerUserId !== null && $appointment->customerUserId > 0
				&& $appointment->customerUserId === $userId ) {
				return true;
			}
			if ( ManageLink::verify( $appointment, $this->manageToken( $request ) ) ) {
				return true;
			}
		}

		return AppointmentService::extensionAllows( $appointment, $userId, $action );
	}

	private function manageToken( WP_REST_Request $request ): string {
		return sanitize_text_field( (string) ( $request->get_param( 'token' ) ?? '' ) );
	}

	private function hasValidManageToken( WP_REST_Request $request ): bool {
		$token = $this->manageToken( $request );
		if ( $token === '' ) {
			return false;
		}
		$appointment = $this->repository->findById( (int) $request->get_param( 'id' ) );

		return $appointment !== null && ManageLink::verify( $appointment, $token );
	}

	/**
	 * Sanitizes the submitted form answers. Keys follow the form builder's
	 * field IDs; keys that start with an underscore are reserved for the
	 * server and dropped. Text is sanitized, lists keep plain text items.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitizeFormData( mixed $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $rawKey => $value ) {
			$key = sanitize_key( (string) $rawKey );
			if ( $key === '' || str_starts_with( $key, '_' ) ) {
				continue;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( is_string( $value ) ) {
				$clean[ $key ] = sanitize_textarea_field( $value );
			} elseif ( is_array( $value ) ) {
				$clean[ $key ] = array_values(
					array_map(
						static fn( $item ): string => sanitize_text_field( (string) $item ),
						array_filter( $value, 'is_scalar' )
					)
				);
			}
		}

		return $clean;
	}

	// -------------------------------------------------------------------------
	// Serialisation
	// -------------------------------------------------------------------------

	/**
	 * Converts an Appointment entity to a plain array for the REST response.
	 *
	 * @return array<string, mixed>
	 */
	private function formatAppointment( \ERTAppointment\Domain\Appointment\Appointment $appointment ): array {
		$config        = $this->settings->configForAppointment( $appointment );
		$location      = $config->appointmentLocation();
		$arrivalNotice = '';

		if ( $appointment->arrivalBufferMinutes > 0 ) {
			if ( $location !== '' ) {
				$arrivalNotice = sprintf(
					/* translators: 1: location text, 2: minutes */
					__( 'Note: Please be in front of %1$s at least %2$d minutes before your appointment.', 'ert-appointment' ),
					$location,
					$appointment->arrivalBufferMinutes
				);
			} else {
				$arrivalNotice = sprintf(
					/* translators: %d: minutes */
					__( 'Note: Please arrive at least %d minutes before your appointment.', 'ert-appointment' ),
					$appointment->arrivalBufferMinutes
				);
			}
		}

		$data = array(
			'id'                              => $appointment->id,
			'customer_name'                   => $appointment->customerName,
			'customer_email'                  => $appointment->customerEmail,
			'customer_phone'                  => $appointment->customerPhone,
			'start_datetime'                  => $appointment->startDatetime->format( 'Y-m-d\TH:i:s' ),
			'end_datetime'                    => $appointment->endDatetime->format( 'Y-m-d\TH:i:s' ),
			'duration_minutes'                => $appointment->durationMinutes,
			'status'                          => $appointment->status->value,
			'status_label'                    => $appointment->status->label(),
			'notes'                           => $appointment->notes,
			'form_data'                       => $appointment->formData,
			'arrival_buffer'                  => $appointment->arrivalBufferMinutes,
			'show_arrival_reminder'           => $config->showArrivalReminder(),
			'appointment_location'            => $location,
			'arrival_notice'                  => $arrivalNotice,
			'booking_form_intro'              => $config->bookingFormIntro(),
			'booking_form_intro_color'        => $config->bookingFormIntroColor(),
			'post_booking_instructions'       => $config->postBookingInstructions(),
			'post_booking_instructions_color' => $config->postBookingInstructionsColor(),
			'is_upcoming'                     => $appointment->isUpcoming(),
			'has_started'                     => $appointment->hasStarted(),
			'is_cancellable'                  => $appointment->isCancellable(),
			'is_reschedulable'                => $appointment->isReschedulable(),
			// What the customer may still do online (Settings → cancellation rules).
			'customer_can_cancel'             => $this->service->customerMay( $appointment, 'cancel' ),
			'customer_can_reschedule'         => $this->service->customerMay( $appointment, 'reschedule' ),
			'created_at'                      => $appointment->createdAt->format( 'Y-m-d\TH:i:s' ),
		);

		/**
		 * Filters an appointment as the REST API returns it.
		 *
		 * @param array<string, mixed>                          $data        Response fields.
		 * @param \ERTAppointment\Domain\Appointment\Appointment $appointment The appointment.
		 */
		return (array) apply_filters( 'erta_appointment_response', $data, $appointment );
	}
}
