<?php
declare(strict_types=1);
/*
 * Класична серверна сторінка Кінотеки (форми → перезавантаження).
 * Тут перевіряються SQLi (фільтр genre), XSS (title/director), CSRF (форми add/rate/delete)
 * і «небезпечна дія» — видалення фільму (тільки POST + токен + підтвердження).
 */
require_once __DIR__ . '/bootstrap.php';
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf_token'] ?? null)) {        // крок 3: запит без токена / зі старим токеном → 403
        http_response_code(403);
        exit('Недійсний CSRF-токен');
    }
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if ($action === 'add') {
        [$clean, $errors] = validateMovieInput($_POST);
        if ($errors) {
            $_SESSION['flash'] = ['error', 'Помилка: ' . implode('; ', $errors)];
        } else {
            createMovie($pdo, $clean);
            $_SESSION['flash'] = ['ok', 'Фільм додано'];
        }
    } elseif ($action === 'rate') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $score = parseScore($_POST['rating'] ?? null);
        if ($id === false || $score === null) {
            $_SESSION['flash'] = ['error', 'Оцінка має бути числом від 1 до 10'];
        } elseif (($res = rateMovie($pdo, $id, $score)) === null) {
            $_SESSION['flash'] = ['error', 'Фільм не знайдено'];
        } else {
            $_SESSION['flash'] = ['ok', 'Оцінку додано. Новий середній рейтинг: ' . number_format($res['rating'], 2)];
        }
    } elseif ($action === 'delete') {                       // крок 5: видалення — лише POST
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $_SESSION['flash'] = ($id !== false && deleteMovie($pdo, $id))
            ? ['ok', 'Фільм видалено'] : ['error', 'Фільм не знайдено'];
    } else {
        http_response_code(400);
        exit('Невідома дія');
    }
    header('Location: movies.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$genre = isset($_GET['genre']) && is_string($_GET['genre']) ? trim($_GET['genre']) : '';
$movies = $genre !== '' ? findByGenre($pdo, $genre) : findMovies($pdo);
$token = csrfToken();
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Кінотека — класична версія</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <h1>Кінотека (класична версія)</h1>
    <p><a href="index.php">AJAX-версія</a></p>

    <?php if ($flash): ?>
        <p class="message <?= $flash[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($flash[1]) ?></p>
    <?php endif; ?>

    <form method="get" action="movies.php">
        <input name="genre" placeholder="Фільтр за жанром" value="<?= e($genre) ?>">
        <button type="submit">Знайти</button>
    </form>

    <table>
        <tr><th>ID</th><th>Назва</th><th>Режисер</th><th>Рік</th><th>Жанр</th><th>Рейтинг</th><th>Оцінити</th><th></th></tr>
        <?php foreach ($movies as $m): ?>
        <tr>
            <td><?= e($m['id']) ?></td>
            <td><?= e($m['title']) ?></td>
            <td><?= e($m['director']) ?></td>
            <td><?= e($m['year']) ?></td>
            <td><?= e($m['genre']) ?></td>
            <td><?= e(number_format($m['rating'], 2)) ?></td>
            <td>
                <form method="post" action="movies.php" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                    <input type="hidden" name="action" value="rate">
                    <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                    <input type="number" name="rating" min="1" max="10" step="0.5" required style="width:5rem">
                    <button type="submit">OK</button>
                </form>
            </td>
            <td>
                <form method="post" action="movies.php" class="inline" data-confirm="Видалити фільм «<?= e($m['title']) ?>»?">
                    <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                    <button type="submit">Видалити</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$movies): ?><tr><td colspan="8">Нічого не знайдено.</td></tr><?php endif; ?>
    </table>

    <h2>Додати фільм</h2>
    <form method="post" action="movies.php">
        <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
        <input type="hidden" name="action" value="add">
        <input name="title" placeholder="Назва" required maxlength="255">
        <input name="director" placeholder="Режисер" required maxlength="255">
        <input name="year" type="number" placeholder="Рік" required>
        <input name="genre" placeholder="Жанр" required maxlength="100">
        <input name="rating" type="number" step="0.1" min="1" max="10" placeholder="Рейтинг 1–10" required>
        <button type="submit">Додати</button>
    </form>
</main>
<script src="movies.js"></script>
</body>
</html>
