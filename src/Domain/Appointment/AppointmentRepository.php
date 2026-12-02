<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;

/**
 * Contract for appointment persistence.
 * The concrete implementation lives in the Infrastructure layer.
 */
interface AppointmentRepository {

	/**
	 * Finds an appointment by its ID.
	 * Returns null if not found.
	 */
	public function findById( int $id ): ?Appointment;

	/**
	 * Finds an appointment or throws if not found.
	 *
	 * @throws \RuntimeException
	 */
	public function findOrFail( int $id ): Appointment;

	/**
	 * Returns all appointments for a provider within a date range.
	 *
	 * @return list<Appointment>
	 */
	public function findByProvider(
		int $providerId,
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array;

	/**
	 * Returns booked time blocks for a provider (or provider-less scope) on a given date.
	 * Used by AvailabilityService to exclude already-booked times from slot generation.
	 *
	 * @param int|null $providerId    Specific provider ID, or null/0 for provider-less appointments
	 *                                 (department_no_provider with assignment = none).
	 * @param int|null $departmentId  Department ID for department_no_provider mode filtering
	 * @return list<array{start: DateTimeImmutable, end: DateTimeImmutable}>
	 */
	public function findBookedBlocks( ?int $providerId, DateTimeImmutable $date, ?int $departmentId = null ): array;

	/**
	 * Returns appointments for a customer email (all time).
	 *
	 * @param AppointmentStatus[]|null $statuses  Filter by statuses; null = all.
	 * @return list<Appointment>
	 */
	public function findByCustomerEmail( string $email, ?array $statuses = null ): array;

	/**
	 * Returns upcoming appointments across all providers (for admin dashboard).
	 *
	 * @return list<Appointment>
	 */
	public function findUpcoming( int $limit = 50 ): array;

	/**
	 * Returns confirmed appointments whose reminder is due within the given window.
	 *
	 * Used by the WP-Cron 'erta_send_reminders' job to dispatch 24-hour and
	 * 1-hour reminder notifications. The implementation must guarantee
	 * idempotency: an appointment is returned only once per reminder type per
	 * run. Deduplication is delegated to the notification log — if
	 * 'appointment_reminder_24h' has already been sent for an appointment it
	 * will not appear in the list for the 24-hour window.
	 *
	 * @param int $windowFromMinutes  Start of the reminder window (minutes from now).
	 * @param int $windowToMinutes    End of the reminder window (minutes from now).
	 * @param string $notificationEvent  Event key, e.g. 'appointment_reminder_24h'.
	 * @return list<Appointment>
	 */
	public function findDueReminders(
		int $windowFromMinutes,
		int $windowToMinutes,
		string $notificationEvent
	): array;

	/**
	 * Saves (insert or update) an appointment.
	 * Returns the appointment with its database ID populated.
	 */
	public function save( Appointment $appointment ): Appointment;

	/**
	 * Deletes an appointment permanently (use with caution — prefer status changes).
	 */
	public function delete( int $id ): bool;

	/**
	 * Counts appointments grouped by status for a given date range.
	 *
	 * @return array<string, int>  ['pending' => 3, 'confirmed' => 12, ...]
	 */
	public function countByStatus( DateTimeImmutable $from, DateTimeImmutable $to ): array;

	/**
	 * Paginated list with optional filters — used by admin appointment list page.
	 *
	 * @param array<string, mixed> $filters
	 * @return array{items: list<Appointment>, total: int}
	 */
	public function paginate( int $page, int $perPage, array $filters = array() ): array;
}
