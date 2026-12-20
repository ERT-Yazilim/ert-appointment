<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Appointment;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentStatus;
use ERTAppointment\Domain\Appointment\BookAppointmentDTO;

final class AppointmentTest extends TestCase
{
    private function book(string $start = '2030-06-17 10:00:00', int $duration = 30): Appointment
    {
        return Appointment::create(new BookAppointmentDTO(
            startDatetime:        new DateTimeImmutable($start),
            durationMinutes:      $duration,
            customerName:         'Test User',
            customerEmail:        'test@example.com',
            customerPhone:        null,
            customerUserId:       null,
            notes:                null,
            formId:               null,
            formData:             [],
            arrivalBufferMinutes: 0,
        ));
    }

    public function test_a_new_appointment_is_pending_and_has_an_end(): void
    {
        $appt = $this->book(duration: 45);

        $this->assertNull($appt->id);
        $this->assertSame(AppointmentStatus::Pending, $appt->status);
        $this->assertSame('2030-06-17 10:45', $appt->endDatetime->format('Y-m-d H:i'));
    }

    public function test_with_status_returns_a_copy(): void
    {
        $appt      = $this->book();
        $cancelled = $appt->withStatus(AppointmentStatus::Cancelled, 'Schedule conflict');

        $this->assertSame(AppointmentStatus::Cancelled, $cancelled->status);
        $this->assertSame('Schedule conflict', $cancelled->cancellationReason);
        $this->assertFalse($cancelled->isCancellable());
        $this->assertSame(AppointmentStatus::Pending, $appt->status);
    }

    public function test_date_and_time_keep_the_stored_wall_clock(): void
    {
        $appt = $this->book();

        $this->assertSame('2030-06-17', $appt->formattedDate('Y-m-d'));
        $this->assertSame('10:00', $appt->formattedTime('H:i'));
    }

    public function test_has_started_uses_the_site_clock(): void
    {
        $appt = $this->book();

        $GLOBALS['erta_test_now'] = '2030-06-17 09:59:59';
        $this->assertFalse($appt->hasStarted());
        $this->assertTrue($appt->isUpcoming());

        $GLOBALS['erta_test_now'] = '2030-06-17 10:00:00';
        $this->assertTrue($appt->hasStarted());
        $this->assertFalse($appt->isUpcoming());

        unset($GLOBALS['erta_test_now']);
    }

    public function test_the_stored_row_has_only_plugin_columns(): void
    {
        $this->assertSame(
            [
                'form_id', 'customer_user_id', 'customer_name', 'customer_email', 'customer_phone',
                'start_datetime', 'end_datetime', 'duration_minutes', 'status', 'form_data', 'notes',
                'internal_notes', 'cancellation_reason', 'rescheduled_from', 'arrival_buffer_minutes',
            ],
            array_keys($this->book()->toArray())
        );
    }
}
