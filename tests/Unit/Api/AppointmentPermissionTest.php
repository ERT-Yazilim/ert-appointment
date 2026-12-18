<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Api;

use ReflectionClass;
use WP_REST_Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Api\Controllers\AppointmentApiController;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentRepository;
use ERTAppointment\Domain\Appointment\AppointmentService;
use ERTAppointment\Domain\Appointment\ManageLink;
use ERTAppointment\Settings\SettingsManager;

/**
 * Permission callbacks of the /appointments/{id} REST routes.
 *
 * Users: 1 administrator, 10 the account that booked appointment 7,
 * 20 another account with the same email address, 30 a user an add-on
 * granted only the 'confirm' action, 40 an unrelated logged-in user.
 */
final class AppointmentPermissionTest extends TestCase
{
    private const EMAIL = 'customer@example.com';

    private AppointmentApiController $controller;

    protected function setUp(): void
    {
        $GLOBALS['erta_test_user_id'] = 0;
        $GLOBALS['erta_test_caps']    = [1 => ['erta_manage_all']];
        $GLOBALS['erta_test_filters'] = [
            'erta_user_can_manage_appointment' => [
                static fn(bool $allowed, Appointment $appointment, int $userId, string $action): bool
                    => $allowed || ($userId === 30 && $action === 'confirm'),
            ],
        ];

        $repository = $this->createMock(AppointmentRepository::class);
        $repository->method('findById')->willReturnCallback(
            fn(int $id): ?Appointment => $id === 7 ? $this->appointment() : null
        );

        // The permission callbacks only use the repository.
        $service  = (new ReflectionClass(AppointmentService::class))->newInstanceWithoutConstructor();
        $settings = (new ReflectionClass(SettingsManager::class))->newInstanceWithoutConstructor();

        $this->controller = new AppointmentApiController($service, $repository, $settings);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['erta_test_user_id'], $GLOBALS['erta_test_caps'], $GLOBALS['erta_test_filters']);
    }

    private function appointment(?int $customerUserId = 10): Appointment
    {
        return Appointment::fromRow([
            'id'               => 7,
            'customer_user_id' => $customerUserId,
            'customer_name'    => 'Test Customer',
            'customer_email'   => self::EMAIL,
            'start_datetime'   => '2030-06-17 10:00:00',
            'end_datetime'     => '2030-06-17 10:30:00',
            'duration_minutes' => 30,
            'status'           => 'confirmed',
            'created_at'       => '2030-06-01 09:00:00',
            'updated_at'       => '2030-06-01 09:00:00',
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function request(array $extra = [], int $id = 7): WP_REST_Request
    {
        return new WP_REST_Request(['id' => $id] + $extra);
    }

    private function as(int $userId): void
    {
        $GLOBALS['erta_test_user_id'] = $userId;
    }

    // ── View ────────────────────────────────────────────────────────────

    public function test_other_account_with_the_same_email_cannot_view(): void
    {
        $this->as(20);
        $this->assertFalse($this->controller->canViewAppointment($this->request()));
    }

    public function test_guest_without_link_cannot_view(): void
    {
        $this->as(0);
        $this->assertFalse($this->controller->canViewAppointment($this->request()));
        $this->assertFalse($this->controller->canViewAppointment($this->request(['token' => 'wrong'])));
    }

    public function test_booking_account_can_view(): void
    {
        $this->as(10);
        $this->assertTrue($this->controller->canViewAppointment($this->request()));
    }

    public function test_holder_of_a_valid_manage_link_can_view(): void
    {
        $this->as(0);
        $token = ManageLink::token($this->appointment());
        $this->assertTrue($this->controller->canViewAppointment($this->request(['token' => $token])));
    }

    public function test_manage_link_of_another_appointment_does_not_open_this_one(): void
    {
        $this->as(0);
        $token = ManageLink::token($this->appointment());
        $this->assertFalse($this->controller->canViewAppointment($this->request(['token' => $token], 8)));
    }

    public function test_guest_booking_is_not_owned_by_any_account(): void
    {
        // A guest booking has no account; user 0 must never match it.
        $this->as(0);
        $repository = $this->createMock(AppointmentRepository::class);
        $repository->method('findById')->willReturn($this->appointment(null));
        $controller = new AppointmentApiController(
            (new ReflectionClass(AppointmentService::class))->newInstanceWithoutConstructor(),
            $repository,
            (new ReflectionClass(SettingsManager::class))->newInstanceWithoutConstructor()
        );
        $this->assertFalse($controller->canViewAppointment($this->request()));
        $this->assertFalse($controller->canCancelAppointment($this->request()));
    }

    public function test_administrator_can_view(): void
    {
        $this->as(1);
        $this->assertTrue($this->controller->canViewAppointment($this->request()));
    }

    // ── Status changes ──────────────────────────────────────────────────

    public function test_confirm_permission_allows_confirm_only(): void
    {
        $this->as(30);
        $this->assertTrue($this->controller->canConfirmAppointment($this->request()));
        $this->assertFalse($this->controller->canCompleteAppointment($this->request()));
        $this->assertFalse($this->controller->canMarkNoShow($this->request()));
        $this->assertFalse($this->controller->canUnconfirmAppointment($this->request()));
        $this->assertFalse($this->controller->canViewAppointment($this->request()));
        $this->assertFalse($this->controller->canCancelAppointment($this->request()));
        $this->assertFalse($this->controller->canRescheduleAppointment($this->request()));
    }

    /** @return array<string, array{string, string}> */
    public static function statusRoutes(): array
    {
        return [
            'confirm'   => ['canConfirmAppointment', 'confirm'],
            'unconfirm' => ['canUnconfirmAppointment', 'unconfirm'],
            'complete'  => ['canCompleteAppointment', 'complete'],
            'no-show'   => ['canMarkNoShow', 'no_show'],
        ];
    }

    #[DataProvider('statusRoutes')]
    public function test_each_status_route_asks_for_its_own_action(string $method, string $action): void
    {
        $asked = [];
        $GLOBALS['erta_test_filters']['erta_user_can_manage_appointment'] = [
            static function (bool $allowed, Appointment $appointment, int $userId, string $a) use (&$asked): bool {
                $asked[] = $a;
                return false;
            },
        ];
        $this->as(40);
        $this->assertFalse($this->controller->{$method}($this->request()));
        $this->assertSame([$action], $asked);
    }

    #[DataProvider('statusRoutes')]
    public function test_customer_and_link_holder_cannot_change_status(string $method): void
    {
        $this->as(10);
        $this->assertFalse($this->controller->{$method}($this->request()));

        $this->as(0);
        $token = ManageLink::token($this->appointment());
        $this->assertFalse($this->controller->{$method}($this->request(['token' => $token])));
    }

    #[DataProvider('statusRoutes')]
    public function test_administrator_can_change_status(string $method): void
    {
        $this->as(1);
        $this->assertTrue($this->controller->{$method}($this->request()));
    }

    // ── Cancel and reschedule ───────────────────────────────────────────

    public function test_unrelated_logged_in_user_cannot_cancel_or_reschedule(): void
    {
        foreach ([40, 20] as $userId) {
            $this->as($userId);
            $this->assertFalse($this->controller->canCancelAppointment($this->request()), "user $userId cancel");
            $this->assertFalse($this->controller->canRescheduleAppointment($this->request()), "user $userId reschedule");
        }
    }

    public function test_booking_account_and_link_holder_can_cancel_and_reschedule(): void
    {
        $this->as(10);
        $this->assertTrue($this->controller->canCancelAppointment($this->request()));
        $this->assertTrue($this->controller->canRescheduleAppointment($this->request()));

        $this->as(0);
        $token = ManageLink::token($this->appointment());
        $this->assertTrue($this->controller->canCancelAppointment($this->request(['token' => $token])));
        $this->assertTrue($this->controller->canRescheduleAppointment($this->request(['token' => $token])));
    }

    public function test_add_on_grant_is_per_action_for_cancel_and_reschedule(): void
    {
        $GLOBALS['erta_test_filters']['erta_user_can_manage_appointment'] = [
            static fn(bool $allowed, Appointment $appointment, int $userId, string $action): bool
                => $userId === 50 && $action === 'cancel',
        ];
        $this->as(50);
        $this->assertTrue($this->controller->canCancelAppointment($this->request()));
        $this->assertFalse($this->controller->canRescheduleAppointment($this->request()));
    }

    public function test_missing_appointment_is_refused(): void
    {
        $this->as(10);
        $this->assertFalse($this->controller->canViewAppointment($this->request([], 99)));
        $this->assertFalse($this->controller->canCancelAppointment($this->request([], 99)));
    }
}
