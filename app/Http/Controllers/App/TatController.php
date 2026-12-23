<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\TatLimit;
use App\Support\Tat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TatController extends Controller
{
    private const PERMISSION = 'update_tat::setting';

    public function index(): Response
    {
        $this->authorize(self::PERMISSION);

        $limits = [];

        foreach (Tat::FORMS as $form => $config) {
            foreach ($config['statuses'] as $status => $waitingFor) {
                $limits[] = [
                    'form' => $form,
                    'form_label' => $config['label'],
                    'status' => $status,
                    'status_label' => Tat::statusLabel($form, $status),
                    'waiting_for' => $waitingFor,
                    'days' => Tat::limit($form, $status),
                ];
            }
        }

        return Inertia::render('Tat/Index', [
            'limits' => $limits,
            'holidays' => Holiday::query()->orderBy('date')->get(['id', 'date', 'name']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize(self::PERMISSION);

        $limits = $request->validate([
            'limits' => ['required', 'array'],
            'limits.*.form' => ['required', 'string', Rule::in(array_keys(Tat::FORMS))],
            'limits.*.status' => ['required', 'string'],
            'limits.*.days' => ['nullable', 'integer', 'between:1,365'],
        ], [], ['limits.*.days' => 'number of days'])['limits'];

        foreach ($limits as $index => $limit) {
            if (! Tat::isTimed($limit['form'], $limit['status'])) {
                throw ValidationException::withMessages(["limits.{$index}.status" => 'This status cannot have a time limit.']);
            }
        }

        DB::transaction(function () use ($limits): void {
            foreach ($limits as $limit) {
                $key = ['form' => $limit['form'], 'status' => $limit['status']];

                if (isset($limit['days'])) {
                    TatLimit::query()->updateOrCreate($key, ['days' => $limit['days']]);
                } else {
                    TatLimit::query()->where($key)->delete();
                }
            }
        });

        return back()->with('success', 'Time limits saved.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->authorize(self::PERMISSION);

        Holiday::query()->create($request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'date')],
            'name' => ['required', 'string', 'max:255'],
        ], ['date.unique' => 'This date is already a holiday.']));

        return back()->with('success', 'Holiday added.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $this->authorize(self::PERMISSION);

        $holiday->delete();

        return back()->with('success', 'Holiday removed.');
    }
}
