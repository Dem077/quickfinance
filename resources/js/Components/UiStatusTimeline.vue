<script setup>
import { formatDate } from '../lib/dateFormat';

defineProps({
    title: { type: String, default: 'Time spent per status' },
    periods: { type: Array, required: true },
});

const days = (count) => `${count} day${count === 1 ? '' : 's'}`;

const result = (period) => {
    if (period.is_late) return { label: 'Late', class: 'ui-badge-danger' };
    if (! period.ended_on) return { label: 'Waiting', class: 'ui-badge-neutral' };
    return period.limit_days === null ? null : { label: 'On time', class: 'ui-badge-success' };
};
</script>

<template>
    <section
        v-if="periods.length"
        class="overflow-hidden rounded-xl border border-slate-200/90 bg-surface dark:border-slate-800"
    >
        <div class="border-b border-slate-100 px-4 py-3.5 dark:border-slate-800 sm:px-5">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ title }}</h2>
            <p class="mt-0.5 text-xs text-slate-500">Working days, excluding weekends and holidays.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium sm:px-5">Status</th>
                        <th scope="col" class="px-4 py-2 font-medium">Started</th>
                        <th scope="col" class="px-4 py-2 font-medium">Ended</th>
                        <th scope="col" class="px-4 py-2 font-medium">Time taken</th>
                        <th scope="col" class="px-4 py-2 font-medium">Limit</th>
                        <th scope="col" class="px-4 py-2 font-medium">Result</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 dark:divide-slate-800 dark:text-slate-300">
                    <tr v-for="period in periods" :key="period.id">
                        <td class="whitespace-nowrap px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100 sm:px-5">{{ period.status_label }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 tabular-nums">{{ formatDate(period.started_on) }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 tabular-nums">{{ formatDate(period.ended_on) || '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 tabular-nums">{{ days(period.days_taken) }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 tabular-nums">{{ period.limit_days === null ? '—' : days(period.limit_days) }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">
                            <span v-if="result(period)" :class="result(period).class">{{ result(period).label }}</span>
                            <template v-else>—</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
