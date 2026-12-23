<?php
declare(strict_types=1);
// Тесты без фреймворка: php tests/run.php
use App\{ClaimRules, ClaimSchema, FirestoreStore, PiiMasker, RateLimiter};

require __DIR__ . '/../src/autoload.php';

$pass = 0;
$fail = 0;
function check(string $name, mixed $actual, mixed $expected): void
{
    global $pass, $fail;
    if ($actual === $expected) {
        $pass++;
        echo "ok    {$name}\n";
    } else {
        $fail++;
        echo "FAIL  {$name}\n      ожидалось: " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n      получено:  " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

// --- Правила ---
$rules = new ClaimRules(432_500);
$ok = ClaimSchema::normalize(['is_accident' => true, 'vehicles_count' => 2, 'injured' => 'no', 'third_party_damage' => 'no', 'both_insured' => 'yes', 'fault_dispute' => 'no', 'estimated_damage_kzt' => 280000]);
$route = static fn (array $over): string => $rules->decide(array_merge($ok, $over))['route'];
check('T01 все условия выполнены -> Европротокол', $route([]), 'europrotocol');
check('T02 ущерб ровно 100 МРП -> Европротокол', $route(['estimated_damage_kzt' => 432_500]), 'europrotocol');
check('T03 ущерб на 1 тенге больше -> полиция', $route(['estimated_damage_kzt' => 432_501]), 'police');
check('T04 пострадавшие важнее всего', $route(['injured' => 'yes', 'vehicles_count' => 3]), 'emergency');
check('T05 три машины -> полиция', $route(['vehicles_count' => 3]), 'police');
check('T06 нет полиса -> полиция', $route(['both_insured' => 'no']), 'police');
check('T07 спор о вине -> полиция', $route(['fault_dispute' => 'yes']), 'police');
check('T08 ущерб третьим лицам -> полиция', $route(['third_party_damage' => 'yes']), 'police');
check('T09 второй водитель скрылся -> полиция', $route(['other_driver_fled' => 'yes']), 'police');
check('T10 не хватает суммы -> вопросы', $route(['estimated_damage_kzt' => null]), 'need_data');
check('T11 нарушение важнее нехватки данных', $route(['fault_dispute' => 'yes', 'injured' => 'unknown']), 'police');
check('T12 вопрос ровно один', count($rules->decide(array_merge($ok, ['both_insured' => 'unknown']))['questions']), 1);

// --- Набор запросов для модели не должен противоречить правилам ---
$bad = [];
foreach (json_decode((string) file_get_contents(__DIR__ . '/testset.json'), true) as $case) {
    if ($case['route'] === 'not_accident') {
        continue;
    }
    $got = $rules->decide(ClaimSchema::normalize(['is_accident' => true] + $case['expect']))['route'];
    // need_data допустим вместо europrotocol: в expect перечислены не все поля
    if ($got !== $case['route'] && !($got === 'need_data' && $case['route'] === 'europrotocol')) {
        $bad[] = "{$case['id']}: {$got}";
    }
}
check('T13 ожидаемые маршруты набора совпадают с правилами', $bad, []);

// --- Маскирование ---
check('T14 ИИН', PiiMasker::mask('мой ИИН 990101300123, вот')['text'], 'мой ИИН [ИИН], вот');
check('T15 телефон с разделителями', PiiMasker::mask('звоните +7 (701) 123-45-67')['text'], 'звоните [ТЕЛЕФОН]');
check('T16 телефон слитно', PiiMasker::mask('тел 87011234567')['text'], 'тел [ТЕЛЕФОН]');
check('T17 госномер', PiiMasker::mask('Камри 123ABC02 и A123BCD')['text'], 'Камри [ГОСНОМЕР] и [ГОСНОМЕР]');
check('T18 почта', PiiMasker::mask('пишите на a.b@mail.kz')['masked'], 1);
check('T19 сумма и дата не трогаются', PiiMasker::mask('ущерб 280000 тенге, 23.12.2026 в 09:00')['masked'], 0);

// --- Проверка ответа модели ---
$n = ClaimSchema::normalize(['is_accident' => 'true', 'injured' => 'maybe', 'vehicles_count' => -5, 'estimated_damage_kzt' => '300000', 'damaged_parts' => ['бампер', 5], 'location' => 'null']);
check('T20 строка вместо bool не проходит', $n['is_accident'], false);
check('T21 чужое значение enum -> unknown', $n['injured'], 'unknown');
check('T22 отрицательное число машин -> null', $n['vehicles_count'], null);
check('T23 число строкой приводится', $n['estimated_damage_kzt'], 300000);
check('T24 не-строки из списка убраны', $n['damaged_parts'], ['бампер']);
check('T25 строка "null" -> null', $n['location'], null);

// --- Firestore ---
$doc = ['a' => 1, 'b' => null, 'c' => ['x', 'y'], 'd' => ['e' => true, 'f' => 'текст'], 'g' => []];
check('T26 запись и чтение Firestore без потерь', FirestoreStore::decodeMap(json_decode(json_encode(FirestoreStore::encodeMap($doc)), true)), $doc);

// --- Лимит запросов ---
$dir = sys_get_temp_dir() . '/rl-' . bin2hex(random_bytes(4));
mkdir($dir);
$rl = new RateLimiter(2, $dir);
check('T27 третий запрос за минуту отклонён', [$rl->allow('1.1.1.1', 100), $rl->allow('1.1.1.1', 101), $rl->allow('1.1.1.1', 102)], [true, true, false]);
check('T28 другой IP не затронут, через минуту снова можно', [$rl->allow('2.2.2.2', 102), $rl->allow('1.1.1.1', 170)], [true, true]);

array_map('unlink', glob($dir . '/*'));
rmdir($dir);

echo "\nПройдено: {$pass}, ошибок: {$fail}\n";
exit($fail === 0 ? 0 : 1);
