<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Schedule;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- availability calculation intentionally reads plugin-owned custom tables.

use DateTimeImmutable;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Infrastructure\Cache\TransientCache;
use ERTAppointment\Settings\ResolvedConfig;
use ERTAppointment\Settings\SettingsManager;

/**
 * Computes available booking slots for the booking calendar on a given date.
 *
 * Working hours are read from the erta_working_hours table. If no DB record
 * exists the erta_settings.default_working_hours value is used as the
 * fallback. This mirrors the pattern used by loadBreaks() and
 * loadSpecialDay().
 *
 * Public surface:
 *  - getGeneralSlots(date)
 *  - getGeneralCalendar(from, to)
 *  - getFullDays(calendar)
 *  - computeSlots(date, config)
 *  - generateFromInputs(...) — pure slot calculation from given inputs.
 */
final class AvailabilityService {

	public function __construct(
		private readonly SlotGenerator $slotGenerator,
		private readonly SettingsManager $settings,
		private readonly AppointmentRepository $appointmentRepository,
		private readonly TransientCache $cache,
	) {}

	// -------------------------------------------------------------------------
	// Public API — booking calendar
	// -------------------------------------------------------------------------

	/**
	 * Returns available slots of the booking calendar on a date.
	 * Config is read from global scope only.
	 *
	 * @return list<TimeSlot>
	 */
	public function getGeneralSlots( DateTimeImmutable $date ): array {
		$dateStr  = $date->format( 'Y-m-d' );
		$cacheKey = "slots_general_{$dateStr}";

		return $this->cache->remember(
			$cacheKey,
			120,
			function () use ( $date, $dateStr ) {
				$globalConfig = $this->settings->globalConfig();

				return $this->computeSlots( $date, $globalConfig );
			}
		);
	}

	/**
	 * Returns a date → slot-count map for the booking calendar.
	 *
	 * @return array<string, int>
	 */
	public function getGeneralCalendar(
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array {
		$result  = array();
		$current = $from->setTime( 0, 0, 0 );
		$end     = $to->setTime( 0, 0, 0 );

		while ( $current <= $end ) {
			$slots                                 = $this->getGeneralSlots( $current );
			$result[ $current->format( 'Y-m-d' ) ] = count( $slots );
			$current                               = $current->modify( '+1 day' );
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Fully booked days
	// -------------------------------------------------------------------------

	/**
	 * Dates of a calendar map that are fully booked: open for bookings, but
	 * every time is taken. Days that are closed (no working hours, special day,
	 * outside the booking window, past the cutoff) are not included, so the
	 * widget can tell "full" from "closed".
	 *
	 * @param array<string, int> $calendar Date → free slot count, as returned by getGeneralCalendar().
	 * @return list<string>
	 */
	public function getFullDays( array $calendar ): array {
		$full = array();

		foreach ( $calendar as $dateStr => $freeCount ) {
			if ( (int) $freeCount > 0 ) {
				continue;
			}

			// Slots the day would have without any bookings. Independent of
			// bookings, so it can be cached longer than the slot lists.
			$possible = $this->cache->remember(
				"slots_general_possible_{$dateStr}",
				600,
				function () use ( $dateStr ) {
					$config = $this->settings->globalConfig();
					return count( $this->computeSlots( new DateTimeImmutable( (string) $dateStr ), $config, true ) );
				}
			);

			if ( (int) $possible > 0 ) {
				$full[] = (string) $dateStr;
			}
		}

		return $full;
	}

	// -------------------------------------------------------------------------
	// Core slot computation
	// -------------------------------------------------------------------------

	/**
	 * Computes the booking calendar's slots for a date.
	 *
	 * @return list<TimeSlot>
	 */
	public function computeSlots(
		DateTimeImmutable $date,
		ResolvedConfig $config,
		bool $ignoreBookings = false
	): array {
		$dateStr = $date->format( 'Y-m-d' );

		if ( ! $this->isWithinBookingWindow( $date, $config ) ) {
			return array();
		}

		$specialDay = $this->loadSpecialDay( $date );
		$dayOfWeek  = (int) $date->format( 'N' ); // ISO: 1=Mon … 7=Sun

		if ( $specialDay !== null ) {
			if ( (bool) $specialDay['is_closed'] ) {
				return array();
			}
			$hours = array(
				'start' => (string) $specialDay['custom_open_time'],
				'end'   => (string) $specialDay['custom_close_time'],
				'open'  => true,
			);
		} else {
			$hours = $this->loadWorkingHours( $dayOfWeek, $config );
		}

		$slots = $this->generateFromInputs(
			$date,
			$config,
			$hours,
			$this->loadBreaks( $dayOfWeek ),
			$ignoreBookings ? array() : $this->appointmentRepository->findBookedBlocks( $date ),
			$this->resolveSlotCapacity( $dateStr, $config )
		);

		/**
		 * Filters the booking calendar's slot list for a date.
		 *
		 * @param list<TimeSlot>  $slots
		 * @param string          $dateStr Date (Y-m-d).
		 * @param ResolvedConfig  $config  Settings used for the calculation.
		 */
		return apply_filters( 'erta_available_slots', $slots, $dateStr, $config );
	}

	/**
	 * Turns opening hours, breaks and booked blocks into bookable slots.
	 *
	 * This is a pure calculation: it reads nothing from the database, so
	 * extensions can reuse it with their own inputs.
	 *
	 * @param array{start: string, end: string, open?: bool}|null           $hours        Opening hours, or null when closed.
	 * @param list<array{start: string, end: string}>                       $breaks       Break times (H:i).
	 * @param list<array{start: DateTimeImmutable, end: DateTimeImmutable}> $bookedBlocks Taken time blocks.
	 * @param int                                                           $capacity     Bookings allowed per start time.
	 * @return list<TimeSlot>
	 */
	public function generateFromInputs(
		DateTimeImmutable $date,
		ResolvedConfig $config,
		?array $hours,
		array $breaks,
		array $bookedBlocks,
		int $capacity = 1
	): array {
		if ( $hours === null || ! ( $hours['open'] ?? true ) ) {
			return array(); // Non-working day.
		}

		$capacity     = max( 1, $capacity );
		$slotDuration = $config->slotDuration();
		$bufferAfter  = $config->bufferAfter();
		$interval     = max(
			$config->slotInterval(),
			$slotDuration + max( 0, $bufferAfter )
		);

		$slots = $this->slotGenerator->generate(
			date:          $date,
			openTime:      $hours['start'],
			closeTime:     $hours['end'],
			slotDuration:  $slotDuration,
			slotInterval:  $interval,
			bufferBefore:  0,
			bufferAfter:   $bufferAfter,
			minimumNotice: $config->minimumNotice(),
			breaks:        $breaks,
			bookedBlocks:  $capacity > 1 ? array() : $bookedBlocks,
		);

		if ( $capacity > 1 ) {
			$bookedCountByTime = $this->countBookedStartsByTime( $bookedBlocks );
			$slots             = array_values(
				array_filter(
					$slots,
					static fn( TimeSlot $slot ): bool => ( $bookedCountByTime[ $slot->time ] ?? 0 ) < $capacity
				)
			);
		}

		return $slots;
	}

	// -------------------------------------------------------------------------
	// Working hours
	// -------------------------------------------------------------------------

	/**
	 * Loads the opening hours for a day of the week from the
	 * erta_working_hours table, falling back to the default_working_hours
	 * setting when no row exists.
	 *
	 * @return array{start: string, end: string, open: bool}|null
	 */
	private function loadWorkingHours( int $dayOfWeek, ResolvedConfig $config ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT is_open, open_time, close_time FROM %i
				 WHERE scope = %s AND scope_id = %d AND day_of_week = %d
				 LIMIT 1',
				$wpdb->prefix . 'erta_working_hours',
				'global',
				0,
				$dayOfWeek
			),
			\ARRAY_A
		);

		if ( $row !== null ) {
			return array(
				'open'  => (bool) (int) $row['is_open'],
				'start' => (string) $row['open_time'],
				'end'   => (string) $row['close_time'],
			);
		}

		return $config->workingHoursForDay( $dayOfWeek );
	}

	// -------------------------------------------------------------------------
	// Capacity / booking-window helpers
	// -------------------------------------------------------------------------

	private function resolveSlotCapacity( string $dateStr, ResolvedConfig $config ): int {
		/**
		 * Filters how many appointments may share one slot start time.
		 *
		 * @param int            $capacity Default 1.
		 * @param string         $dateStr  Date (Y-m-d).
		 * @param ResolvedConfig $config   Settings used for the calculation.
		 */
		return max( 1, (int) apply_filters( 'erta_slot_capacity', 1, $dateStr, $config ) );
	}

	private function isWithinBookingWindow( DateTimeImmutable $date, ResolvedConfig $config ): bool {
		$target = $date->format( 'Y-m-d' );

		$start = $config->bookingStartDate();
		if ( $start !== '' && $target < $start ) {
			return false;
		}

		$end = $config->bookingEndDate();
		if ( $end !== '' && $target > $end ) {
			return false;
		}

		// "Maximum advance (days)": how far ahead customers may book. 0 = no limit.
		$maxDays = $config->maximumAdvanceDays();
		if ( $maxDays > 0 ) {
			$lastDay = ( new DateTimeImmutable( current_time( 'Y-m-d' ) ) )->modify( "+{$maxDays} days" )->format( 'Y-m-d' );
			if ( $target > $lastDay ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param list<array{start: DateTimeImmutable, end: DateTimeImmutable}> $bookedBlocks
	 * @return array<string, int>
	 */
	private function countBookedStartsByTime( array $bookedBlocks ): array {
		$counts = array();

		foreach ( $bookedBlocks as $block ) {
			if ( ! isset( $block['start'] ) || ! ( $block['start'] instanceof DateTimeImmutable ) ) {
				continue;
			}

			$time            = $block['start']->format( 'H:i' );
			$counts[ $time ] = ( $counts[ $time ] ?? 0 ) + 1;
		}

		return $counts;
	}

	// -------------------------------------------------------------------------
	// Special days & breaks
	// -------------------------------------------------------------------------

	/**
	 * Returns the special-day row (holiday or custom hours) for a date.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadSpecialDay( DateTimeImmutable $date ): ?array {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i
				 WHERE scope = %s AND ( scope_id = 0 OR scope_id IS NULL ) AND date = %s
				 LIMIT 1',
				$wpdb->prefix . 'erta_special_days',
				'global',
				$date->format( 'Y-m-d' )
			),
			\ARRAY_A
		);
	}

	/**
	 * Loads the breaks that apply on a day of the week.
	 *
	 * @return list<array{start: string, end: string}>
	 */
	private function loadBreaks( int $dayOfWeek ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT start_time, end_time FROM %i
				 WHERE scope = %s AND ( scope_id = 0 OR scope_id IS NULL )
				   AND (day_of_week IS NULL OR day_of_week = %d)',
				$wpdb->prefix . 'erta_breaks',
				'global',
				$dayOfWeek
			),
			\ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'start' => (string) $row['start_time'],
				'end'   => (string) $row['end_time'],
			),
			$rows
		);
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
