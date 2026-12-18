'use strict';
/*
 * Імітація api.php для GitHub Pages (практикум №6, варіант 5 «Кінотека»).
 * GitHub Pages не виконує PHP і не має MySQL, тому «сервер» працює в пам'яті браузера,
 * але маршрутизація, валідація, коди статусу та формат JSON повторюють справжній api.php.
 */
(function (root) {
    const SEED = [
        { id: 1, title: 'Форрест Гамп', director: 'Роберт Земекіс', year: 1994, genre: 'Драма', rating: 8.8 },
        { id: 2, title: 'Матриця', director: 'Вачовскі', year: 1999, genre: 'Фантастика', rating: 8.7 },
        { id: 3, title: 'Початок', director: 'Крістофер Нолан', year: 2010, genre: 'Фантастика', rating: 8.8 },
        { id: 4, title: 'Леон', director: 'Люк Бессон', year: 1994, genre: 'Бойовик', rating: 8.5 },
        { id: 5, title: 'Тіні забутих предків', director: 'Сергій Параджанов', year: 1965, genre: 'Драма', rating: 8.2 },
    ];

    const STATUS_TEXT = {
        200: 'OK', 201: 'Created', 400: 'Bad Request', 403: 'Forbidden',
        404: 'Not Found', 405: 'Method Not Allowed',
    };

    const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
    const isNumeric = (s) => /^\s*[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?\s*$/.test(s);

    function createMockServer() {
        let movies, ratings, token;

        function reset() {
            movies = SEED.map((m) => ({ ...m }));
            ratings = SEED.map((m) => ({ movie_id: m.id, score: m.rating }));
            token = Array.from(crypto.getRandomValues(new Uint8Array(32)))
                .map((b) => b.toString(16).padStart(2, '0')).join('');
        }
        reset();

        /* ---------- допоміжне (аналог bootstrap.php / repository.php) ---------- */

        class HttpError extends Error {
            constructor(status, payload, headers = {}) {
                super(payload.error || '');
                this.status = status; this.payload = payload; this.headers = headers;
            }
        }
        const out = (status, payload, headers = {}) => { throw new HttpError(status, payload, headers); };
        const badRequest = (message, fields) =>
            out(400, { success: false, error: message, ...(fields && Object.keys(fields).length ? { fields } : {}) });

        function parseId(value) {
            const s = (typeof value === 'string' || typeof value === 'number') ? String(value) : null;
            if (s === null || !/^\d+$/.test(s) || parseInt(s, 10) < 1) {
                badRequest('Поле id має бути додатним цілим числом', { id: 'некоректне значення' });
            }
            return parseInt(s, 10);
        }

        function parseScore(v) {
            if (typeof v !== 'string' && typeof v !== 'number' && typeof v !== 'boolean') return null;
            const s = String(v === true ? 1 : v === false ? '' : v);
            if (!isNumeric(s)) return null;
            const f = parseFloat(s);
            return (f >= 1 && f <= 10) ? round2(f) : null;
        }

        const scalarString = (v) =>
            (typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean') ? String(v).trim() : '';

        function validateMovieInput(input) {
            const errors = {}; const clean = {};
            for (const field of ['title', 'director', 'genre']) {
                const value = scalarString(input[field]);
                const max = field === 'genre' ? 100 : 255;
                if (value === '') errors[field] = `Поле ${field} обов'язкове`;
                else if ([...value].length > max) errors[field] = `Поле ${field} задовге (максимум ${max} символів)`;
                clean[field] = value;
            }
            const maxYear = new Date().getFullYear() + 5;
            let year = null;
            const y = input.year;
            if (typeof y === 'number' && Number.isInteger(y)) year = y;
            else if (typeof y === 'string' && /^\s*[+-]?\d+\s*$/.test(y)) year = parseInt(y, 10);
            if (year === null || year < 1888 || year > maxYear) {
                errors.year = `Поле year має бути цілим числом від 1888 до ${maxYear}`;
            }
            clean.year = year === null ? 0 : year;
            const rating = parseScore(input.rating);
            if (rating === null) errors.rating = 'Поле rating має бути числом від 1 до 10';
            clean.rating = rating === null ? 0 : rating;
            return [clean, errors];
        }

        function genreAverage(genre) {
            const same = movies.filter((m) => m.genre === genre);
            return round2(same.reduce((s, m) => s + m.rating, 0) / same.length);
        }

        function readInput(contentType, body) {
            if ((contentType || '').toLowerCase().includes('application/json')) {
                if (!body || !body.trim()) return {};
                let data;
                try { data = JSON.parse(body); } catch (e) { data = null; }
                if (data === null || typeof data !== 'object') {
                    out(400, { success: false, error: "Тіло запиту не є коректним JSON-об'єктом" });
                }
                return data;
            }
            const obj = {};
            for (const [k, v] of new URLSearchParams(body || '')) obj[k] = v;
            return obj;
        }

        function requireCsrf(headers, input) {
            const h = Object.fromEntries(Object.entries(headers || {}).map(([k, v]) => [k.toLowerCase(), v]));
            const t = h['x-csrf-token'] ?? input.csrf_token ?? null;
            if (typeof t !== 'string' || t === '' || t !== token) {
                out(403, { success: false, error: 'Недійсний CSRF-токен' });
            }
        }

        /* ---------- обробники (аналог api.php) ---------- */

        function listMovies(params) {
            if (params.has('top')) {
                const raw = params.get('top');
                const limit = /^\d+$/.test(raw) ? parseInt(raw, 10) : NaN;
                if (!(limit >= 1 && limit <= 100)) {
                    badRequest('Параметр top має бути цілим числом від 1 до 100', { top: 'некоректне значення' });
                }
                const data = [...movies].sort((a, b) => b.rating - a.rating || a.id - b.id).slice(0, limit);
                return out(200, { success: true, data });
            }
            let data = movies.slice();
            if (params.has('genre') && params.get('genre').trim() !== '') {
                const g = params.get('genre').trim().toLowerCase();
                data = data.filter((m) => m.genre.toLowerCase() === g);
            }
            if (params.has('q') && params.get('q').trim() !== '') {
                const q = params.get('q').trim().toLowerCase();
                data = data.filter((m) => m.title.toLowerCase().includes(q));
            }
            data = data.sort((a, b) => a.id - b.id).map((m) => ({ ...m, genre_avg_rating: genreAverage(m.genre) }));
            return out(200, { success: true, data });
        }

        function showMovie(id) {
            const movie = movies.find((m) => m.id === id);
            if (!movie) out(404, { success: false, error: `Фільм з id=${id} не знайдено` });
            return out(200, { success: true, data: { ...movie } });
        }

        function createMovie(input) {
            const [clean, errors] = validateMovieInput(input);
            if (Object.keys(errors).length) {
                badRequest('Некоректні або відсутні поля: ' + Object.keys(errors).join(', '), errors);
            }
            const id = Math.max(0, ...movies.map((m) => m.id)) + 1;
            const movie = { id, title: clean.title, director: clean.director, year: clean.year, genre: clean.genre, rating: clean.rating };
            movies.push(movie);
            ratings.push({ movie_id: id, score: clean.rating });
            return out(201, { success: true, data: { ...movie } });
        }

        function rateAction(params, input) {
            const id = parseId(params.get('id') ?? input.id ?? null);
            const score = parseScore(input.rating ?? null);
            if (score === null) badRequest('Поле rating має бути числом від 1 до 10', { rating: 'некоректне значення' });
            const movie = movies.find((m) => m.id === id);
            if (!movie) out(404, { success: false, error: `Фільм з id=${id} не знайдено` });
            ratings.push({ movie_id: id, score });
            const mine = ratings.filter((r) => r.movie_id === id);
            const avg = round2(mine.reduce((s, r) => s + r.score, 0) / mine.length);
            movie.rating = avg;
            return out(200, { success: true, data: { id, rating: avg, votes: mine.length } });
        }

        /* ---------- маршрутизація (аналог api.php) ---------- */

        function request(method, url, opts = {}) {
            const u = new URL(url, 'http://localhost/');
            const params = u.searchParams;
            method = String(method).toUpperCase();
            const resource = params.get('resource');
            const id = params.has('id') ? params.get('id') : null;
            try {
                if (resource === 'csrf') {
                    if (method !== 'GET') out(405, { success: false, error: 'Метод не підтримується для ресурсу csrf' }, { Allow: 'GET' });
                    out(200, { success: true, data: { csrf_token: token } });
                }
                if (resource !== 'movies') out(404, { success: false, error: 'Невідомий ресурс' });

                if (method === 'GET' && id === null) listMovies(params);
                else if (method === 'GET') showMovie(parseId(id));
                else if (method === 'POST') {
                    const input = readInput(opts.contentType, opts.body);
                    requireCsrf(opts.headers, input);
                    const action = params.get('action') ?? input.action ?? null;
                    if (action === null) createMovie(input);
                    else if (action === 'rate') rateAction(params, input);
                    else badRequest('Невідома дія (action)', { action: 'підтримується: rate' });
                } else {
                    out(405, { success: false, error: 'Метод не підтримується для цього ресурсу' }, { Allow: 'GET, POST' });
                }
            } catch (e) {
                if (e instanceof HttpError) {
                    return {
                        status: e.status,
                        statusText: STATUS_TEXT[e.status] || '',
                        headers: { 'Content-Type': 'application/json; charset=utf-8', ...e.headers },
                        body: e.payload,
                    };
                }
                throw e;
            }
            throw new Error('unreachable');
        }

        return { request, reset, getToken: () => token };
    }

    root.createMockServer = createMockServer;
    if (typeof module !== 'undefined' && module.exports) module.exports = { createMockServer };
})(typeof window !== 'undefined' ? window : globalThis);
