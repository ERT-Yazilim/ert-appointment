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
 * Computes available booking slots for a provider (or mode) on a given date.
 *
 * Working hours are read from the erta_working_hours table (scope-aware:
 * global → department → provider, highest specificity wins). If no DB record
 * exists for a scope the erta_settings.default_working_hours value is used as
 * the ultimate fallback. This mirrors the pattern used by loadBreaks() and
 * loadSpecialDay().
 *
 * Public surface:
 *  - getAvailableSlots(providerId, date)         — provider_only / dept_with_provider
 *  - getAvailabilityCalendar(providerId, from, to)
 *  - getGeneralSlots(date)                        — general mode (no provider)
 *  - getGeneralCalendar(from, to)
 *  - getDepartmentSlots(departmentId, date)       — department_no_provider (Pro)
 *  - getDepartmentCalendar(departmentId, from, to)
 */
final class AvailabilityService {

	public function __construct(
		private readonly SlotGenerator $slotGenerator,
		private readonly SettingsManager $settings,
		private readonly AppointmentRepository $appointmentRepository,
		private readonly TransientCache $cache,
	) {}

	// -------------------------------------------------------------------------
	// Public API — provider-scoped (provider_only / department_with_provider)
	// -------------------------------------------------------------------------

	/**
	 * Returns available time slots for a specific provider on a given date.
	 * Used for booking modes: provider_only, department_with_provider.
	 *
	 * @return list<TimeSlot>
	 */
	public function getAvailableSlots( int $providerId, DateTimeImmutable $date ): array {
		$dateStr  = $date->format( 'Y-m-d' );
		$cacheKey = "slots_{$providerId}_{$dateStr}";

		return $this->cache->remember(
			$cacheKey,
			120,
			function () use ( $providerId, $date, $dateStr ) {
				$config = $this->settings->resolveForProvider( $providerId );
				return $this->computeSlots( $providerId, $date, $dateStr, $config );
			}
		);
	}

	/**
	 * Returns a date → slot-count map for a provider over a date range.
	 *
	 * @return array<string, int>
	 */
	public function getAvailabilityCalendar(
		int $providerId,
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array {
		$result  = array();
		$current = $from->setTime( 0, 0, 0 );
		$end     = $to->setTime( 0, 0, 0 );

		while ( $current <= $end ) {
			$slots                                 = $this->getAvailableSlots( $providerId, $current );
			$result[ $current->format( 'Y-m-d' ) ] = count( $slots );
			$current                               = $current->modify( '+1 day' );
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Public API — general mode (no department, no provider shown to customer)
	// -------------------------------------------------------------------------

	/**
	 * Returns available slots for general booking mode.
	 * Merges slots from all active providers; de-duplicates by time keeping
	 * the first provider available at each time.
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
				// General mode: use global config only, no provider/department filtering
				$globalSettings = $this->settings->getAll( 'global', null );
				$globalConfig   = new ResolvedConfig( $globalSettings, null );

				// Use providerId=0 for provider-less booking (findBookedBlocks will query WHERE provider_id IS NULL)
				$slots = $this->computeSlots( 0, $date, $dateStr, $globalConfig );

				return $slots;
			}
		);
	}

	/**
	 * Returns a date → slot-count map for general booking mode.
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
	// Public API — department mode (Pro: department_no_provider)
	// -------------------------------------------------------------------------

	/**
	 * Returns available slots for a department in department_no_provider mode.
	 * Merges slots from all providers in the department; de-duplicates by time.
	 * Internal provider assignment is not exposed to callers.
	 *
	 * @return list<array{time: string, datetime: string, duration_minutes: int, available: bool, provider_id: int}>
	 */
	public function getDepartmentSlots( int $departmentId, DateTimeImmutable $date ): array {
		$dateStr  = $date->format( 'Y-m-d' );
		$cacheKey = "slots_dept_{$departmentId}_{$dateStr}";

		return $this->cache->remember(
			$cacheKey,
			120,
			function () use ( $departmentId, $date, $dateStr ) {
				// department_no_provider mode: use department config, no provider filtering
				$departmentConfig = $this->settings->resolveForDepartment( $departmentId );

				// Use providerId=0 for provider-less booking
				// findBookedBlocks will query WHERE provider_id IS NULL
				$slots = $this->computeSlots( 0, $date, $dateStr, $departmentConfig );

				// Convert to array format with internal provider_id for booking
				$result = array();
				foreach ( $slots as $slot ) {
					$arr                = $slot->toArray();
					$arr['provider_id'] = 0; // Provider-less, internal assignment only
					$result[]          = $arr;
				}

				return $result;
			}
		);
	}

	/**
	 * Returns a date → slot-count map for a department.
	 *
	 * @return array<string, int>
	 */
	public function getDepartmentCalendar(
		int $departmentId,
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array {
		$result  = array();
		$current = $from->setTime( 0, 0, 0 );
		$end     = $to->setTime( 0, 0, 0 );

		while ( $current <= $end ) {
			$slots                                 = $this->getDepartmentSlots( $departmentId, $current );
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
	 * @param string             $scope    'provider', 'department' or 'general'.
	 * @param int                $scopeId  Provider or department ID (0 for general).
	 * @param array<string, int> $calendar Date → free slot count, as returned by the *Calendar() methods.
	 * @return list<string>
	 */
	public function getFullDays( string $scope, int $scopeId, array $calendar ): array {
		$full = array();

		foreach ( $calendar as $dateStr => $freeCount ) {
			if ( (int) $freeCount > 0 ) {
				continue;
			}

			// Slots the day would have without any bookings. Independent of
			// bookings, so it can be cached longer than the slot lists.
			$possible = $this->cache->remember(
				$this->possibleSlotsCacheKey( $scope, $scopeId, $dateStr ),
				600,
				function () use ( $scope, $scopeId, $dateStr ) {
					$date = new DateTimeImmutable( $dateStr );
					if ( $scope === 'provider' ) {
						$config = $this->settings->resolveForProvider( $scopeId );
						return count( $this->computeSlots( $scopeId, $date, $dateStr, $config, true ) );
					}
					if ( $scope === 'department' ) {
						$config = $this->settings->resolveForDepartment( $scopeId );
						return count( $this->computeSlots( 0, $date, $dateStr, $config, true ) );
					}
					$config = new ResolvedConfig( $this->settings->getAll( 'global', null ), null );
					return count( $this->computeSlots( 0, $date, $dateStr, $config, true ) );
				}
			);

			if ( (int) $possible > 0 ) {
				$full[] = (string) $dateStr;
			}
		}

		return $full;
	}

	/**
	 * Same prefixes as the slot lists, so saving working hours clears it too.
	 */
	private function possibleSlotsCacheKey( string $scope, int $scopeId, string $dateStr ): string {
		return match ( $scope ) {
			'provider'   => "slots_{$scopeId}_possible_{$dateStr}",
			'department' => "slots_dept_{$scopeId}_possible_{$dateStr}",
			default      => "slots_general_possible_{$dateStr}",
		};
	}

	// -------------------------------------------------------------------------
	// Core slot computation (shared by all modes)
	// -------------------------------------------------------------------------

	/**
	 * Computes slots for a provider on a date using the given config.
	 * This is the single source-of-truth for slot generation.
	 *
	 * @return list<TimeSlot>
	 */
	private function computeSlots(
		?int $providerId,
		DateTimeImmutable $date,
		string $dateStr,
		ResolvedConfig $config,
		bool $ignoreBookings = false
	): array {
		// For provider-less bookings (dept_no_provider, mode=none), providerId
		// is null. Internal helpers accept 0 as a "no provider" sentinel that
		// causes them to fall through to the global/department scope.
		$effectiveProviderId   = $providerId ?? 0;
		$departmentId = $config->departmentId();

		// Validate booking mode constraints
		$globalMode = \sanitize_key( (string) $this->settings->getGlobal( 'booking_mode', '' ) );

		// department_with_provider mode requires providerId (departmentId is optional for validation)
		if ( $globalMode === 'department_with_provider' ) {
			if ( $effectiveProviderId === 0 ) {
				return array(); // Invalid state - cannot generate slots
			}
			// Note: Department validation is handled at the frontend/API level
			// Here we focus on slot generation logic
		}

		// department_no_provider mode requires departmentId but no providerId
		if ( $globalMode === 'department_no_provider' ) {
			if ( $departmentId === null ) {
				return array(); // Invalid state - cannot generate slots
			}
			if ( $effectiveProviderId !== 0 ) {
				return array(); // Invalid state - should be provider-less
			}
		}

		// provider_only mode requires providerId but no departmentId
		if ( $globalMode === 'provider_only' ) {
			if ( $effectiveProviderId === 0 ) {
				return array(); // Invalid state - cannot generate slots
			}
			// departmentId can be null or ignored in provider_only mode
		}

		// general mode requires neither providerId nor departmentId
		if ( $globalMode === 'general' ) {
			if ( $effectiveProviderId !== 0 ) {
				return array(); // Invalid state - should be provider-less
			}
			// departmentId should be null in general mode
		}

		$slotCapacity = $this->resolveSlotCapacity( $effectiveProviderId, $dateStr, $config );
		$slotDuration = $config->slotDuration();
		$bufferAfter  = $config->bufferAfter();
		$effectiveSlotInterval = max(
			$config->slotInterval(),
			$slotDuration + max( 0, $bufferAfter )
		);

		if ( ! $this->isWithinBookingWindow( $date, $config ) ) {
			return array();
		}

		// Special-day override (holiday / custom hours).
		$specialDay = $this->loadSpecialDay( $effectiveProviderId, $date, $config );
		if ( $specialDay !== null && (bool) $specialDay['is_closed'] ) {
			return array();
		}

		$dayOfWeek = (int) $date->format( 'N' ); // ISO: 1=Mon … 7=Sun

		// Working hours: prefer DB record, fallback to default_working_hours setting.
		if ( $specialDay !== null ) {
			$hours = array(
				'start' => $specialDay['custom_open_time'],
				'end'   => $specialDay['custom_close_time'],
				'open'  => true,
			);
		} else {
			$hours = $this->loadWorkingHoursFromDb( $effectiveProviderId, $dayOfWeek, $config );
		}

		if ( $hours === null || ! ( $hours['open'] ?? true ) ) {
			return array(); // Non-working day.
		}

		$breaks       = $this->loadBreaks( $effectiveProviderId, $date, $config, $dayOfWeek );
		// findBookedBlocks accepts null to query provider-less appointments.
		// Pass departmentId from config for department_no_provider mode filtering
		$departmentId = $config->departmentId();
		$bookedBlocks = $ignoreBookings
			? array()
			: $this->appointmentRepository->findBookedBlocks( $effectiveProviderId, $date, $departmentId );
		$bookedBlocksForGenerator = $slotCapacity > 1 ? array() : $bookedBlocks;

		$slots = $this->slotGenerator->generate(
			date:          $date,
			openTime:      $hours['start'],
			closeTime:     $hours['end'],
			slotDuration:  $slotDuration,
			slotInterval:  $effectiveSlotInterval,
			bufferBefore:  0,
			bufferAfter:   $bufferAfter,
			minimumNotice: $config->minimumNotice(),
			breaks:        $breaks,
			bookedBlocks:  $bookedBlocksForGenerator,
		);

		if ( $slotCapacity > 1 ) {
			$bookedCountByTime = $this->countBookedStartsByTime( $bookedBlocks );
			$slots = array_values(
				array_filter(
					$slots,
					static fn( TimeSlot $slot ): bool => ( $bookedCountByTime[ $slot->time ] ?? 0 ) < $slotCapacity
				)
			);
		}

		/**
		 * Filter: allows Pro / third-party code to modify the slot list.
		 *
		 * @param list<TimeSlot> $slots
		 * @param int            $providerId
		 * @param string         $dateStr
		 */
		return apply_filters( 'erta_available_slots', $slots, $effectiveProviderId, $dateStr );
	}

	// -------------------------------------------------------------------------
	// Working hours from DB (SORUN 3 fix)
	// -------------------------------------------------------------------------

	/**
	 * Loads working hours for a day-of-week from erta_working_hours table.
	 *
	 * Priority (highest wins): provider > department > global.
	 * If no DB record exists at any scope level, falls back to the
	 * erta_settings.default_working_hours seed value.
	 *
	 * Returns array{start: string, end: string, open: bool}|null.
	 * Returns null only when the global fallback also has no entry.
	 *
	 * @return array{start: string, end: string, open: bool}|null
	 */
	private function loadWorkingHoursFromDb( int $providerId, int $dayOfWeek, ResolvedConfig $config ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'erta_working_hours';

		// Build scope priority list: most-specific first.
		$scopes = array(
			array( 'provider', $providerId ),
			array( 'department', $config->departmentId() ),
			array( 'global', 0 ),
		);

		foreach ( $scopes as [ $scope, $scopeId ] ) {
			if ( $scopeId === null ) {
				continue; // No department assigned — skip department scope.
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is safe.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT is_open, open_time, close_time FROM %i
                     WHERE scope = %s AND scope_id = %d AND day_of_week = %d
                     LIMIT 1',
					$table,
					$scope,
					$scopeId,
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
		}

		// ── Fallback: erta_settings.default_working_hours ────────────────────
		// This is the seed value from Installer::seedDefaultSettings().
		// It uses 'open'/'start'/'end' keys (different from DB columns).
		return $config->workingHoursForDay( $dayOfWeek );
	}

	// -------------------------------------------------------------------------
	// Provider / department ID helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns IDs of all active providers (used by general mode).
	 *
	 * @return list<int>
	 */
	private function getAllActiveProviderIds(): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			"SELECT id FROM {$wpdb->prefix}erta_providers ORDER BY id ASC"
		);
		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * Returns IDs of all providers belonging to a department.
	 *
	 * @return list<int>
	 */
	private function getProviderIdsForDepartment( int $departmentId ): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}erta_providers WHERE department_id = %d ORDER BY id ASC",
				$departmentId
			)
		);
		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * Returns the department ID for a specific provider.
	 *
	 * @return int|null
	 */
	private function getProviderDepartmentId( int $providerId ): ?int {
		global $wpdb;
		$deptId = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT department_id FROM {$wpdb->prefix}erta_providers WHERE id = %d",
				$providerId
			)
		);
		return $deptId ? (int) $deptId : null;
	}

	// -------------------------------------------------------------------------
	// Capacity / booking-window helpers
	// -------------------------------------------------------------------------

	private function resolveSlotCapacity( int $providerId, string $dateStr, ResolvedConfig $config ): int {
		/**
		 * Filters how many appointments may share one slot start time.
		 * Core books one appointment per slot; add-ons may raise this.
		 *
		 * @param int            $capacity   Default 1.
		 * @param int            $providerId Provider being queried.
		 * @param string         $dateStr    Date (Y-m-d).
		 * @param ResolvedConfig $config     Effective settings for the request.
		 */
		return max( 1, (int) apply_filters( 'erta_slot_capacity', 1, $providerId, $dateStr, $config ) );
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
	// Special days & breaks (scope-aware DB reads)
	// -------------------------------------------------------------------------

	/**
	 * Checks for a special-day row (priority: provider > department > global).
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadSpecialDay( int $providerId, DateTimeImmutable $date, ResolvedConfig $config ): ?array {
		global $wpdb;
		$table   = $wpdb->prefix . 'erta_special_days';
		$dateStr = $date->format( 'Y-m-d' );

		$scopes = array(
			array( 'provider', $providerId ),
			array( 'department', $config->departmentId() ),
			array( 'global', null ),
		);

		foreach ( $scopes as [ $scope, $scopeId ] ) {
			if ( $scopeId === null && $scope !== 'global' ) {
				continue;
			}

			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i
                     WHERE scope = %s AND scope_id <=> %d AND date = %s
                     LIMIT 1',
					$table,
					$scope,
					$scopeId,
					$dateStr
				),
				\ARRAY_A
			);

			if ( $row !== null ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Loads all applicable breaks for a provider on a day-of-week.
	 * Merges all scopes (global + department + provider) additively.
	 *
	 * @return list<array{start: string, end: string}>
	 */
	private function loadBreaks( int $providerId, DateTimeImmutable $date, ResolvedConfig $config, int $dayOfWeek ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'erta_breaks';

		$scopeParts = array(
			array( 'global', null ),
			array( 'department', $config->departmentId() ),
			array( 'provider', $providerId ),
		);

		$allBreaks = array();

		foreach ( $scopeParts as [ $scope, $scopeId ] ) {
			if ( $scopeId === null && $scope !== 'global' ) {
				continue;
			}

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
                     WHERE scope = %s AND scope_id <=> %d
                       AND (day_of_week IS NULL OR day_of_week = %d)',
					$table,
					$scope,
					$scopeId,
					$dayOfWeek
				),
				\ARRAY_A
			);

			foreach ( $rows as $row ) {
				$allBreaks[] = array(
					'start' => $row['start_time'],
					'end'   => $row['end_time'],
				);
			}
		}

		return $allBreaks;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
