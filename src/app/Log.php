<?php
declare(strict_types=1);

namespace App;

/** Структурный JSON-лог в stderr: Cloud Logging сам разбирает severity и поля. Текст заявлений сюда не пишем. */
final class Log
{
    public static function write(string $severity, string $event, array $fields = []): void
    {
        $line = json_encode(
            ['severity' => $severity, 'message' => $event, 'event' => $event] + $fields,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        file_put_contents('php://stderr', $line . "\n");
    }
}
