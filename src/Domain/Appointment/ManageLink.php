<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

defined( 'ABSPATH' ) || exit;

/**
 * Signed "manage your appointment" link for customers.
 *
 * The token is an HMAC of the appointment ID and the customer email, keyed with
 * the site's auth salt, so it needs no database column and cannot be guessed or
 * reused for another appointment. Whoever holds the link (the customer, through
 * the confirmation email) can view, cancel or reschedule that one appointment
 * without logging in, within the limits set under Settings.
 *
 * The link points to the page that contains [erta_my_appointments].
 */
final class ManageLink {

	public const QUERY_ID    = 'erta_appointment';
	public const QUERY_TOKEN = 'erta_token';

	public static function token( Appointment $appointment ): string {
		$payload = (int) $appointment->id . '|' . strtolower( trim( $appointment->customerEmail ) );

		return substr( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function verify( Appointment $appointment, string $token ): bool {
		return $token !== '' && $appointment->id !== null && hash_equals( self::token( $appointment ), $token );
	}

	public static function url( Appointment $appointment ): string {
		return add_query_arg(
			array(
				self::QUERY_ID    => (int) $appointment->id,
				self::QUERY_TOKEN => self::token( $appointment ),
			),
			self::pageUrl()
		);
	}

	/**
	 * URL of the published page that contains [erta_my_appointments]; falls
	 * back to /my-appointments/ when there is none.
	 */
	public static function pageUrl(): string {
		static $url = null;
		if ( $url !== null ) {
			return $url;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one lookup per request, memoised.
		$pageId = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s
				 ORDER BY ID ASC LIMIT 1",
				'%[erta_my_appointments%' // "_" matches any character, so [erta-my-appointments] is found too.
			)
		);

		/**
		 * Filters the page customers manage their appointments on.
		 *
		 * @param int $pageId Detected page ID (0 when none was found).
		 */
		$pageId = (int) apply_filters( 'erta_manage_page_id', $pageId );

		$url = $pageId > 0 ? (string) get_permalink( $pageId ) : home_url( '/my-appointments/' );

		return $url;
	}
}
