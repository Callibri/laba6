'use strict';

const resultsEl = document.getElementById('results');
const searchEl  = document.getElementById('search');
const summaryEl = document.getElementById('summary');
const messageEl = document.getElementById('message');
const formEl    = document.getElementById('add-form');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

let movies = [];            // фільми, що зараз показані
let currentQuery = '';
let requestCounter = 0;     // відкидаємо застарілі відповіді при швидкому введенні

function showMessage(text, isError = true) {
    messageEl.textContent = text;            // textContent, а не innerHTML — без XSS
    messageEl.className = 'message ' + (isError ? 'error' : 'ok');
    messageEl.hidden = false;
}
function clearMessage() { messageEl.hidden = true; }

/** fetch + перевірка response.ok + розбір JSON; усі помилки → Error з текстом для користувача */
async function requestJson(url, options) {
    let response;
    try {
        response = await fetch(url, options);
    } catch (err) {
        throw new Error('Не вдалося зв\'язатися із сервером. Перевірте з\'єднання.');
    }
    let payload = null;
    try { payload = await response.json(); } catch (err) { /* не JSON */ }
    if (!response.ok || !payload || payload.success !== true) {
        throw new Error((payload && payload.error) || `Помилка сервера (HTTP ${response.status})`);
    }
    return payload;
}

function createCard(movie) {
    const card = document.createElement('article');
    card.className = 'card';
    card.dataset.id = movie.id;
    card.dataset.genre = movie.genre;

    const title = document.createElement('h3');
    title.textContent = movie.title;

    const meta = document.createElement('p');
    meta.className = 'meta';
    meta.textContent = `${movie.director}, ${movie.year} · ${movie.genre}`;

    const rating = document.createElement('p');
    rating.innerHTML = 'Рейтинг: <span class="rating"></span>';
    rating.querySelector('.rating').textContent = Number(movie.rating).toFixed(2);

    const genreAvg = document.createElement('p');
    genreAvg.innerHTML = 'Середній рейтинг жанру: <span class="genre-avg"></span>';
    genreAvg.querySelector('.genre-avg').textContent = Number(movie.genre_avg_rating).toFixed(2);

    card.append(title, meta, rating, genreAvg);
    return card;
}

function updateSummary() {
    if (movies.length === 0) { summaryEl.textContent = ''; return; }
    const avg = movies.reduce((s, m) => s + Number(m.rating), 0) / movies.length;
    summaryEl.textContent = `Фільмів: ${movies.length}, середній рейтинг: ${avg.toFixed(2)}`;
}

function renderMovies() {
    resultsEl.replaceChildren();
    if (movies.length === 0) {
        const empty = document.createElement('p');
        empty.textContent = 'Нічого не знайдено.';
        resultsEl.append(empty);
    } else {
        movies.forEach(m => resultsEl.append(createCard(m)));
    }
    updateSummary();
}

/** Перераховане сервером середнє жанру → оновлюємо всі картки цього жанру без перезавантаження */
function updateGenreAverage(genre, avg) {
    movies.forEach(m => { if (m.genre === genre) m.genre_avg_rating = avg; });
    resultsEl.querySelectorAll('.card').forEach(card => {
        if (card.dataset.genre === genre) {
            const span = card.querySelector('.genre-avg');
            span.textContent = Number(avg).toFixed(2);
            span.classList.add('updated');
            setTimeout(() => span.classList.remove('updated'), 1500);
        }
    });
}

async function loadList(query = '') {
    const myRequest = ++requestCounter;
    try {
        const payload = await requestJson('api_list.php?q=' + encodeURIComponent(query));
        if (myRequest !== requestCounter) return;        // прийшла застаріла відповідь
        movies = payload.data;
        currentQuery = query;
        clearMessage();
        renderMovies();
    } catch (err) {
        if (myRequest !== requestCounter) return;
        resultsEl.replaceChildren();
        showMessage(err.message);                        // повідомлення на сторінці, а не лише в консолі
    }
}

let searchTimer = null;
searchEl.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadList(searchEl.value.trim()), 250);
});

formEl.addEventListener('submit', async (event) => {
    event.preventDefault();                              // без перезавантаження сторінки
    const data = Object.fromEntries(new FormData(formEl).entries());
    try {
        const payload = await requestJson('api_add.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify(data),
        });
        const movie = payload.data;
        // новий фільм показуємо лише якщо він відповідає поточному пошуку
        if (movie.title.toLowerCase().includes(currentQuery.toLowerCase())) {
            movies.push(movie);
            renderMovies();
            resultsEl.lastElementChild.classList.add('new');
        }
        updateGenreAverage(movie.genre, movie.genre_avg_rating);   // перерахунок середнього в картках
        updateSummary();
        formEl.reset();
        showMessage(`Фільм «${movie.title}» додано.`, false);
    } catch (err) {
        showMessage(err.message);
    }
});

loadList();
