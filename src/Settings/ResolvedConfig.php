<?php

declare(strict_types=1);

namespace ERTAppointment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable value object representing the fully-merged settings for a provider.
 *
 * Consumers read settings through this object rather than querying the
 * SettingsManager directly, keeping domain code free of infrastructure concerns.
 */
final class ResolvedConfig {

	/**
	 * @param array<string, mixed> $settings   Merged global+department+provider map.
	 * @param int|null             $departmentId  Resolved department ID, if any.
	 */
	public function __construct(
		private readonly array $settings,
		private readonly ?int $departmentId = null
	) {}

	// -------------------------------------------------------------------------
	// Generic access
	// -------------------------------------------------------------------------

	/**
	 * Returns a setting value, or $default if not found.
	 *
	 * @param mixed $default
	 */
	public function get( string $key, mixed $default = null ): mixed {
		return $this->settings[ $key ] ?? $default;
	}

	/**
	 * Returns a setting cast to int.
	 */
	public function getInt( string $key, int $default = 0 ): int {
		return (int) ( $this->settings[ $key ] ?? $default );
	}

	/**
	 * Whether a setting has a stored, non-empty value (0 counts as set).
	 */
	private function isSet( string $key ): bool {
		return isset( $this->settings[ $key ] ) && '' !== $this->settings[ $key ];
	}

	/**
	 * Returns the first stored value among $keys, in order.
	 *
	 * Several settings exist under two keys: the one the settings screen saves
	 * (listed first) and an older one the installer seeds. The saved value must
	 * win, otherwise changes made on the settings screen are silently ignored.
	 *
	 * @param list<string> $keys
	 */
	private function firstSetInt( array $keys, int $default ): int {
		foreach ( $keys as $key ) {
			if ( $this->isSet( $key ) ) {
				return $this->getInt( $key );
			}
		}

		return $default;
	}

	/**
	 * Returns a setting cast to bool.
	 */
	public function getBool( string $key, bool $default = false ): bool {
		$value = $this->settings[ $key ] ?? $default;

		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( $value, array( 1, '1', 'true', 'yes' ), true );
	}

	/**
	 * Returns a setting cast to string.
	 */
	public function getString( string $key, string $default = '' ): string {
		return (string) ( $this->settings[ $key ] ?? $default );
	}

	// -------------------------------------------------------------------------
	// Schedule helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns slot duration in minutes.
	 */
	public function slotDuration(): int {
		return max( 1, $this->firstSetInt( array( 'slot_duration_minutes', 'slot_duration' ), 30 ) );
	}

	/**
	 * Returns the interval between slot starts in minutes.
	 */
	public function slotInterval(): int {
		return $this->getInt( 'slot_interval', 30 );
	}

	/**
	 * Returns the maximum number of appointments allowed per slot start time.
	 */
	public function slotCapacity(): int {
		return max( 1, $this->getInt( 'slot_capacity', 1 ) );
	}

	/**
	 * Returns the required pre-appointment buffer in minutes.
	 */
	public function bufferBefore(): int {
		return max( 0, $this->firstSetInt( array( 'buffer_before_minutes', 'buffer_before' ), 0 ) );
	}

	/**
	 * Returns the required post-appointment buffer in minutes.
	 */
	public function bufferAfter(): int {
		return max( 0, $this->firstSetInt( array( 'buffer_after_minutes', 'buffer_after' ), 0 ) );
	}

	/**
	 * Returns the minimum advance notice required to book, in minutes.
	 */
	public function minimumNotice(): int {
		// The settings screen stores hours; the installer seeds minutes.
		if ( $this->isSet( 'min_notice_hours' ) ) {
			return max( 0, $this->getInt( 'min_notice_hours' ) * 60 );
		}

		return max( 0, $this->getInt( 'minimum_notice', 60 ) );
	}

	/**
	 * Returns how many days in advance a booking can be made.
	 */
	public function maximumAdvanceDays(): int {
		return max( 0, $this->firstSetInt( array( 'max_advance_days', 'maximum_advance' ), 60 ) );
	}

	/**
	 * Returns the arrival buffer (how many minutes early the customer should arrive).
	 */
	public function arrivalBuffer(): int {
		$modern = $this->getInt( 'arrival_buffer', 0 );
		if ( $modern > 0 ) {
			return $modern;
		}

		return $this->getInt( 'arrival_buffer_minutes', 0 );
	}

	public function bookingStartDate(): string {
		return $this->getString( 'booking_start_date', '' );
	}

	public function bookingEndDate(): string {
		return $this->getString( 'booking_end_date', '' );
	}

	public function appointmentLocation(): string {
		return $this->getString( 'appointment_location', '' );
	}

	public function showArrivalReminder(): bool {
		return $this->getBool( 'show_arrival_reminder', false );
	}

	public function bookingFormIntro(): string {
		return $this->getString( 'booking_form_intro', '' );
	}

	public function bookingFormIntroColor(): string {
		return $this->getString( 'booking_form_intro_color', '' );
	}

	public function postBookingInstructions(): string {
		return $this->getString( 'post_booking_instructions', '' );
	}

	public function postBookingInstructionsColor(): string {
		return $this->getString( 'post_booking_instructions_color', '' );
	}

	public function allowGeneralBooking(): bool {
		return $this->getBool( 'allow_general_booking', false );
	}

	public function bookingMode(): string {
		$mode = $this->getString( 'booking_mode', '' );

		if ( in_array( $mode, self::availableBookingModes(), true ) ) {
			return $mode;
		}

		if ( $this->allowGeneralBooking() ) {
			return 'general';
		}

		return 'general';
	}

	/**
	 * Booking modes that can currently be used.
	 * Core provides the provider-less `general` flow; add-ons may register more
	 * through the `erta_booking_modes` filter.
	 *
	 * @return string[]
	 */
	public static function availableBookingModes(): array {
		$modes = (array) apply_filters( 'erta_booking_modes', array( 'general' ) );
		return array_values( array_unique( array_map( 'sanitize_key', $modes ) ) );
	}

	public function generalProviderId(): int {
		return $this->getInt( 'general_provider_id', 0 );
	}

	/**
	 * Returns working hours for a given ISO day of week (1=Monday...7=Sunday).
	 * Returns null if the day is not configured.
	 */
	public function workingHoursForDay( int $dayOfWeek ): ?array {
		// First try to load from working_hours table (admin panel settings)
		$workingHours = $this->loadWorkingHoursFromTable( $dayOfWeek );
		if ( $workingHours !== null ) {
			return $workingHours;
		}

		// Fallback to settings (for backward compatibility)
		$hours = $this->settings['default_working_hours'] ?? array();
		return $hours[ $dayOfWeek ] ?? null;
	}

/**
 * Loads working hours from the working_hours table with proper scope resolution.
 * Priority: provider > department > global.
 *
 * @return array<string, mixed>|null
 */
private function loadWorkingHoursFromTable( int $dayOfWeek ): ?array {
	global $wpdb;
	$table = $wpdb->prefix . 'erta_working_hours';

	// Check cache first
	$cacheKey = "working_hours_{$dayOfWeek}_" . ($this->departmentId ?? 'global');
	if ( false !== ( $cached = wp_cache_get( $cacheKey, 'erta_working_hours' ) ) ) {
		return $cached;
	}

	// Determine scope based on context
	$scopes = array();
		// If we have a department context, add it
		if ( $this->departmentId !== null ) {
			$scopes[] = array( 'department', $this->departmentId );
		}

		// Always include global as fallback
		$scopes[] = array( 'global', null );

		foreach ( $scopes as [$scope, $scopeId] ) {
			$scopeIdValue = $scopeId === null ? 0 : $scopeId;

			// Direct database query is necessary for complex scope-based working hours resolution
			// This query implements priority: provider > department > global
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Complex scope resolution requires direct query
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i
                     WHERE scope = %s AND scope_id = %d AND day_of_week = %d
                     LIMIT 1',
					$table,
					$scope,
					$scopeIdValue,
					$dayOfWeek
				)
			);

			// Convert object to array if needed
			if ( $row !== null && is_object( $row ) ) {
				$row = json_decode( json_encode( $row ), true );
			}

			if ( $row !== null ) {
				$result = array(
					'open'  => (bool) $row['is_open'],
					'start' => $row['open_time'],
					'end'   => $row['close_time'],
				);

				// Cache for 1 hour
				wp_cache_set( $cacheKey, $result, 'erta_working_hours', 3600 );
				return $result;
			}
		}

		// Cache null result for 10 minutes
		wp_cache_set( $cacheKey, null, 'erta_working_hours', 600 );
		return null;
	}

	/**
	 * Whether auto-confirmation is enabled.
	 */
	public function autoConfirm(): bool {
		return $this->getBool( 'auto_confirm', true );
	}

	/**
	 * Whether payment is required.
	 */
	public function requiresPayment(): bool {
		return $this->getBool( 'require_payment', false );
	}

	/**
	 * Price for this provider/department (if applicable).
	 */
	public function price(): float {
		return (float) ( $this->settings['price'] ?? 0.0 );
	}

	/**
	 * The resolved department ID, if any.
	 */
	public function departmentId(): ?int {
		return $this->departmentId;
	}

	/**
	 * Returns the raw settings array (for serialization / debugging).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return $this->settings;
	}
}
