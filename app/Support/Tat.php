<?php

namespace App\Support;

use App\Models\AdvanceForm;
use App\Models\Holiday;
use App\Models\PettyCashReimbursment;
use App\Models\PurchaseOrders;
use App\Models\PurchaseRequests;
use App\Models\TatLimit;
use Carbon\CarbonInterface;

class Tat
{
    /**
     * Statuses that wait for someone to act, and what they wait for. Other statuses are never timed.
     *
     * @var array<class-string, array{label: string, statuses: array<string, string>}>
     */
    public const FORMS = [
        PurchaseRequests::class => [
            'label' => 'Purchase requests',
            'statuses' => [
                'submitted' => 'Department HOD approval',
                'hod_approved' => 'Finance approval',
                'approved' => 'MD / DMD approval',
                'md_dmd_approved' => 'Procurement of all items',
            ],
        ],
        PurchaseOrders::class => [
            'label' => 'Purchase orders',
            'statuses' => [
                'submitted' => 'Closing',
                'reimbursement_pending' => 'Reimbursement',
            ],
        ],
        PettyCashReimbursment::class => [
            'label' => 'Petty cash',
            'statuses' => [
                'submited' => 'Department HOD approval',
                'dep_approved' => 'Finance approval',
            ],
        ],
        AdvanceForm::class => [
            'label' => 'Advance forms',
            'statuses' => [
                'submitted' => 'Department HOD approval',
                'hod_approved' => 'MD / DMD approval',
            ],
        ],
    ];

    public static function isTimed(string $form, ?string $status): bool
    {
        return isset(self::FORMS[$form]['statuses'][$status]);
    }

    public static function statusLabel(string $form, string $status): string
    {
        $enum = (new $form)->getCasts()['status'];

        return $enum::tryFrom($status)?->getLabel() ?? $status;
    }

    public static function limit(string $form, string $status): ?int
    {
        $limits = once(fn (): array => TatLimit::query()
            ->get()
            ->mapWithKeys(fn (TatLimit $limit): array => ["{$limit->form}|{$limit->status}" => $limit->days])
            ->all());

        return $limits["{$form}|{$status}"] ?? null;
    }

    public static function dueDate(CarbonInterface $start, int $days): CarbonInterface
    {
        $date = $start->toImmutable()->startOfDay();

        while ($days > 0) {
            $date = $date->addDay();
            $days -= self::isWorkingDay($date) ? 1 : 0;
        }

        return $date;
    }

    /**
     * Walks back from today to the day that makes one working day more than the limit.
     */
    public static function overdueIfStartedBefore(int $days): CarbonInterface
    {
        $date = today()->toImmutable();
        $remaining = $days + (self::isWorkingDay($date) ? 0 : 1);

        while ($remaining > 0) {
            $date = $date->subDay();
            $remaining -= self::isWorkingDay($date) ? 1 : 0;
        }

        return $date;
    }

    /**
     * Working days after the start date, up to and including the end date.
     */
    public static function workingDaysBetween(CarbonInterface $start, CarbonInterface $end): int
    {
        $date = $start->toImmutable()->startOfDay()->addDay();
        $days = 0;

        while ($date <= $end) {
            $days += self::isWorkingDay($date) ? 1 : 0;
            $date = $date->addDay();
        }

        return $days;
    }

    private static function isWorkingDay(CarbonInterface $date): bool
    {
        $holidays = once(fn (): array => Holiday::query()->toBase()->pluck('id', 'date')->all());

        return ! $date->isFriday() && ! $date->isSaturday() && ! isset($holidays[$date->toDateString()]);
    }
}
