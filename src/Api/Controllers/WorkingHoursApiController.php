<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin endpoints read and write the plugin's own schedule tables.

use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Domain\Schedule\AvailabilityService;

/**
 * REST endpoints for working hours, breaks, and special days.
 *
 * All endpoints require the 'erta_manage_all' capability (administrators).
 *
 * Routes:
 *  GET  /erta/v1/admin/working-hours
 *  POST /erta/v1/admin/working-hours    { hours: [...] }
 *  GET  /erta/v1/admin/breaks
 *  POST /erta/v1/admin/breaks           { breaks: [...] }
 *  GET  /erta/v1/admin/special-days
 *  POST /erta/v1/admin/special-days     { days: [...] }
 */
final class WorkingHoursApiController {

	public function __construct( private readonly AvailabilityService $availabilityService ) {}

	public function registerRoutes(): void {
		$admin = static fn(): bool => current_user_can( 'erta_manage_all' );

		$resources = array(
			'working-hours' => array( 'getHours', 'saveHours' ),
			'breaks'        => array( 'getBreaks', 'saveBreaks' ),
			'special-days'  => array( 'getSpecialDays', 'saveSpecialDays' ),
		);

		foreach ( $resources as $path => list( $read, $write ) ) {
			register_rest_route(
				'erta/v1',
				'/admin/' . $path,
				array(
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, $read ),
						'permission_callback' => $admin,
					),
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, $write ),
						'permission_callback' => $admin,
					),
				)
			);
		}
	}

	// ── Working Hours ─────────────────────────────────────────────────────

	public function getHours( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day_of_week, is_open, open_time, close_time FROM %i ORDER BY day_of_week ASC',
				$wpdb->prefix . 'erta_working_hours'
			),
			ARRAY_A
		);

		return new WP_REST_Response(
			array_map(
				static fn( array $row ): array => array(
					'day_of_week' => (int) $row['day_of_week'],
					'is_open'     => (bool) (int) $row['is_open'],
					'open_time'   => substr( (string) $row['open_time'], 0, 5 ),
					'close_time'  => substr( (string) $row['close_time'], 0, 5 ),
				),
				(array) $rows
			)
		);
	}

	public function saveHours( WP_REST_Request $request ): WP_REST_Response {
		return $this->save( 'erta_working_hours', $request->get_param( 'hours' ), array( self::class, 'sanitizeHours' ) );
	}

	// ── Breaks ────────────────────────────────────────────────────────────

	public function getBreaks( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT name, day_of_week, start_time, end_time FROM %i ORDER BY id ASC',
				$wpdb->prefix . 'erta_breaks'
			),
			ARRAY_A
		);

		return new WP_REST_Response(
			array_map(
				static fn( array $row ): array => array(
					'name'        => (string) $row['name'],
					'day_of_week' => $row['day_of_week'] === null ? null : (int) $row['day_of_week'],
					'start_time'  => substr( (string) $row['start_time'], 0, 5 ),
					'end_time'    => substr( (string) $row['end_time'], 0, 5 ),
				),
				(array) $rows
			)
		);
	}

	public function saveBreaks( WP_REST_Request $request ): WP_REST_Response {
		return $this->save( 'erta_breaks', $request->get_param( 'breaks' ), array( self::class, 'sanitizeBreaks' ) );
	}

	// ── Special Days ──────────────────────────────────────────────────────

	public function getSpecialDays( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT date, name, is_closed, custom_open_time, custom_close_time FROM %i ORDER BY date ASC',
				$wpdb->prefix . 'erta_special_days'
			),
			ARRAY_A
		);

		return new WP_REST_Response(
			array_map(
				static fn( array $row ): array => array(
					'date'              => (string) $row['date'],
					'name'              => (string) $row['name'],
					'is_closed'         => (bool) (int) $row['is_closed'],
					'custom_open_time'  => substr( (string) $row['custom_open_time'], 0, 5 ),
					'custom_close_time' => substr( (string) $row['custom_close_time'], 0, 5 ),
				),
				(array) $rows
			)
		);
	}

	public function saveSpecialDays( WP_REST_Request $request ): WP_REST_Response {
		return $this->save( 'erta_special_days', $request->get_param( 'days' ), array( self::class, 'sanitizeSpecialDays' ) );
	}

	// ── Sanitization ──────────────────────────────────────────────────────

	/**
	 * Turns submitted opening hours into table rows, one per weekday.
	 *
	 * @param array<int|string, mixed> $hours
	 * @return list<array<string, mixed>>
	 * @throws InvalidArgumentException When a day closes before it opens.
	 */
	public static function sanitizeHours( array $hours ): array {
		$rows = array();
		foreach ( $hours as $row ) {
			$day = is_array( $row ) ? (int) ( $row['day_of_week'] ?? 0 ) : 0;
			if ( $day < 1 || $day > 7 ) {
				continue;
			}
			$isOpen    = rest_sanitize_boolean( $row['is_open'] ?? false );
			$openTime  = self::time( $row['open_time'] ?? '', '09:00' );
			$closeTime = self::time( $row['close_time'] ?? '', '17:00' );
			if ( $isOpen ) {
				self::assertOrder( $openTime, $closeTime );
			}
			$rows[ $day ] = array(
				'day_of_week' => $day,
				'is_open'     => (int) $isOpen,
				'open_time'   => $openTime,
				'close_time'  => $closeTime,
			);
		}

		return array_values( $rows );
	}

	/**
	 * Turns submitted breaks into table rows.
	 *
	 * @param array<int|string, mixed> $breaks
	 * @return list<array<string, mixed>>
	 * @throws InvalidArgumentException When a break ends before it starts.
	 */
	public static function sanitizeBreaks( array $breaks ): array {
		$rows = array();
		foreach ( $breaks as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$day       = (int) ( $row['day_of_week'] ?? 0 );
			$startTime = self::time( $row['start_time'] ?? '', '12:00' );
			$endTime   = self::time( $row['end_time'] ?? '', '13:00' );
			self::assertOrder( $startTime, $endTime );

			$rows[] = array(
				'name'        => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
				'day_of_week' => $day >= 1 && $day <= 7 ? $day : null, // null = every open day.
				'start_time'  => $startTime,
				'end_time'    => $endTime,
			);
		}

		return $rows;
	}

	/**
	 * Turns submitted special days into table rows. A date can have one
	 * record; the last one wins.
	 *
	 * @param array<int|string, mixed> $days
	 * @return list<array<string, mixed>>
	 * @throws InvalidArgumentException When a day closes before it opens.
	 */
	public static function sanitizeSpecialDays( array $days ): array {
		$rows = array();
		foreach ( $days as $row ) {
			$date = is_array( $row ) ? sanitize_text_field( (string) ( $row['date'] ?? '' ) ) : '';
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) !== 1
				|| ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				continue;
			}
			$isClosed  = rest_sanitize_boolean( $row['is_closed'] ?? true );
			$openTime  = self::time( $row['custom_open_time'] ?? '', '09:00' );
			$closeTime = self::time( $row['custom_close_time'] ?? '', '17:00' );
			if ( ! $isClosed ) {
				self::assertOrder( $openTime, $closeTime );
			}
			$rows[ $date ] = array(
				'date'              => $date,
				'name'              => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
				'is_closed'         => (int) $isClosed,
				'custom_open_time'  => $openTime,
				'custom_close_time' => $closeTime,
			);
		}

		return array_values( $rows );
	}

	/**
	 * Returns a valid "HH:MM" time, or the fallback.
	 */
	private static function time( mixed $value, string $fallback ): string {
		$value = is_string( $value ) ? substr( $value, 0, 5 ) : '';

		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) === 1 ? $value : $fallback;
	}

	private static function assertOrder( string $start, string $end ): void {
		if ( $end <= $start ) {
			throw new InvalidArgumentException(
				esc_html(
					sprintf(
						/* translators: 1: start time, 2: end time */
						__( 'The end time must be later than the start time (%1$s – %2$s).', 'ert-appointment' ),
						$start,
						$end
					)
				)
			);
		}
	}

	// ── Helpers ───────────────────────────────────────────────────────────

	/**
	 * Replaces the content of a schedule table with the submitted list, then
	 * drops the cached time slots. Nothing is changed when the list is invalid.
	 *
	 * @param callable(array<int|string, mixed>): list<array<string, mixed>> $sanitize
	 */
	private function save( string $tableName, mixed $submitted, callable $sanitize ): WP_REST_Response {
		global $wpdb;

		if ( ! is_array( $submitted ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid payload.', 'ert-appointment' ) ), 400 );
		}

		try {
			$rows = $sanitize( $submitted );
		} catch ( InvalidArgumentException $e ) {
			return new WP_REST_Response( array( 'error' => $e->getMessage() ), 422 );
		}

		$table = $wpdb->prefix . $tableName;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
		foreach ( $rows as $row ) {
			$wpdb->insert( $table, $row );
		}

		$this->availabilityService->clearCache();

		return new WP_REST_Response( array( 'success' => true ) );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
