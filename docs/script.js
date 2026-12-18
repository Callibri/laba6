'use strict';
/* Інтерфейс демо: консоль запитів і автоперевірка. «Сервер» — createMockServer() з api-mock.js. */

const server = createMockServer();

const FORM = 'application/x-www-form-urlencoded';
const JSON_T = 'application/json';
const B = 'api.php?resource=movies';

/* label, method, url, body, ctype, csrf (none|valid|bad), expect */
const PRESETS = [
    { label: 'GET список',                       method: 'GET',    url: B,                              expect: 200 },
    { label: 'GET id=1',                         method: 'GET',    url: B + '&id=1',                    expect: 200 },
    { label: 'GET id=999999 (немає запису)',     method: 'GET',    url: B + '&id=999999',               expect: 404 },
    { label: 'GET id=abc (некоректний id)',      method: 'GET',    url: B + '&id=abc',                  expect: 400 },
    { label: 'GET невідомий ресурс',             method: 'GET',    url: 'api.php?resource=foo',         expect: 404 },
    { label: 'GET фільтр genre=Драма',           method: 'GET',    url: B + '&genre=' + encodeURIComponent('Драма'), expect: 200 },
    { label: 'GET пошук q=Мат',                  method: 'GET',    url: B + '&q=' + encodeURIComponent('Мат'),       expect: 200 },
    { label: "SQLi genre=' OR '1'='1 (порожньо)", method: 'GET',   url: B + '&genre=' + encodeURIComponent("' OR '1'='1"), expect: 200 },
    { label: 'GET top=3',                        method: 'GET',    url: B + '&top=3',                   expect: 200 },
    { label: 'GET top=abc',                      method: 'GET',    url: B + '&top=abc',                 expect: 400 },
    { label: 'GET CSRF-токен',                   method: 'GET',    url: 'api.php?resource=csrf',        expect: 200 },
    { label: 'DELETE movies (метод не підтримується)', method: 'DELETE', url: B + '&id=1',               expect: 405 },
    { label: 'POST без CSRF-токена',             method: 'POST',   url: B, body: 'title=x', ctype: FORM, csrf: 'none', expect: 403 },
    { label: "POST без обов'язкових полів",      method: 'POST',   url: B, body: 'title=' + encodeURIComponent('Тест'), ctype: FORM, csrf: 'valid', expect: 400 },
    { label: "POST від'ємний рік",               method: 'POST',   url: B, body: 'title=T&director=D&year=-5&genre=G&rating=5', ctype: FORM, csrf: 'valid', expect: 400 },
    { label: 'POST створення (JSON)',            method: 'POST',   url: B, ctype: JSON_T, csrf: 'valid', expect: 201,
      body: '{"title":"Тест","director":"Я","year":2020,"genre":"Драма","rating":6}' },
    { label: 'POST action=rate id=1 (rating=4)', method: 'POST',   url: B + '&action=rate&id=1', body: 'rating=4', ctype: FORM, csrf: 'valid', expect: 200 },
    { label: 'POST rate rating=99',              method: 'POST',   url: B + '&action=rate&id=1', body: 'rating=99', ctype: FORM, csrf: 'valid', expect: 400 },
    { label: 'POST rate id=999999',              method: 'POST',   url: B + '&action=rate&id=999999', body: 'rating=5', ctype: FORM, csrf: 'valid', expect: 404 },
    { label: 'POST невідома дія action=zzz',     method: 'POST',   url: B + '&action=zzz', body: '', ctype: FORM, csrf: 'valid', expect: 400 },
    { label: 'POST зі старим токеном',           method: 'POST',   url: B + '&action=rate&id=1', body: 'rating=5', ctype: FORM, csrf: 'bad', expect: 403 },
];

const $ = (id) => document.getElementById(id);
const presetEl = $('preset'), methodEl = $('method'), urlEl = $('url'), bodyEl = $('body'),
      ctypeEl = $('ctype'), csrfEl = $('csrf');

PRESETS.forEach((p, i) => {
    const o = document.createElement('option');
    o.value = String(i);
    o.textContent = `${p.method} — ${p.label}`;
    presetEl.append(o);
});

function loadPreset(i) {
    const p = PRESETS[i];
    methodEl.value = p.method;
    urlEl.value = p.url;
    bodyEl.value = p.body || '';
    ctypeEl.value = p.ctype || FORM;
    csrfEl.value = p.csrf || 'none';
}

function execute(p) {
    const headers = {};
    if (p.csrf === 'valid') headers['X-CSRF-Token'] = server.getToken();
    if (p.csrf === 'bad') headers['X-CSRF-Token'] = 'deadbeef';
    return server.request(p.method, p.url, { headers, body: p.body, contentType: p.ctype });
}

function statusClass(code) {
    return code >= 500 ? 'bad' : code >= 400 ? 'warn' : 'ok';
}

function showResponse(res) {
    $('response').hidden = false;
    const line = $('statusLine');
    line.textContent = `HTTP/1.1 ${res.status} ${res.statusText}`;
    line.className = 'status-line ' + statusClass(res.status);
    $('headers').textContent = Object.entries(res.headers).map(([k, v]) => `${k}: ${v}`).join('\n');
    $('bodyOut').textContent = JSON.stringify(res.body, null, 2);
}

presetEl.addEventListener('change', () => loadPreset(Number(presetEl.value)));

$('send').addEventListener('click', () => {
    showResponse(execute({
        method: methodEl.value,
        url: urlEl.value.trim(),
        body: bodyEl.value,
        ctype: ctypeEl.value,
        csrf: csrfEl.value,
    }));
});

$('reset').addEventListener('click', () => {
    server.reset();
    $('response').hidden = true;
});

$('runAll').addEventListener('click', () => {
    server.reset();
    const tbody = $('results').querySelector('tbody');
    tbody.replaceChildren();
    let passed = 0;
    PRESETS.forEach((p) => {
        const res = execute(p);
        const okRow = res.status === p.expect;
        if (okRow) passed++;
        const tr = document.createElement('tr');
        [p.label, `${p.method} ${p.url}`, String(p.expect), `${res.status} ${res.statusText}`, okRow ? '✓' : '✗']
            .forEach((text, i) => {
                const td = document.createElement('td');
                if (i === 1) { const c = document.createElement('code'); c.textContent = text; td.append(c); }
                else td.textContent = text;
                if (i === 3) td.className = 'code-' + statusClass(res.status);
                if (i === 4) td.className = okRow ? 'pass' : 'fail';
                tr.append(td);
            });
        tbody.append(tr);
    });
    $('results').hidden = false;
    const s = $('summary');
    s.textContent = `Пройдено ${passed} з ${PRESETS.length}`;
    s.className = 'summary-badge ' + (passed === PRESETS.length ? 'ok' : 'bad');
});

loadPreset(0);
