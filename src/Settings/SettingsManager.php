<?php

declare(strict_types=1);

namespace ERTAppointment\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- settings manager performs intentional reads/writes on the plugin's own settings table.

use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Infrastructure\Cache\TransientCache;

/**
 * Plugin settings, stored as key-value pairs in the erta_settings table.
 *
 * Reads are cached for the request and in a transient, so pages that compute
 * many time slots do not repeat the query.
 */
final class SettingsManager {

	private const CACHE_KEY = 'settings';

	/** @var array<string, mixed>|null Settings loaded in this request. */
	private ?array $loaded = null;

	public function __construct(
		private readonly TransientCache $cache
	) {}

	// -------------------------------------------------------------------------
	// Reads
	// -------------------------------------------------------------------------

	/**
	 * Reads a single setting.
	 *
	 * @param mixed $default
	 */
	public function get( string $key, mixed $default = null ): mixed {
		return $this->all()[ $key ] ?? $default;
	}

	/**
	 * Returns all stored settings.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( $this->loaded !== null ) {
			return $this->loaded;
		}

		$cached = $this->cache->get( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			$this->loaded = $cached;
			return $cached;
		}

		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT setting_key, setting_value FROM %i', $this->table() ),
			\ARRAY_A
		);

		$settings = array();
		foreach ( (array) $rows as $row ) {
			$settings[ (string) $row['setting_key'] ] = self::decode( $row['setting_value'] );
		}

		$this->cache->set( self::CACHE_KEY, $settings, 300 );
		$this->loaded = $settings;

		return $settings;
	}

	/**
	 * The settings as a typed object with defaults.
	 */
	public function config(): ResolvedConfig {
		return new ResolvedConfig( $this->all() );
	}

	/**
	 * The settings that apply to one appointment: cancellation rules,
	 * approval, location and the texts shown to the customer.
	 */
	public function configForAppointment( Appointment $appointment ): ResolvedConfig {
		$config = $this->config();

		/**
		 * Filters the settings that apply to an appointment, for example to
		 * use another cancellation deadline or location for some appointments.
		 *
		 * @param ResolvedConfig $config      The plugin settings.
		 * @param Appointment    $appointment The appointment.
		 */
		$filtered = apply_filters( 'erta_appointment_config', $config, $appointment );

		return $filtered instanceof ResolvedConfig ? $filtered : $config;
	}

	// -------------------------------------------------------------------------
	// Writes
	// -------------------------------------------------------------------------

	/**
	 * Stores a setting.
	 *
	 * @param mixed $value Scalar or array; arrays are stored as JSON.
	 */
	public function set( string $key, mixed $value ): void {
		$this->setMany( array( $key => $value ) );
	}

	/**
	 * Stores several settings.
	 *
	 * @param array<string, mixed> $settings
	 */
	public function setMany( array $settings ): void {
		global $wpdb;

		foreach ( $settings as $key => $value ) {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (setting_key, setting_value) VALUES (%s, %s)
					 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
					$this->table(),
					(string) $key,
					self::encode( $value )
				)
			);
		}

		$this->forget();
	}

	/**
	 * Deletes a setting.
	 */
	public function delete( string $key ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'setting_key' => $key ) );
		$this->forget();
	}

	// -------------------------------------------------------------------------
	// Value encoding
	// -------------------------------------------------------------------------

	public static function encode( mixed $value ): string {
		if ( is_array( $value ) || is_object( $value ) ) {
			return (string) wp_json_encode( $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		return (string) $value;
	}

	/**
	 * Reverses encode(). A numeric text becomes a number only when nothing is
	 * lost, so values such as "0850" keep their leading zero.
	 */
	public static function decode( ?string $value ): mixed {
		if ( $value === null ) {
			return null;
		}

		$trimmed = trim( $value );

		if ( in_array( $trimmed[0] ?? '', array( '{', '[' ), true ) ) {
			$decoded = json_decode( $trimmed, true );
			if ( json_last_error() === JSON_ERROR_NONE ) {
				return $decoded;
			}
		}

		if ( $trimmed === 'true' ) {
			return true;
		}
		if ( $trimmed === 'false' ) {
			return false;
		}
		if ( is_numeric( $trimmed ) && (string) ( $trimmed + 0 ) === $trimmed ) {
			return $trimmed + 0;
		}

		return $trimmed;
	}

	// -------------------------------------------------------------------------
	// Internals
	// -------------------------------------------------------------------------

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'erta_settings';
	}

	private function forget(): void {
		$this->loaded = null;
		$this->cache->delete( self::CACHE_KEY );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
