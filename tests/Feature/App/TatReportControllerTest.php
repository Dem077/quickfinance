<?php

use App\Models\Holiday;
use App\Models\PurchaseOrders;
use App\Models\PurchaseRequests;
use App\Models\StatusPeriod;
use App\Models\TatLimit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Once;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;

// The suite runs on the developer database, so roll back instead of refreshing.
uses(DatabaseTransactions::class);

function tatReportViewer(): User
{
    Permission::findOrCreate('view_any_tat::report', 'web');

    return User::factory()->create(['is_active' => true])->givePermissionTo('view_any_tat::report');
}

function reportPeriod(string $startedAt, ?string $endedAt = null, ?int $daysTaken = null, string $form = PurchaseRequests::class): StatusPeriod
{
    return StatusPeriod::query()->forceCreate([
        'subject_type' => $form, 'subject_id' => 0, 'status' => 'submitted',
        'started_at' => $startedAt, 'ended_at' => $endedAt,
        'limit_days' => $endedAt ? 2 : null, 'days_taken' => $daysTaken,
    ]);
}

beforeEach(function () {
    Holiday::query()->delete();
    TatLimit::query()->delete();
    StatusPeriod::query()->delete();
    Once::flush();
    TatLimit::query()->create(['form' => PurchaseRequests::class, 'status' => 'submitted', 'days' => 2]);
    // Sunday, straight after a Friday and Saturday off.
    $this->travelTo('2027-01-10 09:00');
});

it('returns 403 without the permission', function () {
    $this->actingAs(User::factory()->create(['is_active' => true]))
        ->get(route('app.tat-report.index'))
        ->assertForbidden();
});

it('counts a waiting record as overdue exactly when its working days pass the limit', function () {
    Holiday::query()->create(['date' => '2027-01-06', 'name' => 'Holiday']);

    foreach (range(1, 10) as $day) {
        reportPeriod(sprintf('2027-01-%02d 23:30', $day));
    }

    expect(StatusPeriod::query()->overdue()->pluck('id')->all())
        ->toBe(StatusPeriod::query()->get()->filter->isLate()->pluck('id')->values()->all())
        ->toHaveCount(4);
});

it('has no overdue records when no limits are set', function () {
    TatLimit::query()->delete();
    reportPeriod('2026-12-01 10:00');

    expect(StatusPeriod::query()->overdue()->count())->toBe(0);
});

it('lists violations and summarises each status', function () {
    $overdue = reportPeriod('2027-01-03 10:00');
    reportPeriod('2027-01-07 10:00');
    $late = reportPeriod('2027-01-03 10:00', '2027-01-07 10:00', 4);
    reportPeriod('2027-01-03 10:00', '2027-01-05 10:00', 2);
    reportPeriod('2026-12-01 10:00', form: PurchaseOrders::class);
    $viewer = tatReportViewer();

    $this->actingAs($viewer)->get(route('app.tat-report.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Tat/Report')
        ->has('summary', 10)
        ->where('summary.0.waiting_for', 'Department HOD approval')
        ->where('summary.0.completed', 2)
        ->where('summary.0.completed_late', 1)
        ->where('summary.0.on_time_percent', 50)
        ->where('summary.0.average_days', 3)
        ->where('summary.0.waiting', 2)
        ->where('summary.0.overdue', 1)
        ->has('violations.data', 2)
        ->where('violations.data.0.id', $overdue->id)
        ->where('violations.data.0.waiting_for', 'Department HOD approval')
        ->where('violations.data.0.due_on', '2027-01-05')
        ->where('violations.data.0.days_late', 3)
        ->where('violations.data.1.id', $late->id)
        ->where('violations.data.1.days_late', 2));

    $this->actingAs($viewer)->get(route('app.tat-report.index', ['tab' => 'completed_late']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('violations.data', 1)->where('violations.data.0.id', $late->id));
});

it('filters by form and by the dates a record was in the status', function () {
    $december = reportPeriod('2026-12-20 10:00', '2026-12-31 15:00', 9);
    reportPeriod('2027-01-03 10:00', '2027-01-07 10:00', 4);
    $viewer = tatReportViewer();
    $ids = fn (array $filters): array => collect($this->actingAs($viewer)->get(route('app.tat-report.index', $filters))
        ->assertOk()->inertiaProps('violations.data'))->pluck('id')->all();

    expect($ids(['date_from' => '2026-12-31', 'date_to' => '2027-01-02']))->toBe([$december->id])
        ->and($ids(['date_to' => '2026-12-19']))->toBe([])
        ->and($ids(['form' => PurchaseOrders::class]))->toBe([]);
});
