<?php

declare(strict_types=1);

use App\Services\EthiopianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;

/** The date picker converts dates in the browser; it must agree with the server on every day. */
test('the date picker shows a saved date exactly as the server does', function (): void {
    if (! Process::run('node --version')->successful()) {
        $this->markTestSkipped('Node.js is not installed.');
    }

    $view = file_get_contents(resource_path('views/components/ethiopian-datepicker.blade.php'));
    expect(preg_match('~<script>(.*?)</script>~s', $view, $match))->toBe(1);

    // Every day of the years people edit (leap years included), plus older birth dates.
    $days = [];
    foreach ([['1960-01-01', '1964-12-31'], ['2023-01-01', '2030-12-31']] as [$from, $to]) {
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $et = EthiopianCalendar::fromGregorian($day->year, $day->month, $day->day);
            $days[] = [$day->year, $day->month, $day->day, $et['year'], $et['month'], $et['day']];
        }
    }

    $script = $match[1].'
        const picker = ethiopianDatepicker("date", "", "", "", 2019, 1, 1, 2019, 1);
        let wrong = 0;
        for (const [y, m, d, ey, em, ed] of '.json_encode($days).') {
            const et = picker.gcToEt(y, m, d), gc = picker.etToGc(ey, em, ed);
            if (et.year !== ey || et.month !== em || et.day !== ed || gc.year !== y || gc.month !== m || gc.day !== d) wrong++;
        }
        console.log(wrong);';

    $result = Process::input($script)->run('node -');

    expect($result->errorOutput())->toBe('')->and(trim($result->output()))->toBe('0');
});
