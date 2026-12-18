<?php
declare(strict_types=1);
// Практикум №5, крок 1: JSON-ендпоінт списку фільмів (з фільтром ?q= за назвою)
define('API_MODE', true);
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    jsonOut(405, ['success' => false, 'error' => 'Метод не підтримується']);
}

$q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';

$pdo = db();
$movies = attachGenreAverages($pdo, findMovies($pdo, ['q' => $q]));

$avg = $movies ? array_sum(array_column($movies, 'rating')) / count($movies) : 0;
jsonOut(200, [
    'success' => true,
    'data'    => $movies,
    'stats'   => ['count' => count($movies), 'avg_rating' => round($avg, 2)],
]);
