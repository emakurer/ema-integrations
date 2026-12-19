<?php
/**
 * Shipping price entered by the store, in DKK.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerPrice
{
    const DEFAULT_DKK = '49.00';

    /**
     * Parse a price to a non-negative decimal string, or null when empty or invalid.
     *
     * @param mixed $raw
     *
     * @return string|null
     */
    public static function parse($raw)
    {
        if (!is_string($raw) && !is_numeric($raw)) {
            return null;
        }
        $value = trim((string) $raw);
        if ('' === $value) {
            return null;
        }
        $value = str_ireplace(array('kr.', 'kr', 'dkk', ' '), '', $value);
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
