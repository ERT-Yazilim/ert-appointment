<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use RuntimeException;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Domain\Notification\NotificationService;
use ERTAppointment\Settings\SettingsManager;

/**
 * Orchestrates all appointment lifecycle operations.
 *
 * This is the primary entry point for booking, confirming, cancelling,
 * and rescheduling appointments.
 */
final class AppointmentService {

	public function __construct(
		private readonly AppointmentRepository $repository,
		private readonly AvailabilityService $availabilityService,
		private readonly NotificationService $notificationService,
		private readonly SettingsManager $settings,
	) {}

	// -------------------------------------------------------------------------
	// Booking
	// -------------------------------------------------------------------------

	/**
	 * Books a new appointment.
	 *
	 * Steps:
	 *  1. Validate the slot is still available (race condition guard).
	 *  2. Build and persist the Appointment entity.
	 *  3. Auto-confirm if configured, otherwise leave it pending and send the "pending" emails.
	 *  4. Clear the slot cache.
	 *
	 * @throws SlotNotAvailableException  When the chosen slot is no longer open.
	 * @throws \RuntimeException          On any other failure.
	 */
	public function book( BookAppointmentDTO $dto ): Appointment {
		$appointment = Appointment::create( $dto );
		$this->assertSlotAvailable( $appointment );

		$appointment = $this->repository->save( $appointment );

		/**
		 * Filters a newly saved appointment.
		 *
		 * @param Appointment     $appointment
		 * @param SettingsManager $settings
		 */
		$appointment = apply_filters( 'erta_after_booking_saved', $appointment, $this->settings );

		/**
		 * Filters whether the confirmation step is held back for a new
		 * appointment, for example while an extension waits for another step.
		 * When held back, the appointment stays as it is and no notification
		 * is sent here.
		 *
		 * @param bool        $hold        Default false.
		 * @param Appointment $appointment
		 */
		if ( (bool) apply_filters( 'erta_hold_booking_confirmation', false, $appointment ) ) {
			$this->availabilityService->clearCache();
			return $appointment;
		}

		if ( $this->settings->configForAppointment( $appointment )->autoConfirm() ) {
			$appointment = $this->confirm( (int) $appointment->id );
		} else {
			$this->notificationService->dispatch( 'appointment_pending', $appointment );
		}

		$this->availabilityService->clearCache();

		return $appointment;
	}

	// -------------------------------------------------------------------------
	// Status transitions
	// -------------------------------------------------------------------------

	/**
	 * Confirms a pending appointment. A cancelled or moved appointment cannot
	 * be confirmed again, because its time may have been given away.
	 *
	 * @throws RuntimeException When the appointment is not pending.
	 */
	public function confirm( int $appointmentId ): Appointment {
		$appointment = $this->repository->findOrFail( $appointmentId );

		if ( $appointment->status === AppointmentStatus::Confirmed ) {
			return $appointment; // Idempotent.
		}

		if ( $appointment->status !== AppointmentStatus::Pending ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %s appointment status */
					esc_html__( 'Cannot confirm an appointment with status "%s".', 'ert-appointment' ),
					esc_html( $appointment->status->label() )
				)
			);
		}

		$appointment = $appointment->withStatus( AppointmentStatus::Confirmed );
		$appointment = $this->repository->save( $appointment );

		$this->notificationService->dispatch( 'appointment_confirmed', $appointment );

		/**
		 * Fires after an appointment is confirmed.
		 *
		 * @param Appointment $appointment
		 */
		do_action( 'erta_appointment_confirmed', $appointment );

		return $appointment;
	}

	/**
	 * Reverts a confirmed appointment back to pending.
	 *
	 * @throws RuntimeException When the appointment is not in confirmed state.
	 */
	public function unconfirm( int $appointmentId ): Appointment {
		$appointment = $this->repository->findOrFail( $appointmentId );

		if ( $appointment->status === AppointmentStatus::Pending ) {
			return $appointment; // Idempotent.
		}

		if ( $appointment->status !== AppointmentStatus::Confirmed ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %s appointment status */
					esc_html__( 'Cannot undo confirmation for an appointment with status "%s".', 'ert-appointment' ),
					esc_html( $appointment->status->label() )
				)
			);
		}

		$appointment = $appointment->withStatus( AppointmentStatus::Pending );
		$appointment = $this->repository->save( $appointment );

		do_action( 'erta_appointment_unconfirmed', $appointment );

		return $appointment;
	}

	/**
	 * Cancels an appointment.
	 *
	 * @throws RuntimeException When the appointment cannot be cancelled.
	 */
	public function cancel( int $appointmentId, string $reason, int $actorUserId, bool $verifiedCustomer = false ): Appointment {
		$appointment = $this->repository->findOrFail( $appointmentId );

		$role = $this->assertCanActOn( $appointment, $actorUserId, 'cancel', $verifiedCustomer );
		if ( $role === 'customer' ) {
			$this->assertCustomerPolicy( $appointment, 'cancel' );
		}

		if ( ! $appointment->isCancellable() ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %s appointment status */
					esc_html__( 'Cannot cancel an appointment with status "%s".', 'ert-appointment' ),
					esc_html( $appointment->status->label() )
				)
			);
		}

		$appointment = $appointment->withStatus( AppointmentStatus::Cancelled, $reason );
		$appointment = $this->repository->save( $appointment );

		/**
		 * Filters a cancelled appointment before notifications are sent.
		 *
		 * @param Appointment $appointment
		 */
		$appointment = apply_filters( 'erta_before_cancel_notifications', $appointment );

		$this->notificationService->dispatch( 'appointment_cancelled', $appointment );
		$this->availabilityService->clearCache();

		/**
		 * Fires after an appointment is cancelled.
		 */
		do_action( 'erta_appointment_cancelled', $appointment );

		return $appointment;
	}

	/**
	 * Reschedules an appointment to a new date/time.
	 *
	 * @throws SlotNotAvailableException
	 * @throws RuntimeException
	 */
	public function reschedule( int $appointmentId, RescheduleDTO $dto, int $actorUserId, bool $verifiedCustomer = false ): Appointment {
		$original = $this->repository->findOrFail( $appointmentId );

		$role = $this->assertCanActOn( $original, $actorUserId, 'reschedule', $verifiedCustomer );
		if ( $role === 'customer' ) {
			$this->assertCustomerPolicy( $original, 'reschedule' );
		}

		if ( ! $original->isReschedulable() ) {
			throw new RuntimeException(
				esc_html__( 'This appointment cannot be rescheduled.', 'ert-appointment' )
			);
		}

		// With manual approval, a time picked by the customer needs a new approval,
		// even if the original appointment was already confirmed.
		$requiresApproval = $role === 'customer' && ! $this->settings->configForAppointment( $original )->autoConfirm();

		// Build the new appointment from the original before its status changes,
		// so a pending appointment stays pending after the move.
		$rescheduled = $original->reschedule( $dto, $requiresApproval );
		$this->assertSlotAvailable( $rescheduled );

		$original = $original->withStatus( AppointmentStatus::Rescheduled );
		$this->repository->save( $original );

		$rescheduled = $this->repository->save( $rescheduled );

		// The customer is told that the new time is confirmed only after approval.
		$this->notificationService->dispatch(
			$requiresApproval ? 'appointment_pending' : 'appointment_rescheduled',
			$rescheduled
		);
		$this->availabilityService->clearCache();

		do_action( 'erta_appointment_rescheduled', $rescheduled, $original );

		return $rescheduled;
	}

	/**
	 * Marks a confirmed appointment as completed after it has started.
	 *
	 * @throws RuntimeException When the appointment is not confirmed or has not started.
	 */
	public function complete( int $appointmentId ): Appointment {
		return $this->close( $appointmentId, AppointmentStatus::Completed, 'appointment_completed' );
	}

	/**
	 * Records that the customer of a confirmed appointment did not come.
	 *
	 * @throws RuntimeException When the appointment is not confirmed or has not started.
	 */
	public function markNoShow( int $appointmentId ): Appointment {
		return $this->close( $appointmentId, AppointmentStatus::NoShow, 'appointment_no_show' );
	}

	/**
	 * Deletes an appointment permanently and frees its time.
	 */
	public function delete( int $appointmentId ): bool {
		$deleted = $this->repository->delete( $appointmentId );
		$this->availabilityService->clearCache();

		return $deleted;
	}

	private function close( int $appointmentId, AppointmentStatus $status, string $event ): Appointment {
		$appointment = $this->repository->findOrFail( $appointmentId );

		if ( $appointment->status === $status ) {
			return $appointment; // Idempotent.
		}

		if ( $appointment->status !== AppointmentStatus::Confirmed || ! $appointment->hasStarted() ) {
			throw new RuntimeException(
				esc_html__( 'Only a confirmed appointment whose start time has passed can be closed.', 'ert-appointment' )
			);
		}

		$appointment = $this->repository->save( $appointment->withStatus( $status ) );

		$this->notificationService->dispatch( $event, $appointment );
		$this->availabilityService->clearCache();

		/**
		 * Fires after an appointment was closed: erta_appointment_completed or
		 * erta_appointment_no_show.
		 *
		 * @param Appointment $appointment
		 */
		do_action( 'erta_' . $event, $appointment );

		return $appointment;
	}

	// -------------------------------------------------------------------------
	// WP-Cron: reminder dispatch
	// -------------------------------------------------------------------------

	/**
	 * Dispatches due appointment reminders.
	 *
	 * Called hourly by the 'erta_send_reminders' WP-Cron event.
	 *
	 * Two reminder windows are checked on every run:
	 *  • 24-hour: appointments starting in 23h 00m – 24h 30m from now.
	 *  • 1-hour:  appointments starting in  0h 15m –  1h 30m from now.
	 *
	 * Each window is longer than the hour between two runs, so no appointment
	 * falls between them when WP-Cron runs a little late.
	 *
	 * Deduplication is handled at the repository level: an appointment only
	 * appears in the result if its notification event has NOT yet been logged.
	 */
	public function sendReminders(): void {
		$windows = array(
			array(
				'event'   => 'appointment_reminder_24h',
				'fromMin' => 23 * 60,        // 23 h 00 min
				'toMin'   => 24 * 60 + 30,   // 24 h 30 min
			),
			array(
				'event'   => 'appointment_reminder_1h',
				'fromMin' => 15,             //  0 h 15 min
				'toMin'   => 90,             //  1 h 30 min
			),
		);

		foreach ( $windows as $window ) {
			$appointments = $this->repository->findDueReminders(
				$window['fromMin'],
				$window['toMin'],
				$window['event']
			);

			foreach ( $appointments as $appointment ) {
				$this->notificationService->dispatch( $window['event'], $appointment );
			}
		}
	}

	// -------------------------------------------------------------------------
	// Validation helpers
	// -------------------------------------------------------------------------

	/**
	 * Throws if the time of a new or moved appointment is no longer free.
	 *
	 * @throws SlotNotAvailableException
	 */
	private function assertSlotAvailable( Appointment $appointment ): void {
		/**
		 * Filters whether the time of an appointment is free. Return a bool to
		 * decide, or null to check the booking calendar.
		 *
		 * @param bool|null   $available   Default null.
		 * @param Appointment $appointment The appointment to be saved. It has no ID yet; for a
		 *                                 moved appointment, rescheduledFrom is the original ID.
		 */
		$available = apply_filters( 'erta_slot_available', null, $appointment );

		if ( $available === null ) {
			$available = $this->availabilityService->hasSlot( $appointment->startDatetime );
		}

		if ( ! $available ) {
			throw new SlotNotAvailableException(
				esc_html__( 'The selected time slot is no longer available. Please choose another.', 'ert-appointment' )
			);
		}
	}

	/**
	 * Checks whether the acting user may cancel/reschedule and returns the role
	 * the action is taken in: 'admin', 'manager' or 'customer'.
	 *
	 * Admins can act on any appointment; users who were granted rights through
	 * the erta_user_can_manage_appointment filter act as managers; customers
	 * act on their own appointment, either logged in as the booking user or
	 * holding the signed manage link ($verifiedCustomer, see ManageLink).
	 *
	 * @throws RuntimeException
	 */
	private function assertCanActOn( Appointment $appointment, int $actorUserId, string $action, bool $verifiedCustomer = false ): string {
		if ( $actorUserId > 0 && user_can( $actorUserId, 'erta_manage_all' ) ) {
			return 'admin';
		}

		if ( $actorUserId > 0 && self::extensionAllows( $appointment, $actorUserId, $action ) ) {
			return 'manager';
		}

		if ( $verifiedCustomer || ( $actorUserId > 0 && $appointment->customerUserId === $actorUserId ) ) {
			return 'customer';
		}

		throw new RuntimeException(
			$action === 'cancel'
				? esc_html__( 'You do not have permission to cancel this appointment.', 'ert-appointment' )
				: esc_html__( 'You do not have permission to reschedule this appointment.', 'ert-appointment' )
		);
	}

	/**
	 * Whether a user who is not an administrator was granted the right to
	 * manage the appointment. Such users are not limited by the customer
	 * cancellation rules.
	 *
	 * Each action is asked about separately; granting one action does not
	 * grant another.
	 *
	 * @param string $action 'view', 'confirm', 'unconfirm', 'complete',
	 *                       'no_show', 'cancel' or 'reschedule'.
	 */
	public static function extensionAllows( Appointment $appointment, int $userId, string $action ): bool {
		if ( $userId <= 0 ) {
			return false;
		}
		/**
		 * Filters whether a user who is not an administrator may manage the
		 * appointment, for example a receptionist.
		 *
		 * @param bool        $allowed     Default false.
		 * @param Appointment $appointment The appointment.
		 * @param int         $userId      WordPress user ID.
		 * @param string      $action      'view', 'confirm', 'unconfirm', 'complete',
		 *                                 'no_show', 'cancel' or 'reschedule'. Answer for
		 *                                 this action only.
		 */
		return (bool) apply_filters( 'erta_user_can_manage_appointment', false, $appointment, $userId, $action );
	}

	/**
	 * Whether the customer may still cancel or reschedule the appointment
	 * online, according to the settings that apply to it.
	 *
	 * @param string $action 'cancel' or 'reschedule'.
	 */
	public function customerMay( Appointment $appointment, string $action ): bool {
		return $this->customerPolicyError( $appointment, $action ) === null;
	}

	/**
	 * @throws RuntimeException When the customer may not take the action.
	 */
	private function assertCustomerPolicy( Appointment $appointment, string $action ): void {
		$error = $this->customerPolicyError( $appointment, $action );
		if ( $error !== null ) {
			throw new RuntimeException( esc_html( $error ) );
		}
	}

	/**
	 * Settings that limit customer changes:
	 *  - cancellation_allowed      bool, default true
	 *  - rescheduling_allowed      bool, default true
	 *  - cancellation_policy_hours int,  default 0 — changes close this many
	 *    hours before the appointment starts (applies to both actions).
	 *
	 * @return string|null Customer-facing reason, or null when allowed.
	 */
	private function customerPolicyError( Appointment $appointment, string $action ): ?string {
		if ( $action === 'cancel' ? ! $appointment->isCancellable() : ! $appointment->isReschedulable() ) {
			return __( 'This appointment can no longer be changed.', 'ert-appointment' );
		}

		$config = $this->settings->configForAppointment( $appointment );

		if ( $action === 'cancel' && ! $config->getBool( 'cancellation_allowed', true ) ) {
			return __( 'Online cancellation is not available. Please contact us to cancel.', 'ert-appointment' );
		}
		if ( $action === 'reschedule' && ! $config->getBool( 'rescheduling_allowed', true ) ) {
			return __( 'Online rescheduling is not available. Please contact us to change the time.', 'ert-appointment' );
		}

		if ( $appointment->hasStarted() ) {
			return __( 'This appointment can no longer be changed.', 'ert-appointment' );
		}

		// Appointment times are stored as site-local wall-clock times.
		$now   = new DateTimeImmutable( (string) current_time( 'mysql' ) );
		$hours = max( 0, $config->getInt( 'cancellation_policy_hours', 0 ) );
		if ( $hours > 0 && $appointment->startDatetime->getTimestamp() - $now->getTimestamp() < $hours * HOUR_IN_SECONDS ) {
			return sprintf(
				/* translators: %d: number of hours */
				__( 'Online changes close %d h before the appointment. Please contact us.', 'ert-appointment' ),
				$hours
			);
		}

		return null;
	}
}
