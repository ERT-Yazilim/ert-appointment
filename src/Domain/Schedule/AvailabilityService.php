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
 * Opening hours, breaks and special days come from the tables edited on the
 * Working Hours screen; a weekday without a record is closed.
 *
 * Public surface:
 *  - getSlots(date)
 *  - getCalendar(from, to)
 *  - getFullDays(calendar)
 *  - hasSlot(start)
 *  - computeSlots(date, config)
 *  - generateFromInputs(...) — pure slot calculation from given inputs.
 *  - clearCache()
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
	 *
	 * @return list<TimeSlot>
	 */
	public function getSlots( DateTimeImmutable $date ): array {
		return $this->cache->remember(
			'slots_' . $date->format( 'Y-m-d' ),
			120,
			fn() => $this->computeSlots( $date, $this->settings->config() )
		);
	}

	/**
	 * Whether the booking calendar offers the start time. Computed without
	 * the cache, so a time taken moments ago is not reported as free.
	 */
	public function hasSlot( DateTimeImmutable $start ): bool {
		$time = $start->format( 'H:i' );

		foreach ( $this->computeSlots( $start->setTime( 0, 0, 0 ), $this->settings->config() ) as $slot ) {
			if ( $slot->time === $time ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns a date → slot-count map for the booking calendar.
	 *
	 * @return array<string, int>
	 */
	public function getCalendar(
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array {
		$result  = array();
		$current = $from->setTime( 0, 0, 0 );
		$end     = $to->setTime( 0, 0, 0 );

		while ( $current <= $end ) {
			$slots                                 = $this->getSlots( $current );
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
	 * @param array<string, int> $calendar Date → free slot count, as returned by getCalendar().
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
				"slots_possible_{$dateStr}",
				600,
				function () use ( $dateStr ) {
					return count( $this->computeSlots( new DateTimeImmutable( (string) $dateStr ), $this->settings->config(), true ) );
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
			$hours = $this->loadWorkingHours( $dayOfWeek );
		}

		$bookedBlocks = array();
		if ( ! $ignoreBookings ) {
			/**
			 * Filters the time blocks that count as taken on a day. Use it to
			 * close times that are busy elsewhere or to leave out appointments
			 * that do not occupy the booking calendar.
			 *
			 * @param list<array{id: int, start: DateTimeImmutable, end: DateTimeImmutable}> $bookedBlocks Booked appointments.
			 * @param string                                                                 $dateStr      Date (Y-m-d).
			 * @param ResolvedConfig                                                         $config       Settings used for the calculation.
			 */
			$bookedBlocks = (array) apply_filters( 'erta_booked_blocks', $this->appointmentRepository->findBookedBlocks( $date ), $dateStr, $config );
		}

		$slots = $this->generateFromInputs(
			$date,
			$config,
			$hours,
			$this->loadBreaks( $dayOfWeek ),
			$bookedBlocks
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
	 * This is a pure calculation: it reads nothing from the database.
	 *
	 * @param array{start: string, end: string, open?: bool}|null           $hours        Opening hours, or null when closed.
	 * @param list<array{start: string, end: string}>                       $breaks       Break times (H:i).
	 * @param list<array{start: DateTimeImmutable, end: DateTimeImmutable}> $bookedBlocks Taken time blocks.
	 * @return list<TimeSlot>
	 */
	public function generateFromInputs(
		DateTimeImmutable $date,
		ResolvedConfig $config,
		?array $hours,
		array $breaks,
		array $bookedBlocks
	): array {
		if ( $hours === null || ! ( $hours['open'] ?? true ) ) {
			return array(); // Non-working day.
		}

		$slotDuration = $config->slotDuration();
		$bufferAfter  = $config->bufferAfter();

		return $this->slotGenerator->generate(
			date:          $date,
			openTime:      $hours['start'],
			closeTime:     $hours['end'],
			slotDuration:  $slotDuration,
			slotInterval:  $slotDuration + $bufferAfter,
			bufferAfter:   $bufferAfter,
			minimumNotice: $config->minimumNotice(),
			breaks:        $breaks,
			bookedBlocks:  $bookedBlocks,
		);
	}

	// -------------------------------------------------------------------------
	// Working hours
	// -------------------------------------------------------------------------

	/**
	 * Loads the opening hours for a day of the week.
	 *
	 * @return array{start: string, end: string, open: bool}|null
	 */
	private function loadWorkingHours( int $dayOfWeek ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT is_open, open_time, close_time FROM %i WHERE day_of_week = %d',
				$wpdb->prefix . 'erta_working_hours',
				$dayOfWeek
			),
			\ARRAY_A
		);

		return $row === null ? null : array(
			'open'  => (bool) (int) $row['is_open'],
			'start' => (string) $row['open_time'],
			'end'   => (string) $row['close_time'],
		);
	}

	// -------------------------------------------------------------------------
	// Booking window
	// -------------------------------------------------------------------------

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
				'SELECT * FROM %i WHERE date = %s',
				$wpdb->prefix . 'erta_special_days',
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
				'SELECT start_time, end_time FROM %i WHERE day_of_week IS NULL OR day_of_week = %d',
				$wpdb->prefix . 'erta_breaks',
				$dayOfWeek
			),
			\ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'start' => (string) $row['start_time'],
				'end'   => (string) $row['end_time'],
			),
			(array) $rows
		);
	}

	// -------------------------------------------------------------------------
	// Cache
	// -------------------------------------------------------------------------

	/**
	 * Drops all cached slot lists, after a booking or a change to the opening
	 * hours or settings.
	 */
	public function clearCache(): void {
		$this->cache->deleteByPrefix( 'slots_' );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
