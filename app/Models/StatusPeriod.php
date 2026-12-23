<?php

namespace App\Models;

use App\Support\Tat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StatusPeriod extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'status',
        'started_at',
        'ended_at',
        'limit_days',
        'days_taken',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'limit_days' => 'integer',
        'days_taken' => 'integer',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Still waiting and past the current limit: the query form of isLate().
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereNull('ended_at')->where(function (Builder $query): void {
            $query->whereRaw('1 = 0');

            foreach (Tat::FORMS as $form => $config) {
                foreach (array_keys($config['statuses']) as $status) {
                    if (($limit = Tat::limit($form, $status)) !== null) {
                        $query->orWhere(fn (Builder $query) => $query
                            ->where('subject_type', $form)
                            ->where('status', $status)
                            ->where('started_at', '<', Tat::overdueIfStartedBefore($limit)));
                    }
                }
            }
        });
    }

    public function scopeCompletedLate(Builder $query): Builder
    {
        return $query->whereNotNull('ended_at')->whereColumn('days_taken', '>', 'limit_days');
    }

    /**
     * Finished periods keep the limit they ended with; waiting ones follow the current setting.
     */
    public function limit(): ?int
    {
        return $this->ended_at ? $this->limit_days : Tat::limit($this->subject_type, $this->status);
    }

    public function daysTaken(): int
    {
        return $this->ended_at ? $this->days_taken : Tat::workingDaysBetween($this->started_at, now());
    }

    public function isLate(): bool
    {
        return $this->limit() !== null && $this->daysTaken() > $this->limit();
    }

    public function finish(): void
    {
        $this->update([
            'limit_days' => $this->limit(),
            'days_taken' => $this->daysTaken(),
            'ended_at' => now(),
        ]);
    }
}
