<?php
/**
 * Store cut-off in Europe/Copenhagen.
 *
 * The comparison is strict: 15:00 itself is no longer before a 15:00 cut-off.
 * Webshop delivery is Monday–Friday. After cut-off, and on Saturday or Sunday,
 * the promised evening is the next weekday.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerCutoff
{
    const DEFAULT_TIME = '15:00';

    const TIMEZONE = 'Europe/Copenhagen';

    const WINDOW = '18:15–22:30';

    /**
     * @param mixed $raw
     *
     * @return string
     */
    public static function normalize($raw)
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

    /**
     * @param DateTimeInterface $now
     *
     * @return DateTimeImmutable
     */
    public static function copenhagen(DateTimeInterface $now)
    {
        $local = new DateTimeImmutable($now->format('c'));

        return $local->setTimezone(new DateTimeZone(self::TIMEZONE));
    }

    /**
     * @param DateTimeInterface $now
     *
     * @return bool
     */
    public static function isWeekday(DateTimeInterface $now)
    {
        $dow = (int) self::copenhagen($now)->format('N');

        return $dow >= 1 && $dow <= 5;
    }

    /**
     * True only while Copenhagen time is strictly before the cut-off.
     *
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     *
     * @return bool
     */
    public static function isBefore($cutoff, DateTimeInterface $now)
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
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     *
     * @return DateTimeImmutable Midnight on the delivery day, Copenhagen.
     */
    public static function deliveryDay($cutoff, DateTimeInterface $now)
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
     * Checkout rate label.
     *
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     *
     * @return string
     */
    public static function checkoutLabel($cutoff, DateTimeInterface $now)
    {
        $local = self::copenhagen($now);
        $delivery = self::deliveryDay($cutoff, $now);
        if ($delivery->format('Y-m-d') === $local->format('Y-m-d')) {
            return 'EMA Kurer – levering i aften';
        }

        return 'EMA Kurer – levering ' . self::weekdayName($delivery) . ' aften';
    }

    /**
     * Dynamic delivery window shown at checkout.
     *
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     *
     * @return string
     */
    public static function windowLabel($cutoff, DateTimeInterface $now)
    {
        $local = self::copenhagen($now);
        $delivery = self::deliveryDay($cutoff, $now);
        if ($delivery->format('Y-m-d') === $local->format('Y-m-d')) {
            return 'Aftenlevering i dag kl. ' . self::WINDOW;
        }

        return 'Aftenlevering ' . self::weekdayName($delivery) . ' aften kl. ' . self::WINDOW;
    }

    /**
     * Customer sentence for the promised evening window.
     *
     * @param mixed             $cutoff
     * @param DateTimeInterface $now
     *
     * @return string
     */
    public static function deliverySentence($cutoff, DateTimeInterface $now)
    {
        $local = self::copenhagen($now);
        $delivery = self::deliveryDay($cutoff, $now);
        if ($delivery->format('Y-m-d') === $local->format('Y-m-d')) {
            return 'Levering i aften kl. ' . self::WINDOW . '.';
        }

        return 'Levering ' . self::weekdayName($delivery) . ' aften kl. ' . self::WINDOW . '.';
    }

    /**
     * @param DateTimeImmutable $day
     *
     * @return DateTimeImmutable
     */
    private static function nextWeekday(DateTimeImmutable $day)
    {
        $cursor = $day;
        while (!self::isWeekday($cursor)) {
            $cursor = $cursor->add(new DateInterval('P1D'));
        }

        return $cursor;
    }

    /**
     * @param DateTimeImmutable $day
     *
     * @return string
     */
    private static function weekdayName(DateTimeImmutable $day)
    {
        $names = array(
            1 => 'mandag',
            2 => 'tirsdag',
            3 => 'onsdag',
            4 => 'torsdag',
            5 => 'fredag',
        );
        $dow = (int) $day->format('N');

        return isset($names[$dow]) ? $names[$dow] : 'næste hverdag';
    }
}
