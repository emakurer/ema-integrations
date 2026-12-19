<?php
/**
 * Checkout rating rules shared by the Magento carrier and the unit tests.
 *
 * The customer API has no quote endpoint. The merchant sets the DKK price.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

use DateTimeInterface;

final class Rating
{
    /**
     * @param list<mixed> $goodsTypes
     * @return array{success:bool,price:float,method_title:string,method_description:string,error_message:string}
     */
    public static function rateDestination(
        mixed $country,
        mixed $postcode,
        mixed $price,
        mixed $cutoff,
        DateTimeInterface $now,
        mixed $weightKg = null,
        mixed $currency = 'DKK',
        array $goodsTypes = [],
        string $lang = 'da'
    ): array {
        $parsedPrice = Price::parse($price);
        if ($parsedPrice === null) {
            return self::fail(self::message($lang, 'invalid_price'));
        }

        $currencyCode = strtoupper(trim((string) ($currency ?: 'DKK'))) ?: 'DKK';
        if ($currencyCode !== 'DKK') {
            return self::fail(self::message($lang, 'currency'));
        }

        if (!Coverage::isDenmark($country)) {
            return self::fail(self::message($lang, 'not_denmark'));
        }

        if (Coverage::normalizePostcode($postcode) === null) {
            return self::fail(self::message($lang, 'invalid_postcode'));
        }

        if (!Coverage::offersEveningDelivery($country, $postcode)) {
            return self::fail(self::message($lang, 'outside_zealand'));
        }

        if (!Payload::weightIsAllowed($weightKg)) {
            return self::fail(self::message($lang, 'weight'));
        }

        if (!Goods::cartIsDry($goodsTypes)) {
            return self::fail(self::message($lang, 'goods'));
        }

        return [
            'success' => true,
            'price' => (float) $parsedPrice,
            'method_title' => Cutoff::checkoutLabel($cutoff, $now, $lang),
            'method_description' => Cutoff::deliverySentence($cutoff, $now, $lang),
            'error_message' => '',
        ];
    }

    /**
     * @return array{success:bool,price:float,method_title:string,method_description:string,error_message:string}
     */
    private static function fail(string $message): array
    {
        return [
            'success' => false,
            'price' => 0.0,
            'method_title' => '',
            'method_description' => '',
            'error_message' => $message,
        ];
    }

    private static function message(string $lang, string $key): string
    {
        $danish = !str_starts_with(strtolower($lang ?: 'da'), 'en');
        $messages = [
            'invalid_price' => [
                'EMA Kurer-prisen mangler eller er ugyldig.',
                'The EMA Kurer price is missing or invalid.',
            ],
            'currency' => [
                'EMA Kurer tilbydes kun i DKK.',
                'EMA Kurer is only offered in DKK.',
            ],
            'not_denmark' => [
                'EMA Kurer leverer kun i Danmark.',
                'EMA Kurer only delivers in Denmark.',
            ],
            'invalid_postcode' => [
                'Postnummeret skal være 4 danske cifre.',
                'The postcode must be four Danish digits.',
            ],
            'outside_zealand' => [
                'EMA Kurer aftenlevering dækker kun Sjælland (ikke Bornholm, øer uden bro, Lolland-Falster, Fyn eller Jylland).',
                'EMA Kurer evening delivery covers Zealand only (not Bornholm, ferry islands, Lolland-Falster, Funen or Jutland).',
            ],
            'weight' => [
                'EMA Kurer tager kun tørre pakker på højst 11 kg.',
                'EMA Kurer accepts dry parcels of at most 11 kg.',
            ],
            'goods' => [
                'EMA Kurer aftenlevering tager kun tørre standardpakker. Køl og frost er ikke tilladt.',
                'EMA Kurer evening delivery accepts standard dry parcels only. Chilled and frozen goods are not allowed.',
            ],
        ];
        [$da, $en] = $messages[$key];
        return $danish ? $da : $en;
    }
}
