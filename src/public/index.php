<?php
declare(strict_types=1);

use App\{AppException, ClaimRules, ClaimService, Config, FirestoreStore, GeminiClient, HttpClient, Log, RateLimiter};

require dirname(__DIR__) . '/autoload.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';

$send = static function (int $status, array $body): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

if ($method === 'GET' && $path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/app.html');
    exit;
}
if ($method === 'GET' && $path === '/health') {
    $send(200, ['status' => 'ok']);
}

try {
    $cfg = Config::fromEnv();
    $http = new HttpClient();
    $service = new ClaimService(
        $cfg,
        new GeminiClient($cfg, $http, (string) file_get_contents(dirname(__DIR__) . '/prompts/system.txt')),
        new FirestoreStore($cfg, $http),
        new ClaimRules($cfg->europrotocolLimitKzt),
        new RateLimiter($cfg->perMinuteLimit),
    );

    // Cloud Run дописывает настоящий адрес клиента последним; всё, что левее, клиент мог подделать
    $forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    $ip = trim(end($forwarded)) ?: ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    $input = static function (): string {
        $raw = (string) file_get_contents('php://input', false, null, 0, 20_000);
        $json = json_decode($raw, true);
        if (!is_array($json) || !is_string($json['text'] ?? null)) {
            throw new AppException('Ожидается JSON с полем text.', 400, 'bad_request');
        }

        return $json['text'];
    };

    if ($method === 'POST' && $path === '/api/claims') {
        $send(201, $service->create($input(), $ip));
    }
    if (preg_match('#^/api/claims/([0-9a-f]+)$#', $path, $m) && $method === 'GET') {
        $send(200, $service->get($m[1]));
    }
    if (preg_match('#^/api/claims/([0-9a-f]+)/clarify$#', $path, $m) && $method === 'POST') {
        $send(200, $service->clarify($m[1], $input(), $ip));
    }
    $send(404, ['error' => 'Не найдено.', 'kind' => 'not_found']);
} catch (AppException $e) {
    $send($e->status, ['error' => $e->getMessage(), 'kind' => $e->kind]);
} catch (\Throwable $e) {
    Log::write('ERROR', 'unhandled', ['type' => $e::class, 'detail' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
    $send(500, ['error' => 'Внутренняя ошибка.', 'kind' => 'internal']);
}
