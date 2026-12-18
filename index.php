<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Кінотека — AJAX</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <h1>Кінотека</h1>
    <p><a href="movies.php">Класична версія (без AJAX)</a></p>

    <input id="search" type="search" placeholder="Пошук за назвою фільму…" autocomplete="off" maxlength="100">
    <p id="summary" class="summary"></p>
    <p id="message" class="message" hidden></p>

    <section id="results" aria-live="polite"></section>

    <h2>Додати фільм</h2>
    <form id="add-form">
        <input name="title" placeholder="Назва" required maxlength="255">
        <input name="director" placeholder="Режисер" required maxlength="255">
        <input name="year" type="number" placeholder="Рік" required min="1888" max="2100">
        <input name="genre" placeholder="Жанр" required maxlength="100">
        <input name="rating" type="number" step="0.1" min="1" max="10" placeholder="Рейтинг 1–10" required>
        <button type="submit">Додати</button>
    </form>
</main>
<script src="script.js"></script>
</body>
</html>
