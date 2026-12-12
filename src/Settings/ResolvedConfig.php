<?php

declare(strict_types=1);

namespace ERTAppointment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable value object representing the effective settings of a calendar.
 *
 * Consumers read settings through this object rather than querying the
 * SettingsManager directly, keeping domain code free of infrastructure concerns.
 */
final class ResolvedConfig {

	/**
	 * @param array<string, mixed> $settings Merged settings map.
	 */
	public function __construct(
		private readonly array $settings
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

	/**
	 * Returns the default working hours for a given ISO day of week
	 * (1=Monday...7=Sunday) from the default_working_hours setting.
	 * Returns null if the day is not configured.
	 *
	 * @return array{start: string, end: string, open?: bool}|null
	 */
	public function workingHoursForDay( int $dayOfWeek ): ?array {
		$hours = $this->settings['default_working_hours'] ?? array();
		return is_array( $hours ) && isset( $hours[ $dayOfWeek ] ) && is_array( $hours[ $dayOfWeek ] ) ? $hours[ $dayOfWeek ] : null;
	}

	/**
	 * Whether auto-confirmation is enabled.
	 */
	public function autoConfirm(): bool {
		return $this->getBool( 'auto_confirm', true );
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
