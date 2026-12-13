<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Schedule;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Domain\Schedule\SlotGenerator;
use ERTAppointment\Domain\Schedule\TimeSlot;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;
use ERTAppointment\Infrastructure\Cache\TransientCache;

/**
 * Covers the pure slot calculation (generateFromInputs), which needs no
 * database: opening hours, breaks and booked blocks.
 */
final class AvailabilityServiceTest extends TestCase
{
    private AvailabilityService $service;
    private DateTimeImmutable $date;

    protected function setUp(): void
    {
        $this->service = new AvailabilityService(
            slotGenerator:         new SlotGenerator(),
            // Final classes; the pure calculation never touches them.
            settings:              (new \ReflectionClass(SettingsManager::class))->newInstanceWithoutConstructor(),
            appointmentRepository: $this->createMock(AppointmentRepository::class),
            cache:                 (new \ReflectionClass(TransientCache::class))->newInstanceWithoutConstructor(),
        );
        $this->date = new DateTimeImmutable('2030-06-17'); // Monday, in the future
    }

    private function config(int $duration = 30, int $bufferAfter = 0): ResolvedConfig
    {
        return new ResolvedConfig([
            'slot_duration_minutes' => $duration,
            'buffer_after_minutes'  => $bufferAfter,
            'min_notice_hours'      => 0,
        ]);
    }

    /** @param list<TimeSlot> $slots */
    private function times(array $slots): array
    {
        return array_map(static fn(TimeSlot $s) => $s->time, $slots);
    }

    private function block(string $start, string $end): array
    {
        $d = $this->date->format('Y-m-d');
        return ['start' => new DateTimeImmutable("{$d} {$start}"), 'end' => new DateTimeImmutable("{$d} {$end}")];
    }

    public function test_closed_day_has_no_slots(): void
    {
        $this->assertSame([], $this->service->generateFromInputs($this->date, $this->config(), null, [], []));
        $this->assertSame([], $this->service->generateFromInputs(
            $this->date, $this->config(), ['open' => false, 'start' => '09:00', 'end' => '17:00'], [], []
        ));
    }

    public function test_slot_count_matches_working_hours(): void
    {
        // 09:00–17:00 = 16 slots of 30 minutes (no buffers, no breaks).
        $slots = $this->service->generateFromInputs(
            $this->date, $this->config(), ['open' => true, 'start' => '09:00', 'end' => '17:00'], [], []
        );
        $this->assertCount(16, $slots);
    }

    public function test_booked_block_is_excluded(): void
    {
        $slots = $this->service->generateFromInputs(
            $this->date,
            $this->config(),
            ['open' => true, 'start' => '09:00', 'end' => '12:00'],
            [],
            [$this->block('09:00', '09:30')]
        );
        $times = $this->times($slots);

        $this->assertNotContains('09:00', $times);
        $this->assertContains('09:30', $times);
    }

    public function test_buffer_after_spaces_the_slots(): void
    {
        $slots = $this->service->generateFromInputs(
            $this->date, $this->config(30, 15), ['open' => true, 'start' => '09:00', 'end' => '11:00'], [], []
        );
        $this->assertSame(['09:00', '09:45', '10:30'], $this->times($slots));
    }

    public function test_break_removes_slots(): void
    {
        $slots = $this->service->generateFromInputs(
            $this->date,
            $this->config(),
            ['open' => true, 'start' => '09:00', 'end' => '13:00'],
            [['start' => '12:00', 'end' => '13:00']],
            []
        );
        $this->assertNotContains('12:00', $this->times($slots));
        $this->assertContains('11:30', $this->times($slots));
    }
}
