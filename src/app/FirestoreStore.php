<?php
declare(strict_types=1);

namespace App;

/**
 * Firestore через REST. Ключей нет: токен сервисного аккаунта выдаёт сервер метаданных Cloud Run.
 */
class FirestoreStore
{
    private const TOKEN_FILE = '/tmp/gcp-token.json';

    public function __construct(private readonly Config $cfg, private readonly HttpClient $http)
    {
    }

    public function save(string $id, array $claim): void
    {
        $res = $this->http->request('PATCH', $this->docUrl("claims/{$id}"), $this->auth(), ['fields' => self::encodeMap($claim)], 10);
        $this->assertOk($res, 'firestore_save');
    }

    public function find(string $id): ?array
    {
        $res = $this->http->request('GET', $this->docUrl("claims/{$id}"), $this->auth(), null, 10);
        if ($res['status'] === 404) {
            return null;
        }
        $this->assertOk($res, 'firestore_get');

        return self::decodeMap($res['json']['fields'] ?? []);
    }

    /** Атомарный счётчик запросов за сутки. Возвращает новое значение. */
    public function incrementDaily(string $day): int
    {
        $root = "projects/{$this->cfg->projectId}/databases/(default)/documents";
        $res = $this->http->request('POST', "{$this->cfg->firestoreBase}/v1/{$root}:commit", $this->auth(), ['writes' => [[
            'transform' => [
                'document' => "{$root}/usage/{$day}",
                'fieldTransforms' => [['fieldPath' => 'count', 'increment' => ['integerValue' => '1']]],
            ],
        ]]], 10);
        $this->assertOk($res, 'firestore_counter');

        return (int) ($res['json']['writeResults'][0]['transformResults'][0]['integerValue'] ?? 0);
    }

    private function docUrl(string $path): string
    {
        return "{$this->cfg->firestoreBase}/v1/projects/{$this->cfg->projectId}/databases/(default)/documents/{$path}";
    }

    private function assertOk(array $res, string $op): void
    {
        if ($res['status'] !== 200) {
            Log::write('ERROR', $op . '_failed', ['status' => $res['status'], 'detail' => mb_substr((string) ($res['json']['error']['message'] ?? ''), 0, 300)]);
            throw new AppException('База данных недоступна. Попробуйте позже.', 502, 'storage_error');
        }
    }

    private function auth(): array
    {
        $cached = is_file(self::TOKEN_FILE) ? json_decode((string) file_get_contents(self::TOKEN_FILE), true) : null;
        if (is_array($cached) && ($cached['exp'] ?? 0) > time() + 60) {
            return ['Authorization: Bearer ' . $cached['token']];
        }
        $res = $this->http->request('GET', $this->cfg->metadataBase . '/computeMetadata/v1/instance/service-accounts/default/token', ['Metadata-Flavor: Google'], null, 5);
        $token = $res['json']['access_token'] ?? '';
        if ($token === '') {
            Log::write('ERROR', 'metadata_token_failed', ['status' => $res['status']]);
            throw new AppException('Ошибка авторизации сервиса.', 502, 'auth_error');
        }
        $old = umask(0077);
        file_put_contents(self::TOKEN_FILE, json_encode(['token' => $token, 'exp' => time() + (int) ($res['json']['expires_in'] ?? 300)]), LOCK_EX);
        umask($old);

        return ['Authorization: Bearer ' . $token];
    }

    // --- PHP-массив <-> типизированный формат Firestore ---

    public static function encodeMap(array $map): array
    {
        return array_map(self::encode(...), $map);
    }

    public static function decodeMap(array $fields): array
    {
        return array_map(self::decode(...), $fields);
    }

    private static function encode(mixed $v): array
    {
        return match (true) {
            $v === null => ['nullValue' => null],
            is_bool($v) => ['booleanValue' => $v],
            is_int($v) => ['integerValue' => (string) $v],
            is_float($v) => ['doubleValue' => $v],
            is_array($v) && array_is_list($v) => ['arrayValue' => ['values' => array_map(self::encode(...), $v)]],
            is_array($v) => ['mapValue' => ['fields' => self::encodeMap($v)]],
            default => ['stringValue' => (string) $v],
        };
    }

    private static function decode(array $v): mixed
    {
        $type = array_key_first($v);

        return match ($type) {
            'nullValue' => null,
            'integerValue' => (int) $v[$type],
            'arrayValue' => array_map(self::decode(...), $v[$type]['values'] ?? []),
            'mapValue' => self::decodeMap($v[$type]['fields'] ?? []),
            default => $v[$type],
        };
    }
}
