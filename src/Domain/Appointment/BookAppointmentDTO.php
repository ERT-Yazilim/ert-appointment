<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;

/**
 * Data Transfer Object for creating a new appointment.
 * Constructed from sanitized REST API / form input.
 */
final class BookAppointmentDTO {

	public function __construct(
		public readonly ?int $providerId,
		public readonly ?int $departmentId,
		public readonly ?int $formId,
		public readonly ?int $customerUserId,
		public readonly string $customerName,
		public readonly string $customerEmail,
		public readonly ?string $customerPhone,
		public readonly DateTimeImmutable $startDatetime,
		public readonly int $durationMinutes,
		public readonly array $formData,
		public readonly ?string $notes,
		public readonly int $arrivalBufferMinutes,
	) {}
}
