#!/usr/bin/env bash
# Ручна перевірка API (практикум №6, крок 8) + частина перевірок практикуму №8.
# Запуск:  bash tests/api_smoke.sh [http://localhost:8080]
B=${1:-http://127.0.0.1:8080}; J=$(mktemp); trap 'rm -f $J' EXIT
code() { curl -s -o /dev/null -w "%{http_code}" "$@"; }

echo "GET список                -> $(code "$B/api.php?resource=movies")   (очікуємо 200)"
echo "GET id=1                  -> $(code "$B/api.php?resource=movies&id=1")   (200)"
echo "GET id=999999             -> $(code "$B/api.php?resource=movies&id=999999")   (404)"
echo "GET id=abc                -> $(code "$B/api.php?resource=movies&id=abc")   (400)"
echo "GET невідомий ресурс      -> $(code "$B/api.php?resource=foo")   (404)"
echo "DELETE movies             -> $(code -X DELETE "$B/api.php?resource=movies&id=1")   (405)"
echo "POST без CSRF-токена      -> $(code -X POST "$B/api.php?resource=movies" -d 'title=x')   (403)"

TOKEN=$(curl -s -c $J -b $J "$B/api.php?resource=csrf" | sed -E 's/.*"csrf_token":"([a-f0-9]+)".*/\1/')
H=(-b $J -H "X-CSRF-Token: $TOKEN")
echo "POST без обов'язк. полів  -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies" -d 'title=Тест')   (400)"
echo "POST від'ємний рік        -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies" -d 'title=T&director=D&year=-5&genre=G&rating=5')   (400)"
echo "POST створення (JSON)     -> $(code "${H[@]}" -H 'Content-Type: application/json' -X POST "$B/api.php?resource=movies" -d '{"title":"Тест","director":"Я","year":2020,"genre":"Драма","rating":6}')   (201)"
echo "POST action=rate id=1     -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies&action=rate&id=1" -d 'rating=4')   (200)"
echo "POST rate rating=99       -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies&action=rate&id=1" -d 'rating=99')   (400)"
echo "POST rate id=999999       -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies&action=rate&id=999999" -d 'rating=5')   (404)"
echo "POST невідома дія         -> $(code "${H[@]}" -X POST "$B/api.php?resource=movies&action=zzz")   (400)"
echo "SQLi genre=' OR '1'='1    -> $(curl -s -G "$B/api.php?resource=movies" --data-urlencode "genre=' OR '1'='1" | head -c 60)   (data:[] — ін'єкція не спрацювала)"
echo "Старий токен              -> $(code -b $J -H 'X-CSRF-Token: deadbeef' -X POST "$B/api.php?resource=movies&action=rate&id=1" -d 'rating=5')   (403)"
echo "GET-видалення на сторінці -> $(code "$B/movies.php?action=delete&id=1")   (200, але фільм НЕ видаляється)"
