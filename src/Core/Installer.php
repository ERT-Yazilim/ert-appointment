<?php

declare(strict_types=1);

namespace ERTAppointment\Core;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- installer intentionally manages plugin schema/data during lifecycle and repair.

use ERTAppointment\Settings\SettingsManager;

/**
 * Handles plugin activation, deactivation, and database schema management.
 * Uses dbDelta for safe incremental table updates.
 */
final class Installer {

	private const DB_VERSION_OPTION = 'erta_db_version';
	private const DB_VERSION        = '1.1.0';
	private const REQUIRED_TABLES   = array(
		'erta_settings',
		'erta_working_hours',
		'erta_breaks',
		'erta_special_days',
		'erta_forms',
		'erta_appointments',
		'erta_notification_templates',
		'erta_notification_logs',
	);

	public function __construct(
		private readonly SettingsManager $settings
	) {}

	// -------------------------------------------------------------------------
	// Lifecycle
	// -------------------------------------------------------------------------

	/**
	 * Runs on plugin activation.
	 * Creates/updates tables, sets default options, and flushes rewrite rules.
	 */
	public function activate(): void {
		$this->runMigrations();
		$this->seedDefaults();
		$this->createRoles();

		flush_rewrite_rules();

		update_option( 'erta_activated_at', current_time( 'mysql' ) );

		// Schedule WP-Cron jobs if not already scheduled.
		if ( ! wp_next_scheduled( 'erta_send_reminders' ) ) {
			wp_schedule_event( time(), 'hourly', 'erta_send_reminders' );
		}
		if ( ! wp_next_scheduled( 'erta_cleanup_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'erta_cleanup_logs' );
		}

		/**
		 * Fires after the plugin has been activated and tables are ready.
		 * Extensions can hook here to run their own migrations.
		 */
		do_action( 'erta_activated' );
	}

	/**
	 * Repairs installation when activation hook was missed or after updates.
	 * Lightweight checks run on init; heavy operations run only if needed.
	 */
	public function maybeRepairInstallation(): void {
		$installedVersion = (string) get_option( self::DB_VERSION_OPTION, '' );
		$adminRole        = get_role( 'administrator' );
		$hasTemplates     = $this->hasNotificationTemplates();

		if ( $installedVersion === self::DB_VERSION && ( $adminRole === null || $adminRole->has_cap( 'erta_manage_all' ) ) && $hasTemplates ) {
			return;
		}

		$this->runMigrations();
		$this->seedDefaults();
		$this->createRoles();
	}

	/**
	 * Forces installation repair for missing tables/roles/capabilities.
	 */
	public function repairInstallation(): void {
		$this->runMigrations();
		$this->seedDefaults();
		$this->createRoles();
	}

	private function hasNotificationTemplates(): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'erta_notification_templates';

		// Missing table (fresh or partly removed install): report "no templates" so the
		// repair runs, instead of querying a table that does not exist.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found !== $table ) {
			return false;
		}

		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );

		return $count > 0;
	}

	/**
	 * Returns installation integrity checklist for admin diagnostics.
	 * Used by Settings page to show missing tables/roles/capabilities.
	 *
	 * @return array{all_ok:bool,db_version:string,installed_version:string,items:array<int,array{key:string,label:string,ok:bool}>}
	 */
	public function getInstallationChecklist(): array {
		global $wpdb;

		$items = array();

		foreach ( self::REQUIRED_TABLES as $tableSuffix ) {
			$tableName = $wpdb->prefix . $tableSuffix;
			$exists    = (string) $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $tableName )
			) === $tableName;

			$items[] = array(
				'key'   => 'table_' . $tableSuffix,
				/* translators: %s: database table name */
				'label' => sprintf( __( 'Database table: %s', 'ert-appointment' ), $tableName ),
				'ok'    => $exists,
			);
		}

		$admin     = get_role( 'administrator' );
		$adminCaps = array( 'erta_manage_all', 'erta_manage_settings' );
		foreach ( $adminCaps as $cap ) {
			$items[] = array(
				'key'   => 'admin_cap_' . $cap,
				/* translators: %s: capability name */
				'label' => sprintf( __( 'Administrator capability: %s', 'ert-appointment' ), $cap ),
				'ok'    => $admin !== null && $admin->has_cap( $cap ),
			);
		}

		$installedVersion = (string) get_option( self::DB_VERSION_OPTION, '' );
		$items[]          = array(
			'key'   => 'db_version_match',
			/* translators: %s: database schema version */
			'label' => sprintf( __( 'Database schema is up to date (schema version %s)', 'ert-appointment' ), self::DB_VERSION ),
			'ok'    => $installedVersion === self::DB_VERSION,
		);

		$allOk = ! array_filter( $items, static fn( array $item ): bool => $item['ok'] !== true );

		return array(
			'all_ok'            => $allOk,
			'db_version'        => self::DB_VERSION,
			'installed_version' => $installedVersion,
			'items'             => $items,
		);
	}

	/**
	 * Runs on plugin deactivation.
	 */
	public function deactivate(): void {
		// Clear all scheduled WP-Cron events registered by this plugin.
		foreach ( array( 'erta_send_reminders', 'erta_cleanup_logs' ) as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
		}

		flush_rewrite_rules();

		/**
		 * Fires when the plugin is deactivated.
		 * Extensions use this to clear their own cron jobs.
		 */
		do_action( 'erta_deactivated' );
	}

	// -------------------------------------------------------------------------
	// Database schema
	// -------------------------------------------------------------------------

	/**
	 * Creates or updates all plugin tables using dbDelta.
	 * Safe to call multiple times; dbDelta only makes necessary changes.
	 */
	public function runMigrations(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		// --- Settings (key-value store) --------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_settings (
			setting_key   VARCHAR(100) NOT NULL,
			setting_value LONGTEXT     NULL,
			PRIMARY KEY  (setting_key)
		) {$charset};"
		);

		// --- Working hours ---------------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_working_hours (
			day_of_week TINYINT    NOT NULL COMMENT '1=Monday...7=Sunday (ISO-8601)',
			is_open     TINYINT(1) NOT NULL DEFAULT 1,
			open_time   TIME       NOT NULL,
			close_time  TIME       NOT NULL,
			PRIMARY KEY  (day_of_week)
		) {$charset};"
		);

		// --- Breaks ----------------------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_breaks (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(100)    NOT NULL DEFAULT '',
			day_of_week TINYINT         NULL COMMENT 'NULL = every open day',
			start_time  TIME            NOT NULL,
			end_time    TIME            NOT NULL,
			PRIMARY KEY  (id)
		) {$charset};"
		);

		// --- Special days (holidays, custom open/close) ----------------------
		dbDelta(
			"CREATE TABLE {$p}erta_special_days (
			date              DATE         NOT NULL,
			name              VARCHAR(200) NOT NULL DEFAULT '',
			is_closed         TINYINT(1)   NOT NULL DEFAULT 1,
			custom_open_time  TIME         NULL,
			custom_close_time TIME         NULL,
			PRIMARY KEY  (date)
		) {$charset};"
		);

		// --- Forms -----------------------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_forms (
			id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name               VARCHAR(200)    NOT NULL,
			fields             LONGTEXT        NOT NULL COMMENT 'JSON field definitions',
			submit_button_text VARCHAR(200)    NOT NULL DEFAULT '',
			ui_styles          LONGTEXT        NULL COMMENT 'JSON colors and sizes of the widget',
			is_active          TINYINT(1)      NOT NULL DEFAULT 1,
			created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_active (is_active)
		) {$charset};"
		);

		// --- Appointments ----------------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_appointments (
			id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			form_id                BIGINT UNSIGNED NULL,
			customer_user_id       BIGINT UNSIGNED NULL,
			customer_name          VARCHAR(200)    NOT NULL,
			customer_email         VARCHAR(200)    NOT NULL,
			customer_phone         VARCHAR(50)     NULL,
			start_datetime         DATETIME        NOT NULL,
			end_datetime           DATETIME        NOT NULL,
			duration_minutes       INT             NOT NULL,
			status                 VARCHAR(30)     NOT NULL DEFAULT 'pending',
			form_data              LONGTEXT        NULL COMMENT 'JSON submitted form values',
			notes                  TEXT            NULL,
			internal_notes         TEXT            NULL COMMENT 'Visible to admins only',
			cancellation_reason    TEXT            NULL,
			rescheduled_from       BIGINT UNSIGNED NULL COMMENT 'Original appointment ID',
			arrival_buffer_minutes INT             NOT NULL DEFAULT 0,
			created_at             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_start (start_datetime),
			KEY idx_status (status),
			KEY idx_customer_email (customer_email),
			KEY idx_customer_user (customer_user_id)
		) {$charset};"
		);

		// --- Notification templates ------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_notification_templates (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event_type     VARCHAR(100)    NOT NULL,
			channel        VARCHAR(20)     NOT NULL,
			recipient_type VARCHAR(20)     NOT NULL,
			subject        VARCHAR(500)    NULL,
            body           LONGTEXT        NOT NULL,
            is_active      TINYINT(1)      NOT NULL DEFAULT 1,
			created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY         idx_event (event_type),
            KEY         idx_active (is_active)
        ) {$charset};"
		);

		// --- Notification log ------------------------------------------------
		dbDelta(
			"CREATE TABLE {$p}erta_notification_logs (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            appointment_id BIGINT UNSIGNED NULL,
            channel        VARCHAR(20)     NOT NULL,
            recipient      VARCHAR(200)    NOT NULL,
            event_type     VARCHAR(100)    NOT NULL,
            status         VARCHAR(20)     NOT NULL DEFAULT 'sent' COMMENT 'sent|failed',
            error_message  TEXT            NULL,
            sent_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY         idx_appointment (appointment_id),
            KEY         idx_event (event_type),
            KEY         idx_status (status)
        ) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	// -------------------------------------------------------------------------
	// Default data
	// -------------------------------------------------------------------------

	/**
	 * Fills empty tables with working defaults, so a visitor can book right
	 * after activation. Existing data is never changed.
	 */
	private function seedDefaults(): void {
		$this->seedDefaultSettings();
		$this->seedDefaultWorkingHours();
		$this->seedDefaultNotificationTemplates();
		$this->seedDefaultForm();
	}

	private function seedDefaultSettings(): void {
		global $wpdb;

		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'erta_settings' ) ) > 0 ) {
			return;
		}

		$this->settings->setMany(
			array(
				'auto_confirm'              => true,
				'slot_duration_minutes'     => 30,
				'buffer_after_minutes'      => 0,
				'min_notice_hours'          => 1,
				'max_advance_days'          => 60,
				'arrival_buffer'            => 0,
				'cancellation_allowed'      => true,
				'rescheduling_allowed'      => true,
				'cancellation_policy_hours' => 0,
				'admin_email'               => get_option( 'admin_email' ),
				'email_from_name'           => get_bloginfo( 'name' ),
				'email_from_address'        => get_option( 'admin_email' ),
				'date_input_format_mode'    => 'auto',
				'remove_data_on_uninstall'  => false,
			)
		);
	}

	/**
	 * Monday to Friday, 09:00–17:00.
	 */
	private function seedDefaultWorkingHours(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'erta_working_hours';

		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) > 0 ) {
			return;
		}

		for ( $day = 1; $day <= 7; $day++ ) {
			$wpdb->insert(
				$table,
				array(
					'day_of_week' => $day,
					'is_open'     => $day <= 5 ? 1 : 0,
					'open_time'   => '09:00',
					'close_time'  => '17:00',
				)
			);
		}
	}

	/**
	 * Inserts built-in email notification templates.
	 */
	private function seedDefaultNotificationTemplates(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'erta_notification_templates';

		$templates = array(
			// --- Customer templates ------------------------------------------
			array(
				'event_type'     => 'appointment_confirmed',
				'channel'        => 'email',
				'recipient_type' => 'customer',
				'subject'        => __( 'Your appointment is confirmed – {{appointment_date}}', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'customer-confirmed' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_cancelled',
				'channel'        => 'email',
				'recipient_type' => 'customer',
				'subject'        => __( 'Your appointment has been cancelled', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'customer-cancelled' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_rescheduled',
				'channel'        => 'email',
				'recipient_type' => 'customer',
				'subject'        => __( 'Your appointment has been rescheduled – {{appointment_date}}', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'customer-rescheduled' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_reminder_24h',
				'channel'        => 'email',
				'recipient_type' => 'customer',
				'subject'        => __( 'Reminder: Your appointment is tomorrow', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'customer-reminder' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_pending',
				'channel'        => 'email',
				'recipient_type' => 'customer',
				'subject'        => __( 'Your booking request has been received', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'customer-pending' ),
				'is_active'      => 1,
			),
			// --- Admin templates ---------------------------------------------
			array(
				'event_type'     => 'appointment_pending',
				'channel'        => 'email',
				'recipient_type' => 'admin',
				'subject'        => __( 'New booking request awaiting approval – {{customer_name}}', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'admin-pending' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_confirmed',
				'channel'        => 'email',
				'recipient_type' => 'admin',
				'subject'        => __( 'New appointment booked – {{customer_name}}', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'admin-new-appointment' ),
				'is_active'      => 1,
			),
			array(
				'event_type'     => 'appointment_cancelled',
				'channel'        => 'email',
				'recipient_type' => 'admin',
				'subject'        => __( 'Appointment cancelled – {{customer_name}}', 'ert-appointment' ),
				'body'           => $this->getTemplateContent( 'admin-cancelled' ),
				'is_active'      => 1,
			),
		);

		foreach ( $templates as $template ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE event_type = %s AND channel = %s AND recipient_type = %s',
					$table,
					$template['event_type'],
					$template['channel'],
					$template['recipient_type']
				)
			);

			if ( ! $exists ) {
				$wpdb->insert(
					$table,
					array_merge(
						$template,
						array(
							'created_at' => current_time( 'mysql' ),
							'updated_at' => current_time( 'mysql' ),
						)
					)
				);
			}
		}
	}

	/**
	 * Returns the raw template body for a given template slug.
	 * Templates support {{placeholder}} syntax.
	 */
	private function getTemplateContent( string $slug ): string {
		$templates = array(

			'customer-pending'      => __(
				'Hi {{customer_name}},

We\'ve received your booking request. It is currently pending confirmation.

📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}

We\'ll send you another email once your appointment is confirmed.

To manage your booking: {{manage_url}}

Thanks,
{{site_name}}',
				'ert-appointment'
			),

			'customer-confirmed'    => __(
				'Hi {{customer_name}},

Your appointment is confirmed! We look forward to seeing you.

📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}

To cancel or reschedule: {{manage_url}}

Thanks,
{{site_name}}',
				'ert-appointment'
			),

			'customer-cancelled'    => __(
				'Hi {{customer_name}},

Your appointment on {{appointment_date}} at {{appointment_time}} has been cancelled.

Reason: {{cancellation_reason}}

We\'d love to see you again. Book a new appointment here:
{{booking_url}}

Thanks,
{{site_name}}',
				'ert-appointment'
			),

			'customer-rescheduled'  => __(
				'Hi {{customer_name}},

Your appointment has been rescheduled.

📅 New Date: {{appointment_date}}
🕐 New Time: {{appointment_time}}

To manage your appointment: {{manage_url}}

Thanks,
{{site_name}}',
				'ert-appointment'
			),

			'customer-reminder'     => __(
				'Hi {{customer_name}},

This is a friendly reminder about your appointment tomorrow.

📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}

Need to reschedule? {{manage_url}}

See you soon,
{{site_name}}',
				'ert-appointment'
			),

			'admin-pending'         => __(
				'A booking request is waiting for your approval.

👤 Customer: {{customer_name}}
📧 Email: {{customer_email}}
📞 Phone: {{customer_phone}}
📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}
📝 Notes: {{notes}}

Approve or cancel it here: {{admin_url}}',
				'ert-appointment'
			),

			'admin-new-appointment' => __(
				'A new appointment has been booked.

👤 Customer: {{customer_name}}
📧 Email: {{customer_email}}
📞 Phone: {{customer_phone}}
📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}
📝 Notes: {{notes}}

View in admin: {{admin_url}}',
				'ert-appointment'
			),

			'admin-cancelled'       => __(
				'An appointment has been cancelled.

👤 Customer: {{customer_name}}
📅 Date: {{appointment_date}}
🕐 Time: {{appointment_time}}
Reason: {{cancellation_reason}}

View in admin: {{admin_url}}',
				'ert-appointment'
			),

		);

		return $templates[ $slug ] ?? '';
	}

	/**
	 * Seeds a minimal default booking form.
	 */
	private function seedDefaultForm(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'erta_forms';

		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', $table ) );
		if ( $exists ) {
			return;
		}

		$fields = array(
			array(
				'id'       => 'customer_name',
				'type'     => 'text',
				'label'    => __( 'Full Name', 'ert-appointment' ),
				'required' => true,
				'system'   => true,
			),
			array(
				'id'       => 'customer_email',
				'type'     => 'email',
				'label'    => __( 'Email Address', 'ert-appointment' ),
				'required' => true,
				'system'   => true,
			),
			array(
				'id'       => 'customer_phone',
				'type'     => 'tel',
				'label'    => __( 'Phone Number', 'ert-appointment' ),
				'required' => false,
				'system'   => true,
			),
			array(
				'id'       => 'notes',
				'type'     => 'textarea',
				'label'    => __( 'Notes', 'ert-appointment' ),
				'required' => false,
				'system'   => false,
			),
			array(
				'id'          => '__calendar__',
				'type'        => 'calendar',
				'label'       => __( 'Select Date', 'ert-appointment' ),
				'required'    => true,
				'system'      => true,
				'placeholder' => true,
				'description' => __( 'Date and time selector – renders the booking calendar widget', 'ert-appointment' ),
			),
		);

		$wpdb->insert(
			$table,
			array(
				'name'      => __( 'Default Booking Form', 'ert-appointment' ),
				'fields'    => wp_json_encode( $fields ),
				'is_active' => 1,
			)
		);
	}

	// -------------------------------------------------------------------------
	// Roles and capabilities
	// -------------------------------------------------------------------------

	/**
	 * Grants the plugin's capabilities to administrators.
	 */
	private function createRoles(): void {
		// Grant full access to admins.
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'erta_manage_all' );
			$admin->add_cap( 'erta_manage_settings' );
		}
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching