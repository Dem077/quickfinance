<?php

use App\Models\Holiday;
use App\Models\PurchaseRequests;
use App\Models\TatLimit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;

// The suite runs on the developer database, so roll back instead of refreshing.
uses(DatabaseTransactions::class);

function tatAdmin(): User
{
    Permission::findOrCreate('update_tat::setting', 'web');

    return User::factory()->create(['is_active' => true])->givePermissionTo('update_tat::setting');
}

beforeEach(function () {
    Holiday::query()->delete();
    TatLimit::query()->delete();
});

it('returns 403 without the permission', function (string $method, string $route) {
    $holiday = Holiday::query()->create(['date' => '2027-05-01', 'name' => 'Labour Day']);

    $this->actingAs(User::factory()->create(['is_active' => true]))
        ->{$method}(route($route, $route === 'app.tat.holidays.destroy' ? $holiday : []))
        ->assertForbidden();
})->with([
    ['get', 'app.tat.index'],
    ['put', 'app.tat.update'],
    ['post', 'app.tat.holidays.store'],
    ['delete', 'app.tat.holidays.destroy'],
]);

it('lists every timed status', function () {
    $this->actingAs(tatAdmin())->get(route('app.tat.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Tat/Index')->has('limits', 10));
});

it('saves limits and clears blank ones', function () {
    TatLimit::query()->create(['form' => PurchaseRequests::class, 'status' => 'approved', 'days' => 5]);

    $this->actingAs(tatAdmin())->put(route('app.tat.update'), ['limits' => [
        ['form' => PurchaseRequests::class, 'status' => 'submitted', 'days' => 2],
        ['form' => PurchaseRequests::class, 'status' => 'approved', 'days' => ''],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect(TatLimit::query()->pluck('days', 'status')->all())->toBe(['submitted' => 2]);
});

it('rejects invalid limits', function (array $limit, string $field) {
    $this->actingAs(tatAdmin())
        ->put(route('app.tat.update'), ['limits' => [[...['form' => PurchaseRequests::class, 'status' => 'submitted', 'days' => 2], ...$limit]]])
        ->assertSessionHasErrors("limits.0.{$field}");

    expect(TatLimit::query()->count())->toBe(0);
})->with([
    'zero days' => [['days' => 0], 'days'],
    'over a year' => [['days' => 366], 'days'],
    'part of a day' => [['days' => 1.5], 'days'],
    'draft status' => [['status' => 'draft'], 'status'],
    'unknown form' => [['form' => User::class], 'form'],
]);

it('adds a holiday once and removes it', function () {
    $admin = tatAdmin();
    $holiday = ['date' => '2027-05-01', 'name' => 'Labour Day'];

    $this->actingAs($admin)->post(route('app.tat.holidays.store'), $holiday)->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('app.tat.holidays.store'), $holiday)
        ->assertSessionHasErrors(['date' => 'This date is already a holiday.']);
    expect(Holiday::query()->count())->toBe(1);

    $this->actingAs($admin)->delete(route('app.tat.holidays.destroy', Holiday::query()->sole()))->assertRedirect();
    expect(Holiday::query()->count())->toBe(0);
});
