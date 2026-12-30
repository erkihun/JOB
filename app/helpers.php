<?php

use App\Models\Setting;
use App\Services\EthiopianCalendar;
use Carbon\Carbon;

if (! function_exists('et_date')) {
    /**
     * Format a date respecting the current locale.
     * - am → Ethiopian calendar (day month year, or month year; H:i becomes the Ethiopian clock)
     * - en → Gregorian with the given $gcFormat
     */
    function et_date(Carbon|string|null $date, ?string $gcFormat = null, ?string $locale = null): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $carbon = $date instanceof Carbon ? $date : Carbon::parse($date);
        $format = $gcFormat ?? (string) Setting::get('app.date_format', 'd M Y');

        if (($locale ?? app()->getLocale()) === 'am') {
            return EthiopianCalendar::formatGc($carbon, $format);
        }

        return $carbon->format($format);
    }
}

if (! function_exists('et_time')) {
    /**
     * A session's wall-clock time on the 12-hour Ethiopian clock, which starts at
     * 6:00 in the morning (09:00 is 3:00). Pass an end time for a range.
     * - am → "ከጠዋቱ 3:00 – 5:00 ሰዓት"
     * - en → "9:00 AM – 11:00 AM (3:00 – 5:00 Ethiopian time)", as "3:00" alone would mislead
     */
    function et_time(?string $start, ?string $end = null, ?string $locale = null): string
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', (string) $start, $from) || (int) $from[1] > 23) {
            return (string) $start;
        }
        $to = preg_match('/^(\d{1,2}):(\d{2})/', (string) $end, $match) && (int) $match[1] < 24 ? $match : null;
        $locale ??= app()->getLocale();

        $ethiopian = fn (array $time): string => ((((int) $time[1] + 5) % 12) + 1).':'.$time[2];

        if ($locale !== 'am') {
            $western = fn (array $time): string => ((((int) $time[1] + 11) % 12) + 1).':'.$time[2].((int) $time[1] < 12 ? ' AM' : ' PM');

            return $western($from).($to ? ' – '.$western($to) : '')
                .' ('.$ethiopian($from).($to ? ' – '.$ethiopian($to) : '').' '.__('messages.et_clock.name', [], $locale).')';
        }

        $period = fn (array $time): string => __('messages.et_clock.'.match (intdiv((int) $time[1], 6)) {
            0 => 'night', 1 => 'morning', 2 => 'day', default => 'evening',
        }, [], $locale);
        $range = $period($from).' '.$ethiopian($from);
        if ($to) {
            $range .= ' – '.($period($to) === $period($from) ? '' : $period($to).' ').$ethiopian($to);
        }

        return $range.' '.__('messages.et_clock.name', [], $locale);
    }
}

if (! function_exists('et_text')) {
    /**
     * Stored text for an Amharic reader: the machine-written dates (2026-10-06) and times
     * (09:00:00) inside it are shown on the Ethiopian calendar and clock. Codes such as
     * ANN-2026-10-01 and ISO timestamps are left alone, and so is all other wording.
     */
    function et_text(?string $text, ?string $locale = null): string
    {
        if (($locale ?? app()->getLocale()) !== 'am') {
            return (string) $text;
        }

        $text = preg_replace_callback('/(?<![\w\/-])(\d{4})-(\d{2})-(\d{2})(?![\w\/-])/u', fn (array $m): string => checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 1900
            ? et_date($m[0], 'd M Y', 'am') : $m[0], (string) $text) ?? (string) $text;

        return preg_replace_callback('/(?<![\w:.-])(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?![\w:.])/u', fn (array $m): string => et_time($m[0], locale: 'am'), $text) ?? $text;
    }
}

if (! function_exists('et_diff_for_humans')) {
    /**
     * Return a locale-aware relative time string.
     * - am → Amharic phrasing (e.g. "ከ3 ቀናት በፊት", "ከ2 ሳምንታት በፊት")
     * - en → Carbon's built-in diffForHumans()
     */
    function et_diff_for_humans(Carbon|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $carbon = $date instanceof Carbon ? $date : Carbon::parse($date);

        if (app()->getLocale() !== 'am') {
            return $carbon->diffForHumans();
        }

        $diffSeconds = (int) abs(now()->diffInSeconds($carbon));
        $isFuture = $carbon->isFuture();

        if ($diffSeconds < 60) {
            return __('applicant.just_now');
        }

        if ($diffSeconds < 3600) {
            $n = (int) round($diffSeconds / 60);
            $str = $n === 1 ? __('applicant.minute_one') : __('applicant.minutes_many', ['n' => $n]);
        } elseif ($diffSeconds < 86400) {
            $n = (int) round($diffSeconds / 3600);
            $str = $n === 1 ? __('applicant.hour_one') : __('applicant.hours_many', ['n' => $n]);
        } elseif ($diffSeconds < 7 * 86400) {
            $n = (int) round($diffSeconds / 86400);
            $str = $n === 1 ? __('applicant.day_one') : __('applicant.days_many', ['n' => $n]);
        } elseif ($diffSeconds < 30 * 86400) {
            $n = (int) round($diffSeconds / (7 * 86400));
            $str = $n === 1 ? __('applicant.week_one') : __('applicant.weeks_many', ['n' => $n]);
        } elseif ($diffSeconds < 365 * 86400) {
            $n = (int) round($diffSeconds / (30 * 86400));
            $str = $n === 1 ? __('applicant.month_one') : __('applicant.months_many', ['n' => $n]);
        } else {
            $n = (int) round($diffSeconds / (365 * 86400));
            $str = $n === 1 ? __('applicant.year_one') : __('applicant.years_many', ['n' => $n]);
        }

        $suffix = $isFuture ? __('applicant.from_now') : __('applicant.ago');

        return "{$str} {$suffix}";
    }
}
