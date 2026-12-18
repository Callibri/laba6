<?php
declare(strict_types=1);

/** Робота з таблицями movies / ratings. ВСІ запити — підготовлені (захист від SQL-ін'єкцій). */

function normalizeMovie(array $row): array
{
    $row['id'] = (int) $row['id'];
    $row['year'] = (int) $row['year'];
    $row['rating'] = (float) $row['rating'];
    if (isset($row['genre_avg_rating'])) {
        $row['genre_avg_rating'] = round((float) $row['genre_avg_rating'], 2);
    }
    return $row;
}

/* ---------- Валідація (на сервері!) ---------- */

function scalarString(mixed $v): string
{
    return is_scalar($v) ? trim((string) $v) : '';
}

function parseScore(mixed $v): ?float
{
    if (!is_scalar($v) || !is_numeric((string) $v)) {
        return null;
    }
    $f = (float) $v;
    return ($f >= 1 && $f <= 10) ? round($f, 2) : null;
}

/** @return array{0: array, 1: array<string,string>} [очищені дані, помилки за полями] */
function validateMovieInput(array $in): array
{
    $errors = [];
    $clean = [];

    foreach (['title' => 'title', 'director' => 'director', 'genre' => 'genre'] as $field => $_) {
        $value = scalarString($in[$field] ?? null);
        $max = $field === 'genre' ? 100 : 255;
        if ($value === '') {
            $errors[$field] = "Поле $field обов'язкове";
        } elseif (mb_strlen($value) > $max) {
            $errors[$field] = "Поле $field задовге (максимум $max символів)";
        }
        $clean[$field] = $value;
    }

    $year = filter_var($in['year'] ?? null, FILTER_VALIDATE_INT);
    $maxYear = (int) date('Y') + 5;
    if ($year === false || $year < 1888 || $year > $maxYear) {
        $errors['year'] = "Поле year має бути цілим числом від 1888 до $maxYear";
    }
    $clean['year'] = $year === false ? 0 : $year;

    $rating = parseScore($in['rating'] ?? null);
    if ($rating === null) {
        $errors['rating'] = 'Поле rating має бути числом від 1 до 10';
    }
    $clean['rating'] = $rating ?? 0.0;

    return [$clean, $errors];
}

/* ---------- Читання ---------- */

function getMovie(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, title, director, year, genre, rating FROM movies WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ? normalizeMovie($row) : null;
}

/** Екранує спецсимволи LIKE, щоб «%» і «_» від користувача не діяли як шаблон. */
function escapeLike(string $s): string
{
    return addcslashes($s, '\\%_');
}

/** Фільтри: genre (точний збіг), q (частина назви). Обидва — через параметри. */
function findMovies(PDO $pdo, array $filters = []): array
{
    $where = [];
    $params = [];
    if (!empty($filters['genre'])) {
        $where[] = 'genre = :genre';
        $params[':genre'] = $filters['genre'];
    }
    if (!empty($filters['q'])) {
        $where[] = 'title LIKE :q';
        $params[':q'] = '%' . escapeLike($filters['q']) . '%';
    }
    $sql = 'SELECT id, title, director, year, genre, rating FROM movies'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return array_map('normalizeMovie', $stmt->fetchAll());
}

function findByGenre(PDO $pdo, string $genre): array
{
    return findMovies($pdo, ['genre' => $genre]);
}

/** Один агрегатний запит: [жанр => середній рейтинг жанру]. */
function genreAverages(PDO $pdo): array
{
    return $pdo->query('SELECT genre, AVG(rating) FROM movies GROUP BY genre')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

function genreAverage(PDO $pdo, string $genre): float
{
    $stmt = $pdo->prepare('SELECT AVG(rating) FROM movies WHERE genre = :genre');
    $stmt->execute([':genre' => $genre]);
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Додає до кожного фільму genre_avg_rating.
 * $slow = true  → проблема N+1 (окремий запит у циклі) — «ДО» оптимізації (практикум №7)
 * $slow = false → один запит GROUP BY — «ПІСЛЯ»
 */
function attachGenreAverages(PDO $pdo, array $movies, bool $slow = false): array
{
    if ($slow) {
        foreach ($movies as &$movie) {
            $stmt = $pdo->prepare('SELECT AVG(rating) FROM movies WHERE genre = :genre');
            $stmt->execute([':genre' => $movie['genre']]);
            $movie['genre_avg_rating'] = round((float) $stmt->fetchColumn(), 2);
        }
        unset($movie);
        return $movies;
    }
    $averages = genreAverages($pdo);
    foreach ($movies as &$movie) {
        $movie['genre_avg_rating'] = round((float) ($averages[$movie['genre']] ?? 0), 2);
    }
    unset($movie);
    return $movies;
}

/** Найкращі фільми — «важкий» запит, кешується на 60 с. */
function topRated(PDO $pdo, int $limit = 10): array
{
    $limit = max(1, min(100, $limit));
    $sql = 'SELECT id, title, director, year, genre, rating FROM movies '
         . 'ORDER BY rating DESC, id ASC LIMIT ' . $limit;      // $limit — int після max/min, ін'єкція неможлива
    return array_map('normalizeMovie', cachedQuery($pdo, "topRated:$limit", $sql, 60));
}

function movieStats(PDO $pdo): array
{
    $row = $pdo->query('SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating FROM movies')->fetch();
    return ['count' => (int) $row['cnt'], 'avg_rating' => round((float) $row['avg_rating'], 2)];
}

/* ---------- Запис ---------- */

function createMovie(PDO $pdo, array $clean): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO movies (title, director, year, genre, rating) VALUES (:title, :director, :year, :genre, :rating)'
        );
        $stmt->execute([
            ':title' => $clean['title'], ':director' => $clean['director'],
            ':year' => $clean['year'], ':genre' => $clean['genre'], ':rating' => $clean['rating'],
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ratings (movie_id, score) VALUES (:id, :score)')
            ->execute([':id' => $id, ':score' => $clean['rating']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    cacheInvalidate();
    return getMovie($pdo, $id);
}

/** Додає оцінку й повертає новий середній rating. null — фільму не існує. */
function rateMovie(PDO $pdo, int $id, float $score): ?array
{
    if (getMovie($pdo, $id) === null) {
        return null;
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO ratings (movie_id, score) VALUES (:id, :score)')
            ->execute([':id' => $id, ':score' => $score]);
        $stmt = $pdo->prepare('SELECT AVG(score) AS avg_score, COUNT(*) AS votes FROM ratings WHERE movie_id = :id');
        $stmt->execute([':id' => $id]);
        $agg = $stmt->fetch();
        $avg = round((float) $agg['avg_score'], 2);
        $pdo->prepare('UPDATE movies SET rating = :r WHERE id = :id')->execute([':r' => $avg, ':id' => $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    cacheInvalidate();
    return ['id' => $id, 'rating' => $avg, 'votes' => (int) $agg['votes']];
}

function deleteMovie(PDO $pdo, int $id): bool
{
    $stmt = $pdo->prepare('DELETE FROM movies WHERE id = :id');
    $stmt->execute([':id' => $id]);
    cacheInvalidate();
    return $stmt->rowCount() > 0;
}
