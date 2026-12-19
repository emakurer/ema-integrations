<?php
/**
 * Evening delivery accepts standard dry parcels only.
 *
 * Chilled and frozen goods are outside the service. Magento has no built-in
 * temperature attribute, so the carrier reads ema_kurer_goods_type when the
 * merchant has set it, and otherwise treats the item as dry.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class Goods
{
    public const DRY = 'dry';

    public const CHILLED = 'chilled';

    public const FROZEN = 'frozen';

    public const ATTRIBUTE_CODE = 'ema_kurer_goods_type';

    /**
     * @return list<string>
     */
    public static function allowedTypes(): array
    {
        return [self::DRY, self::CHILLED, self::FROZEN];
    }

    public static function normalize(mixed $raw): string
    {
        $value = strtolower(trim((string) $raw));
        $aliases = [
            'dry' => self::DRY,
            'standard' => self::DRY,
            'ambient' => self::DRY,
            'tør' => self::DRY,
            'toer' => self::DRY,
            'chilled' => self::CHILLED,
            'cold' => self::CHILLED,
            'køl' => self::CHILLED,
            'koel' => self::CHILLED,
            'kølevarer' => self::CHILLED,
            'frozen' => self::FROZEN,
            'frost' => self::FROZEN,
            'frostvarer' => self::FROZEN,
        ];
        return $aliases[$value] ?? self::DRY;
    }

    public static function isDry(mixed $raw): bool
    {
        return self::normalize($raw) === self::DRY;
    }

    /**
     * @param list<mixed> $types Goods type of each shippable item.
     */
    public static function cartIsDry(array $types): bool
    {
        foreach ($types as $type) {
            if (!self::isDry($type)) {
                return false;
            }
        }
        return true;
    }
}
