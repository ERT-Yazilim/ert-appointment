<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for working hours, breaks, and special days.
 *
 * All endpoints require 'erta_manage_all' capability (admin only).
 * Scope-aware: records are global; extensions may register further scopes
 * through the erta_settings_scopes filter.
 *
 * Routes:
 *  GET  /erta/v1/admin/working-hours?scope=&scope_id=
 *  POST /erta/v1/admin/working-hours    { scope, scope_id, hours: [...] }
 *  GET  /erta/v1/admin/breaks?scope=&scope_id=
 *  POST /erta/v1/admin/breaks           { scope, scope_id, breaks: [...] }
 *  GET  /erta/v1/admin/special-days?scope=&scope_id=
 *  POST /erta/v1/admin/special-days     { scope, scope_id, days: [...] }
 */
final class WorkingHoursApiController {

	public function registerRoutes(): void {
		$adminCap = fn() => current_user_can( 'erta_manage_all' );

		// Working hours
		register_rest_route(
			'erta/v1',
			'/admin/working-hours',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'getHours' ),
					'permission_callback' => $adminCap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'saveHours' ),
					'permission_callback' => $adminCap,
				),
			)
		);

		// Breaks
		register_rest_route(
			'erta/v1',
			'/admin/breaks',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'getBreaks' ),
					'permission_callback' => $adminCap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'saveBreaks' ),
					'permission_callback' => $adminCap,
				),
			)
		);

		// Special days
		register_rest_route(
			'erta/v1',
			'/admin/special-days',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'getSpecialDays' ),
					'permission_callback' => $adminCap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'saveSpecialDays' ),
					'permission_callback' => $adminCap,
				),
			)
		);
	}

	// ── Working Hours ─────────────────────────────────────────────────────

	public function getHours( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional read on plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}erta_working_hours
             WHERE scope = %s AND scope_id = %d
             ORDER BY day_of_week ASC",
				$scope,
				$scopeId
			),
			ARRAY_A
		);

		// If no records exist yet, return empty array so the frontend
		// shows buildDefaultHours() — which the user can then save.
		if ( empty( $rows ) ) {
			return new WP_REST_Response( array() );
		}

		// Normalise row types for the Vue frontend:
		// is_open stored as INT 0/1 in MySQL — must be cast to bool so
		// v-model on a checkbox binds correctly (strict boolean comparison).
		$normalised = array_map(
			static function ( array $row ): array {
				$row['is_open']    = (bool) (int) $row['is_open'];
				$row['day_of_week'] = (int) $row['day_of_week'];
				// open_time / close_time stay as strings — Vue uses them directly.
				return $row;
			},
			$rows
		);

		return new WP_REST_Response( array_values( $normalised ) );
	}

	public function saveHours( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );
		$hours             = $request->get_param( 'hours' );

		if ( ! is_array( $hours ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid payload.', 'ert-appointment' ) ), 400 );
		}

		$table = $wpdb->prefix . 'erta_working_hours';

		// Delete existing records for this scope, then re-insert.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional cleanup for scope overwrite.
		$wpdb->delete(
			$table,
			array(
				'scope'    => $scope,
				'scope_id' => $scopeId,
			)
		);

		foreach ( $hours as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- intentional insert into plugin table.
			$wpdb->insert(
				$table,
				array(
					'scope'       => $scope,
					'scope_id'    => $scopeId,
					'day_of_week' => (int) ( $row['day_of_week'] ?? 1 ),
					'is_open'     => (int) (bool) ( $row['is_open'] ?? false ),
					'open_time'   => sanitize_text_field( $row['open_time'] ?? '09:00' ),
					'close_time'  => sanitize_text_field( $row['close_time'] ?? '17:00' ),
				)
			);
		}

		// Bust availability cache for this scope.
		$this->bustAvailabilityCache( $scope, $scopeId );

		return new WP_REST_Response( array( 'success' => true ) );
	}

	// ── Breaks ────────────────────────────────────────────────────────────

	public function getBreaks( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional read on plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}erta_breaks
             WHERE scope = %s AND scope_id = %d
             ORDER BY id ASC",
				$scope,
				$scopeId
			),
			ARRAY_A
		);

		return new WP_REST_Response( array_values( $rows ?: array() ) );
	}

	public function saveBreaks( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );
		$breaks            = $request->get_param( 'breaks' );

		if ( ! is_array( $breaks ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid payload.', 'ert-appointment' ) ), 400 );
		}

		$table = $wpdb->prefix . 'erta_breaks';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional cleanup for scope overwrite.
		$wpdb->delete(
			$table,
			array(
				'scope'    => $scope,
				'scope_id' => $scopeId,
			)
		);

		foreach ( $breaks as $brk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- intentional insert into plugin table.
			$wpdb->insert(
				$table,
				array(
					'scope'       => $scope,
					'scope_id'    => $scopeId,
					'day_of_week' => isset( $brk['day_of_week'] ) && $brk['day_of_week'] !== null
						? (int) $brk['day_of_week'] : null,
					'start_time'  => sanitize_text_field( $brk['start_time'] ?? '12:00' ),
					'end_time'    => sanitize_text_field( $brk['end_time'] ?? '13:00' ),
					'name'        => sanitize_text_field( $brk['name'] ?? '' ),
					'break_type'  => 'regular',
				)
			);
		}

		$this->bustAvailabilityCache( $scope, $scopeId );

		return new WP_REST_Response( array( 'success' => true ) );
	}

	// ── Special Days ──────────────────────────────────────────────────────

	public function getSpecialDays( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional read on plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}erta_special_days
             WHERE scope = %s AND scope_id = %d
             ORDER BY date ASC",
				$scope,
				$scopeId
			),
			ARRAY_A
		);

		return new WP_REST_Response( array_values( $rows ?: array() ) );
	}

	public function saveSpecialDays( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		[$scope, $scopeId] = $this->parseScope( $request );
		$days              = $request->get_param( 'days' );

		if ( ! is_array( $days ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid payload.', 'ert-appointment' ) ), 400 );
		}

		$table = $wpdb->prefix . 'erta_special_days';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional cleanup for scope overwrite.
		$wpdb->delete(
			$table,
			array(
				'scope'    => $scope,
				'scope_id' => $scopeId,
			)
		);

		foreach ( $days as $sd ) {
			$date = sanitize_text_field( $sd['date'] ?? '' );
			if ( ! $date || ! strtotime( $date ) ) {
				continue;   // skip invalid dates
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- intentional insert into plugin table.
			$wpdb->insert(
				$table,
				array(
					'scope'             => $scope,
					'scope_id'          => $scopeId,
					'date'              => $date,
					'is_closed'         => (int) (bool) ( $sd['is_closed'] ?? true ),
					'custom_open_time'  => sanitize_text_field( $sd['custom_open_time'] ?? '09:00' ),
					'custom_close_time' => sanitize_text_field( $sd['custom_close_time'] ?? '17:00' ),
					'name'              => sanitize_text_field( $sd['name'] ?? '' ),
				)
			);
		}

		$this->bustAvailabilityCache( $scope, $scopeId );

		return new WP_REST_Response( array( 'success' => true ) );
	}

	// ── Helpers ───────────────────────────────────────────────────────────

	/**
	 * Returns [scope, scope_id] from request params.
	 * scope_id defaults to 0 for global scope.
	 */
	private function parseScope( WP_REST_Request $request ): array {
		$scope   = sanitize_text_field( $request->get_param( 'scope' ) ?? 'global' );
		$scopeId = (int) ( $request->get_param( 'scope_id' ) ?? 0 );

		$allowed = array_map( 'sanitize_key', (array) apply_filters( 'erta_settings_scopes', array( 'global' ) ) );
		if ( ! in_array( $scope, $allowed, true ) ) {
			$scope = 'global';
		}
		if ( $scope === 'global' ) {
			$scopeId = 0;
		}

		return array( $scope, $scopeId );
	}

	/**
	 * Deletes all availability transients related to the given scope.
	 * Forces the slot generator to re-calculate on next request.
	 */
	private function bustAvailabilityCache( string $scope, int $scopeId ): void {
		global $wpdb;
		// Any change can affect every calendar, so clear all cached slot lists.
		$prefix = 'erta_slots_';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batch transient invalidation by prefix.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'_transient_' . $prefix . '%'
			)
		);
	}
}
