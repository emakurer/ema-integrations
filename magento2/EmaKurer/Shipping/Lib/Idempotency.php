<?php
/**
 * Parcel create idempotency.
 *
 * The customer API matches the pair (business customer, orderReference).
 * A repeat POST returns HTTP 200 with duplicate: true and the original parcel.
 * Magento also stores the tracking number on the order so a second observer
 * run does not call the API again.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

final class Idempotency
{
    public static function alreadyCreated(?string $trackingNumber): bool
    {
        return trim((string) $trackingNumber) !== '';
    }

    /**
     * @param array<string, mixed>|null $json
     */
    public static function isDuplicateResponse(?array $json): bool
    {
        return is_array($json) && ($json['duplicate'] ?? false) === true;
    }

    /**
     * @param array<string, mixed>|null $parcel
     */
    public static function trackingFromParcel(?array $parcel): string
    {
        if (!is_array($parcel)) {
            return '';
        }
        return trim((string) ($parcel['trackingNumber'] ?? ''));
    }

    /**
     * Decide whether Magento should POST /parcels.
     *
     * @return array{create:bool,reason:string}
     */
    public static function decide(?string $existingTracking, string $orderReference): array
    {
        if (self::alreadyCreated($existingTracking)) {
            return ['create' => false, 'reason' => 'local_tracking'];
        }
        if (trim($orderReference) === '') {
            return ['create' => false, 'reason' => 'missing_reference'];
        }
        return ['create' => true, 'reason' => 'create'];
    }
}
