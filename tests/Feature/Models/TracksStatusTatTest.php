<?php

use App\Actions\PurchaseOrders\CreatePurchaseOrder;
use App\Actions\PurchaseOrders\DeletePurchaseOrder;
use App\Actions\PurchaseRequests\ApprovePurchaseRequestByHod;
use App\Actions\PurchaseRequests\ClosePurchaseRequest;
use App\Actions\PurchaseRequests\SendPurchaseRequestBackToDraft;
use App\Enums\AdvanceFormStatus;
use App\Enums\PettyCashStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequestsStatus;
use App\Models\AdvanceForm;
use App\Models\Departments;
use App\Models\Holiday;
use App\Models\Item;
use App\Models\PettyCashReimbursment;
use App\Models\PurchaseOrders;
use App\Models\PurchaseRequests;
use App\Models\SubBudgetAccounts;
use App\Models\TatLimit;
use App\Models\User;
use App\Models\Vendors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Once;

// The suite runs on the developer database, so roll back instead of refreshing.
uses(DatabaseTransactions::class);

function tatPurchaseRequest(): PurchaseRequests
{
    $hod = User::factory()->create();
    $department = Departments::factory()->create(['hod' => $hod->id]);

    return PurchaseRequests::query()->create([
        'pr_no' => 'PR/TEST/'.fake()->unique()->numerify('######'),
        'date' => '2027-01-03',
        'purpose' => 'TAT test',
        'user_id' => User::factory()->create(['department_id' => $department->id])->id,
        'status' => PurchaseRequestsStatus::Draft,
    ]);
}

beforeEach(function () {
    Holiday::query()->delete();
    TatLimit::query()->delete();
    Once::flush();
});

it('starts a purchase request clock on submission and restarts it on each approval', function () {
    Mail::fake();
    TatLimit::query()->create(['form' => PurchaseRequests::class, 'status' => 'submitted', 'days' => 2]);
    TatLimit::query()->create(['form' => PurchaseRequests::class, 'status' => 'hod_approved', 'days' => 3]);

    $this->travelTo('2027-01-03 10:00');
    $pr = tatPurchaseRequest();
    expect($pr->tatSummary())->toBeNull()->and($pr->statusTimeline())->toBe([]);

    $pr->update(['status' => PurchaseRequestsStatus::Submitted]);
    expect($pr->tatSummary())->toBe(['due_on' => '2027-01-05', 'is_due_today' => false, 'days_overdue' => 0]);

    $this->travelTo('2027-01-05 10:00');
    expect($pr->tatSummary())->toBe(['due_on' => '2027-01-05', 'is_due_today' => true, 'days_overdue' => 0]);

    $this->travelTo('2027-01-06 10:00');
    expect($pr->tatSummary()['days_overdue'])->toBe(1);

    $pr = ApprovePurchaseRequestByHod::run($pr, $pr->user->department->hod);

    expect($pr->tatSummary()['due_on'])->toBe('2027-01-11')
        ->and($pr->statusTimeline())->toHaveCount(2)
        ->and($pr->statusTimeline()[0])->toMatchArray([
            'status_label' => 'Submitted',
            'started_on' => '2027-01-03',
            'ended_on' => '2027-01-06',
            'days_taken' => 3,
            'limit_days' => 2,
            'is_late' => true,
        ]);
});

it('stops the clock on send-back and starts a new period on resubmission', function () {
    Mail::fake();
    $pr = tatPurchaseRequest();
    $pr->update(['status' => PurchaseRequestsStatus::Submitted]);

    $pr = SendPurchaseRequestBackToDraft::run($pr, 'Fix it');
    expect($pr->currentStatusPeriod)->toBeNull();

    $pr->update(['status' => PurchaseRequestsStatus::Submitted]);
    expect($pr->currentStatusPeriod)->not->toBeNull()->and($pr->statusPeriods)->toHaveCount(2);

    $pr->update(['status' => PurchaseRequestsStatus::Canceled]);
    expect($pr->currentStatusPeriod)->toBeNull();
});

it('applies a changed limit to waiting periods but not finished ones', function () {
    Mail::fake();
    $limit = TatLimit::query()->create(['form' => PurchaseRequests::class, 'status' => 'submitted', 'days' => 2]);
    $finished = tatPurchaseRequest();
    $finished->update(['status' => PurchaseRequestsStatus::Submitted]);
    $finished->update(['status' => PurchaseRequestsStatus::Canceled]);
    $waiting = tatPurchaseRequest();
    $waiting->update(['status' => PurchaseRequestsStatus::Submitted]);

    $limit->update(['days' => 9]);
    Once::flush();

    expect($finished->statusTimeline()[0]['limit_days'])->toBe(2)
        ->and($waiting->statusTimeline()[0]['limit_days'])->toBe(9);
});

it('times purchase orders, petty cash and advance forms', function (Closure $makeRecord, BackedEnum $timed, BackedEnum $final) {
    Mail::fake();
    $record = $makeRecord();
    expect($record->currentStatusPeriod)->toBeNull();

    $record->update(['status' => $timed]);
    expect($record->currentStatusPeriod->status)->toBe($timed->value);

    $record->update(['status' => $final]);
    expect($record->currentStatusPeriod)->toBeNull()->and($record->statusPeriods)->toHaveCount(1);
})->with([
    'purchase order' => [
        fn () => PurchaseOrders::query()->create([
            'po_no' => 'PO/TEST/1', 'date' => '2027-01-03', 'pr_id' => tatPurchaseRequest()->id,
            'vendor_id' => Vendors::factory()->create()->id, 'payment_method' => 'petty_cash', 'status' => PurchaseOrderStatus::Draft,
        ]),
        PurchaseOrderStatus::WaitingReimbursement,
        PurchaseOrderStatus::Reimbursed,
    ],
    'petty cash' => [
        fn () => PettyCashReimbursment::query()->create([
            'date' => '2027-01-03', 'form_no' => 'PTC/TEST/1', 'user_id' => User::factory()->create()->id, 'status' => PettyCashStatus::Draft,
        ]),
        PettyCashStatus::Submitted,
        PettyCashStatus::Rembursed,
    ],
    'advance form' => [
        fn () => AdvanceForm::query()->create([
            'qoation_no' => 'Q1', 'expected_delivery' => '5', 'request_number' => 'ADV/TEST/1', 'advance_percentage' => 10,
            'advance_amount' => 10, 'balance_amount' => 90, 'generated_by' => User::factory()->create()->id,
            'vendors_id' => Vendors::factory()->create()->id, 'status' => AdvanceFormStatus::Draft,
        ]),
        AdvanceFormStatus::HOD_Approved,
        AdvanceFormStatus::DMD_MD_Approved,
    ],
]);

it('stops the MD / DMD approved clock only while every item is on a procure record', function () {
    Mail::fake();
    $this->travelTo('2027-01-03 10:00');
    $budgetAccountId = SubBudgetAccounts::factory()->create()->id;
    $items = Item::factory()->count(2)->create();
    [$pr, $otherPr] = collect([$items, $items->take(1)])->map(function ($prItems) use ($budgetAccountId) {
        $pr = tatPurchaseRequest();
        $prItems->each(fn (Item $item) => $pr->purchaseRequestDetails()->create([
            'item_id' => $item->id, 'unit' => 'PCS', 'amount' => 1, 'est_cost' => 10, 'budget_account_id' => $budgetAccountId,
        ]));
        $pr->update(['status' => PurchaseRequestsStatus::MD_DMD_Approved]);

        return $pr;
    });
    $procure = fn (Item $item) => CreatePurchaseOrder::run([
        'vendor_id' => Vendors::factory()->create()->id, 'po_no' => 'PO/TEST/'.$item->id, 'date' => '2027-01-05',
        'pr_id' => $pr->id, 'payment_method' => 'purchase_order',
        'details' => [[
            'itemcode' => $item->item_code, 'unit_measure' => 'PCS', 'qty' => 1, 'unit_price' => 10,
            'tax_amount' => 0, 'amount' => 10, 'budget_account_id' => $budgetAccountId,
        ]],
    ]);
    $isWaiting = fn (PurchaseRequests $request): bool => $request->fresh()->currentStatusPeriod !== null;

    $this->travelTo('2027-01-04 10:00');
    $firstOrder = $procure($items[0]);
    expect($isWaiting($pr))->toBeTrue();

    $this->travelTo('2027-01-05 10:00');
    $secondOrder = $procure($items[1]);
    expect($isWaiting($pr))->toBeFalse()
        ->and($pr->fresh()->statusTimeline()[0])->toMatchArray(['ended_on' => '2027-01-05', 'days_taken' => 2]);

    $secondOrder->purchaseOrderDetails->first()->delete();
    expect($isWaiting($pr))->toBeTrue()
        ->and($pr->fresh()->statusPeriods)->toHaveCount(1)
        ->and($pr->fresh()->currentStatusPeriod->started_at->toDateString())->toBe('2027-01-03');

    $firstOrder->update(['pr_id' => $otherPr->id]);
    expect($isWaiting($otherPr))->toBeFalse();

    DeletePurchaseOrder::run($firstOrder);
    expect($isWaiting($otherPr))->toBeTrue();
});

it('stops the running clock when a purchase request is closed manually', function () {
    Mail::fake();
    $this->travelTo('2027-01-03 10:00');
    $pr = tatPurchaseRequest();
    $pr->update(['status' => PurchaseRequestsStatus::MD_DMD_Approved]);

    $this->travelTo('2027-01-05 10:00');
    $pr = ClosePurchaseRequest::run($pr, User::factory()->create()->id);

    expect($pr->currentStatusPeriod)->toBeNull()
        ->and($pr->statusTimeline())->toHaveCount(1)
        ->and($pr->statusTimeline()[0])->toMatchArray(['ended_on' => '2027-01-05', 'days_taken' => 2]);
});

it('removes the periods with the record', function () {
    Mail::fake();
    $pr = tatPurchaseRequest();
    $pr->update(['status' => PurchaseRequestsStatus::Submitted]);
    $periods = $pr->statusPeriods();

    $pr->delete();

    expect($periods->count())->toBe(0);
});
