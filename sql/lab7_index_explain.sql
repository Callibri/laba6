-- Практикум №7, крок 4: EXPLAIN до/після індексу на genre
USE kinoteka;

-- ДО індексу (очікується type=ALL, rows ≈ кількість рядків таблиці)
EXPLAIN SELECT AVG(rating) FROM movies WHERE genre = 'Драма';

CREATE INDEX idx_movies_genre ON movies (genre);

-- ПІСЛЯ індексу (очікується type=ref, rows ≈ кількість фільмів жанру)
EXPLAIN SELECT AVG(rating) FROM movies WHERE genre = 'Драма';

-- Щоб повторити експеримент:  DROP INDEX idx_movies_genre ON movies;
