<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Appointment;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentStatus;
use ERTAppointment\Domain\Appointment\RescheduleDTO;

/**
 * Moving an appointment must never get around manual approval.
 */
final class AppointmentRescheduleTest extends TestCase
{
    private function appointment(string $status): Appointment
    {
        return Appointment::fromRow([
            'id'               => 7,
            'customer_name'    => 'Test User',
            'customer_email'   => 'test@example.com',
            'start_datetime'   => '2030-06-17 10:00:00',
            'end_datetime'     => '2030-06-17 10:30:00',
            'duration_minutes' => 30,
            'status'           => $status,
            'created_at'       => '2030-06-01 09:00:00',
            'updated_at'       => '2030-06-01 09:00:00',
        ]);
    }

    /** @return array<string, array{string, bool, AppointmentStatus}> */
    public static function statusCases(): array
    {
        return [
            'pending stays pending'              => ['pending', false, AppointmentStatus::Pending],
            'pending, approval required'         => ['pending', true, AppointmentStatus::Pending],
            'confirmed stays confirmed'          => ['confirmed', false, AppointmentStatus::Confirmed],
            'confirmed goes back for approval'   => ['confirmed', true, AppointmentStatus::Pending],
        ];
    }

    #[DataProvider('statusCases')]
    public function test_status_after_reschedule(string $status, bool $requiresApproval, AppointmentStatus $expected): void
    {
        $new = $this->appointment($status)->reschedule(
            new RescheduleDTO(new DateTimeImmutable('2030-06-18 14:00:00')),
            $requiresApproval
        );

        $this->assertSame($expected, $new->status);
        $this->assertSame(7, $new->rescheduledFrom);
        $this->assertSame('2030-06-18 14:30', $new->endDatetime->format('Y-m-d H:i'));
    }
}
