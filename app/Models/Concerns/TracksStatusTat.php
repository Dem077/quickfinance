<?php

namespace App\Models\Concerns;

use App\Models\StatusPeriod;
use App\Support\Tat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

trait TracksStatusTat
{
    public static function bootTracksStatusTat(): void
    {
        static::created(fn (Model $model) => $model->startStatusPeriod());

        static::updated(function (Model $model): void {
            if ($model->wasChanged('status')) {
                $model->statusPeriods()->whereNull('ended_at')->get()->each->finish();
                $model->startStatusPeriod();
            }
        });

        static::deleted(fn (Model $model) => $model->statusPeriods()->delete());
    }

    public function statusPeriods(): MorphMany
    {
        return $this->morphMany(StatusPeriod::class, 'subject')->orderBy('id');
    }

    public function currentStatusPeriod(): MorphOne
    {
        return $this->morphOne(StatusPeriod::class, 'subject')->whereNull('ended_at');
    }

    /**
     * @return array{due_on: string, is_due_today: bool, days_overdue: int}|null
     */
    public function tatSummary(): ?array
    {
        $period = $this->currentStatusPeriod;
        $limit = $period?->limit();

        if ($limit === null) {
            return null;
        }

        $due = Tat::dueDate($period->started_at, $limit);

        return [
            'due_on' => $due->toDateString(),
            'is_due_today' => $due->isToday(),
            'days_overdue' => max(0, $period->daysTaken() - $limit),
        ];
    }

    /**
     * @return list<array{id: int, status_label: string, started_on: string, ended_on: string|null, days_taken: int, limit_days: int|null, is_late: bool}>
     */
    public function statusTimeline(): array
    {
        return $this->statusPeriods->map(fn (StatusPeriod $period): array => [
            'id' => $period->id,
            'status_label' => Tat::statusLabel(static::class, $period->status),
            'started_on' => $period->started_at->toDateString(),
            'ended_on' => $period->ended_at?->toDateString(),
            'days_taken' => $period->daysTaken(),
            'limit_days' => $period->limit(),
            'is_late' => $period->isLate(),
        ])->all();
    }

    protected function startStatusPeriod(): void
    {
        $this->unsetRelation('currentStatusPeriod')->unsetRelation('statusPeriods');

        if (Tat::isTimed(static::class, $this->status?->value)) {
            $this->statusPeriods()->create(['status' => $this->status->value, 'started_at' => now()]);
        }
    }
}
