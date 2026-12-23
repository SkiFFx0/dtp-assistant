#!/usr/bin/env bash
# Полный путь запроса на заглушках Gemini и Firestore. Запуск: bash tests/integration.sh
set -euo pipefail
cd "$(dirname "$0")/.."
rm -f /tmp/gcp-token.json "${TMPDIR:-/tmp}/dtp-mock-db.json"; find /tmp -maxdepth 1 -type f -name "rl-*" -delete
php -S 127.0.0.1:8099 tests/mock.php >/tmp/mock.log 2>&1 & MOCK=$!
GCP_PROJECT=test GEMINI_API_KEY=test-key DAILY_LIMIT=12 PER_MINUTE_LIMIT=100 \
GEMINI_BASE=http://127.0.0.1:8099 FIRESTORE_BASE=http://127.0.0.1:8099 METADATA_BASE=http://127.0.0.1:8099 \
  php -S 127.0.0.1:8098 -t src/public tests/router.php >/tmp/app.log 2>&1 & APP=$!
trap 'kill $MOCK $APP 2>/dev/null || true' EXIT
sleep 1
B=http://127.0.0.1:8098; PASS=0; FAIL=0
post() { curl -s -o /tmp/out.json -w '%{http_code}' -X POST "$B$1" -H 'Content-Type: application/json' -d "$2"; }
field() { php -r '$d=json_decode(file_get_contents("/tmp/out.json"),true); foreach(explode(".",$argv[1]) as $k){$d=$d[$k]??null;} echo is_scalar($d)?$d:json_encode($d);' "$1"; }
check() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "ok    $1"; else FAIL=$((FAIL+1)); echo "FAIL  $1: ожидалось '$3', получено '$2'"; fi; }

check 'I01 /health' "$(curl -s $B/health)" '{"status":"ok"}'
check 'I02 главная страница' "$(curl -s $B/ | grep -c '<title>ДТП-Ассистент')" 1
check 'I03 создание: код 201' "$(post /api/claims '{"text":"Стоял на светофоре, въехали сзади. Все целы, вину признал, у обоих ОГПО, 280 тысяч, больше ничего не задето. ИИН 990101300123"}')" 201
check 'I04 маршрут' "$(field decision.route)" europrotocol
check 'I05 ИИН скрыт в базе' "$(field masked_count)" 1
ID=$(field id)
check 'I06 ИИН не ушёл в модель' "$(grep -c 990101300123 "${TMPDIR:-/tmp}/dtp-mock-db.json" || true)" 0
curl -s "$B/api/claims/$ID" > /tmp/out.json; check 'I07 чтение из базы' "$(field id)" "$ID"
check 'I08 неполный текст' "$(post /api/claims '{"text":"Во дворе поцарапали дверь, водитель на месте"}')" 201
check 'I09 нужны уточнения' "$(field decision.route)" need_data
ID=$(field id)
check 'I10 уточнение' "$(post /api/claims/$ID/clarify '{"text":"ударился головой пассажир"}')" 200
check 'I11 маршрут изменился' "$(field decision.route)" emergency
check 'I12 не ДТП' "$(post /api/claims '{"text":"Закажи мне две большие пиццы домой"}')" 422
check 'I13 короткий текст' "$(post /api/claims '{"text":"авария"}')" 422
check 'I14 не JSON' "$(post /api/claims 'привет')" 400
check 'I15 чужой id' "$(curl -s -o /dev/null -w '%{http_code}' $B/api/claims/000000000000000000000000)" 404
check 'I16 квота модели' "$(post /api/claims '{"text":"Тестовое ДТП с ошибкой QUOTA"}')" 503
check 'I17 запасной формат схемы' "$(post /api/claims '{"text":"Тестовое ДТП LEGACY удар сзади"}')" 201
for _ in $(seq 1 7); do LAST=$(post /api/claims '{"text":"Тестовое ДТП, удар сзади, все целы"}'); done
check 'I18 суточный лимит' "$LAST" 429
check 'I19 причина отказа' "$(field kind)" daily_limit
grep -q 990101300123 /tmp/app.log && L=1 || L=0; check 'I20 ИИН нет в логах' "$L" 0
echo; echo "Пройдено: $PASS, ошибок: $FAIL"; [ "$FAIL" = 0 ]
