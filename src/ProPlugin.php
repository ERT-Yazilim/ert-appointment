<?php

declare(strict_types=1);

namespace ERTAppointmentPro;

if ( ! defined( 'ABSPATH' ) ) exit;

use ERTAppointment\Container;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Domain\Notification\NotificationService;
use ERTAppointment\Settings\SettingsManager;
use ERTAppointmentPro\Payment\PaymentService;
use ERTAppointmentPro\Payment\Gateways\StripeGateway;
use ERTAppointmentPro\Payment\Gateways\PayPalGateway;
use ERTAppointmentPro\Payment\Gateways\IyzicoGateway;
use ERTAppointmentPro\Payment\Gateways\PayTrGateway;
use ERTAppointmentPro\Notifications\Channels\SmsChannel;
use ERTAppointmentPro\Notifications\Channels\WhatsAppChannel;
use ERTAppointmentPro\Reports\ReportService;
use ERTAppointmentPro\GoogleCalendar\GoogleCalendarService;
use ERTAppointmentPro\GoogleCalendar\GoogleCalendarHooks;
use ERTAppointmentPro\Zoom\ZoomService;
use ERTAppointmentPro\Zoom\ZoomHooks;
use ERTAppointmentPro\Waitlist\WaitlistService;
use ERTAppointmentPro\Form\FormMetaService;
use ERTAppointmentPro\Provider\AdminProviderApiController;
use ErtLicense\LicenseClient;
use ErtLicense\LicenseConfig;
use ErtLicense\LicensePage;

final class ProPlugin
{
    private function __construct(private readonly Container $container) {}

    /**
     * Boot the Pro add-on.
     *
     * @param Container     $container  Lite DI container.
     * @param LicenseClient $license    Pre-configured licence client, built in
     *                                  the main plugin file so it can read the
     *                                  plugin header via __FILE__ without any
     *                                  hard-coded version strings or paths.
     */
    public static function boot(Container $container, LicenseClient $license): void
    {
        global $erta_container;
        $erta_container = $container;

        $self = new self($container);

        // Licence client is already configured — just start its hooks.
        $license->boot();

        // Admin lisans sayfasını ekle
        add_action('admin_menu', function () use ($license) {
            (new LicensePage($license))->register();
        });

        // Lisans geçerli değilse Pro özelliklerini yükleme
        if (! $license->isValid()) {
            // Lite'a düş — sadece lisans sayfası görünür
            add_filter('erta_is_pro_active', '__return_false');
            return;
        }

        // Lisans geçerli — __return_false'ı temizle, __return_true ekle.
        // Her ikisinin aynı anda hook listesinde kalması kırılgan olduğu için
        // remove_filter ile temizliyoruz.
        remove_filter('erta_is_pro_active', '__return_false');
        add_filter('erta_is_pro_active', '__return_true');
        $self->registerBindings();
        $self->registerHooks();
        $self->seedProNotificationTemplates();
    }

    private function registerBindings(): void
    {
        $c = $this->container;

        $c->singleton(PaymentService::class, fn() => new PaymentService(
            gateways: [
                new StripeGateway(),
                new PayPalGateway(),
                new IyzicoGateway(),
                new PayTrGateway(),
            ],
            repository: $c->make(AppointmentRepository::class),
        ));

        $c->singleton(SmsChannel::class,           fn() => new SmsChannel($c->make(SettingsManager::class)));
        $c->singleton(WhatsAppChannel::class,      fn() => new WhatsAppChannel($c->make(SettingsManager::class)));
        $c->singleton(ReportService::class,         fn() => new ReportService());
        $c->singleton(GoogleCalendarService::class, fn() => new GoogleCalendarService());
        $c->singleton(ZoomService::class,           fn() => new ZoomService());
        $c->singleton(WaitlistService::class,       fn() => new WaitlistService());
        $c->singleton(FormMetaService::class,       fn() => new FormMetaService());

        $c->singleton(GoogleCalendarHooks::class, fn() => new GoogleCalendarHooks(
            $c->make(GoogleCalendarService::class),
            $c->make(AppointmentRepository::class),
        ));

        $c->singleton(ZoomHooks::class, fn() => new ZoomHooks(
            $c->make(ZoomService::class),
            $c->make(AppointmentRepository::class),
        ));

        // [FIX C] Pro'nun AdminProviderApiController'ını container'a kaydet.
        // Lite'ın RestApiRegistrar'ı container->make(AdminProviderApiController::class)
        // çağırır. Pro bu singleton'ı kaydettiğinde, Lite'ın route'ları otomatik
        // olarak Pro'nun daha kapsamlı controller'ını kullanır.
        $c->singleton(
            \ERTAppointment\Api\Controllers\AdminProviderApiController::class,
            fn() => new AdminProviderApiController(
                $c->make(\ERTAppointment\Domain\Provider\ProviderRepository::class)
            )
        );
    }

    private function registerHooks(): void
    {
        $c = $this->container;

        $c->make(GoogleCalendarHooks::class)->register();
        $c->make(ZoomHooks::class)->register();

        add_filter('erta_notification_channels', function (array $ch): array {
            $ch[] = $this->container->make(SmsChannel::class);
            $ch[] = $this->container->make(WhatsAppChannel::class);
            return $ch;
        });

        add_filter('erta_after_booking_saved', function ($appt, $settings) {
            return $this->container->make(PaymentService::class)->handleBooking($appt, $settings);
        }, 10, 2);

        add_filter('erta_before_cancel_notifications', function ($appt) {
            return $this->container->make(PaymentService::class)->handleCancellation($appt);
        });

        // [FIX B] Randevu iptal edilince bekleme listesindeki ilk kişiyi bilgilendir.
        add_action('erta_appointment_cancelled', function (Appointment $appointment): void {
            if ($appointment->providerId === null) {
                return;
            }
            $date = $appointment->startDatetime->format('Y-m-d');
            $time = $appointment->startDatetime->format('H:i:s');
            $this->container->make(WaitlistService::class)->notifyNext(
                $appointment->providerId,
                $date,
                $time
            );
        });

        // [FIX E] Ödeme ile onaylanan randevular için bildirim gönder.
        //
        // Arka plan: Ödeme gateway'leri webhook aldığında $wpdb ile direkt
        // 'confirmed' yazarlar ve do_action('erta_appointment_confirmed_by_payment', $id)
        // fire ederler. Lite'ın AppointmentService::confirm() metodu idempotent
        // davrandığı için (zaten Confirmed olan randevuya tekrar confirm() çağrılınca
        // erken return yapar ve bildirim göndermez). Bu yüzden Pro burada
        // NotificationService'i direkt çağırarak e-posta/SMS bildirimini sağlar.
        //
        // ZoomHooks ve GoogleCalendarHooks aynı hook'u kendi listener'larıyla
        // dinliyor; bu listener yalnızca bildirim göndermekten sorumludur.
        add_action('erta_appointment_confirmed_by_payment', function (int $appointmentId): void {
            $appointment = $this->container
                ->make(AppointmentRepository::class)
                ->findById($appointmentId);

            if ($appointment === null) {
                return;
            }

            $this->container
                ->make(NotificationService::class)
                ->dispatch('appointment_confirmed', $appointment);
        });

        add_action('erta_activated',        fn()          => $this->runMigrations());

        // Pro cron job'larını deactivation'da temizle.
        add_action('erta_deactivated', function (): void {
            foreach (['ertlc_ert-appointment-pro_check'] as $hook) {
                $ts = wp_next_scheduled($hook);
                if ($ts) {
                    wp_unschedule_event($ts, $hook);
                }
            }
        });
        add_action('erta_rest_api_init',    fn(Container $c) => $this->registerRestRoutes($c));
        add_action(
            'erta_admin_menu_registered',
            fn(Container $c, ?string $hiddenParentSlug = null, ?callable $spaRenderer = null)
                => $this->registerAdminPages($hiddenParentSlug, $spaRenderer),
            10,
            3
        );

        // [FIX A] Doğru hook adı: 'erta_available_placeholder_hints'
        // (Lite'ın TemplateRenderer'ı bu adı fire ediyor; önceki 'erta_placeholder_hints' yanlıştı)
        // Not: ZoomHooks zaten doğru adı kullanıyor; bu blok sadece Pro'nun ek hint'lerini ekler.
        // Zoom hint'leri ZoomHooks::addPlaceholderHints() tarafından ekleniyor,
        // bu yüzden burada artık zoom_link/zoom_password eklemeye gerek yok.
        // Gelecekte Pro-spesifik ek hint'ler için yer tutucu olarak bırakılıyor.
        // (Boş filter eklemek anlamsız olduğundan bu blok kaldırıldı.)

        add_filter('erta_form_meta_get', function ($value, int $formId, string $key) {
            return $this->container->make(FormMetaService::class)->get($formId, $key);
        }, 10, 3);

        add_filter('erta_form_meta_set', function ($handled, int $formId, string $key, $value): bool {
            return $this->container->make(FormMetaService::class)->set($formId, $key, $value);
        }, 10, 4);

        add_filter('erta_form_meta_delete', function ($handled, int $formId, string $key): bool {
            return $this->container->make(FormMetaService::class)->delete($formId, $key);
        }, 10, 3);

        add_filter('erta_enable_slot_capacity', '__return_true');
    }

    private function runMigrations(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $p = $wpdb->prefix;

        dbDelta("CREATE TABLE {$p}erta_waitlist (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            provider_id    BIGINT UNSIGNED NOT NULL,
            date           DATE NOT NULL,
            time           TIME NOT NULL,
            customer_name  VARCHAR(200) NOT NULL,
            customer_email VARCHAR(200) NOT NULL,
            customer_phone VARCHAR(50) NULL,
            status         VARCHAR(20) NOT NULL DEFAULT 'waiting',
            notified_at    DATETIME NULL,
            created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_provider_date (provider_id, date)
        ) {$charset};");

        dbDelta("CREATE TABLE {$p}erta_oauth_tokens (
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id       BIGINT UNSIGNED NOT NULL,
            service       VARCHAR(30) NOT NULL,
            access_token  TEXT NOT NULL,
            refresh_token TEXT NOT NULL,
            expires_at    DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_user_service (user_id, service)
        ) {$charset};");
    }

    private function registerRestRoutes(Container $c): void
    {
        register_rest_route('erta/v1', '/payment/webhook/(?P<gateway>[a-z]+)', [
            'methods'             => 'POST',
            'callback'            => fn($req) => $c->make(PaymentService::class)->handleWebhook($req),
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('erta/v1', '/waitlist', [
            'methods'             => 'POST',
            'callback'            => fn($req) => $c->make(WaitlistService::class)->join($req),
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('erta/v1', '/admin/reports', [
            'methods'             => 'GET',
            'callback'            => fn($req) => $c->make(ReportService::class)->summary($req),
            'permission_callback' => fn() => current_user_can('erta_manage_all'),
        ]);

        // Department-mode availability (department_no_provider).
        // These endpoints are Pro-only; the controller itself also checks isProActive().
        register_rest_route('erta/v1', '/departments/(?P<id>\d+)/slots', [
            'methods'             => 'GET',
            'callback'            => fn($req) => $c->make(\ERTAppointment\Api\Controllers\AvailabilityApiController::class)->getDepartmentSlots($req),
            'permission_callback' => '__return_true',
            'args'                => [
                'id'   => ['required' => true, 'type' => 'integer'],
                'date' => ['required' => true, 'type' => 'string', 'format' => 'date'],
            ],
        ]);

        register_rest_route('erta/v1', '/departments/(?P<id>\d+)/calendar', [
            'methods'             => 'GET',
            'callback'            => fn($req) => $c->make(\ERTAppointment\Api\Controllers\AvailabilityApiController::class)->getDepartmentCalendar($req),
            'permission_callback' => '__return_true',
            'args'                => [
                'id'   => ['required' => true, 'type' => 'integer'],
                'from' => ['required' => true, 'type' => 'string', 'format' => 'date'],
                'to'   => ['required' => true, 'type' => 'string', 'format' => 'date'],
            ],
        ]);
    }

    private function registerAdminPages(?string $hiddenParentSlug = null, ?callable $spaRenderer = null): void
    {
        add_submenu_page(
            $hiddenParentSlug,
            __('Payments', 'ert-appointment'),
            __('Payments', 'ert-appointment'),
            'erta_manage_all',
            'erta-payments',
            $spaRenderer ?: fn() => print('<div id="erta-admin-app" data-page="erta-payments"></div>')
        );
    }

    private function seedProNotificationTemplates(): void
    {
        if (get_option('erta_pro_notification_seed_v1')) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'erta_notification_templates';

        $templates = array(
            array(
                'event_type'     => 'appointment_pending',
                'channel'        => 'sms',
                'recipient_type' => 'customer',
                'subject'        => __('Your booking request has been received', 'ert-appointment'),
                'body'           => $this->customerTemplate('pending'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_confirmed',
                'channel'        => 'sms',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment is confirmed – {{appointment_date}}', 'ert-appointment'),
                'body'           => $this->customerTemplate('confirmed'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_cancelled',
                'channel'        => 'sms',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment has been cancelled', 'ert-appointment'),
                'body'           => $this->customerTemplate('cancelled'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_rescheduled',
                'channel'        => 'sms',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment has been rescheduled – {{appointment_date}}', 'ert-appointment'),
                'body'           => $this->customerTemplate('rescheduled'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_reminder_24h',
                'channel'        => 'sms',
                'recipient_type' => 'customer',
                'subject'        => __('Reminder: Your appointment is tomorrow', 'ert-appointment'),
                'body'           => $this->customerTemplate('reminder'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_pending',
                'channel'        => 'whatsapp',
                'recipient_type' => 'customer',
                'subject'        => __('Your booking request has been received', 'ert-appointment'),
                'body'           => $this->customerTemplate('pending'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_confirmed',
                'channel'        => 'whatsapp',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment is confirmed – {{appointment_date}}', 'ert-appointment'),
                'body'           => $this->customerTemplate('confirmed'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_cancelled',
                'channel'        => 'whatsapp',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment has been cancelled', 'ert-appointment'),
                'body'           => $this->customerTemplate('cancelled'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_rescheduled',
                'channel'        => 'whatsapp',
                'recipient_type' => 'customer',
                'subject'        => __('Your appointment has been rescheduled – {{appointment_date}}', 'ert-appointment'),
                'body'           => $this->customerTemplate('rescheduled'),
                'is_active'      => 0,
            ),
            array(
                'event_type'     => 'appointment_reminder_24h',
                'channel'        => 'whatsapp',
                'recipient_type' => 'customer',
                'subject'        => __('Reminder: Your appointment is tomorrow', 'ert-appointment'),
                'body'           => $this->customerTemplate('reminder'),
                'is_active'      => 0,
            ),
        );

        foreach ($templates as $template) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional duplicate check on plugin templates table.
            $exists = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}erta_notification_templates WHERE event_type = %s AND channel = %s AND recipient_type = %s",
                    $template['event_type'],
                    $template['channel'],
                    $template['recipient_type']
                )
            );

            if (!$exists) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- intentional insert into plugin templates table.
                $wpdb->insert(
                    $table,
                    array_merge(
                        $template,
                        array(
                            'created_at' => current_time('mysql'),
                            'updated_at' => current_time('mysql'),
                        )
                    )
                );
            }
        }

        update_option('erta_pro_notification_seed_v1', true, false);
    }

    private function customerTemplate(string $type): string
    {
        return match ($type) {
            'pending'     => "Hi {{customer_name}}, your booking request is pending confirmation. Date: {{appointment_date}} Time: {{appointment_time}} Provider: {{provider_name}}",
            'confirmed'   => "Hi {{customer_name}}, your appointment is confirmed. Date: {{appointment_date}} Time: {{appointment_time}} Provider: {{provider_name}} {{zoom_link}}",
            'cancelled'   => "Hi {{customer_name}}, your appointment on {{appointment_date}} at {{appointment_time}} has been cancelled.",
            'rescheduled' => "Hi {{customer_name}}, your appointment has been rescheduled. New date: {{appointment_date}} New time: {{appointment_time}} Provider: {{provider_name}}",
            'reminder'    => "Hi {{customer_name}}, reminder: your appointment is tomorrow. Date: {{appointment_date}} Time: {{appointment_time}} Provider: {{provider_name}}",
            default       => '',
        };
    }
}
