<?php
declare(strict_types=1);
// Генерація тестових даних для практикуму №7:  php seed.php 1000
if (PHP_SAPI !== 'cli') { exit('Лише з командного рядка'); }
require_once __DIR__ . '/db.php';

$count  = max(1, (int) ($argv[1] ?? 1000));
$pdo    = db();
$genres = ['Драма','Комедія','Бойовик','Фантастика','Трилер','Жахи','Мелодрама','Пригоди','Анімація','Детектив','Документальний','Вестерн'];
$words  = ['Ніч','Місто','Тінь','Дорога','Останній','Перший','Таємниця','Сонце','Вогонь','Лід','Шлях','Повернення','Гра','Сни','Межа'];
$dirs   = ['І. Петренко','О. Коваль','М. Шевчук','Д. Лінч','К. Нолан','А. Вайда','С. Лозниця','Р. Скотт'];

mt_srand(42);                                    // однакові дані при кожному запуску
$startId = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM movies')->fetchColumn();
$pdo->beginTransaction();
$stmt = $pdo->prepare('INSERT INTO movies (title, director, year, genre, rating) VALUES (?,?,?,?,?)');
for ($i = 0; $i < $count; $i++) {
    $stmt->execute([
        $words[array_rand($words)] . ' ' . mb_strtolower($words[array_rand($words)]) . ' #' . ($startId + $i + 1),
        $dirs[array_rand($dirs)],
        mt_rand(1950, 2025),
        $genres[array_rand($genres)],
        mt_rand(10, 100) / 10,
    ]);
}
$pdo->prepare('INSERT INTO ratings (movie_id, score) SELECT id, rating FROM movies WHERE id > ?')->execute([$startId]);
$pdo->commit();
echo "Додано $count фільмів. Усього: ", $pdo->query('SELECT COUNT(*) FROM movies')->fetchColumn(), PHP_EOL;
