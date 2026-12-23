<?php
declare(strict_types=1);

namespace App;

/**
 * Правила оформления. Это обычный код, а не модель: один и тот же набор полей всегда даёт один и тот же маршрут.
 * Источники: Закон РК № 446-II от 01.07.2003 (ст. 25 п. 2), условия Европротокола, см. docs/architecture.md.
 */
final class ClaimRules
{
    public const EMERGENCY = 'emergency';
    public const EUROPROTOCOL = 'europrotocol';
    public const POLICE = 'police';
    public const NEED_DATA = 'need_data';

    private const QUESTIONS = [
        'injured' => 'Есть ли пострадавшие?',
        'vehicles_count' => 'Сколько машин участвовало в ДТП?',
        'both_insured' => 'Есть ли действующий полис ОГПО у обоих водителей?',
        'fault_dispute' => 'Согласны ли оба водителя, кто виноват?',
        'third_party_damage' => 'Повреждено ли чужое имущество (забор, столб, третья машина)?',
        'estimated_damage_kzt' => 'На какую сумму примерно ущерб, в тенге?',
    ];

    public function __construct(private readonly int $limitKzt)
    {
    }

    /** @return array{route:string, reasons:string[], questions:string[], steps:string[], documents:string[]} */
    public function decide(array $c): array
    {
        $violated = [];
        if ($c['injured'] === 'yes') {
            $violated[] = 'есть пострадавшие';
        }
        if ($c['vehicles_count'] !== null && $c['vehicles_count'] !== 2) {
            $violated[] = 'участвовало не два автомобиля';
        }
        if ($c['both_insured'] === 'no') {
            $violated[] = 'не у всех участников есть полис ОГПО';
        }
        if ($c['fault_dispute'] === 'yes') {
            $violated[] = 'есть спор о виновнике';
        }
        if ($c['other_driver_fled'] === 'yes') {
            $violated[] = 'второй водитель скрылся';
        }
        if ($c['third_party_damage'] === 'yes') {
            $violated[] = 'повреждено имущество третьих лиц';
        }
        if ($c['estimated_damage_kzt'] !== null && $c['estimated_damage_kzt'] > $this->limitKzt) {
            $violated[] = 'ущерб больше 100 МРП (' . number_format($this->limitKzt, 0, '', ' ') . ' тенге)';
        }

        $questions = [];
        foreach (self::QUESTIONS as $field => $question) {
            if ($c[$field] === null || $c[$field] === 'unknown') {
                $questions[] = $question;
            }
        }

        $route = match (true) {
            $c['injured'] === 'yes' => self::EMERGENCY,
            $violated !== [] => self::POLICE,
            $questions !== [] => self::NEED_DATA,
            default => self::EUROPROTOCOL,
        };

        return [
            'route' => $route,
            'reasons' => $violated,
            // Если маршрут уже ясен, лишние вопросы не задаём
            'questions' => $route === self::NEED_DATA ? $questions : [],
            'steps' => $this->steps($route),
            'documents' => $this->documents($c),
        ];
    }

    /** @return string[] */
    private function steps(string $route): array
    {
        $notify = 'Уведомить страховщика сразу, но не позднее 5 рабочих дней.';

        return match ($route) {
            self::EMERGENCY => ['Вызвать скорую (103) и полицию (102) или 112.', 'Не перемещать машины до приезда полиции, если это не мешает помощи людям.', $notify],
            self::POLICE => ['Вызвать полицию (102): Европротокол в этом случае не подходит.', 'Сфотографировать место, повреждения и документы участников.', $notify],
            self::EUROPROTOCOL => ['Можно оформить Европротокол без полиции через мобильное приложение.', 'Не уезжать с места, пока страховщик не подтвердит приём декларации.', $notify],
            default => ['Ответить на уточняющие вопросы: от них зависит, нужна ли полиция.', 'Сфотографировать место, повреждения и документы участников.', $notify],
        };
    }

    /** @return string[] */
    private function documents(array $c): array
    {
        $docs = [
            'Заявление о страховой выплате',
            'Копия удостоверения личности получателя выплаты',
            'Документ, подтверждающий страховой случай и размер вреда',
            'Копия документа о праве на возмещение вреда (например, на автомобиль)',
        ];
        if ($c['injured'] === 'yes') {
            $docs[] = 'Копия справки медицинской организации о временной нетрудоспособности или об инвалидности';
        }
        $docs[] = 'Документы о расходах на уменьшение убытков, если они были (например, эвакуатор)';

        return $docs;
    }
}
