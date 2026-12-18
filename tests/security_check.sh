#!/usr/bin/env bash
# Практикум №8: перевірка SQLi / XSS / CSRF / валідації / GET-видалення.
# Запуск:  bash tests/security_check.sh [http://localhost:8080]
B=${1:-http://127.0.0.1:8080}; J=$(mktemp); trap 'rm -f $J' EXIT
code() { curl -s -o /dev/null -w "%{http_code}" "$@"; }
count() { curl -s "$B/api.php?resource=movies" | grep -o '"id":' | wc -l; }

echo "== 1. SQL-ін'єкція =="
echo "genre=' OR '1'='1 (API)  : $(curl -s -G "$B/api.php?resource=movies" --data-urlencode "genre=' OR '1'='1")   (очікуємо data:[])"
echo "genre=' OR '1'='1 (сторінка): рядків у таблиці = $(curl -s -G "$B/movies.php" --data-urlencode "genre=' OR '1'='1" | grep -c '<td>[0-9]*</td>')   (очікуємо 0)"
echo "q=%' OR '1'='1 (api_list): $(curl -s -G "$B/api_list.php" --data-urlencode "q=%' OR '1'='1" | head -c 60)"

echo "== 2. XSS (stored) =="
curl -s -c $J -b $J "$B/movies.php" -o /tmp/page.html
TOKEN=$(grep -o 'name="csrf_token" value="[a-f0-9]*"' /tmp/page.html | head -1 | sed -E 's/.*value="([a-f0-9]+)"/\1/')
curl -s -o /dev/null -b $J -c $J -X POST "$B/movies.php" --data-urlencode 'title=<script>alert(1)</script>' -d "director=<img src=x onerror=alert(1)>&year=2020&genre=XSS&rating=5&action=add&csrf_token=$TOKEN"
curl -s -b $J "$B/movies.php" | grep -E 'alert\(1\)' | head -2
echo "(у виводі вище має бути лише &lt;script&gt;… — екрановано; жодного сирого <script>/<img>)"
echo "сирий <script>alert у HTML: $(curl -s -b $J "$B/movies.php" | grep -c '<script>alert')   (0)"

echo "== 3. CSRF =="
echo "POST без токена          -> $(code -X POST "$B/movies.php" -d 'action=delete&id=1')   (403)"
echo "POST зі старим токеном   -> $(code -b $J -X POST "$B/movies.php" -d 'action=rate&id=1&rating=5&csrf_token=deadbeef')   (403)"
echo "POST з чинним токеном    -> $(code -b $J -X POST "$B/movies.php" -d "action=rate&id=1&rating=5&csrf_token=$TOKEN")   (302 редирект = дія виконана)"

echo "== 4. Серверна валідація (без HTML-форми, напряму) =="
curl -s -b $J -c $J -X POST "$B/movies.php" -d "action=add&title=&director=&year=-1&genre=&rating=abc&csrf_token=$TOKEN" -o /dev/null
echo "flash після порожніх/некоректних даних: $(curl -s -b $J "$B/movies.php" | grep -o 'class="message error">[^<]*' | head -1)"

echo "== 5. Видалення лише POST =="
N0=$(count); curl -s -o /dev/null "$B/movies.php?action=delete&id=2"; curl -s -o /dev/null "$B/delete.php?id=2"
echo "після GET-посилань фільмів: до=$N0 після=$(count)   (мають збігатися)"
