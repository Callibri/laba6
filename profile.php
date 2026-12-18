<?php
declare(strict_types=1);
// Практикум №7, кроки 1, 3, 7: профілювання «як є» / після оптимізацій.  php profile.php
if (PHP_SAPI !== 'cli') { exit('Лише з командного рядка'); }
require_once __DIR__ . '/bootstrap.php';

function measure(string $label, callable $fn): void
{
    CountingPDO::$queries = 0;
    $start = microtime(true);
    $fn();
    $elapsed = (microtime(true) - $start) * 1000;
    $peak = memory_get_peak_usage(true) / 1024 / 1024;
    printf("%-46s %9.2f мс   %6.2f МБ   SQL-запитів: %d\n", $label, $elapsed, $peak, CountingPDO::$queries);
}

$pdo = db();
echo "Рядків у movies: ", $pdo->query('SELECT COUNT(*) FROM movies')->fetchColumn(), PHP_EOL, PHP_EOL;

measure('Список + N+1 (mode=slow)',               fn() => attachGenreAverages($pdo, findMovies($pdo), true));
measure('Список + один GROUP BY',                 fn() => attachGenreAverages($pdo, findMovies($pdo), false));
cacheInvalidate();
measure('topRated(10) — холодний кеш (запит у БД)', fn() => topRated($pdo, 10));
measure('topRated(10) — гарячий кеш',              fn() => topRated($pdo, 10));
