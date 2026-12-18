<?php
declare(strict_types=1);

/**
 * Спільна ініціалізація: логування помилок (практикум №8, крок 6),
 * сесія + CSRF (крок 3), допоміжні функції відповіді.
 * Перед підключенням API-скрипти роблять define('API_MODE', true).
 */

ini_set('display_errors', '0');          // користувач НЕ бачить «сирих» помилок PHP/PDO
ini_set('log_errors', '1');              // деталі йдуть у лог
error_reporting(E_ALL);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/cache.php';
require_once __DIR__ . '/lib/repository.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function isApiMode(): bool
{
    return defined('API_MODE') && API_MODE === true;
}

set_exception_handler(function (Throwable $e): void {
    error_log(sprintf('[kinoteka] %s: %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
    if (!headers_sent()) {
        http_response_code(500);
        header(isApiMode() ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
    }
    echo isApiMode()
        ? json_encode(['success' => false, 'error' => 'Внутрішня помилка сервера. Спробуйте пізніше.'], JSON_UNESCAPED_UNICODE)
        : '<!doctype html><meta charset="utf-8"><p>Сталася внутрішня помилка. Спробуйте пізніше.</p>';
});

/** Екранування для виводу в HTML (захист від XSS). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Єдиний формат JSON-відповіді API. */
function jsonOut(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Тіло запиту: JSON (php://input) або звичайна форма ($_POST). */
function readInput(): array
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            jsonOut(400, ['success' => false, 'error' => 'Тіло запиту не є коректним JSON-об\'єктом']);
        }
        return $data;
    }
    return $_POST;
}

/* ---------- CSRF ---------- */

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfValid(mixed $token): bool
{
    return is_string($token) && $token !== ''
        && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/** Перевірка токена для API: заголовок X-CSRF-Token або поле csrf_token у тілі. */
function requireCsrfApi(array $input): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
    if (!csrfValid($token)) {
        jsonOut(403, ['success' => false, 'error' => 'Недійсний CSRF-токен']);
    }
}
