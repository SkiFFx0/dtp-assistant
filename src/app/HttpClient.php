<?php
declare(strict_types=1);

namespace App;

/** Тонкая обёртка над cURL. Возвращает код и разобранный JSON, исключений на 4xx/5xx не бросает. */
class HttpClient
{
    /** @return array{status:int, json:array, raw:string} */
    public function request(string $method, string $url, array $headers = [], ?array $body = null, int $timeout = 25): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($raw === false) {
            Log::write('ERROR', 'http_transport_error', ['host' => parse_url($url, PHP_URL_HOST), 'error' => curl_error($ch)]);
            $raw = '';
            $status = 0;
        }
        $json = json_decode((string) $raw, true);

        return ['status' => $status, 'json' => is_array($json) ? $json : [], 'raw' => (string) $raw];
    }
}
