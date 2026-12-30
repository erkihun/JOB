<?php

declare(strict_types=1);

use App\Services\EthiopianCalendar;
use Carbon\Carbon;
use Tests\TestCase;

uses(TestCase::class);

test('times are shown on the 12-hour Ethiopian clock', function (string $start, ?string $end, string $expected): void {
    expect(et_time($start, $end, 'am'))->toBe($expected);
})->with([
    'morning, as stored by MySQL' => ['09:00:00', null, 'ከጠዋቱ 3:00 ሰዓት'],
    'day starts at 12' => ['06:00', null, 'ከጠዋቱ 12:00 ሰዓት'],
    'last morning minute' => ['11:59', null, 'ከጠዋቱ 5:59 ሰዓት'],
    'noon' => ['12:00', null, 'ከቀኑ 6:00 ሰዓት'],
    'afternoon' => ['14:30', null, 'ከቀኑ 8:30 ሰዓት'],
    'evening starts at 12' => ['18:00', null, 'ከምሽቱ 12:00 ሰዓት'],
    'midnight' => ['00:00', null, 'ከሌሊቱ 6:00 ሰዓት'],
    'before dawn' => ['05:15', null, 'ከሌሊቱ 11:15 ሰዓት'],
    'range in one part of the day' => ['09:00', '11:00', 'ከጠዋቱ 3:00 – 5:00 ሰዓት'],
    'range across noon' => ['09:00', '13:00', 'ከጠዋቱ 3:00 – ከቀኑ 7:00 ሰዓት'],
]);

test('English names both clocks so the hour cannot be misread', function (): void {
    expect(et_time('09:00', '13:00', 'en'))->toBe('9:00 AM – 1:00 PM (3:00 – 7:00 Ethiopian time)')
        ->and(et_time('00:05', null, 'en'))->toBe('12:05 AM (6:05 Ethiopian time)');
});

test('missing or unreadable times are left as they are', function (): void {
    expect(et_time(null))->toBe('')->and(et_time('TBA'))->toBe('TBA');
});

test('dates with a weekday, a month or a time are fully Ethiopian in Amharic', function (string $format, string $expected): void {
    expect(et_date('2027-01-02 13:30:00', $format, 'am'))->toBe($expected);
})->with([
    ['Y-m-d', '24 ታህሳስ 2019'],
    ['M', 'ታህሳስ'],
    ['d', '24'],
    ['l', 'ቅዳሜ'],
    ['l, d F Y', 'ቅዳሜ፣ 24 ታህሳስ 2019'],
    ['Y-m-d H:i:s', '24 ታህሳስ 2019 ከቀኑ 7:30 ሰዓት'],
]);

test('an Ethiopian month runs from its first day to its last, Pagume included', function (string $day, string $start, string $end): void {
    [$from, $to] = EthiopianCalendar::monthBounds(Carbon::parse($day));
    expect($from->toDateString())->toBe($start)->and($to->toDateString())->toBe($end);
})->with([
    'Tahsas 2019' => ['2027-01-02', '2026-12-10', '2027-01-08'],
    'first day' => ['2026-12-10', '2026-12-10', '2027-01-08'],
    'Pagume of 5 days' => ['2026-09-08', '2026-09-06', '2026-09-10'],
    'Pagume of 6 days' => ['2023-09-11', '2023-09-06', '2023-09-11'],
]);

test('stored text is converted for Amharic readers without touching codes', function (): void {
    expect(et_text('ቀን፦ 2027-01-02 | ሰዓት፦ 09:00:00 | ANN-2026-10-01 | 2026-13-40 | 2026-10-06T09:00:00Z', 'am'))
        ->toBe('ቀን፦ 24 ታህሳስ 2019 | ሰዓት፦ ከጠዋቱ 3:00 ሰዓት | ANN-2026-10-01 | 2026-13-40 | 2026-10-06T09:00:00Z')
        ->and(et_text('Date: 2027-01-02 09:00:00', 'en'))->toBe('Date: 2027-01-02 09:00:00');
});
