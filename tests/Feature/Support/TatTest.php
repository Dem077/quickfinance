<?php

use App\Models\Holiday;
use App\Support\Tat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Once;

// The suite runs on the developer database, so roll back instead of refreshing.
uses(DatabaseTransactions::class);

beforeEach(function () {
    Holiday::query()->delete();
    Once::flush();
});

it('finds the due date and counts back to the same number of days', function (string $start, int $days, string $due) {
    // Tuesday
    Holiday::query()->create(['date' => '2027-01-12', 'name' => 'Holiday']);

    $dueDate = Tat::dueDate(Carbon::parse($start), $days);

    expect($dueDate->toDateString())->toBe($due)
        ->and(Tat::workingDaysBetween(Carbon::parse($start), $dueDate))->toBe($days);
})->with([
    'within the week' => ['2027-01-03 16:00', 2, '2027-01-05'],
    'over the Friday and Saturday weekend' => ['2027-01-06 16:00', 2, '2027-01-10'],
    'over a holiday' => ['2027-01-11 09:00', 1, '2027-01-13'],
    'starting on a day off' => ['2027-01-08 09:00', 1, '2027-01-10'],
]);

it('counts no days on the day a status starts', function () {
    expect(Tat::workingDaysBetween(Carbon::parse('2027-01-03 08:00'), Carbon::parse('2027-01-03 23:00')))->toBe(0);
});
