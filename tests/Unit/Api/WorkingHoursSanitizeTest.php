<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Api;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Api\Controllers\WorkingHoursApiController as Schedule;

final class WorkingHoursSanitizeTest extends TestCase
{
    public function test_hours_keep_one_row_per_weekday_and_drop_unknown_days(): void
    {
        $rows = Schedule::sanitizeHours([
            ['day_of_week' => 1, 'is_open' => true, 'open_time' => '08:30', 'close_time' => '12:00'],
            ['day_of_week' => 1, 'is_open' => true, 'open_time' => '10:00:00', 'close_time' => '12:00:00'],
            ['day_of_week' => 9, 'is_open' => true, 'open_time' => '10:00', 'close_time' => '12:00'],
            'nonsense',
        ]);

        $this->assertSame(
            [['day_of_week' => 1, 'is_open' => 1, 'open_time' => '10:00', 'close_time' => '12:00']],
            $rows
        );
    }

    public function test_closed_day_may_have_any_times(): void
    {
        $rows = Schedule::sanitizeHours([['day_of_week' => 7, 'is_open' => false, 'open_time' => '17:00', 'close_time' => '09:00']]);
        $this->assertSame(0, $rows[0]['is_open']);
    }

    public function test_closing_before_opening_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Schedule::sanitizeHours([['day_of_week' => 1, 'is_open' => true, 'open_time' => '17:00', 'close_time' => '09:00']]);
    }

    public function test_break_without_a_weekday_applies_every_day(): void
    {
        $rows = Schedule::sanitizeBreaks([['name' => 'Lunch', 'day_of_week' => '', 'start_time' => '12:00', 'end_time' => '12:30']]);
        $this->assertNull($rows[0]['day_of_week']);
    }

    public function test_special_days_need_a_real_date(): void
    {
        $rows = Schedule::sanitizeSpecialDays([
            ['date' => '2030-02-30', 'is_closed' => true],
            ['date' => '2030-04-23', 'name' => 'Holiday', 'is_closed' => true],
        ]);
        $this->assertSame(['2030-04-23'], array_column($rows, 'date'));
    }
}
