<?php

declare(strict_types=1);

namespace ERTAppointment\Domain\Appointment;

defined( 'ABSPATH' ) || exit;

/**
 * The page visitors book on, used for the {{booking_url}} placeholder.
 */
final class BookingPage {

	/**
	 * URL of the published page that contains the booking shortcode or block;
	 * the site's home page when there is none.
	 */
	public static function url(): string {
		static $url = null;
		if ( $url !== null ) {
			return $url;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one lookup per request, memoised.
		$pageId = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'page' AND post_status = 'publish'
				   AND ( post_content LIKE %s OR post_content LIKE %s )
				 ORDER BY ID ASC LIMIT 1",
				'%[erta_booking%', // "_" matches any character, so [erta-booking] is found too.
				'%<!-- wp:ert-appointment/booking%'
			)
		);

		/**
		 * Filters the page visitors book on.
		 *
		 * @param int $pageId Detected page ID (0 when none was found).
		 */
		$pageId = (int) apply_filters( 'erta_booking_page_id', $pageId );

		$url = $pageId > 0 ? (string) get_permalink( $pageId ) : home_url( '/' );

		return $url;
	}
}
