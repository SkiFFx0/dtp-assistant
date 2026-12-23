<?php
declare(strict_types=1);

namespace App;

/**
 * Убирает персональные данные ДО отправки текста в модель и ДО записи в базу.
 * Бесплатный уровень Gemini API разрешает Google использовать запросы, поэтому ИИН и телефоны туда уходить не должны.
 */
final class PiiMasker
{
    private const RULES = [
        '[ТЕЛЕФОН]' => '/(?<!\d)(?:\+?7|8)[\s\-(]*7\d{2}[\s\-)]*\d{3}[\s\-]*\d{2}[\s\-]*\d{2}(?!\d)/u',
        '[ИИН]' => '/(?<!\d)\d{12}(?!\d)/u',
        '[EMAIL]' => '/[\w.+\-]+@[\w\-]+\.[\w.\-]+/u',
        // Казахстанские номера: 123ABC02, 123 AB 02, A123BCD
        '[ГОСНОМЕР]' => '/(?<![\p{L}\d])(?:\d{3}\s?[A-ZА-Я]{2,3}\s?\d{2}|[A-ZА-Я]\s?\d{3}\s?[A-ZА-Я]{2,3})(?![\p{L}\d])/u',
    ];

    /** @return array{text:string, masked:int} */
    public static function mask(string $text): array
    {
        $total = 0;
        foreach (self::RULES as $label => $regex) {
            $text = preg_replace($regex, $label, $text, -1, $n) ?? $text;
            $total += $n;
        }

        return ['text' => $text, 'masked' => $total];
    }
}
