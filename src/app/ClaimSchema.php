<?php
declare(strict_types=1);

namespace App;

/** JSON Schema ответа модели + проверка. Модель заполняет поля, решений не принимает. */
final class ClaimSchema
{
    public const TRI = ['yes', 'no', 'unknown'];
    public const TYPES = ['rear_end', 'side', 'frontal', 'parking', 'fixed_object', 'pedestrian', 'animal', 'rollover', 'other'];
    public const ROLES = ['victim', 'at_fault', 'unknown'];

    public static function jsonSchema(): array
    {
        $tri = static fn (string $d): array => ['type' => 'string', 'enum' => self::TRI, 'description' => $d];

        $props = [
            'is_accident' => ['type' => 'boolean', 'description' => 'true, только если текст описывает ДТП с участием автомобиля'],
            'accident_type' => ['type' => 'string', 'enum' => self::TYPES, 'description' => 'rear_end = удар сзади; side = боковой удар; frontal = лобовой; parking = на парковке или во дворе при манёвре; fixed_object = наезд на столб, забор, бордюр; pedestrian = наезд на человека; animal = наезд на животное; rollover = опрокидывание'],
            'vehicles_count' => ['type' => ['integer', 'null'], 'description' => 'Сколько машин участвовало, включая машину автора. null, если неясно'],
            'user_role' => ['type' => 'string', 'enum' => self::ROLES, 'description' => 'victim = автор текста пострадавшая сторона; at_fault = автор виноват'],
            'injured' => $tri('Есть ли пострадавшие люди'),
            'third_party_damage' => $tri('Повреждено ли имущество третьих лиц: забор, столб, чужая машина, не участвовавшая в движении'),
            'both_insured' => $tri('Есть ли действующий полис ОГПО у ВСЕХ участников'),
            'fault_dispute' => $tri('Есть ли спор о том, кто виноват'),
            'other_driver_fled' => $tri('Скрылся ли второй водитель с места ДТП'),
            'police_called' => $tri('Вызвана ли полиция'),
            'estimated_damage_kzt' => ['type' => ['integer', 'null'], 'description' => 'Сумма ущерба в тенге, если автор её назвал. Не оценивать самостоятельно'],
            'date_time' => ['type' => ['string', 'null'], 'description' => 'Дата и время словами автора'],
            'location' => ['type' => ['string', 'null'], 'description' => 'Место словами автора'],
            'damaged_parts' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Повреждённые детали машины автора'],
            'summary' => ['type' => 'string', 'description' => 'Описание для заявления: 1-3 предложения, от первого лица, официально, только факты из текста'],
        ];

        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props)];
    }

    /** Модели не доверяем: каждое поле приводим к допустимому значению. */
    public static function normalize(array $d): array
    {
        $enum = static fn (string $k, array $allowed, string $def): string => in_array($d[$k] ?? null, $allowed, true) ? $d[$k] : $def;
        $str = static function (string $k, int $max) use ($d): ?string {
            $v = $d[$k] ?? null;
            if (!is_string($v) || trim($v) === '' || strtolower(trim($v)) === 'null') {
                return null;
            }

            return mb_substr(trim($v), 0, $max);
        };
        $int = static fn (string $k, int $min, int $max): ?int => isset($d[$k]) && is_numeric($d[$k]) && $d[$k] >= $min && $d[$k] <= $max ? (int) $d[$k] : null;
        $parts = array_values(array_filter(is_array($d['damaged_parts'] ?? null) ? $d['damaged_parts'] : [], 'is_string'));

        return [
            'is_accident' => ($d['is_accident'] ?? false) === true,
            'accident_type' => $enum('accident_type', self::TYPES, 'other'),
            'vehicles_count' => $int('vehicles_count', 1, 50),
            'user_role' => $enum('user_role', self::ROLES, 'unknown'),
            'injured' => $enum('injured', self::TRI, 'unknown'),
            'third_party_damage' => $enum('third_party_damage', self::TRI, 'unknown'),
            'both_insured' => $enum('both_insured', self::TRI, 'unknown'),
            'fault_dispute' => $enum('fault_dispute', self::TRI, 'unknown'),
            'other_driver_fled' => $enum('other_driver_fled', self::TRI, 'unknown'),
            'police_called' => $enum('police_called', self::TRI, 'unknown'),
            'estimated_damage_kzt' => $int('estimated_damage_kzt', 0, 1_000_000_000),
            'date_time' => $str('date_time', 120),
            'location' => $str('location', 200),
            'damaged_parts' => array_map(static fn (string $p): string => mb_substr($p, 0, 60), array_slice($parts, 0, 12)),
            'summary' => $str('summary', 700) ?? '',
        ];
    }
}
