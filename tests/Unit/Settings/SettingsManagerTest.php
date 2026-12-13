<?php

declare(strict_types=1);

namespace ERTAppointment\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ERTAppointment\Infrastructure\Cache\TransientCache;
use ERTAppointment\Settings\SettingsManager;

final class SettingsManagerTest extends TestCase
{
    private SettingsManager $manager;

    protected function setUp(): void
    {
        $GLOBALS['erta_test_transients'] = [];
        $GLOBALS['wpdb']                 = $this->makeWpdbStub();
        $this->manager                   = new SettingsManager(new TransientCache());
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['erta_test_transients']);
    }

    public function test_set_and_get(): void
    {
        $this->manager->set('slot_duration_minutes', 45);

        $this->assertSame(45, $this->manager->get('slot_duration_minutes'));
    }

    public function test_get_returns_default_when_key_missing(): void
    {
        $this->assertSame('default_val', $this->manager->get('nonexistent_key', 'default_val'));
    }

    public function test_set_many_stores_every_key_and_keeps_the_others(): void
    {
        $this->manager->set('email_from_name', 'Salon');
        $this->manager->setMany(['auto_confirm' => false, 'max_advance_days' => 90]);

        $this->assertSame(
            ['email_from_name' => 'Salon', 'auto_confirm' => false, 'max_advance_days' => 90],
            $this->manager->all()
        );
    }

    public function test_a_second_write_replaces_the_value_and_the_cache(): void
    {
        $this->manager->set('min_notice_hours', 2);
        $this->assertSame(120, $this->manager->config()->minimumNotice());

        $this->manager->set('min_notice_hours', 5);
        $this->assertSame(300, $this->manager->config()->minimumNotice());
    }

    public function test_delete_removes_the_setting(): void
    {
        $this->manager->set('appointment_location', 'Main street');
        $this->manager->delete('appointment_location');

        $this->assertNull($this->manager->get('appointment_location'));
    }

    /** @return array<string, array{mixed}> */
    public static function values(): array
    {
        return [
            'true'                => [true],
            'false'               => [false],
            'integer'             => [30],
            'decimal'             => [1.5],
            'text'                => ['Merhaba dünya'],
            'empty text'          => [''],
            'leading zero'        => ['0850'],
            'phone'               => ['+905551112233'],
            'list'                => [['a', 'b']],
            'text with a bracket' => ['[note] bring your ID'],
        ];
    }

    #[DataProvider('values')]
    public function test_values_survive_storage(mixed $value): void
    {
        $this->assertSame($value, SettingsManager::decode(SettingsManager::encode($value)));
    }

    // ── Stub ─────────────────────────────────────────────────────────────

    /** Key-value table in memory; understands the three queries SettingsManager sends. */
    private function makeWpdbStub(): object
    {
        return new class {
            public string $prefix = 'wp_';

            /** @var array<string, string> */
            private array $rows = [];

            public function prepare(string $query, mixed ...$args): array
            {
                return [$query, $args];
            }

            public function query(array $prepared): int
            {
                [, [, $key, $value]] = $prepared;
                $this->rows[$key] = $value;
                return 1;
            }

            public function get_results(array $prepared, string $output): array
            {
                $out = [];
                foreach ($this->rows as $key => $value) {
                    $out[] = ['setting_key' => $key, 'setting_value' => $value];
                }
                return $out;
            }

            public function delete(string $table, array $where): void
            {
                unset($this->rows[$where['setting_key']]);
            }
        };
    }
}
