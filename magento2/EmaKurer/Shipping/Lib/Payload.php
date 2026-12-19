<?php
/**
 * Request body for POST /api/v1/parcels.
 *
 * Field names match the live customer API and the Shopify, WooCommerce and Odoo
 * integrations. source is api_v1 because the API stores only api_v1,
 * woocommerce or shopify. Any other value is stored as api_v1.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class Payload
{
    public const SERVICE_TYPE = 'SAME_DAY_EVENING';

    public const SOURCE = 'api_v1';

    public const MAX_WEIGHT_KG = 11.0;

    /**
     * Build the JSON body. Empty optional fields are omitted.
     *
     * @param array<string, mixed> $fields Order fields.
     * @return array<string, mixed>
     */
    public static function build(array $fields): array
    {
        $payload = [
            'orderReference' => self::trim($fields['orderReference'] ?? ''),
            'recipientName' => self::trim($fields['recipientName'] ?? ''),
            'deliveryAddress' => self::trim($fields['deliveryAddress'] ?? ''),
            'deliveryCity' => self::trim($fields['deliveryCity'] ?? ''),
            'deliveryPostal' => self::trim($fields['deliveryPostal'] ?? ''),
            'serviceType' => self::SERVICE_TYPE,
            'source' => self::SOURCE,
        ];

        $phone = self::trim($fields['recipientPhone'] ?? '');
        if ($phone !== '') {
            $payload['recipientPhone'] = $phone;
        }
        $email = self::trim($fields['recipientEmail'] ?? '');
        if ($email !== '') {
            $payload['recipientEmail'] = $email;
        }
        $company = self::trim($fields['recipientCompany'] ?? '');
        if ($company !== '') {
            $payload['recipientCompany'] = $company;
        }
        $careOf = self::trim($fields['careOf'] ?? '');
        if ($careOf !== '') {
            $payload['careOf'] = $careOf;
        }
        $address2 = self::trim($fields['deliveryAddress2'] ?? '');
        if ($address2 !== '') {
            $payload['deliveryAddress2'] = $address2;
        }
        $weight = self::optionalWeight($fields['weightKg'] ?? null);
        if ($weight !== null) {
            $payload['weightKg'] = $weight;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function isComplete(array $payload): bool
    {
        return self::trim($payload['orderReference'] ?? '') !== ''
            && self::trim($payload['recipientName'] ?? '') !== ''
            && self::trim($payload['deliveryAddress'] ?? '') !== ''
            && self::trim($payload['deliveryPostal'] ?? '') !== '';
    }

    public static function weightIsAllowed(mixed $weightKg): bool
    {
        if ($weightKg === null || $weightKg === '') {
            return true;
        }
        if (!is_numeric($weightKg)) {
            return false;
        }
        $weight = (float) $weightKg;
        if ($weight <= 0) {
            return true;
        }
        return $weight <= self::MAX_WEIGHT_KG;
    }

    /**
     * Convert a Magento package weight to kilograms.
     */
    public static function toKilograms(mixed $weight, string $unit): float
    {
        if (!is_numeric($weight)) {
            return 0.0;
        }
        $value = (float) $weight;
        if ($value <= 0) {
            return 0.0;
        }
        $normalized = strtolower(trim($unit));
        if (in_array($normalized, ['lb', 'lbs', 'pound', 'pounds'], true)) {
            return round($value * 0.45359237, 3);
        }
        return round($value, 3);
    }

    public static function orderReference(string $incrementId): string
    {
        $trimmed = trim($incrementId);
        if ($trimmed === '') {
            return '';
        }
        if (str_starts_with($trimmed, 'MG-')) {
            return $trimmed;
        }
        return 'MG-' . $trimmed;
    }

    private static function optionalWeight(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        $weight = (float) $raw;
        if ($weight <= 0 || $weight > self::MAX_WEIGHT_KG) {
            return null;
        }
        return round($weight, 3);
    }

    private static function trim(mixed $value): string
    {
        return trim((string) $value);
    }
}
