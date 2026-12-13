<?php

declare(strict_types=1);

namespace ERTAppointment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable value object that reads the plugin settings with their defaults.
 *
 * Consumers read settings through this object rather than querying the
 * SettingsManager directly, keeping domain code free of infrastructure concerns.
 */
final class ResolvedConfig {

	/**
	 * @param array<string, mixed> $settings Settings map.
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
		$value = $this->settings[ $key ] ?? null;

		return $value === null || $value === '' ? $default : (int) $value;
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
	 * Returns the appointment length in minutes.
	 */
	public function slotDuration(): int {
		return max( 1, $this->getInt( 'slot_duration_minutes', 30 ) );
	}

	/**
	 * Returns the gap kept free after each appointment, in minutes.
	 */
	public function bufferAfter(): int {
		return max( 0, $this->getInt( 'buffer_after_minutes', 0 ) );
	}

	/**
	 * Returns how long before an appointment bookings close, in minutes.
	 */
	public function minimumNotice(): int {
		return max( 0, $this->getInt( 'min_notice_hours', 1 ) * 60 );
	}

	/**
	 * Returns how many days in advance a booking can be made (0 = no limit).
	 */
	public function maximumAdvanceDays(): int {
		return max( 0, $this->getInt( 'max_advance_days', 60 ) );
	}

	/**
	 * Returns how many minutes early the customer should arrive.
	 */
	public function arrivalBuffer(): int {
		return max( 0, $this->getInt( 'arrival_buffer', 0 ) );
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
