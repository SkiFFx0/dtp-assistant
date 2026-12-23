<?php
declare(strict_types=1);

namespace App;

/** Настройки приложения. Все значения приходят из переменных окружения Cloud Run. */
final class Config
{
    public function __construct(
        public readonly string $projectId,
        public readonly string $geminiKey,
        public readonly string $model,
        public readonly string $thinkingLevel,
        public readonly int $maxOutputTokens,
        public readonly int $dailyLimit,
        public readonly int $perMinuteLimit,
        public readonly int $europrotocolLimitKzt,
        public readonly string $geminiBase,
        public readonly string $firestoreBase,
        public readonly string $metadataBase,
    ) {
    }

    public static function fromEnv(): self
    {
        $env = static fn (string $k, string $d = ''): string => ($v = getenv($k)) === false || $v === '' ? $d : $v;

        return new self(
            projectId: $env('GCP_PROJECT', 'local'),
            geminiKey: trim($env('GEMINI_API_KEY')),
            model: $env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
            thinkingLevel: $env('GEMINI_THINKING_LEVEL', 'minimal'),
            maxOutputTokens: (int) $env('GEMINI_MAX_OUTPUT_TOKENS', '1024'),
            dailyLimit: (int) $env('DAILY_LIMIT', '400'),
            perMinuteLimit: (int) $env('PER_MINUTE_LIMIT', '10'),
            // 100 МРП; в 2026 году 1 МРП = 4325 тенге
            europrotocolLimitKzt: (int) $env('EUROPROTOCOL_LIMIT_KZT', '432500'),
            geminiBase: $env('GEMINI_BASE', 'https://generativelanguage.googleapis.com'),
            firestoreBase: $env('FIRESTORE_BASE', 'https://firestore.googleapis.com'),
            metadataBase: $env('METADATA_BASE', 'http://metadata.google.internal'),
        );
    }
}
