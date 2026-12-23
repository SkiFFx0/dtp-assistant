<?php
declare(strict_types=1);

namespace App;

/** Вызов Gemini API (метод generateContent) со структурным ответом. */
class GeminiClient
{
    public function __construct(
        private readonly Config $cfg,
        private readonly HttpClient $http,
        private readonly string $systemPrompt,
    ) {
    }

    /** @return array{data:array, usage:array{input:int, output:int}, ms:int} */
    public function extract(string $maskedText): array
    {
        // Пользователь не должен суметь закрыть наш тег и выйти из блока данных
        $safe = str_ireplace(['<описание>', '</описание>'], '', $maskedText);
        $url = "{$this->cfg->geminiBase}/v1beta/models/{$this->cfg->model}:generateContent";
        $body = [
            'systemInstruction' => ['parts' => [['text' => $this->systemPrompt]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => "<описание>\n{$safe}\n</описание>"]]]],
            'generationConfig' => [
                'maxOutputTokens' => $this->cfg->maxOutputTokens,
                'thinkingConfig' => ['thinkingLevel' => $this->cfg->thinkingLevel],
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => ClaimSchema::jsonSchema(),
            ],
        ];

        $started = hrtime(true);
        $res = $this->send($url, $body);
        // В API две записи одной настройки. Если сервер не принял первую, пробуем вторую.
        if ($res['status'] === 400 && preg_match('/responseJsonSchema|responseMimeType|response_json_schema|response_mime_type/i', $res['raw'])) {
            unset($body['generationConfig']['responseMimeType'], $body['generationConfig']['responseJsonSchema']);
            $body['generationConfig']['responseFormat'] = ['text' => ['mimeType' => 'APPLICATION_JSON', 'schema' => ClaimSchema::jsonSchema()]];
            $res = $this->send($url, $body);
        }
        $ms = intdiv(hrtime(true) - $started, 1_000_000);

        if ($res['status'] === 429) {
            Log::write('WARNING', 'gemini_quota_exceeded', ['model' => $this->cfg->model]);
            throw new AppException('Исчерпана квота ИИ-модели. Попробуйте через минуту.', 503, 'model_quota');
        }
        if ($res['status'] !== 200) {
            // Тело ошибки Google не содержит ключа и текста заявления
            Log::write('ERROR', 'gemini_error', ['status' => $res['status'], 'detail' => mb_substr((string) ($res['json']['error']['message'] ?? ''), 0, 300)]);
            throw new AppException('ИИ-модель сейчас недоступна. Попробуйте позже.', 502, 'model_error');
        }

        $text = '';
        foreach ($res['json']['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (empty($part['thought'])) {
                $text .= $part['text'] ?? '';
            }
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            Log::write('ERROR', 'gemini_bad_json', ['finish' => $res['json']['candidates'][0]['finishReason'] ?? null]);
            throw new AppException('Модель вернула неразборчивый ответ. Переформулируйте описание.', 502, 'model_bad_json');
        }
        $usage = $res['json']['usageMetadata'] ?? [];

        return [
            'data' => ClaimSchema::normalize($data),
            'usage' => [
                'input' => (int) ($usage['promptTokenCount'] ?? 0),
                'output' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
            ],
            'ms' => $ms,
        ];
    }

    private function send(string $url, array $body): array
    {
        $headers = ['x-goog-api-key: ' . $this->cfg->geminiKey];
        $res = $this->http->request('POST', $url, $headers, $body);
        if (in_array($res['status'], [0, 500, 503], true)) { // временный сбой: один повтор
            usleep(700_000);
            $res = $this->http->request('POST', $url, $headers, $body);
        }

        return $res;
    }
}
