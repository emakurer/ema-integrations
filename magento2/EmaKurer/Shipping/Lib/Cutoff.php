<?php
/**
 * Store cut-off in Europe/Copenhagen.
 *
 * The comparison is strict: 15:00 itself is no longer before a 15:00 cut-off.
 * Webshop delivery is Monday–Friday. After cut-off, and on Saturday or Sunday,
 * the promised evening is the next weekday.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Lib;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class Cutoff
{
    public const DEFAULT_TIME = '15:00';

    public const TIMEZONE = 'Europe/Copenhagen';

    public const WINDOW_START = '18:15';

    public const WINDOW_END = '22:30';

    /**
     * Normalize a cut-off to HH:MM. Invalid values fall back to 15:00.
     */
    public static function normalize(mixed $raw): string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $match)) {
            $hour = (int) $match[1];
            $minute = (int) $match[2];
            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59) {
                return sprintf('%02d:%02d', $hour, $minute);
            }
        }
        return self::DEFAULT_TIME;
    }

    public static function copenhagen(DateTimeInterface $now): DateTimeImmutable
    {
        $local = new DateTimeImmutable($now->format('c'));
        return $local->setTimezone(new DateTimeZone(self::TIMEZONE));
    }

    /**
     * Webshop delivery is Monday–Friday. Saturday and Sunday are not delivery days.
     */
    public static function isWeekday(DateTimeInterface $now): bool
    {
        $dow = (int) self::copenhagen($now)->format('N');
        return $dow >= 1 && $dow <= 5;
    }

    /**
     * True only while the local time is strictly before the cut-off.
     */
    public static function isBefore(mixed $cutoff, DateTimeInterface $now): bool
    {
        $cutoff = self::normalize($cutoff);
        $parts = explode(':', $cutoff);
        $local = self::copenhagen($now);
        $limit = $local->setTime((int) $parts[0], (int) $parts[1], 0);
        return $local < $limit;
    }

    /**
     * Evening delivery day in Copenhagen.
     *
     * A weekday order before cut-off is delivered the same evening.
     * After cut-off, and on Saturday or Sunday, delivery moves to the next weekday evening.
     */
    public static function deliveryDay(mixed $cutoff, DateTimeInterface $now): DateTimeImmutable
    {
        $local = self::copenhagen($now);
        $day = $local->setTime(0, 0, 0);
        if (self::isWeekday($day) && self::isBefore($cutoff, $local)) {
            return $day;
        }
        if (self::isWeekday($day)) {
            $day = $day->add(new DateInterval('P1D'));
        }
        return self::nextWeekday($day);
    }

    /**
     * Checkout rate label. Same-evening orders keep the short title.
     * Later orders name the weekday evening, for example mandag aften.
     */
    public static function checkoutLabel(mixed $cutoff, DateTimeInterface $now, string $lang = 'da'): string
    {
        $local = self::copenhagen($now);
        $delivery = self::deliveryDay($cutoff, $now);
        $english = str_starts_with(strtolower($lang), 'en');
        if ($delivery->format('Y-m-d') === $local->format('Y-m-d')) {
            return $english ? 'EMA Kurer – evening delivery' : 'EMA Kurer – levering i aften';
        }
        if ($english) {
            return 'EMA Kurer – delivery ' . self::weekdayName($delivery, 'en') . ' evening';
        }
        return 'EMA Kurer – levering ' . self::weekdayName($delivery, 'da') . ' aften';
    }

    /**
     * Customer sentence for the promised evening window.
     */
    public static function deliverySentence(mixed $cutoff, DateTimeInterface $now, string $lang = 'da'): string
    {
        $local = self::copenhagen($now);
        $delivery = self::deliveryDay($cutoff, $now);
        $english = str_starts_with(strtolower($lang), 'en');
        $window = self::WINDOW_START . '–' . self::WINDOW_END;
        if ($delivery->format('Y-m-d') === $local->format('Y-m-d')) {
            return $english
                ? 'Evening delivery ' . $window . '.'
                : 'Levering i aften kl. ' . $window . '.';
        }
        if ($english) {
            return 'Delivery ' . self::weekdayName($delivery, 'en') . ' evening ' . $window . '.';
        }
        return 'Levering ' . self::weekdayName($delivery, 'da') . ' aften kl. ' . $window . '.';
    }

    private static function nextWeekday(DateTimeImmutable $day): DateTimeImmutable
    {
        $cursor = $day;
        while (!self::isWeekday($cursor)) {
            $cursor = $cursor->add(new DateInterval('P1D'));
        }
        return $cursor;
    }

    private static function weekdayName(DateTimeImmutable $day, string $lang): string
    {
        $danish = [
            1 => 'mandag',
            2 => 'tirsdag',
            3 => 'onsdag',
            4 => 'torsdag',
            5 => 'fredag',
        ];
        $english = [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
        ];
        $dow = (int) $day->format('N');
        $names = $lang === 'en' ? $english : $danish;
        return $names[$dow] ?? ($lang === 'en' ? 'the next weekday' : 'næste hverdag');
    }
}
