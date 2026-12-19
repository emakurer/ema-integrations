<?php
/**
 * Request body for POST /api/v1/parcels.
 *
 * Field names match the live customer API. `source` is `api_v1` because the API
 * stores only `api_v1`, `woocommerce` or `shopify`. Any other value is stored
 * as `api_v1`.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerPayload
{
    const SERVICE_TYPE = 'SAME_DAY_EVENING';

    const SOURCE = 'api_v1';

    const MAX_WEIGHT_KG = 11.0;

    /**
     * @param array<string,mixed> $fields
     *
     * @return array<string,mixed>
     */
    public static function build(array $fields)
    {
        $payload = array(
            'orderReference' => self::trim($fields, 'orderReference'),
            'recipientName' => self::trim($fields, 'recipientName'),
            'deliveryAddress' => self::trim($fields, 'deliveryAddress'),
            'deliveryCity' => self::trim($fields, 'deliveryCity'),
            'deliveryPostal' => self::trim($fields, 'deliveryPostal'),
            'serviceType' => self::SERVICE_TYPE,
            'source' => self::SOURCE,
        );

        $phone = self::trim($fields, 'recipientPhone');
        if ('' !== $phone) {
            $payload['recipientPhone'] = $phone;
        }
        $email = self::trim($fields, 'recipientEmail');
        if ('' !== $email) {
            $payload['recipientEmail'] = $email;
        }
        $company = self::trim($fields, 'recipientCompany');
        if ('' !== $company) {
            $payload['recipientCompany'] = $company;
        }
        $careOf = self::trim($fields, 'careOf');
        if ('' !== $careOf) {
            $payload['careOf'] = $careOf;
        }
        $address2 = self::trim($fields, 'deliveryAddress2');
        if ('' !== $address2) {
            $payload['deliveryAddress2'] = $address2;
        }
        $weight = self::optionalWeight(isset($fields['weightKg']) ? $fields['weightKg'] : null);
        if (null !== $weight) {
            $payload['weightKg'] = $weight;
        }

        return $payload;
    }

    /**
     * @param array<string,mixed> $payload
     *
     * @return bool
     */
    public static function isComplete(array $payload)
    {
        return '' !== self::trim($payload, 'orderReference')
            && '' !== self::trim($payload, 'recipientName')
            && '' !== self::trim($payload, 'deliveryAddress')
            && '' !== self::trim($payload, 'deliveryPostal');
    }

    /**
     * Empty or zero weight is allowed. A positive weight must be at most 11 kg.
     *
     * @param mixed $weightKg
     *
     * @return bool
     */
    public static function weightIsAllowed($weightKg)
    {
        if (null === $weightKg || '' === $weightKg) {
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
     * Stable order reference used for API idempotency.
     *
     * @param mixed $orderReference
     * @param mixed $orderId
     *
     * @return string
     */
    public static function orderReference($orderReference, $orderId)
    {
        $reference = trim((string) $orderReference);
        if ('' !== $reference) {
            return 'PS-' . $reference;
        }

        return 'PS-' . (int) $orderId;
    }

    /**
     * @param array<string,mixed> $fields
     * @param string              $key
     *
     * @return string
     */
    private static function trim(array $fields, $key)
    {
        return trim((string) (isset($fields[$key]) ? $fields[$key] : ''));
    }

    /**
     * @param mixed $raw
     *
     * @return float|null
     */
    private static function optionalWeight($raw)
    {
        if (null === $raw || '' === $raw || !is_numeric($raw)) {
            return null;
        }
        $weight = (float) $raw;
        if ($weight <= 0 || $weight > self::MAX_WEIGHT_KG) {
            return null;
        }

        return round($weight, 3);
    }
}
