<?php

declare(strict_types=1);

// Minimal WordPress stubs so domain logic tests run without a full WP install.

define('ABSPATH', '/tmp/');
define('ERTA_TEST_MODE', true);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS',  86400);

// ── WP function stubs ─────────────────────────────────────────────────────

if (! function_exists('__')) {
    function __(string $text, string $domain = ''): string { return $text; }
}

if (! function_exists('apply_filters')) {
    // Tests register callbacks in $GLOBALS['erta_test_filters'][$hook].
    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach ($GLOBALS['erta_test_filters'][$hook] ?? [] as $callback) {
            $value = $callback($value, ...$args);
        }
        return $value;
    }
}

if (! function_exists('do_action')) {
    function do_action(string $hook, mixed ...$args): void {}
}

if (! function_exists('get_option')) {
    function get_option(string $key, mixed $default = false): mixed { return $default; }
}

if (! function_exists('wp_json_encode')) {
    function wp_json_encode(mixed $data): string|false { return json_encode($data); }
}

if (! function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $str): string { return trim(strip_tags($str)); }
}

if (! function_exists('sanitize_email')) {
    function sanitize_email(string $email): string { return filter_var($email, FILTER_SANITIZE_EMAIL); }
}

if (! function_exists('is_email')) {
    function is_email(string $email): bool { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
}

if (! function_exists('esc_html')) {
    function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
}

if (! function_exists('rest_sanitize_boolean')) {
    function rest_sanitize_boolean(mixed $value): bool
    {
        return is_string($value) ? ! in_array(strtolower($value), ['false', '0', ''], true) : (bool) $value;
    }
}

if (! function_exists('current_time')) {
    function current_time(string $type): string {
        $now = strtotime($GLOBALS['erta_test_now'] ?? 'now');

        return match ($type) {
            'timestamp' => (string) $now,
            'mysql'     => date('Y-m-d H:i:s', $now),
            default     => date($type, $now),
        };
    }
}

if (! function_exists('wp_timezone_string')) {
    function wp_timezone_string(): string { return 'Europe/Istanbul'; }
}

if (! function_exists('wp_date')) {
    function wp_date(string $format, ?int $timestamp = null, ?DateTimeZone $timezone = null): string
    {
        return (new DateTimeImmutable('@' . ($timestamp ?? time())))
            ->setTimezone($timezone ?? new DateTimeZone('UTC'))
            ->format($format);
    }
}

// Transients live in an array for the duration of a test.
if (! function_exists('get_transient')) {
    function get_transient(string $key): mixed { return $GLOBALS['erta_test_transients'][$key] ?? false; }
    function set_transient(string $key, mixed $value, int $ttl = 0): bool
    {
        $GLOBALS['erta_test_transients'][$key] = $value;
        return true;
    }
    function delete_transient(string $key): bool
    {
        unset($GLOBALS['erta_test_transients'][$key]);
        return true;
    }
}

if (! defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

// ── Users and REST requests (permission tests) ───────────────────────────
// The current user is $GLOBALS['erta_test_user_id']; capabilities are
// listed per user in $GLOBALS['erta_test_caps'][$userId].

if (! function_exists('get_current_user_id')) {
    function get_current_user_id(): int { return (int) ($GLOBALS['erta_test_user_id'] ?? 0); }
}

if (! function_exists('is_user_logged_in')) {
    function is_user_logged_in(): bool { return get_current_user_id() > 0; }
}

if (! function_exists('user_can')) {
    function user_can(mixed $user, string $capability): bool
    {
        return in_array($capability, $GLOBALS['erta_test_caps'][(int) $user] ?? [], true);
    }
}

if (! function_exists('current_user_can')) {
    function current_user_can(string $capability): bool { return user_can(get_current_user_id(), $capability); }
}

if (! function_exists('wp_salt')) {
    function wp_salt(string $scheme = 'auth'): string { return 'erta-test-salt-' . $scheme; }
}

if (! class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        /** @param array<string, mixed> $params */
        public function __construct(private array $params = []) {}

        public function get_param(string $key): mixed { return $this->params[$key] ?? null; }
    }
}

// Autoload
require_once dirname(__DIR__) . '/vendor/autoload.php';
