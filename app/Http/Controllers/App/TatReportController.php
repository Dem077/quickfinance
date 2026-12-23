<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AdvanceForm;
use App\Models\PettyCashReimbursment;
use App\Models\PurchaseOrders;
use App\Models\PurchaseRequests;
use App\Models\StatusPeriod;
use App\Support\PinnedTabs;
use App\Support\Tat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TatReportController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('view_any_tat::report');

        $filters = $request->validate([
            'form' => ['nullable', 'string', Rule::in(array_keys(Tat::FORMS))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $form = $filters['form'] ?? '';
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';

        $pinnedTab = $request->user()->pinnedTab(PinnedTabs::TAT_REPORT);
        $tab = PinnedTabs::resolve(
            $request->string('tab')->trim()->toString() ?: null,
            $pinnedTab,
            ['all', 'overdue', 'completed_late'],
        );

        // A period belongs to the date range if the record was in that status on any day of it.
        $baseQuery = fn (): Builder => StatusPeriod::query()
            ->when($form !== '', fn (Builder $query) => $query->where('subject_type', $form))
            ->when($dateFrom !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('ended_at')
                ->orWhere('ended_at', '>=', $dateFrom)))
            ->when($dateTo !== '', fn (Builder $query) => $query->where('started_at', '<', Carbon::parse($dateTo)->addDay()));

        $violations = match ($tab) {
            'overdue' => $baseQuery()->overdue(),
            'completed_late' => $baseQuery()->completedLate(),
            default => $baseQuery()->where(fn (Builder $query) => $query->overdue()->orWhere(fn (Builder $query) => $query->completedLate())),
        };

        $overdueCount = $baseQuery()->overdue()->count();
        $completedLateCount = $baseQuery()->completedLate()->count();

        return Inertia::render('Tat/Report', [
            'summary' => $this->summary($baseQuery, $form),
            'violations' => $violations
                ->with(['subject' => fn (MorphTo $subject) => $subject->morphWith([AdvanceForm::class => ['purchaseOrder']])])
                ->orderByRaw('ended_at IS NOT NULL')
                ->orderByDesc('ended_at')
                ->orderBy('started_at')
                ->orderBy('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (StatusPeriod $period): array => $this->violation($period)),
            'tabs' => [
                ['key' => 'all', 'label' => 'All violations', 'badge' => $overdueCount + $completedLateCount, 'tone' => 'neutral'],
                ['key' => 'overdue', 'label' => 'Overdue now', 'badge' => $overdueCount, 'tone' => 'danger'],
                ['key' => 'completed_late', 'label' => 'Completed late', 'badge' => $completedLateCount, 'tone' => 'warn'],
            ],
            'pinnedTab' => $pinnedTab,
            'filters' => [
                'tab' => $tab,
                'form' => $form,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            'forms' => collect(Tat::FORMS)
                ->map(fn (array $config, string $class): array => ['value' => $class, 'label' => $config['label']])
                ->values(),
        ]);
    }

    /**
     * @param  callable(): Builder  $baseQuery
     * @return list<array{key: string, form_label: string, waiting_for: string, limit_days: int|null, completed: int, completed_late: int, on_time_percent: int|null, average_days: float|null, waiting: int, overdue: int}>
     */
    private function summary(callable $baseQuery, string $form): array
    {
        $totals = $baseQuery()->toBase()
            ->selectRaw('subject_type, status, COUNT(ended_at) AS completed, COUNT(*) - COUNT(ended_at) AS waiting')
            ->selectRaw('COUNT(limit_days) AS measured, SUM(days_taken > limit_days) AS late, AVG(days_taken) AS average_days')
            ->groupBy('subject_type', 'status')
            ->get()
            ->keyBy(fn (object $row): string => "{$row->subject_type}|{$row->status}");

        $overdue = $baseQuery()->overdue()
            ->selectRaw('subject_type, status, COUNT(*) AS total')
            ->groupBy('subject_type', 'status')
            ->get()
            ->mapWithKeys(fn (StatusPeriod $row): array => ["{$row->subject_type}|{$row->status}" => (int) $row->total]);

        $rows = [];

        foreach (Tat::FORMS as $class => $config) {
            if ($form !== '' && $form !== $class) {
                continue;
            }

            foreach ($config['statuses'] as $status => $waitingFor) {
                $total = $totals->get("{$class}|{$status}");
                $measured = (int) $total?->measured;
                $late = (int) $total?->late;

                $rows[] = [
                    'key' => "{$class}|{$status}",
                    'form_label' => $config['label'],
                    'waiting_for' => $waitingFor,
                    'limit_days' => Tat::limit($class, $status),
                    'completed' => (int) $total?->completed,
                    'completed_late' => $late,
                    'on_time_percent' => $measured ? (int) floor(($measured - $late) / $measured * 100) : null,
                    'average_days' => $total?->average_days === null ? null : round((float) $total->average_days, 1),
                    'waiting' => (int) $total?->waiting,
                    'overdue' => $overdue["{$class}|{$status}"] ?? 0,
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array{id: int, number: string, url: string|null, form_label: string, waiting_for: string, started_on: string, due_on: string, ended_on: string|null, days_taken: int, limit_days: int, days_late: int}
     */
    private function violation(StatusPeriod $period): array
    {
        $subject = $period->subject;
        $config = Tat::FORMS[$period->subject_type];

        [$number, $url] = match (true) {
            $subject instanceof PurchaseRequests => [$subject->pr_no, route('app.purchase-requests.show', $subject)],
            $subject instanceof PurchaseOrders => [$subject->displayNumber(), route('app.purchase-orders.show', $subject)],
            $subject instanceof PettyCashReimbursment => [$subject->form_no, route('app.petty-cash.show', $subject)],
            $subject instanceof AdvanceForm => [
                $subject->request_number,
                $subject->purchaseOrder ? route('app.purchase-orders.show', $subject->purchaseOrder) : null,
            ],
            default => [null, null],
        };

        return [
            'id' => $period->id,
            'number' => $number ?: '—',
            'url' => $url,
            'form_label' => $config['label'],
            'waiting_for' => $config['statuses'][$period->status] ?? '—',
            'started_on' => $period->started_at->toDateString(),
            'due_on' => Tat::dueDate($period->started_at, $period->limit())->toDateString(),
            'ended_on' => $period->ended_at?->toDateString(),
            'days_taken' => $period->daysTaken(),
            'limit_days' => $period->limit(),
            'days_late' => $period->daysTaken() - $period->limit(),
        ];
    }
}
