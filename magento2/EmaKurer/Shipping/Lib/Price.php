<?php
/**
 * Shipping price entered by the merchant, in DKK.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class Price
{
    public const DEFAULT_DKK = '49.00';

    /**
     * Parse a shop-entered price to a two-decimal string, or null when invalid.
     */
    public static function parse(mixed $raw): ?string
    {
        if (!is_string($raw) && !is_numeric($raw)) {
            return null;
        }
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }
        $value = str_ireplace(['kr.', 'kr', 'dkk', ' '], '', $value);
        $value = str_replace(',', '.', $value);
        if (!is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        if ($number < 0) {
            return null;
        }
        return number_format($number, 2, '.', '');
    }
}
