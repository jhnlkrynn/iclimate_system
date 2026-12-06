<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * SQA 2026-12-05 (TC-LOC-002): the one date formatter for pages a farmer reads. In Filipino the month and day names are
 * Filipino ("Dis 5, 2026", "Biyernes, Disyembre 5"); AM/PM stays as written (that is how times are read in Lian, and
 * Carbon's "N.U./N.H." is not). In English the result is exactly PHP's format().
 *
 *   LocalDate::format($date, 'M j, Y · g:i A')            app locale (Filipino for a farmer who chose it)
 *   LocalDate::format($date, 'F Y', 'fil', 'Asia/Manila')  a given locale and timezone
 */
final class LocalDate
{
    public static function format(?DateTimeInterface $date, string $format, ?string $locale = null, ?string $timezone = null): string
    {
        if ($date === null) {
            return '';
        }
        $value = CarbonImmutable::instance($date);
        if ($timezone !== null) {
            $value = $value->setTimezone($timezone);
        }
        $locale ??= app()->getLocale();
        if (! self::isFilipino($locale)) {
            return $value->format($format);
        }

        // AM/PM (A / a) is written as in English: each is replaced by its escaped letters before the names are translated.
        $format = (string) preg_replace_callback('/(\\\\.)|([Aa])/', fn (array $m): string => ($m[1] ?? '') !== ''
            ? $m[1]
            : self::escape($value->format($m[2])), $format);

        return $value->locale('fil')->translatedFormat($format);
    }

    public static function isFilipino(?string $locale): bool
    {
        return is_string($locale) && (str_starts_with($locale, 'fil') || $locale === 'tl');
    }

    private static function escape(string $text): string
    {
        return implode('', array_map(fn (string $char): string => '\\'.$char, mb_str_split($text)));
    }
}
