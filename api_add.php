<?php
declare(strict_types=1);
// Практикум №5, крок 5: додавання фільму (POST, JSON або форма) → 201 + доданий запис
define('API_MODE', true);
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    jsonOut(405, ['success' => false, 'error' => 'Дозволено лише POST']);
}

$input = readInput();
requireCsrfApi($input);

[$clean, $errors] = validateMovieInput($input);
if ($errors) {
    jsonOut(400, [
        'success' => false,
        'error'   => 'Некоректні або відсутні поля: ' . implode(', ', array_keys($errors)),
        'fields'  => $errors,
    ]);
}

$pdo = db();
$movie = createMovie($pdo, $clean);
$movie['genre_avg_rating'] = genreAverage($pdo, $movie['genre']);   // середній рейтинг жанру для оновлення картки в DOM

jsonOut(201, ['success' => true, 'data' => $movie, 'stats' => movieStats($pdo)]);
