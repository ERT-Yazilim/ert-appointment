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
 * [erta_booking]              — Full booking widget (Vue SPA mount point)
 * [erta_my_appointments]     — Customer's own appointment list
 * [erta_booking department="slug" provider="id"]  — Pre-filtered widget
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
	 *  - department  : pre-select department slug
	 *  - provider    : pre-select provider ID
	 *  - form        : override form ID
	 *  - general_booking : skip department/provider selection when possible
	 *  - lock_department : prevent changing preselected department
	 *  - lock_provider   : prevent changing preselected provider
	 *
	 * @param array<string, string>|string $atts
	 */
	public function renderBookingWidget( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'department' => '',
				'provider'   => '',
				'form'       => '',
				'booking_mode' => '',
				'general_booking' => '0',
				'lock_department' => '0',
				'lock_provider'   => '0',
			),
			$atts,
			'erta_booking'
		);

		$shortcodeGeneralBooking = ! empty( $atts['general_booking'] ) && in_array( strtolower( (string) $atts['general_booking'] ), array( '1', 'true', 'yes' ), true );
		$legacyGeneralBooking    = (bool) $this->settings->getGlobal( 'allow_general_booking', false );
		$settingsMode            = sanitize_key( (string) $this->settings->getGlobal( 'booking_mode', '' ) );
		$shortcodeMode           = sanitize_key( (string) $atts['booking_mode'] );

		$allowedModes = \ERTAppointment\Settings\ResolvedConfig::availableBookingModes();

		if ( in_array( $shortcodeMode, $allowedModes, true ) ) {
			$effectiveMode = $shortcodeMode;
		} elseif ( $shortcodeGeneralBooking || $legacyGeneralBooking ) {
			$effectiveMode = 'general';
		} elseif ( in_array( $settingsMode, $allowedModes, true ) ) {
			$effectiveMode = $settingsMode;
		} else {
			$effectiveMode = 'general';
		}

		// Build data attributes for the Vue app to pick up.
		$dataAttrs = '';
		if ( $atts['department'] ) {
			$dataAttrs .= ' data-department="' . esc_attr( $atts['department'] ) . '"';
		}
		if ( $atts['provider'] ) {
			$dataAttrs .= ' data-provider="' . esc_attr( $atts['provider'] ) . '"';
		}
		if ( $atts['form'] ) {
			$dataAttrs .= ' data-form="' . esc_attr( $atts['form'] ) . '"';
		}

		$dataAttrs .= ' data-booking-mode="' . esc_attr( $effectiveMode ) . '"';

		if ( ! empty( $atts['lock_department'] ) && in_array( strtolower( (string) $atts['lock_department'] ), array( '1', 'true', 'yes' ), true ) ) {
			$dataAttrs .= ' data-lock-department="1"';
		}

		if ( ! empty( $atts['lock_provider'] ) && in_array( strtolower( (string) $atts['lock_provider'] ), array( '1', 'true', 'yes' ), true ) ) {
			$dataAttrs .= ' data-lock-provider="1"';
		}

		ob_start();
		?>
		<div id="erta-booking-app" class="erta-booking-host"<?php echo wp_kses_data( $dataAttrs ); ?>>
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
