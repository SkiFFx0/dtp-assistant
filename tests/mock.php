<?php
declare(strict_types=1);
// Заглушка Gemini, Firestore и сервера метаданных для локальных тестов. Запуск: php -S localhost:8099 tests/mock.php
// Ответы простые и заданы заранее: заглушка проверяет код вокруг модели, а не качество модели.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string) file_get_contents('php://input'), true) ?? [];
$db = sys_get_temp_dir() . '/dtp-mock-db.json';
$state = is_file($db) ? json_decode((string) file_get_contents($db), true) : ['docs' => [], 'counters' => [], 'gemini' => []];
$out = static function (array $j, int $s = 200) use (&$state, $db): never {
    file_put_contents($db, json_encode($state, JSON_UNESCAPED_UNICODE));
    http_response_code($s);
    header('Content-Type: application/json');
    echo json_encode($j, JSON_UNESCAPED_UNICODE);
    exit;
};

if (str_contains($path, '/computeMetadata/')) {
    ($_SERVER['HTTP_METADATA_FLAVOR'] ?? '') === 'Google' || $out(['error' => 'no flavor'], 403);
    $out(['access_token' => 'mock-token', 'expires_in' => 3599]);
}
if (str_ends_with($path, ':generateContent')) {
    ($_SERVER['HTTP_X_GOOG_API_KEY'] ?? '') === 'test-key' || $out(['error' => ['message' => 'bad key']], 403);
    $text = $body['contents'][0]['parts'][0]['text'];
    $state['gemini'][] = $text;
    $has = static fn (string $s): bool => mb_stripos($text, $s) !== false;
    if ($has('QUOTA')) {
        $out(['error' => ['message' => 'quota']], 429);
    }
    if ($has('LEGACY') && isset($body['generationConfig']['responseJsonSchema'])) {
        $out(['error' => ['message' => 'Unknown name "responseJsonSchema"']], 400);
    }
    $claim = [
        'is_accident' => !$has('пицц'), 'accident_type' => $has('сзади') ? 'rear_end' : 'other', 'vehicles_count' => $has('двор') ? null : 2,
        'user_role' => 'victim', 'injured' => $has('целы') ? 'no' : ($has('голов') ? 'yes' : 'unknown'), 'third_party_damage' => $has('не задето') ? 'no' : 'unknown',
        'both_insured' => $has('у обоих') ? 'yes' : 'unknown', 'fault_dispute' => $has('вин') ? 'no' : 'unknown', 'police_called' => 'unknown',
        'estimated_damage_kzt' => $has('280') ? 280000 : null, 'date_time' => null, 'location' => null, 'damaged_parts' => ['бампер'], 'summary' => 'Тестовое описание. <b>не html</b>',
    ];
    $out(['candidates' => [['content' => ['parts' => [['text' => json_encode($claim)]]], 'finishReason' => 'STOP']], 'usageMetadata' => ['promptTokenCount' => 900, 'candidatesTokenCount' => 180]]);
}
($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer mock-token' || $out(['error' => ['message' => 'unauthenticated']], 401);
if (str_ends_with($path, ':commit')) {
    $doc = $body['writes'][0]['transform']['document'];
    $state['counters'][$doc] = ($state['counters'][$doc] ?? 0) + 1;
    $out(['writeResults' => [['transformResults' => [['integerValue' => (string) $state['counters'][$doc]]]]]]);
}
if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
    $state['docs'][$path] = $body['fields'];
    $out(['name' => $path, 'fields' => $body['fields']]);
}
isset($state['docs'][$path]) ? $out(['fields' => $state['docs'][$path]]) : $out(['error' => ['message' => 'not found']], 404);
