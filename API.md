# Контракт API «Кінотека» (практикум №6, крок 1)

Єдина точка входу: `api.php`. Усі відповіді — JSON: `{"success": true, "data": ...}` або `{"success": false, "error": "..."}`.
Ресурс `movies`: `id, title, director, year, genre, rating`.

| Метод | Запит | Опис | Коди |
|---|---|---|---|
| GET | `api.php?resource=movies` | список (необов'язково `genre=`, `q=`; `mode=slow` — N+1 для експерименту №7; `top=N` — кешований топ) | 200 |
| GET | `api.php?resource=movies&id=N` | один фільм | 200, 404, 400 (некоректний id) |
| POST | `api.php?resource=movies` | створення: `title, director, year, genre, rating` (JSON або форма) | 201, 400 |
| POST | `api.php?resource=movies&action=rate&id=N` | **доменна дія**: додати оцінку `rating` (1–10), повернути новий середній `rating` | 200, 400, 404 |
| GET | `api.php?resource=csrf` | видає CSRF-токен сесії (для клієнтів поза браузерною сторінкою) | 200 |
| інші методи | будь-який ресурс movies | `Allow: GET, POST` | 405 |
| будь-який | невідомий `resource` | | 404 |

Усі POST вимагають CSRF-токен (заголовок `X-CSRF-Token` або поле `csrf_token`), інакше **403** (практикум №8).

Приклади відповідей
```
GET  ...&id=1       -> 200 {"success":true,"data":{"id":1,"title":"Форрест Гамп","director":"Роберт Земекіс","year":1994,"genre":"Драма","rating":8.8}}
GET  ...&id=999999  -> 404 {"success":false,"error":"Фільм з id=999999 не знайдено"}
POST (без поля year)-> 400 {"success":false,"error":"Некоректні або відсутні поля: year","fields":{"year":"..."}}
POST action=rate    -> 200 {"success":true,"data":{"id":1,"rating":6.4,"votes":2}}
```

Приклад із curl (потрібна cookie-сесія для токена):
```
curl -s -c jar -b jar "http://localhost:8080/api.php?resource=csrf"            # отримати token
curl -i -b jar -H "X-CSRF-Token: <token>" -X POST \
     "http://localhost:8080/api.php?resource=movies&action=rate&id=1" -d "rating=9"
```
