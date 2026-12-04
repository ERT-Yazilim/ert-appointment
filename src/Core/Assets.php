<?php

declare(strict_types=1);

namespace ERTAppointment\Core;

use ERTAppointment\Settings\SettingsManager;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Manages script and style enqueueing for both frontend and admin.
 *
 * Frontend: Vue 3 booking widget (loaded only on pages with [erta_booking] shortcode).
 * Admin: Separate Vue admin panel bundle.
 */
final class Assets {
	public function __construct(
		private readonly SettingsManager $settings
	) {}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Enqueues frontend assets.
	 * Scripts are only enqueued when the booking shortcode is present on the page.
	 */
	public function enqueueFrontend(): void {
		$this->enqueueFrontendInternal( false );
	}

	/**
	 * Enqueues frontend assets regardless of content detection.
	 */
	public function enqueueFrontendForced(): void {
		$this->enqueueFrontendInternal( true );
	}

	private function enqueueFrontendInternal( bool $force ): void {
		if ( ! $force && ! $this->pageHasBookingShortcode() ) {
			return;
		}

		wp_enqueue_style(
			'erta-frontend',
			ERTA_URL . 'assets/css/frontend.css',
			array(),
			$this->assetVersion( 'assets/css/frontend.css' )
		);

		$this->enqueueModuleScript(
			'erta-frontend',
			ERTA_URL . 'assets/dist/frontend.js'
		);

		wp_localize_script( 'erta-frontend', 'ertaData', $this->frontendConfig() );

		/**
		 * Fires after the booking widget assets are enqueued, so add-ons can
		 * enqueue their own frontend scripts on the same pages.
		 */
		do_action( 'erta_frontend_enqueued' );
	}

	// -------------------------------------------------------------------------
	// Admin
	// -------------------------------------------------------------------------

	/**
	 * Enqueues admin assets only on plugin admin pages.
	 */
	public function enqueueAdmin( string $hookSuffix ): void {
		if ( ! $this->isPluginAdminPage( $hookSuffix ) ) {
			return;
		}

		wp_enqueue_style(
			'erta-admin',
			ERTA_URL . 'assets/css/admin.css',
			array(),
			$this->assetVersion( 'assets/css/admin.css' )
		);

		$this->enqueueAdminLoaderScript();

		wp_localize_script( 'erta-admin', 'ertaAdminData', $this->adminConfig() );
	}

	/**
	 * Enqueues an admin loader script that dynamically imports the Vite module.
	 * This avoids environments that strip type="module" from script tags.
	 */
	private function enqueueAdminLoaderScript(): void {
		wp_register_script(
			'erta-admin',
			ERTA_URL . 'assets/js/admin-loader.js',
			array(),
			ERTA_VERSION,
			true
		);

		wp_enqueue_script( 'erta-admin' );

		$moduleUrl = esc_url_raw( ERTA_URL . 'assets/dist/admin.js?ver=' . $this->assetVersion( 'assets/dist/admin.js' ) );
		wp_add_inline_script(
			'erta-admin',
			'window.ertaAdminModuleUrl = ' . wp_json_encode( $moduleUrl ) . ';',
			'before'
		);
	}

	/**
	 * Cache-busting version for a built asset: plugin version + file mtime,
	 * so browsers pick up rebuilt bundles even when the version is unchanged.
	 */
	private function assetVersion( string $relativePath ): string {
		$mtime = @filemtime( ERTA_PATH . $relativePath ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- missing file falls back to plugin version.
		return $mtime ? ERTA_VERSION . '.' . $mtime : ERTA_VERSION;
	}

	/**
	 * Enqueues a Vite bundle as a module script without using unsupported args keys.
	 */
	private function enqueueModuleScript( string $handle, string $src ): void {
		wp_register_script(
			$handle,
			$src,
			array(),
			$this->assetVersion( (string) str_replace( ERTA_URL, '', $src ) ),
			true
		);

		wp_script_add_data( $handle, 'type', 'module' );
		wp_enqueue_script( $handle );
	}

	/**
	 * Safety net for environments where script data type is stripped or ignored.
	 */
	public function filterScriptTag( string $tag, string $handle, string $src ): string {
		if ( ! in_array( $handle, array( 'erta-admin', 'erta-frontend', 'erta-admin-module' ), true ) ) {
			return $tag;
		}

		if ( str_contains( $tag, 'type="module"' ) || str_contains( $tag, "type='module'" ) ) {
			return $tag;
		}

		if ( str_contains( $tag, 'type=' ) ) {
			$updated = preg_replace( '/\stype=("|\')[^"\']*("|\')/', ' type="module"', $tag, 1 );
			return is_string( $updated ) ? $updated : $tag;
		}

		return str_replace( '<script ', '<script type="module" ', $tag );
	}

	// -------------------------------------------------------------------------
	// Config objects (passed to JS via wp_localize_script)
	// -------------------------------------------------------------------------

	/**
	 * @return array<string, mixed>
	 */
	private function frontendConfig(): array {
		return array(
			'restUrl'    => esc_url_raw( rest_url( 'erta/v1/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'siteUrl'    => get_site_url(),
			'dateFormat' => get_option( 'date_format', 'Y-m-d' ),
			'timeFormat' => get_option( 'time_format', 'H:i' ),
			'dateInputFormatMode' => $this->resolveDateInputFormatMode(),
			'dateInputLang' => $this->resolveDateInputLang(),
			'locale'     => determine_locale(),
			'i18n'       => $this->frontendI18n(),
			// Lets the widget skip the departments request when no add-on provides it.
			'departmentsAvailable' => $this->adminFeatures()['departments'] ?? false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function adminConfig(): array {
		return array(
			'restUrl'    => esc_url_raw( rest_url( 'erta/v1/' ) ),
			'adminUrl'   => admin_url( 'admin.php' ),
			'buyProUrl'  => 'https://www.ertyazilim.com/magaza/appointment-booking-pro',
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'dateFormat' => get_option( 'date_format', 'Y-m-d' ),
			'timeFormat' => get_option( 'time_format', 'H:i' ),
			'dateInputFormatMode' => $this->resolveDateInputFormatMode(),
			'dateInputLang' => $this->resolveDateInputLang(),
			'locale'     => determine_locale(),
			'siteName'       => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'siteAdminEmail' => (string) get_option( 'admin_email' ),
			// Used only to decide whether upgrade prompts are shown.
			'isPro'      => $this->isProActive(),
			'bookingModes'         => \ERTAppointment\Settings\ResolvedConfig::availableBookingModes(),
			'notificationChannels' => array_values( (array) apply_filters( 'erta_notification_channel_keys', array( 'email' ) ) ),
			'features'             => $this->adminFeatures(),
			'i18n'       => $this->adminI18n(),
		);
	}

	/**
	 * Optional admin UI features that add-ons can switch on.
	 *
	 * @return array<string, bool>
	 */
	private function adminFeatures(): array {
		$features = (array) apply_filters( 'erta_admin_features', array(
			'providers'   => false,
			'departments' => false,
		) );
		return array_map( 'boolval', $features );
	}

	private function resolveDateInputFormatMode(): string {
		$mode = sanitize_key( (string) $this->settings->getGlobal( 'date_input_format_mode', 'auto' ) );

		if ( in_array( $mode, array( 'auto', 'dmy', 'mdy', 'ymd' ), true ) ) {
			return $mode;
		}

		return 'auto';
	}

	private function resolveDateInputLang(): string {
		$mode = $this->resolveDateInputFormatMode();

		if ( $mode === 'dmy' ) {
			return 'en-GB';
		}

		if ( $mode === 'mdy' ) {
			return 'en-US';
		}

		if ( $mode === 'ymd' ) {
			return 'sv-SE';
		}

		$locale = str_replace( '_', '-', determine_locale() );

		if ( $locale === '' ) {
			return 'en-US';
		}

		return $locale;
	}

	// -------------------------------------------------------------------------
	// Internals
	// -------------------------------------------------------------------------

	/**
	 * Checks if the current page contains the booking shortcode.
	 * Uses the global $post object.
	 */
	private function pageHasBookingShortcode(): bool {
		global $post;

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( has_block( 'ert-appointment/booking', $post ) ) {
			return true;
		}

		return has_shortcode( $post->post_content, 'erta_booking' )
			|| has_shortcode( $post->post_content, 'erta-booking' )
			|| has_shortcode( $post->post_content, 'erta_my_appointments' )
			|| has_shortcode( $post->post_content, 'erta-my-appointments' );
	}

	/**
	 * Checks if the current screen is a plugin admin page.
	 */
	private function isPluginAdminPage( string $hookSuffix ): bool {
		// Plugin pages all have 'erta-' in their hook suffix.
		return str_contains( $hookSuffix, 'erta-' )
			|| str_contains( $hookSuffix, 'ert-appointment' );
	}

	/**
	 * Returns whether the Pro add-on is active.
	 */
	private function isProActive(): bool {
		return apply_filters( 'erta_is_pro_active', false );
	}

	/**
	 * Frontend translation strings (passed to Vue i18n).
	 *
	 * @return array<string, string>
	 */
	private function frontendI18n(): array {
		return array(
			// ── Booking steps ──────────────────────────────────────────────
			'selectDepartment'      => __( 'Select Department/Service', 'ert-appointment' ),
			'selectProvider'        => __( 'Select Person', 'ert-appointment' ),
			'selectDate'            => __( 'Choose a Date', 'ert-appointment' ),
			'selectTime'            => __( 'Choose a Time', 'ert-appointment' ),
			'fillDetails'           => __( 'Your Details', 'ert-appointment' ),
			'book'                  => __( 'Book Now', 'ert-appointment' ),
			'submit'                => __( 'Submit', 'ert-appointment' ),
			'select'                => __( 'Select', 'ert-appointment' ),
			'back'                  => __( 'Back', 'ert-appointment' ),
			'next'                  => __( 'Next', 'ert-appointment' ),
			'cancel'                => __( 'Cancel', 'ert-appointment' ),
			'confirm'               => __( 'Confirm', 'ert-appointment' ),
			'loading'               => __( 'Loading…', 'ert-appointment' ),

			// ── Booking outcome ────────────────────────────────────────────
			'bookingSuccess'        => __( 'Your appointment has been booked!', 'ert-appointment' ),
			'confirmationEmailSent' => __( 'A confirmation email has been sent to you.', 'ert-appointment' ),
			'bookAnother'           => __( 'Book Another Appointment', 'ert-appointment' ),
			'book-again'            => __( 'Book Again', 'ert-appointment' ),

			// ── Payment ────────────────────────────────────────────────────
			'goToPayment'           => __( 'Go to Payment', 'ert-appointment' ),
			'completePayment'       => __( 'Complete Payment', 'ert-appointment' ),
			'redirectingToPayment'  => __( 'Redirecting to payment…', 'ert-appointment' ),

			// ── Availability ───────────────────────────────────────────────
			'noSlots'               => __( 'No available slots on this day.', 'ert-appointment' ),
			'fullyBooked'           => __( 'Fully booked', 'ert-appointment' ),
			'dayFullyBooked'        => __( 'All times on this day are booked. Please choose another day.', 'ert-appointment' ),

			// ── Errors / validation ────────────────────────────────────────
			'bookingError'          => __( 'Something went wrong. Please try again.', 'ert-appointment' ),
			'slotUnavailable'       => __( 'This slot is no longer available. Please choose another.', 'ert-appointment' ),
			'required'              => __( 'This field is required.', 'ert-appointment' ),
			'invalidEmail'          => __( 'Please enter a valid email address.', 'ert-appointment' ),
			'fullName'              => __( 'Full Name', 'ert-appointment' ),
			'emailAddress'          => __( 'Email Address', 'ert-appointment' ),
			'phoneNumber'           => __( 'Phone Number', 'ert-appointment' ),

			// ── My Appointments ────────────────────────────────────────────
			'myAppointments'        => __( 'My Appointments', 'ert-appointment' ),
			'upcoming'              => __( 'Upcoming', 'ert-appointment' ),
			'past'                  => __( 'Past', 'ert-appointment' ),
			'noAppointments'        => __( 'You have no appointments.', 'ert-appointment' ),
			'reschedule'            => __( 'Reschedule', 'ert-appointment' ),
			'rescheduleAppointment' => __( 'Reschedule Appointment', 'ert-appointment' ),
			'cancelAppointment'     => __( 'Cancel Appointment', 'ert-appointment' ),
			'cancelReason'          => __( 'Reason for cancellation…', 'ert-appointment' ),
			'newDateTime'           => __( 'New Date & Time', 'ert-appointment' ),
			'note'                  => __( 'Note', 'ert-appointment' ),
			'yourAppointment'       => __( 'Your Appointment', 'ert-appointment' ),
			'invalidManageLink'     => __( 'This link is invalid or has expired. Please use the link in your latest appointment email.', 'ert-appointment' ),
			'appointmentCancelled'  => __( 'Your appointment has been cancelled.', 'ert-appointment' ),
			'appointmentRescheduled' => __( 'Your appointment has been rescheduled.', 'ert-appointment' ),
			'changesClosed'         => __( 'This appointment can no longer be changed online. Please contact us.', 'ert-appointment' ),
			'pickNewDate'           => __( 'Choose a new date', 'ert-appointment' ),
			'pickNewTime'           => __( 'Choose a new time', 'ert-appointment' ),
			'loginForAll'           => __( 'Log in to see all your appointments.', 'ert-appointment' ),

			// ── Common fields in success / detail ─────────────────────────
			'date'                  => __( 'Date', 'ert-appointment' ),
			'time'                  => __( 'Time', 'ert-appointment' ),
			'status'                => __( 'Status', 'ert-appointment' ),
		);
	}

	/**
	 * Admin translation strings (passed to Vue via wp_localize_script).
	 *
	 * All values must be proper translatable sentences/words — never pass
	 * the key name itself as the translation string.
	 *
	 * @return array<string, string>
	 */
	private function adminI18n(): array {
		return array(
			// ── Navigation ─────────────────────────────────────────────────
			'dashboard'               => __( 'Dashboard', 'ert-appointment' ),
			'appointments'            => __( 'Appointments', 'ert-appointment' ),
			'departments'             => __( 'Departments', 'ert-appointment' ),
			'providers'               => __( 'Staff', 'ert-appointment' ),
			'forms'                   => __( 'Forms', 'ert-appointment' ),
			'workingHours'            => __( 'Working Hours', 'ert-appointment' ),
			'notifications'           => __( 'Notifications', 'ert-appointment' ),
			'reports'                 => __( 'Reports', 'ert-appointment' ),
			'settings'                => __( 'Settings', 'ert-appointment' ),
			'proBadge'                => __( 'PRO', 'ert-appointment' ),

			// ── Actions ────────────────────────────────────────────────────
			'save'                    => __( 'Save', 'ert-appointment' ),
			'cancel'                  => __( 'Cancel', 'ert-appointment' ),
			'edit'                    => __( 'Edit', 'ert-appointment' ),
			'delete'                  => __( 'Delete', 'ert-appointment' ),
			'confirm'                 => __( 'Confirm', 'ert-appointment' ),
			'undoConfirm'             => __( 'Undo Confirm', 'ert-appointment' ),
			'close'                   => __( 'Close', 'ert-appointment' ),
			'back'                    => __( 'Back', 'ert-appointment' ),
			'next'                    => __( 'Next', 'ert-appointment' ),
			'prev'                    => __( 'Prev', 'ert-appointment' ),
			'book'                    => __( 'Book Now', 'ert-appointment' ),
			'apply'                   => __( 'Apply', 'ert-appointment' ),
			'select'                  => __( 'Select', 'ert-appointment' ),
			'selectDepartment'        => __( 'Select Department/Service', 'ert-appointment' ),
			'selectProvider'          => __( 'Select Person', 'ert-appointment' ),
			'loading'                 => __( 'Loading…', 'ert-appointment' ),
			'saved'                   => __( 'Saved.', 'ert-appointment' ),
			'error'                   => __( 'An error occurred.', 'ert-appointment' ),
			'deleteConfirm'           => __( 'Are you sure you want to delete this item?', 'ert-appointment' ),
			'confirmCancel'           => __( 'Are you sure you want to cancel this appointment?', 'ert-appointment' ),

			// ── Fields ─────────────────────────────────────────────────────
			'name'                    => __( 'Name', 'ert-appointment' ),
			'email'                   => __( 'Email', 'ert-appointment' ),
			'phone'                   => __( 'Phone', 'ert-appointment' ),
			'description'             => __( 'Description', 'ert-appointment' ),
			'status'                  => __( 'Status', 'ert-appointment' ),
			'actions'                 => __( 'Actions', 'ert-appointment' ),
			'date'                    => __( 'Date', 'ert-appointment' ),
			'time'                    => __( 'Time', 'ert-appointment' ),
			'datetime'                => __( 'Date & Time', 'ert-appointment' ),
			'day'                     => __( 'Day', 'ert-appointment' ),
			'notes'                   => __( 'Notes', 'ert-appointment' ),
			'type'                    => __( 'Type', 'ert-appointment' ),
			'duration'                => __( 'Duration', 'ert-appointment' ),
			/* translators: %d: number of minutes, e.g. "30 min". */
			'minutesShort'            => __( '%d min', 'ert-appointment' ),
			'page'                    => __( 'Page', 'ert-appointment' ),
			'copy'                    => __( 'Copy', 'ert-appointment' ),
			'noRecords'               => __( 'No records', 'ert-appointment' ),
			'sortByAppointmentDate'   => __( 'By appointment date', 'ert-appointment' ),
			'sortByCreatedDate'       => __( 'By booking date', 'ert-appointment' ),

			// ── Settings ───────────────────────────────────────────────────
			'general'                 => __( 'General', 'ert-appointment' ),
			'payment'                 => __( 'Payment', 'ert-appointment' ),
			'integrations'            => __( 'Integrations', 'ert-appointment' ),
			'slotDuration'            => __( 'Appointment Duration (minutes)', 'ert-appointment' ),
			'bufferBefore'            => __( 'Early Arrival Time (minutes)', 'ert-appointment' ),
			'bufferAfter'             => __( 'Gap Between Appointments (minutes)', 'ert-appointment' ),
			'arrivalBuffer'           => __( 'Early Arrival Time (minutes)', 'ert-appointment' ),
			'minNotice'               => __( 'Booking Cutoff (hours)', 'ert-appointment' ),
			'minNoticeDesc'           => __( 'How many hours before the appointment the booking window closes.', 'ert-appointment' ),
			'maxAdvance'              => __( 'Maximum Advance (days)', 'ert-appointment' ),
			'autoConfirm'             => __( 'Auto-confirm bookings', 'ert-appointment' ),
			'currency'                => __( 'Currency', 'ert-appointment' ),
			'currencyTRY'             => __( 'TRY — Turkish Lira', 'ert-appointment' ),
			'currencyUSD'             => __( 'USD — US Dollar', 'ert-appointment' ),
			'currencyEUR'             => __( 'EUR — Euro', 'ert-appointment' ),
			'currencyGBP'             => __( 'GBP — Pound', 'ert-appointment' ),
			'bookingStartDate'        => __( 'Booking Start Date', 'ert-appointment' ),
			'bookingEndDate'          => __( 'Booking End Date', 'ert-appointment' ),
			'dateInputFormat'         => __( 'Date Input Format', 'ert-appointment' ),
			'dateInputFormatAuto'     => __( 'Auto (follow site language)', 'ert-appointment' ),
			'dateInputFormatDmy'      => __( 'Day / Month / Year', 'ert-appointment' ),
			'dateInputFormatMdy'      => __( 'Month / Day / Year', 'ert-appointment' ),
			'dateInputFormatYmd'      => __( 'Year / Month / Day', 'ert-appointment' ),
			'dateInputFormatHint'     => __( 'Controls how date pickers are shown in admin and booking search filters.', 'ert-appointment' ),
			'arrivalReminder'         => __( 'Arrival Reminder', 'ert-appointment' ),
			'removeDataOnUninstall'   => __( 'Delete all data when the plugin is deleted', 'ert-appointment' ),
			'customerChanges'           => __( 'Customer cancellation & rescheduling', 'ert-appointment' ),
			'allowCustomerCancel'       => __( 'Customers can cancel online', 'ert-appointment' ),
			'allowCustomerReschedule'   => __( 'Customers can reschedule online', 'ert-appointment' ),
			'changeDeadlineHours'       => __( 'Change deadline (hours before)', 'ert-appointment' ),
			'changeDeadlineHoursDesc'   => __( 'Customers cannot cancel or reschedule within this many hours of the appointment. 0 = until it starts. Staff and administrators are not limited.', 'ert-appointment' ),
			'emailSender'               => __( 'Email sender', 'ert-appointment' ),
			'emailFromName'             => __( 'Sender name', 'ert-appointment' ),
			'emailFromAddress'          => __( 'Sender email', 'ert-appointment' ),
			'emailFromAddressDesc'      => __( 'Leave empty to use the site name and administration email. Use an address on your own domain so emails are not marked as spam; an SMTP plugin may override the sender.', 'ert-appointment' ),
			'adminNotificationEmail'    => __( 'Admin notification email', 'ert-appointment' ),
			'adminNotificationEmailDesc' => __( 'Where administrator notifications are sent. Empty = the site administration email.', 'ert-appointment' ),
			'removeDataOnUninstallHint' => __( 'When enabled, deleting the plugin from the Plugins screen permanently removes its appointments, forms, settings and tables. Deactivating never deletes data.', 'ert-appointment' ),
			'appointmentLocation'     => __( 'Appointment Location', 'ert-appointment' ),
			'bookingFormIntro'        => __( 'Booking Form Intro', 'ert-appointment' ),
			'bookingFormIntroColor'   => __( 'Booking Form Intro Box Color', 'ert-appointment' ),
			'postBookingInstructions' => __( 'Post Booking Instructions', 'ert-appointment' ),
			'postBookingInstructionsColor' => __( 'Post Booking Instructions Box Color', 'ert-appointment' ),
			'allowGeneralBooking'     => __( 'Allow General Booking', 'ert-appointment' ),
			'bookingMode'             => __( 'Booking Mode', 'ert-appointment' ),
			'bookingModeGeneral'      => __( 'General booking (no department, no provider)', 'ert-appointment' ),
			'bookingModeDeptOnly'     => __( 'Department-based (without provider selection)', 'ert-appointment' ),
			'bookingModeDeptProvider' => __( 'Department-based (with provider selection)', 'ert-appointment' ),
			'bookingModeProvider'     => __( 'Provider-based (without department step)', 'ert-appointment' ),
			// Booking mode hints
			'bookingModeProviderHint'     => __( 'Customer selects a provider then picks a date and time. No department step. Best for solo practitioners.', 'ert-appointment' ),
			'bookingModeGeneralHint'      => __( 'Customer goes straight to date/time selection. No department or provider step. Best for single-resource businesses.', 'ert-appointment' ),
			'bookingModeDeptOnlyHint'     => __( 'Customer selects a department/service only. The system finds available slots across all providers in that department. Pro required.', 'ert-appointment' ),
			'bookingModeDeptProviderHint' => __( 'Customer selects a department first then a provider. Full selection flow. Pro required.', 'ert-appointment' ),
			// Dept provider assignment
			// Search widget
			'enableSearch'                => __( 'Enable Search Widget', 'ert-appointment' ),
			'enableSearchHelp'            => __( 'Show a search panel above the booking form so customers can filter by date, department or provider before picking a slot.', 'ert-appointment' ),
			'searchWidget'                => __( 'Find an Appointment', 'ert-appointment' ),
			'searchFilter'                => __( 'Filter', 'ert-appointment' ),
			'searchResults'               => __( 'Available Slots', 'ert-appointment' ),
			'searchNoResults'             => __( 'No available slots found for the selected filters.', 'ert-appointment' ),
			'searchSelectDate'            => __( 'Select a date to see available times.', 'ert-appointment' ),
			'anyDepartment'               => __( 'Any department', 'ert-appointment' ),
			'anyProvider'                 => __( 'Any provider', 'ert-appointment' ),
			'settingsSaved'           => __( 'Settings saved.', 'ert-appointment' ),
			'msg'                     => __( 'Message', 'ert-appointment' ),
			'global'                  => __( 'Global', 'ert-appointment' ),
			'installationChecklist'   => __( 'Installation Checklist', 'ert-appointment' ),
			'ready'                   => __( 'Ready', 'ert-appointment' ),
			'missing'                 => __( 'Missing', 'ert-appointment' ),
			'missingShort'            => __( 'Missing', 'ert-appointment' ),
			'installationOkMessage'   => __( 'Installation check passed: tables, roles and capabilities are ready.', 'ert-appointment' ),
			'installationMissingMessage' => __( 'Installation issues detected: some tables/roles/capabilities are missing.', 'ert-appointment' ),
			'recheck'                 => __( 'Recheck', 'ert-appointment' ),
			'repairNow'               => __( 'Repair Now', 'ert-appointment' ),
			'selectScopeItemFirst'    => __( 'Please select a scope item first.', 'ert-appointment' ),
			'buyPro'                  => __( 'Buy PRO', 'ert-appointment' ),

			// ── Appointment statuses ───────────────────────────────────────
			'pending'                 => __( 'Pending', 'ert-appointment' ),
			'confirmed'               => __( 'Confirmed', 'ert-appointment' ),
			'cancelled'               => __( 'Cancelled', 'ert-appointment' ),
			'completed'               => __( 'Completed', 'ert-appointment' ),
			'rescheduled'             => __( 'Rescheduled', 'ert-appointment' ),
			'no_show'                 => __( 'No Show', 'ert-appointment' ),
			'paid'                    => __( 'Paid', 'ert-appointment' ),
			'appointment'             => __( 'Appointment', 'ert-appointment' ),
			'newAppointment'          => __( 'New Appointment', 'ert-appointment' ),
			'noAppointments'          => __( 'No appointments found.', 'ert-appointment' ),
			'allStatuses'             => __( 'All Statuses', 'ert-appointment' ),
			'allDepartments'          => __( 'All Departments', 'ert-appointment' ),
			'searchCustomer'          => __( 'Search customer…', 'ert-appointment' ),
			'cancelAppointment'       => __( 'Cancel Appointment', 'ert-appointment' ),
			'cancelReason'            => __( 'Reason for cancellation…', 'ert-appointment' ),
			'todayAppointments'       => __( 'Today\'s Appointments', 'ert-appointment' ),
			'upcomingAppointments'    => __( 'Upcoming Appointments', 'ert-appointment' ),
			'noUpcomingAppointments'  => __( 'No upcoming appointments.', 'ert-appointment' ),
			'thisMonth'               => __( 'This Month', 'ert-appointment' ),
			'appointmentConfirmed'    => __( 'Appointment confirmed.', 'ert-appointment' ),
			'appointmentCancelled'    => __( 'Appointment cancelled.', 'ert-appointment' ),
			'appointmentUnconfirmed'  => __( 'Appointment moved back to pending.', 'ert-appointment' ),
			'deleted'                 => __( 'Deleted.', 'ert-appointment' ),
			'bulkActions'             => __( 'Bulk Actions', 'ert-appointment' ),
			'bulkConfirm'             => __( 'Bulk Confirm', 'ert-appointment' ),
			'bulkReject'              => __( 'Bulk Reject', 'ert-appointment' ),
			'bulkDelete'              => __( 'Bulk Delete', 'ert-appointment' ),
			'pendingApproval'         => __( 'Pending Approval', 'ert-appointment' ),
			'latestAppointments'      => __( 'Latest Appointments', 'ert-appointment' ),
			'free'                    => __( 'Free', 'ert-appointment' ),
			'bulkFailed'              => __( 'Some bulk operations failed.', 'ert-appointment' ),

			// ── Departments ────────────────────────────────────────────────
			'department'              => __( 'Department', 'ert-appointment' ),
			'departmentsProOnly'      => __( 'Departments management is available in Pro.', 'ert-appointment' ),
			'providersProDesc'        => __( 'Staff management with per-staff working hours and settings is available with ERT Appointment Pro.', 'ert-appointment' ),

			// ── Providers ──────────────────────────────────────────────────
			'provider'                => __( 'Staff Member', 'ert-appointment' ),
			'customer'                => __( 'Customer', 'ert-appointment' ),

			// ── Forms ──────────────────────────────────────────────────────
			'newForm'                 => __( 'New Form', 'ert-appointment' ),
			'editForm'                => __( 'Edit Form', 'ert-appointment' ),
			'noForms'                 => __( 'No forms found.', 'ert-appointment' ),
			'formName'                => __( 'Form Name', 'ert-appointment' ),
			'bookingButtonText'       => __( 'Booking Button Text', 'ert-appointment' ),
			'fields'                  => __( 'Fields', 'ert-appointment' ),
			'addField'                => __( 'Add Field', 'ert-appointment' ),
			'fieldLabel'              => __( 'Field Label', 'ert-appointment' ),
			'fieldId'                 => __( 'Field ID', 'ert-appointment' ),
			'placeholder'             => __( 'Placeholder', 'ert-appointment' ),
			'required'                => __( 'Required', 'ert-appointment' ),
			'helpText'                => __( 'Help Text', 'ert-appointment' ),
			'helpTextPlaceholder'     => __( 'Optional help text shown below the field…', 'ert-appointment' ),
			'options'                 => __( 'Options', 'ert-appointment' ),
			'optionLabel'             => __( 'Option Label', 'ert-appointment' ),
			'optionValue'             => __( 'Option Value', 'ert-appointment' ),
			'addOption'               => __( 'Add Option', 'ert-appointment' ),
			'preview'                 => __( 'Preview', 'ert-appointment' ),
			'noFieldsYet'             => __( 'No fields added yet.', 'ert-appointment' ),
			'untitledField'           => __( 'Untitled Field', 'ert-appointment' ),
			'textarea'                => __( 'Text Area', 'ert-appointment' ),

			// ── Working Hours ──────────────────────────────────────────────
			'global'                  => __( 'Global', 'ert-appointment' ),
			'scope'                   => __( 'Scope', 'ert-appointment' ),
			'editScope'               => __( 'Edit Scope', 'ert-appointment' ),
			'globalScopeHint'         => __( 'These hours apply to all providers by default.', 'ert-appointment' ),
			'departmentScopeHint'     => __( 'These hours override the global hours for this department.', 'ert-appointment' ),
			'providerScopeHint'       => __( 'These hours override department and global hours for this provider.', 'ert-appointment' ),
			'workingHoursHint'        => __( 'Set the days and hours when appointments can be booked.', 'ert-appointment' ),
			'breaksHint'              => __( 'Breaks block off time within working hours (e.g. lunch).', 'ert-appointment' ),
			'specialDaysHint'         => __( 'Special days override regular hours for a specific date.', 'ert-appointment' ),
			'breaks'                  => __( 'Breaks', 'ert-appointment' ),
			'specialDays'             => __( 'Special Days', 'ert-appointment' ),
			'closed'                  => __( 'Closed', 'ert-appointment' ),
			'everyDay'                => __( 'Every Day', 'ert-appointment' ),
			'breakName'               => __( 'Break Name', 'ert-appointment' ),
			'newBreak'                => __( 'New Break', 'ert-appointment' ),
			'addBreak'                => __( 'Add Break', 'ert-appointment' ),
			'noBreaks'                => __( 'No breaks defined.', 'ert-appointment' ),
			'specialDayName'          => __( 'Special Day Name', 'ert-appointment' ),
			'addSpecialDay'           => __( 'Add Special Day', 'ert-appointment' ),
			'noSpecialDays'           => __( 'No special days defined.', 'ert-appointment' ),
			'customHours'             => __( 'Custom Hours', 'ert-appointment' ),
			'calendar'                => __( 'Calendar', 'ert-appointment' ),
			'selectScopeItem'         => __( 'Select a provider or department…', 'ert-appointment' ),

			// ── Integrations ───────────────────────────────────────────────

			// ── Notifications ──────────────────────────────────────────────
			'addTemplate'             => __( 'Add Template', 'ert-appointment' ),
			'quickTemplateCombos'      => __( 'Quick Template Combos', 'ert-appointment' ),
			'createCustomerAdminEmail' => __( 'Create Customer + Admin Email', 'ert-appointment' ),
			'templateGroup'           => __( 'Template Group', 'ert-appointment' ),
			'templateChannel'         => __( 'Template Channel', 'ert-appointment' ),
			'templateRecipient'       => __( 'Template Recipient', 'ert-appointment' ),
			'channelEmail'            => __( 'Email', 'ert-appointment' ),
			'channelSms'              => __( 'SMS', 'ert-appointment' ),
			'channelWhatsapp'         => __( 'WhatsApp', 'ert-appointment' ),
			'recipientCustomer'       => __( 'Customer', 'ert-appointment' ),
			'recipientProvider'       => __( 'Provider', 'ert-appointment' ),
			'recipientAdmin'          => __( 'Admin', 'ert-appointment' ),
			'notifEventPending'       => __( 'New Booking (Pending)', 'ert-appointment' ),
			'notifEventConfirmed'     => __( 'Booking Confirmed', 'ert-appointment' ),
			'notifEventCancelled'     => __( 'Booking Cancelled', 'ert-appointment' ),
			'notifEventRescheduled'   => __( 'Booking Rescheduled', 'ert-appointment' ),
			'notifEventCompleted'     => __( 'Appointment Completed', 'ert-appointment' ),
			'notifEventNoShow'        => __( 'No-Show Marked', 'ert-appointment' ),
			'notifEventReminder'      => __( 'Reminder', 'ert-appointment' ),
			'notifEventReminder24h'   => __( '24h Reminder', 'ert-appointment' ),
			'notifEventReminder1h'    => __( '1h Reminder', 'ert-appointment' ),
			'notifEventWaitlist'      => __( 'Waitlist Slot Available', 'ert-appointment' ),
			'subject'                 => __( 'Subject', 'ert-appointment' ),
			'body'                    => __( 'Body', 'ert-appointment' ),
			'active'                  => __( 'Active', 'ert-appointment' ),
			'inactive'                => __( 'Inactive', 'ert-appointment' ),
			'activate'                => __( 'Activate', 'ert-appointment' ),
			'deactivate'              => __( 'Deactivate', 'ert-appointment' ),
			'event'                   => __( 'Event', 'ert-appointment' ),
			'channel'                 => __( 'Channel', 'ert-appointment' ),
			'recipient'               => __( 'Recipient', 'ert-appointment' ),
			'noTemplates'             => __( 'No notification templates found.', 'ert-appointment' ),
			'availablePlaceholders'   => __( 'Available Placeholders', 'ert-appointment' ),
			'clickToInsert'           => __( 'Click to insert', 'ert-appointment' ),
			'templateBodyHint'        => __( 'Use the placeholders above to personalise the message.', 'ert-appointment' ),
			'emailSubjectPlaceholder' => __( 'Enter email subject…', 'ert-appointment' ),

			// ── Reports ────────────────────────────────────────────────────
			'reportsProDesc'          => __( 'Detailed analytics are available with ERT Appointment Pro.', 'ert-appointment' ),
			'paymentsProDesc'         => __( 'Payment history and revenue tracking are available with ERT Appointment Pro.', 'ert-appointment' ),
			'proFeature'              => __( 'Pro Feature', 'ert-appointment' ),
			'upgradeToPro'            => __( 'Upgrade to Pro', 'ert-appointment' ),
			'paymentSettingsProDesc'  => __( 'Online payments with PayTR, iyzico, Stripe and PayPal are available with ERT Appointment Pro.', 'ert-appointment' ),
			'integrationsProDesc'     => __( 'Google Calendar sync, Zoom meetings, SMS and WhatsApp notifications are available with ERT Appointment Pro.', 'ert-appointment' ),
			'departmentLabel'         => __( 'Department/Service Label', 'ert-appointment' ),
			'providerLabel'           => __( 'Person Label', 'ert-appointment' ),
			'frontendStyle'           => __( 'Frontend Style', 'ert-appointment' ),

			// ── Payments (Pro) ─────────────────────────────────────────────────
			'payments'         => __( 'Payments', 'ert-appointment' ),

			// ── Misc ───────────────────────────────────────────────────────
			'myPanel'                 => __( 'My Panel', 'ert-appointment' ),
			'siteName'                => get_bloginfo( 'name' ),
		);
	}
}