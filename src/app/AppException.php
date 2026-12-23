<?php
declare(strict_types=1);

namespace App;

/** Ошибка, текст которой можно показать пользователю. $status = HTTP-код ответа. */
final class AppException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status, public readonly string $kind)
    {
        parent::__construct($message);
    }
}
