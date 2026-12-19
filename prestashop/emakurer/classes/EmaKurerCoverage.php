<?php
/**
 * Zealand evening-delivery coverage.
 *
 * Same postcode rules as distribution-os/packages/shared/src/zealand-coverage.ts,
 * the Shopify carrier callback, the WooCommerce plugin and the Odoo module.
 *
 * Road-connected Sjælland, including Møn and Bogø.
 * Bornholm, Greenland, ferry islands without a bridge, Lolland-Falster, Fyn and
 * Jylland are excluded.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerCoverage
{
    /** @var int[] */
    private static $ferryIslands = array(4244, 4245, 4305, 4592);

    /**
     * @param mixed $raw
     *
     * @return int|null
     */
    public static function normalizePostcode($raw)
    {
        if (null === $raw) {
            return null;
        }
        $input = strtoupper(trim((string) $raw));
        if ('' === $input) {
            return null;
        }
        $input = preg_replace('/^DK[-\s]?/i', '', $input);
        $input = preg_replace('/\s+/', '', (string) $input);
        if (!preg_match('/^(\d{4})$/', (string) $input, $match)) {
            return null;
        }

        return (int) $match[1];
    }

    /**
     * @param mixed $country
     *
     * @return bool
     */
    public static function isDenmark($country)
    {
        $code = strtoupper(trim((string) $country));

        return in_array($code, array('DK', 'DNK', 'DENMARK', 'DANMARK'), true);
    }

    /**
     * @param int $postcode
     *
     * @return bool
     */
    public static function isSjaelland($postcode)
    {
        if ($postcode >= 3700 && $postcode <= 3799) {
            return false;
        }
        if (in_array($postcode, self::$ferryIslands, true)) {
            return false;
        }
        if ($postcode >= 1000 && $postcode <= 3699) {
            return true;
        }
        if ($postcode >= 4000 && $postcode <= 4799) {
            return true;
        }

        return false;
    }

    /**
     * @param mixed $country
     * @param mixed $postcode
     *
     * @return bool
     */
    public static function isEveningPostcode($country, $postcode)
    {
        if (!self::isDenmark($country)) {
            return false;
        }
        $zip = self::normalizePostcode($postcode);

        return null !== $zip && self::isSjaelland($zip);
    }
}
