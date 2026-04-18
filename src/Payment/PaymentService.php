<?php

declare(strict_types=1);

namespace ERTAppointmentPro\Payment;

if ( ! defined( 'ABSPATH' ) ) exit;

use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Domain\Appointment\AppointmentStatus;
use ERTAppointment\Domain\Appointment\PaymentStatus;
use ERTAppointment\Settings\SettingsManager;

/**
 * Orchestrates payment across multiple gateways.
 *
 * Hooked into 'erta_after_booking_saved' filter (Lite extension point).
 * When an appointment requires payment, this service creates the payment
 * session and attaches the payment URL to the appointment object.
 *
 * The AppointmentRepository is injected so that after a successful webhook
 * the appointment entity can be re-fetched, status-updated via the domain
 * layer, and the 'erta_appointment_confirmed_by_payment' action fired for
 * Zoom / Google Calendar hooks to react to.
 */
final class PaymentService
{
    /**
     * @param PaymentGatewayInterface[] $gateways
     */
    public function __construct(
        private readonly array               $gateways,
        private readonly AppointmentRepository $repository,
    ) {}

    // ── Booking hook ──────────────────────────────────────────────────────

    /**
     * Called by the 'erta_after_booking_saved' filter.
     * If payment is required, initiates the payment session.
     */
    public function handleBooking(Appointment $appointment, SettingsManager $settings): Appointment
    {
        $config = $settings->resolveForProvider($appointment->providerId);

        if (! $config->requiresPayment() || ! $appointment->requiresPayment()) {
            return $appointment;
        }

        $gateway = $this->resolveGateway(get_option('erta_payment_gateway', 'stripe'));

        if ($gateway === null) {
            // No gateway configured — skip payment.
            return $appointment;
        }

        try {
            $paymentUrl = $gateway->createPaymentUrl($appointment);
            return $appointment->withPaymentUrl($paymentUrl);
        } catch (\Throwable $e) {
            // Log but don't crash the booking.
            if (defined('WP_DEBUG') && WP_DEBUG) {
                debug_log('[ERTA Pro] Payment initiation failed: ' . $e->getMessage());
            }
            return $appointment;
        }
    }

    /**
     * Called by the 'erta_before_cancel_notifications' filter.
     * Processes refund if the appointment was paid.
     */
    public function handleCancellation(Appointment $appointment): Appointment
    {
        if (! $appointment->isPaid()) {
            return $appointment;
        }

        $gateway = $this->resolveGateway(
            $appointment->paymentGateway ?? get_option('erta_payment_gateway', 'stripe')
        );

        if ($gateway === null) {
            return $appointment;
        }

        try {
            $refunded = $gateway->refund($appointment);

            if ($refunded) {
                return $appointment->withPayment(
                    PaymentStatus::Refunded,
                    $appointment->paymentGateway,
                    $appointment->paymentTransactionId
                );
            }
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                debug_log('[ERTA Pro] Refund failed: ' . $e->getMessage());
            }
        }

        return $appointment;
    }

    // ── Webhook ───────────────────────────────────────────────────────────

    /**
     * Handles a payment webhook from any gateway.
     * Route: POST /erta/v1/payment/webhook/{gateway}
     *
     * Gateway implementations call do_action('erta_appointment_confirmed_by_payment', $id)
     * after they persist the payment to the DB. That hook is listened to by
     * ZoomHooks and GoogleCalendarHooks.
     *
     * As a safety net, if a gateway returns true but did NOT fire the action
     * (e.g. the gateway writes directly to the DB via $wpdb), we fetch the
     * appointment and fire it here so that Zoom/Calendar integrations never
     * miss a confirmed booking.
     */
    public function handleWebhook(WP_REST_Request $request): WP_REST_Response
    {
        $gatewayName = sanitize_key($request->get_param('gateway'));
        $gateway     = $this->resolveGateway($gatewayName);

        if ($gateway === null) {
            return new WP_REST_Response(['error' => 'Unknown gateway'], 400);
        }

        // Track whether the action was fired from within the gateway.
        $actionFiredCount = 0;
        $fireListener = function () use (&$actionFiredCount): void {
            ++$actionFiredCount;
        };
        add_action('erta_appointment_confirmed_by_payment', $fireListener, PHP_INT_MIN, 0);

        try {
            $confirmed = $gateway->handleWebhook($request);
        } catch (\Throwable $e) {
            remove_action('erta_appointment_confirmed_by_payment', $fireListener, PHP_INT_MIN);
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }

        remove_action('erta_appointment_confirmed_by_payment', $fireListener, PHP_INT_MIN);

        // If the gateway confirmed the payment but never fired the action
        // (e.g. it writes to the DB directly and only returns true), do it now.
        // We look up the appointment_id from the request context — each gateway
        // stores it as a URL/query param named 'appt_id' on success redirects,
        // but in a webhook context it may not be present. Fall through silently
        // if we can't determine the ID here; the gateway should fire the action.
        if ($confirmed && $actionFiredCount === 0) {
            $apptId = (int) ($request->get_param('appt_id') ?? 0);
            if ($apptId > 0) {
                $appt = $this->repository->findById($apptId);
                if ($appt && $appt->status === AppointmentStatus::Confirmed) {
                    do_action('erta_appointment_confirmed_by_payment', $apptId);
                }
            }
        }

        return new WP_REST_Response(['received' => true, 'confirmed' => $confirmed]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /**
     * Returns available gateway slugs for the settings dropdown.
     *
     * @return list<array{name: string, label: string}>
     */
    public function availableGateways(): array
    {
        return array_map(
            fn(PaymentGatewayInterface $g) => [
                'name'  => $g->getName(),
                'label' => ucfirst($g->getName()),
            ],
            $this->gateways
        );
    }

    private function resolveGateway(string $name): ?PaymentGatewayInterface
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->getName() === $name) {
                return $gateway;
            }
        }
        return null;
    }
}
