-- Кінотека (варіант 5): схема бази даних
CREATE DATABASE IF NOT EXISTS kinoteka CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kinoteka;

DROP TABLE IF EXISTS ratings;
DROP TABLE IF EXISTS movies;

CREATE TABLE movies (
    id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title    VARCHAR(255)  NOT NULL,
    director VARCHAR(255)  NOT NULL,
    year     SMALLINT UNSIGNED NOT NULL,
    genre    VARCHAR(100)  NOT NULL,
    rating   DECIMAL(4,2)  NOT NULL DEFAULT 0   -- середній рейтинг (перераховується при кожній оцінці)
) ENGINE=InnoDB;

-- Окремі оцінки (потрібні, щоб action=rate міг порахувати НОВИЙ СЕРЕДНІЙ rating)
CREATE TABLE ratings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    movie_id   INT UNSIGNED NOT NULL,
    score      DECIMAL(4,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO movies (title, director, year, genre, rating) VALUES
 ('Форрест Гамп',      'Роберт Земекіс',     1994, 'Драма',     8.80),
 ('Матриця',           'Вачовскі',           1999, 'Фантастика',8.70),
 ('Початок',           'Крістофер Нолан',    2010, 'Фантастика',8.80),
 ('Леон',              'Люк Бессон',         1994, 'Бойовик',   8.50),
 ('Тіні забутих предків','Сергій Параджанов',1965, 'Драма',     8.20);
INSERT INTO ratings (movie_id, score) SELECT id, rating FROM movies;
