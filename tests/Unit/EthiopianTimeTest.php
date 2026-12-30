<?php

declare(strict_types=1);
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
