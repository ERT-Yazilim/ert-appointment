<?php

declare(strict_types=1);

namespace ERTAppointment\Core;

defined( 'ABSPATH' ) || exit;

use ERTAppointment\Domain\Appointment\ManageLink;
use ERTAppointment\Domain\Form\FormRepository;
use ERTAppointment\Domain\Schedule\AvailabilityService;
use ERTAppointment\Settings\SettingsManager;

/**
 * Registers all plugin shortcodes.
 *
 * [erta_booking]              — Booking widget (Vue SPA mount point)
 * [erta_booking form="id"]    — Booking widget with a specific form
 * [erta_my_appointments]     — Customer's own appointment list
 */
final class Shortcodes {

	public function __construct(
		private readonly AvailabilityService $availabilityService,
		private readonly FormRepository $formRepository,
		private readonly SettingsManager $settings,
	) {}

	public function register(): void {
		add_shortcode( 'erta_booking', array( $this, 'renderBookingWidget' ) );
		add_shortcode( 'erta-booking', array( $this, 'renderBookingWidget' ) );
		add_shortcode( 'erta_my_appointments', array( $this, 'renderMyAppointments' ) );
		add_shortcode( 'erta-my-appointments', array( $this, 'renderMyAppointments' ) );
	}

	// -------------------------------------------------------------------------
	// [erta_booking]
	// -------------------------------------------------------------------------

	/**
	 * Renders the booking widget SPA mount point.
	 *
	 * Shortcode attributes:
	 *  - form : override form ID
	 *
	 * @param array<string, string>|string $atts
	 */
	public function renderBookingWidget( array|string $atts = array() ): string {
		$rawAtts = is_array( $atts ) ? $atts : array();
		$atts    = shortcode_atts(
			array(
				'form' => '',
			),
			$atts,
			'erta_booking'
		);

		// Data attributes for the Vue app to pick up.
		$dataAttrs = array();
		if ( $atts['form'] ) {
			$dataAttrs['data-form'] = (string) absint( $atts['form'] );
		}

		/**
		 * Filters the data attributes of the booking widget's mount point.
		 *
		 * @param array<string, string> $dataAttrs Attribute name → value.
		 * @param array<string, mixed>  $rawAtts   Attributes as written in the shortcode.
		 */
		$dataAttrs = (array) apply_filters( 'erta_booking_widget_attributes', $dataAttrs, $rawAtts );

		$attrHtml = '';
		foreach ( $dataAttrs as $name => $value ) {
			$name = sanitize_key( (string) $name );
			if ( ! str_starts_with( $name, 'data-' ) ) {
				continue;
			}
			$attrHtml .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}

		ob_start();
		?>
		<div id="erta-booking-app" class="erta-booking-host"<?php echo $attrHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each name is sanitize_key()'d and each value esc_attr()'d above. ?>>
			<noscript>
				<?php
				esc_html_e(
					'Please enable JavaScript to use the appointment booking system.',
					'ert-appointment'
				);
				?>
			</noscript>
			<div class="erta-loading-placeholder">
				<?php esc_html_e( 'Loading booking form…', 'ert-appointment' ); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// [erta_my_appointments]
	// -------------------------------------------------------------------------

	/**
	 * Renders the customer's appointment management widget.
	 *
	 * With the signed link from an appointment email (?erta_appointment=&erta_token=)
	 * it shows that one appointment, also to visitors who are not logged in; the
	 * token itself is checked by the REST API. Otherwise it lists the logged-in
	 * customer's appointments, or asks the visitor to log in.
	 */
	public function renderMyAppointments(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only link parameters; the token is verified server-side by the REST API.
		$linkId    = isset( $_GET[ ManageLink::QUERY_ID ] ) ? absint( wp_unslash( $_GET[ ManageLink::QUERY_ID ] ) ) : 0;
		$linkToken = isset( $_GET[ ManageLink::QUERY_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_GET[ ManageLink::QUERY_TOKEN ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $linkId > 0 && $linkToken !== '' ) {
			ob_start();
			?>
			<div class="erta-my-appointments-host"
				data-appointment-id="<?php echo esc_attr( (string) $linkId ); ?>"
				data-token="<?php echo esc_attr( $linkToken ); ?>"
				data-logged-in="<?php echo is_user_logged_in() ? '1' : '0'; ?>">
				<div class="erta-loading-placeholder">
					<?php esc_html_e( 'Loading your appointments…', 'ert-appointment' ); ?>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		if ( ! is_user_logged_in() ) {
			$loginUrl = wp_login_url( get_permalink() );

			ob_start();
			?>
			<p class="erta-login-notice">
				<?php
				printf(
					/* translators: %s login URL */
					esc_html__( 'Please %s to view and manage your appointments.', 'ert-appointment' ),
					'<a href="' . esc_url( $loginUrl ) . '">' . esc_html__( 'log in', 'ert-appointment' ) . '</a>'
				);
				?>
			</p>
			<?php
			return ob_get_clean();
		}

		ob_start();
		?>
		<div id="erta-my-appointments-app" class="erta-my-appointments-host"
			data-user-id="<?php echo esc_attr( get_current_user_id() ); ?>">
			<div class="erta-loading-placeholder">
				<?php esc_html_e( 'Loading your appointments…', 'ert-appointment' ); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
