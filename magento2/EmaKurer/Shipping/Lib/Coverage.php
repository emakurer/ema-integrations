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
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class Coverage
{
    /** @var int[] */
    public const FERRY_ISLANDS = [4244, 4245, 4305, 4592];

    /**
     * Normalize a checkout postcode to an integer, or null when it is not four Danish digits.
     */
    public static function normalizePostcode(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }
        $input = strtoupper(trim((string) $raw));
        if ($input === '') {
            return null;
        }
        $input = (string) preg_replace('/^DK[-\s]?/i', '', $input);
        $input = (string) preg_replace('/\s+/', '', $input);
        if (!preg_match('/^(\d{4})$/', $input, $match)) {
            return null;
        }
        return (int) $match[1];
    }

    public static function isDenmark(mixed $country): bool
    {
        $code = strtoupper(trim((string) $country));
        return in_array($code, ['DK', 'DNK', 'DENMARK', 'DANMARK'], true);
    }

    public static function isSjaelland(int $postcode): bool
    {
        if ($postcode >= 3700 && $postcode <= 3799) {
            return false;
        }
        if (in_array($postcode, self::FERRY_ISLANDS, true)) {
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
     * Evening delivery is offered for a Danish Zealand address on every day.
     * Cut-off and weekends change the delivery day. They do not hide the method.
     */
    public static function offersEveningDelivery(mixed $country, mixed $postcode): bool
    {
        if (!self::isDenmark($country)) {
            return false;
        }
        $zip = self::normalizePostcode($postcode);
        return $zip !== null && self::isSjaelland($zip);
    }
}
