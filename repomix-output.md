# Repomix Output - Modified Files

## File 1: src/Domain/Schedule/AvailabilityService.php

```php
<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Schedule;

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
 * global -> department -> provider, highest specificity wins). If no DB record
 * exists for a scope the erta_settings.default_working_hours value is used as
 * the ultimate fallback. This mirrors the pattern used by loadBreaks() and
 * loadSpecialDay().
 *
 * Public surface:
 *  - getAvailableSlots(providerId, date)         - provider_only / dept_with_provider
 *  - getAvailabilityCalendar(providerId, from, to)
 *  - getGeneralSlots(date)                        - general mode (no provider)
 *  - getGeneralCalendar(from, to)
 *  - getDepartmentSlots(departmentId, date)       - department_no_provider (Pro)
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
	// Public API - provider-scoped (provider_only / department_with_provider)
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
	 * Returns a date -> slot-count map for a provider over a date range.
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
	// Public API - general mode (no department, no provider shown to customer)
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

				error_log("ERT Debug - getGeneralSlots: Generated " . count($slots) . " slots for general mode");
				return $slots;
			}
		);
	}

	/**
	 * Returns a date -> slot-count map for general booking mode.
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
	// Public API - department mode (Pro: department_no_provider)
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

				error_log("ERT Debug - getDepartmentSlots: Generated " . count($result) . " slots for department {$departmentId}");
				return $result;
			}
		);
	}

	/**
	 * Returns a date -> slot-count map for a department.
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
		ResolvedConfig $config
	): array {
		// For provider-less bookings (dept_no_provider, mode=none), providerId
		// is null. Internal helpers accept 0 as a "no provider" sentinel that
		// causes them to fall through to the global/department scope.
		$effectiveProviderId   = $providerId ?? 0;
		$departmentId = $config->departmentId();

		// Validate booking mode constraints
		$globalMode = \sanitize_key( (string) $this->settings->getGlobal( 'booking_mode', '' ) );
		
		error_log("ERT Debug - computeSlots Validation: Mode={$globalMode}, ProviderId={$effectiveProviderId}, DepartmentId=" . ($departmentId ?? 'NULL'));

		// department_with_provider mode requires providerId (departmentId is optional for validation)
		if ( $globalMode === 'department_with_provider' ) {
			if ( $effectiveProviderId === 0 ) {
				error_log("ERT Debug - department_with_provider mode validation failed: ProviderId={$effectiveProviderId}");
				return array(); // Invalid state - cannot generate slots
			}
			// Note: Department validation is handled at the frontend/API level
			// Here we focus on slot generation logic
		}

		// department_no_provider mode requires departmentId but no providerId
		if ( $globalMode === 'department_no_provider' ) {
			if ( $departmentId === null ) {
				error_log("ERT Debug - department_no_provider mode validation failed: DepartmentId is NULL");
				return array(); // Invalid state - cannot generate slots
			}
			if ( $effectiveProviderId !== 0 ) {
				error_log("ERT Debug - department_no_provider mode validation failed: ProviderId should be 0 but is {$effectiveProviderId}");
				return array(); // Invalid state - should be provider-less
			}
		}

		// provider_only mode requires providerId but no departmentId
		if ( $globalMode === 'provider_only' ) {
			if ( $effectiveProviderId === 0 ) {
				error_log("ERT Debug - provider_only mode validation failed: ProviderId is 0");
				return array(); // Invalid state - cannot generate slots
			}
			// departmentId can be null or ignored in provider_only mode
		}

		// general mode requires neither providerId nor departmentId
		if ( $globalMode === 'general' ) {
			if ( $effectiveProviderId !== 0 ) {
				error_log("ERT Debug - general mode validation failed: ProviderId should be 0 but is {$effectiveProviderId}");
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

		$dayOfWeek = (int) $date->format( 'N' ); // ISO: 1=Mon  7=Sun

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
		$bookedBlocks = $this->appointmentRepository->findBookedBlocks( $effectiveProviderId, $date, $departmentId );
		$bookedBlocksForGenerator = $slotCapacity > 1 ? array() : $bookedBlocks;

		error_log("ERT Debug - computeSlots: ProviderId {$effectiveProviderId}, Date {$dateStr}, Slot Capacity: {$slotCapacity}");
		error_log("ERT Debug - computeSlots: Booked Blocks Count: " . count($bookedBlocks) . ", For Generator: " . count($bookedBlocksForGenerator));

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

		error_log("ERT Debug - computeSlots: Generated " . count($slots) . " slots before capacity filtering");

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
				continue; // No department assigned - skip department scope.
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

		//  Fallback: erta_settings.default_working_hours 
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
		$capacity = max( 1, (int) $config->slotCapacity() );
		$enabled  = (bool) apply_filters( 'erta_enable_slot_capacity', false, $providerId, $dateStr, $capacity );
		return $enabled ? $capacity : 1;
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

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table}
                     WHERE scope = %s AND scope_id = %d AND date = %s
                     LIMIT 1",
					$scope,
					$scopeId,
					$dateStr
				),
				ARRAY_A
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

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT start_time, end_time FROM {$table}
                         WHERE scope = %s AND scope_id = %d AND day_of_week = %d
                         ORDER BY start_time ASC",
					$scope,
					$scopeId,
					$dayOfWeek
				),
				ARRAY_A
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
```

## File 2: src/Infrastructure/Repositories/ERTAppointmentRepository.php

```php
<?php

declare(strict_types=1);

namespace ERTAppointment\Infrastructure\Repositories;

use function esc_sql;
use function sanitize_key;
use function esc_html__;
use const ARRAY_A;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- repository performs intentional reads on plugin-owned custom tables.

use DateTimeImmutable;
use RuntimeException;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Domain\Appointment\AppointmentStatus;

/**
 * WordPress / wpdb implementation of AppointmentRepository.
 */
final class ERTAppointmentRepository implements AppointmentRepository {

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'erta_appointments';
	}

	private function tableSql(): string {
		return esc_sql( $this->table() );
	}

	// -------------------------------------------------------------------------
	// Reads
	// -------------------------------------------------------------------------

	public function findById( int $id ): ?Appointment {
		global $wpdb;
		$table = $this->table();

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ),
			ARRAY_A
		);

		return $row ? Appointment::fromRow( $row ) : null;
	}

	public function findOrFail( int $id ): Appointment {
		$appointment = $this->findById( $id );
		if ( $appointment === null ) {
			throw new RuntimeException( "Appointment with ID {$id} not found." );
		}
		return $appointment;
	}

	public function findByProvider(
		int $providerId,
		DateTimeImmutable $from,
		DateTimeImmutable $to
	): array {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i
				 WHERE provider_id = %d
				   AND start_datetime >= %s
				   AND start_datetime <= %s
				 ORDER BY start_datetime ASC',
				$table,
				$providerId,
				$from->format( 'Y-m-d H:i:s' ),
				$to->format( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);

		return array_map( fn( $row ) => Appointment::fromRow( $row ), $rows );
	}

	public function findBookedBlocks( ?int $providerId, DateTimeImmutable $date, ?int $departmentId = null ): array {
		global $wpdb;

		$table   = $this->table();
		$dateStr = $date->format( 'Y-m-d' );

		error_log("ERT Debug - findBookedBlocks: ProviderId " . ($providerId ?? 'NULL') . ", DepartmentId " . ($departmentId ?? 'NULL') . ", Date {$dateStr}");

		// Build the provider filter depending on whether a provider is assigned.
		//
		// provider_id > 0: normal provider-scoped booking (provider_only,
		//   department_with_provider, department_no_provider with mode=auto).
		//
		// provider_id = null OR 0: provider-less booking (department_no_provider
		//   with mode=none). The appointment was stored with provider_id = NULL.
		//   We match NULL rows so these appointments correctly block their time slot.
		if ( $providerId !== null && $providerId > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT start_datetime, end_datetime FROM %i
					 WHERE provider_id = %d
					   AND DATE(start_datetime) = %s
					   AND status NOT IN (\'cancelled\', \'rescheduled\', \'no_show\')
					 ORDER BY start_datetime ASC',
					$table,
					$providerId,
					$dateStr
				),
				ARRAY_A
			);
		} else {
			// Provider-less: match rows where provider_id IS NULL.
			// Add department filtering if departmentId is provided (for department_no_provider mode)
			$departmentClause = '';
			if ( $departmentId !== null && $departmentId > 0 ) {
				$departmentClause = $wpdb->prepare( 'AND department_id = %d', $departmentId );
			}
			
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT start_datetime, end_datetime FROM %i
					 WHERE provider_id IS NULL
					   AND DATE(start_datetime) = %s
					   AND status NOT IN (\'cancelled\', \'rescheduled\', \'no_show\')
					   ' . $departmentClause . '
					 ORDER BY start_datetime ASC',
					$table,
					$dateStr
				),
				ARRAY_A
			);
		}

		$blocks = array_map(
			fn( $row ) => array(
				'start' => new DateTimeImmutable( $row['start_datetime'] ),
				'end'   => new DateTimeImmutable( $row['end_datetime'] ),
			),
			$rows ?: array()
		);

		error_log("ERT Debug - findBookedBlocks Results: Found " . count($blocks) . " booked blocks for ProviderId " . ($providerId ?? 'NULL') . ", Date {$dateStr}");
		foreach ($blocks as $block) {
			error_log("ERT Debug - Booked Block: " . $block['start']->format('Y-m-d H:i') . " to " . $block['end']->format('Y-m-d H:i'));
		}

		return $blocks;
	}

	public function findByCustomerEmail( string $email, ?array $statuses = null ): array {
		global $wpdb;
		$table = $this->table();

		if ( $statuses === null || count( $statuses ) === 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE customer_email = %s ORDER BY start_datetime DESC',
					$table,
					$email
				),
				ARRAY_A
			);
		} else {
			$statusPlaceholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table}
                         WHERE customer_email = %s
                           AND status IN ({$statusPlaceholders})
                         ORDER BY start_datetime DESC",
					array_merge( array( $email ), $statuses )
				),
				ARRAY_A
			);
		}

		return array_map( fn( $row ) => Appointment::fromRow( $row ), $rows ?: array() );
	}

	public function findFutureByCustomerEmail( string $email, ?array $statuses = null ): array {
		global $wpdb;
		$table = $this->table();

		if ( $statuses === null || count( $statuses ) === 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
                         WHERE customer_email = %s
                           AND start_datetime > NOW()
                         ORDER BY start_datetime ASC',
					$table,
					$email
				),
				ARRAY_A
			);
		} else {
			$statusPlaceholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table}
                         WHERE customer_email = %s
                           AND start_datetime > NOW()
                           AND status IN ({$statusPlaceholders})
                         ORDER BY start_datetime ASC",
					array_merge( array( $email ), $statuses )
				),
				ARRAY_A
			);
		}

		return array_map( fn( $row ) => Appointment::fromRow( $row ), $rows ?: array() );
	}

	// -------------------------------------------------------------------------
	// Writes
	// -------------------------------------------------------------------------

	public function create( Appointment $appointment ): Appointment {
		global $wpdb;
		$table = $this->table();

		$data = array(
			'provider_id'     => $appointment->providerId,
			'department_id'   => $appointment->departmentId,
			'start_datetime'  => $appointment->startDatetime->format( 'Y-m-d H:i:s' ),
			'end_datetime'    => $appointment->endDatetime->format( 'Y-m-d H:i:s' ),
			'customer_name'   => $appointment->customerName,
			'customer_email'  => $appointment->customerEmail,
			'customer_phone'  => $appointment->customerPhone,
			'notes'           => $appointment->notes,
			'status'          => $appointment->status->value,
			'created_at'      => current_time( 'mysql' ),
		);

		$format = array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert( $table, $data, $format );

		$appointment->id = (int) $wpdb->insert_id;

		return $appointment;
	}

	public function update( Appointment $appointment ): Appointment {
		global $wpdb;
		$table = $this->table();

		$data = array(
			'provider_id'     => $appointment->providerId,
			'department_id'   => $appointment->departmentId,
			'start_datetime'  => $appointment->startDatetime->format( 'Y-m-d H:i:s' ),
			'end_datetime'    => $appointment->endDatetime->format( 'Y-m-d H:i:s' ),
			'customer_name'   => $appointment->customerName,
			'customer_email'  => $appointment->customerEmail,
			'customer_phone'  => $appointment->customerPhone,
			'notes'           => $appointment->notes,
			'status'          => $appointment->status->value,
			'updated_at'      => current_time( 'mysql' ),
		);

		$format = array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
		$where  = array( 'id' => $appointment->id );
		$whereFormat = array( '%d' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $table, $data, $where, $format, $whereFormat );

		return $appointment;
	}

	public function delete( int $id ): void {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$table,
			array( 'id' => $id ),
			array( '%d' )
		);
	}

	// -------------------------------------------------------------------------
	// Status updates
	// -------------------------------------------------------------------------

	public function markAsCancelled( int $id ): void {
		$this->updateStatus( $id, AppointmentStatus::CANCELLED );
	}

	public function markAsConfirmed( int $id ): void {
		$this->updateStatus( $id, AppointmentStatus::CONFIRMED );
	}

	public function markAsCompleted( int $id ): void {
		$this->updateStatus( $id, AppointmentStatus::COMPLETED );
	}

	public function markAsNoShow( int $id ): void {
		$this->updateStatus( $id, AppointmentStatus::NO_SHOW );
	}

	public function reschedule( int $id, DateTimeImmutable $newStart, DateTimeImmutable $newEnd ): void {
		global $wpdb;
		$table = $this->table();

		$data = array(
			'start_datetime' => $newStart->format( 'Y-m-d H:i:s' ),
			'end_datetime'   => $newEnd->format( 'Y-m-d H:i:s' ),
			'status'          => AppointmentStatus::RESCHEDULED->value,
			'updated_at'      => current_time( 'mysql' ),
		);

		$format = array( '%s', '%s', '%s', '%s' );
		$where  = array( 'id' => $id );
		$whereFormat = array( '%d' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $table, $data, $where, $format, $whereFormat );
	}

	private function updateStatus( int $id, AppointmentStatus $status ): void {
		global $wpdb;
		$table = $this->table();

		$data = array(
			'status'     => $status->value,
			'updated_at' => current_time( 'mysql' ),
		);

		$format = array( '%s', '%s' );
		$where  = array( 'id' => $id );
		$whereFormat = array( '%d' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $table, $data, $where, $format, $whereFormat );
	}

	// -------------------------------------------------------------------------
	// Reminder queries
	// -------------------------------------------------------------------------

	/**
	 * Returns appointments that need reminder dispatch.
	 *
	 * @param int $fromMinutes Minimum minutes from now (e.g., 23*60+30 = 1410)
	 * @param int $toMinutes   Maximum minutes from now (e.g., 24*60+30 = 1470)
	 * @param string $event     Notification event identifier
	 * @return list<Appointment>
	 */
	public function findDueReminders( int $fromMinutes, int $toMinutes, string $event ): array {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
                     WHERE status NOT IN ('cancelled', 'no_show')
                       AND start_datetime BETWEEN DATE_ADD(NOW(), INTERVAL %d MINUTE)
                                           AND     DATE_ADD(NOW(), INTERVAL %d MINUTE)
                       AND (meta NOT LIKE %s OR meta IS NULL)
                     ORDER BY start_datetime ASC",
				$fromMinutes,
				$toMinutes,
				'%"' . $event . '"%'
			),
			ARRAY_A
		);

		return array_map( fn( $row ) => Appointment::fromRow( $row ), $rows ?: array() );
	}

	/**
	 * Marks an appointment as having a specific notification sent.
	 */
	public function markNotificationSent( int $appointmentId, string $event ): void {
		global $wpdb;
		$table = $this->table();

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta FROM {$table} WHERE id = %d",
				$appointmentId
			)
		);

		$meta = $existing ? json_decode( $existing, true ) : array();
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$meta[ $event ] = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array( 'meta' => wp_json_encode( $meta ), 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $appointmentId ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	// -------------------------------------------------------------------------
	// Statistics
	// -------------------------------------------------------------------------

	public function countByStatus( ?array $statuses = null ): array {
		global $wpdb;
		$table = $this->table();

		if ( $statuses === null || count( $statuses ) === 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				"SELECT status, COUNT(*) as count FROM {$table} GROUP BY status",
				ARRAY_A
			);
		} else {
			$statusPlaceholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT status, COUNT(*) as count
                         FROM {$table}
                         WHERE status IN ({$statusPlaceholders})
                         GROUP BY status",
					$statuses
				),
				ARRAY_A
			);
		}

		$result = array();
		foreach ( $rows as $row ) {
			$result[ $row['status'] ] = (int) $row['count'];
		}

		return $result;
	}

	public function countByProvider( int $providerId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null ): int {
		global $wpdb;
		$table = $this->table();

		$sql = "SELECT COUNT(*) FROM {$table} WHERE provider_id = %d";
		$params = array( $providerId );

		if ( $from !== null ) {
			$sql .= ' AND start_datetime >= %s';
			$params[] = $from->format( 'Y-m-d H:i:s' );
		}

		if ( $to !== null ) {
			$sql .= ' AND start_datetime <= %s';
			$params[] = $to->format( 'Y-m-d H:i:s' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( $sql, $params )
		);
	}

	public function countByDepartment( int $departmentId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null ): int {
		global $wpdb;
		$table = $this->table();

		$sql = "SELECT COUNT(*) FROM {$table} WHERE department_id = %d";
		$params = array( $departmentId );

		if ( $from !== null ) {
			$sql .= ' AND start_datetime >= %s';
			$params[] = $from->format( 'Y-m-d H:i:s' );
		}

		if ( $to !== null ) {
			$sql .= ' AND start_datetime <= %s';
			$params[] = $to->format( 'Y-m-d H:i:s' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( $sql, $params )
		);
	}
}
```

## File 3: src/Domain/Appointment/AppointmentRepository.php

```php
<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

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
	 * Returns future appointments for a customer email.
	 *
	 * @param AppointmentStatus[]|null $statuses  Filter by statuses; null = all.
	 * @return list<Appointment>
	 */
	public function findFutureByCustomerEmail( string $email, ?array $statuses = null ): array;

	/**
	 * Persists a new appointment.
	 */
	public function create( Appointment $appointment ): Appointment;

	/**
	 * Updates an existing appointment.
	 */
	public function update( Appointment $appointment ): Appointment;

	/**
	 * Deletes an appointment.
	 */
	public function delete( int $id ): void;

	/**
	 * Marks an appointment as cancelled.
	 */
	public function markAsCancelled( int $id ): void;

	/**
	 * Marks an appointment as confirmed.
	 */
	public function markAsConfirmed( int $id ): void;

	/**
	 * Marks an appointment as completed.
	 */
	public function markAsCompleted( int $id ): void;

	/**
	 * Marks an appointment as no-show.
	 */
	public function markAsNoShow( int $id ): void;

	/**
	 * Reschedules an appointment to new times.
	 */
	public function reschedule( int $id, DateTimeImmutable $newStart, DateTimeImmutable $newEnd ): void;

	/**
	 * Returns appointments that need reminder dispatch.
	 *
	 * @param int $fromMinutes Minimum minutes from now
	 * @param int $toMinutes   Maximum minutes from now
	 * @param string $event     Notification event identifier
	 * @return list<Appointment>
	 */
	public function findDueReminders( int $fromMinutes, int $toMinutes, string $event ): array;

	/**
	 * Marks an appointment as having a specific notification sent.
	 */
	public function markNotificationSent( int $appointmentId, string $event ): void;

	/**
	 * Returns appointment counts grouped by status.
	 *
	 * @return array<string, int>
	 */
	public function countByStatus( ?array $statuses = null ): array;

	/**
	 * Returns appointment count for a provider (optionally within a date range).
	 */
	public function countByProvider( int $providerId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null ): int;

	/**
	 * Returns appointment count for a department (optionally within a date range).
	 */
	public function countByDepartment( int $departmentId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null ): int;
}
```

---

**Generated by Repomix - Modified Files Only**
