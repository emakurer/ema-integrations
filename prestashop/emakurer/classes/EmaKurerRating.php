<?php
/**
 * Checkout rating rules shared by the PrestaShop carrier and the unit tests.
 *
 * The customer API has no quote endpoint. The merchant sets the DKK price.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerRating
{
    /**
     * @param mixed             $country
     * @param mixed             $postcode
     * @param mixed             $price
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     * @param mixed             $weightKg
     * @param mixed             $apiKey
     *
     * @return array{available:bool,price:string|null,label:string,window:string,reason:string}
     */
    public static function quote($country, $postcode, $price, $cutoff, DateTimeInterface $now, $weightKg = null, $apiKey = '')
    {
        $parsed = EmaKurerPrice::parse($price);
        if (null === $parsed) {
            return self::unavailable('invalid_price');
        }
        if ('' === trim((string) $apiKey)) {
            return self::unavailable('missing_api_key');
        }
        if (!EmaKurerCoverage::isDenmark($country)) {
            return self::unavailable('not_denmark');
        }
        if (null === EmaKurerCoverage::normalizePostcode($postcode)) {
            return self::unavailable('invalid_postcode');
        }
        if (!EmaKurerCoverage::isEveningPostcode($country, $postcode)) {
            return self::unavailable('outside_zealand');
        }
        if (!EmaKurerPayload::weightIsAllowed($weightKg)) {
            return self::unavailable('weight');
        }

        return array(
            'available' => true,
            'price' => $parsed,
            'label' => EmaKurerCutoff::checkoutLabel($cutoff, $now),
            'window' => EmaKurerCutoff::windowLabel($cutoff, $now),
            'reason' => '',
        );
    }

    /**
     * @param string $reason
     *
     * @return array{available:bool,price:null,label:string,window:string,reason:string}
     */
    private static function unavailable($reason)
    {
        return array(
            'available' => false,
            'price' => null,
            'label' => '',
            'window' => '',
            'reason' => $reason,
        );
    }
}
