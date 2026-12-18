<?php
declare(strict_types=1);

/*
 * Практикум №6 — власний API «Кінотека» (варіант 5). Контракт див. у API.md.
 * Єдина точка входу, маршрутизація за ?resource= та HTTP-методом.
 */
define('API_MODE', true);
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');      // крок 2: одразу на початку

$started  = microtime(true);
$method   = $_SERVER['REQUEST_METHOD'];
$resource = isset($_GET['resource']) && is_string($_GET['resource']) ? $_GET['resource'] : null;
$id       = $_GET['id'] ?? null;

function badRequest(string $message, array $fields = []): never
{
    jsonOut(400, ['success' => false, 'error' => $message] + ($fields ? ['fields' => $fields] : []));
}

function parseId(mixed $value): int
{
    if (!is_string($value) && !is_int($value) || !ctype_digit((string) $value) || (int) $value < 1) {
        badRequest('Поле id має бути додатним цілим числом', ['id' => 'некоректне значення']);
    }
    return (int) $value;
}

function profileHeaders(float $started): void
{
    $ms  = (microtime(true) - $started) * 1000;
    $mem = memory_get_peak_usage(true) / 1024 / 1024;
    header(sprintf('X-Time-Ms: %.2f', $ms));
    header(sprintf('X-Peak-Memory-MB: %.2f', $mem));
    header('X-Query-Count: ' . CountingPDO::$queries);
    if (($_GET['profile'] ?? '') === '1') {
        error_log(sprintf('Час: %.2f мс, пам\'ять: %.2f МБ, SQL-запитів: %d', $ms, $mem, CountingPDO::$queries));
    }
}

/* ---------- обробники ---------- */

function listMovies(PDO $pdo, float $started): never
{
    if (isset($_GET['top'])) {                                  // кешований «топ» (практикум №7)
        $limit = filter_var($_GET['top'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            badRequest('Параметр top має бути цілим числом від 1 до 100', ['top' => 'некоректне значення']);
        }
        $data = topRated($pdo, $limit);
    } else {
        $filters = [];
        foreach (['genre', 'q'] as $name) {
            if (isset($_GET[$name])) {
                if (!is_string($_GET[$name])) {
                    badRequest("Параметр $name має бути рядком", [$name => 'некоректне значення']);
                }
                $filters[$name] = mb_substr(trim($_GET[$name]), 0, 255);
            }
        }
        $slow = ($_GET['mode'] ?? '') === 'slow';               // slow = N+1 («до» оптимізації)
        $data = attachGenreAverages($pdo, findMovies($pdo, $filters), $slow);
    }
    profileHeaders($started);
    jsonOut(200, ['success' => true, 'data' => $data]);
}

function showMovie(PDO $pdo, int $id): never
{
    $movie = getMovie($pdo, $id);
    if ($movie === null) {
        jsonOut(404, ['success' => false, 'error' => "Фільм з id=$id не знайдено"]);
    }
    jsonOut(200, ['success' => true, 'data' => $movie]);
}

function createMovieAction(PDO $pdo, array $input): never
{
    [$clean, $errors] = validateMovieInput($input);
    if ($errors) {
        badRequest('Некоректні або відсутні поля: ' . implode(', ', array_keys($errors)), $errors);
    }
    jsonOut(201, ['success' => true, 'data' => createMovie($pdo, $clean)]);
}

function rateAction(PDO $pdo, array $input): never           // доменна дія варіанта 5: action=rate
{
    $id = parseId($_GET['id'] ?? $input['id'] ?? null);
    $score = parseScore($input['rating'] ?? null);
    if ($score === null) {
        badRequest('Поле rating має бути числом від 1 до 10', ['rating' => 'некоректне значення']);
    }
    $result = rateMovie($pdo, $id, $score);
    if ($result === null) {
        jsonOut(404, ['success' => false, 'error' => "Фільм з id=$id не знайдено"]);
    }
    jsonOut(200, ['success' => true, 'data' => $result]);
}

/* ---------- маршрутизація ---------- */

if ($resource === 'csrf') {
    if ($method !== 'GET') {
        header('Allow: GET');
        jsonOut(405, ['success' => false, 'error' => 'Метод не підтримується для ресурсу csrf']);
    }
    jsonOut(200, ['success' => true, 'data' => ['csrf_token' => csrfToken()]]);
}

if ($resource !== 'movies') {
    jsonOut(404, ['success' => false, 'error' => 'Невідомий ресурс']);
}

$pdo = db();

if ($method === 'GET' && $id === null) {
    listMovies($pdo, $started);
} elseif ($method === 'GET') {
    showMovie($pdo, parseId($id));
} elseif ($method === 'POST') {
    $input = readInput();
    requireCsrfApi($input);
    $action = $_GET['action'] ?? $input['action'] ?? null;
    if ($action === null) {
        createMovieAction($pdo, $input);
    } elseif ($action === 'rate') {
        rateAction($pdo, $input);
    } else {
        badRequest('Невідома дія (action)', ['action' => 'підтримується: rate']);
    }
} else {
    header('Allow: GET, POST');
    jsonOut(405, ['success' => false, 'error' => 'Метод не підтримується для цього ресурсу']);
}
