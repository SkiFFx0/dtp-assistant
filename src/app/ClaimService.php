<?php
declare(strict_types=1);

namespace App;

/** Главный сценарий: текст -> маскирование -> модель -> правила -> Firestore. */
final class ClaimService
{
    public const MIN_LEN = 15;
    public const MAX_LEN = 2000;

    public function __construct(
        private readonly Config $cfg,
        private readonly GeminiClient $gemini,
        private readonly FirestoreStore $store,
        private readonly ClaimRules $rules,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function create(string $text, string $ip): array
    {
        return $this->process(bin2hex(random_bytes(12)), $this->clean($text, self::MIN_LEN), $ip);
    }

    /** Уточнение: добавляем ответ к исходному тексту и разбираем заново. */
    public function clarify(string $id, string $answer, string $ip): array
    {
        $claim = $this->get($id);
        $answer = $this->clean($answer, 2);
        $joined = $claim['text'] . "\nУточнение: " . $answer;
        if (mb_strlen($joined) > self::MAX_LEN * 2) {
            throw new AppException('Слишком много уточнений. Начните новое заявление.', 422, 'too_long');
        }

        return $this->process($id, $joined, $ip);
    }

    public function get(string $id): array
    {
        if (!preg_match('/^[0-9a-f]{24}$/', $id)) {
            throw new AppException('Заявление не найдено.', 404, 'not_found');
        }

        return $this->store->find($id) ?? throw new AppException('Заявление не найдено.', 404, 'not_found');
    }

    private function process(string $id, string $text, string $ip): array
    {
        if (!$this->limiter->allow($ip)) {
            throw new AppException('Слишком много запросов. Подождите минуту.', 429, 'rate_limit');
        }
        if ($this->store->incrementDaily(gmdate('Y-m-d')) > $this->cfg->dailyLimit) {
            Log::write('WARNING', 'daily_limit_reached', ['limit' => $this->cfg->dailyLimit]);
            throw new AppException('Суточный лимит запросов исчерпан. Попробуйте завтра.', 429, 'daily_limit');
        }

        $masked = PiiMasker::mask($text);
        $ai = $this->gemini->extract($masked['text']);
        if (!$ai['data']['is_accident']) {
            throw new AppException('Это не похоже на описание ДТП. Напишите, что произошло, где и какие повреждения.', 422, 'not_accident');
        }

        $claim = [
            'id' => $id,
            'created_at' => gmdate('c'),
            'text' => $masked['text'],
            'masked_count' => $masked['masked'],
            'claim' => $ai['data'],
            'decision' => $this->rules->decide($ai['data']),
            'meta' => ['model' => $this->cfg->model, 'model_ms' => $ai['ms'], 'tokens_in' => $ai['usage']['input'], 'tokens_out' => $ai['usage']['output']],
        ];
        $this->store->save($id, $claim);
        Log::write('INFO', 'claim_processed', ['claim_id' => $id, 'route' => $claim['decision']['route']] + $claim['meta']);

        return $claim;
    }

    private function clean(string $text, int $min): string
    {
        $text = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '');
        $len = mb_strlen($text);
        if ($len < $min || $len > self::MAX_LEN) {
            throw new AppException("Длина текста должна быть от {$min} до " . self::MAX_LEN . ' символов.', 422, 'bad_length');
        }

        return $text;
    }
}
