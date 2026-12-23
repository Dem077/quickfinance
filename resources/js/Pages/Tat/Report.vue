<script setup>
import AppLayout from '../../Layouts/AppLayout.vue';
import UiDateRangePicker from '../../Components/UiDateRangePicker.vue';
import UiIndexTabs from '../../Components/UiIndexTabs.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { formatDate } from '../../lib/dateFormat';

const props = defineProps({
    summary: { type: Array, required: true },
    violations: { type: Object, required: true },
    tabs: { type: Array, required: true },
    pinnedTab: { type: String, default: null },
    filters: { type: Object, required: true },
    forms: { type: Array, required: true },
});

const form = ref(props.filters.form);
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const hasFilters = computed(() => Boolean(form.value || dateFrom.value || dateTo.value));

const applyFilters = (tab = props.filters.tab) => router.get(route('app.tat-report.index'), {
    tab,
    form: form.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
}, { preserveState: true, replace: true, preserveScroll: true });

watch([form, dateFrom, dateTo], () => applyFilters());

const clearFilters = () => {
    form.value = '';
    dateFrom.value = '';
    dateTo.value = '';
};

const days = (count) => `${count} day${count === 1 ? '' : 's'}`;
</script>

<template>
    <AppLayout title="TAT Report" description="Records that took longer than the days allowed, and how each step is performing.">
        <template #header>TAT Report</template>

        <div class="space-y-5">
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-56">
                    <label for="tat-report-form" class="ui-label">Form</label>
                    <select id="tat-report-form" v-model="form" class="ui-select">
                        <option value="">All forms</option>
                        <option v-for="option in forms" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </div>
                <div class="w-full sm:w-72">
                    <UiDateRangePicker id="tat-report-dates" v-model:from="dateFrom" v-model:to="dateTo" label="Waiting between" />
                </div>
                <button v-if="hasFilters" type="button" class="ui-btn-ghost" @click="clearFilters">Clear filters</button>
            </div>

            <section class="ui-card overflow-hidden">
                <div class="px-4 py-3.5">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white">Performance by step</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Working days, excluding weekends and holidays.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                        <thead class="bg-surface-muted/60 text-left text-xs font-semibold text-slate-500 dark:bg-slate-900/40">
                            <tr>
                                <th scope="col" class="px-4 py-3">Form</th>
                                <th scope="col" class="px-4 py-3">Waiting for</th>
                                <th scope="col" class="px-4 py-3 text-right">Limit</th>
                                <th scope="col" class="px-4 py-3 text-right">Waiting now</th>
                                <th scope="col" class="px-4 py-3 text-right">Overdue now</th>
                                <th scope="col" class="px-4 py-3 text-right">Completed</th>
                                <th scope="col" class="px-4 py-3 text-right">Completed late</th>
                                <th scope="col" class="px-4 py-3 text-right">On time</th>
                                <th scope="col" class="px-4 py-3 text-right">Average time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 tabular-nums text-slate-600 dark:divide-slate-800 dark:text-slate-300">
                            <tr v-for="row in summary" :key="row.key">
                                <td class="whitespace-nowrap px-4 py-2.5">{{ row.form_label }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium text-slate-900 dark:text-white">{{ row.waiting_for }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ row.limit_days === null ? 'No limit' : days(row.limit_days) }}</td>
                                <td class="px-4 py-2.5 text-right">{{ row.waiting }}</td>
                                <td class="px-4 py-2.5 text-right" :class="row.overdue ? 'font-semibold text-red-700 dark:text-red-300' : ''">{{ row.overdue }}</td>
                                <td class="px-4 py-2.5 text-right">{{ row.completed }}</td>
                                <td class="px-4 py-2.5 text-right" :class="row.completed_late ? 'font-semibold text-red-700 dark:text-red-300' : ''">{{ row.completed_late }}</td>
                                <td class="px-4 py-2.5 text-right">{{ row.on_time_percent === null ? '—' : `${row.on_time_percent}%` }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ row.average_days === null ? '—' : days(row.average_days) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <UiIndexTabs
                :tabs="tabs"
                :model-value="filters.tab"
                :pinned="pinnedTab"
                page="tat_report"
                aria-label="TAT violations"
                @select="applyFilters"
            />

            <div v-if="violations.data.length" class="ui-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                        <thead class="bg-surface-muted/60 text-left text-xs font-semibold text-slate-500 dark:bg-slate-900/40">
                            <tr>
                                <th scope="col" class="px-4 py-3">Record</th>
                                <th scope="col" class="px-4 py-3">Waiting for</th>
                                <th scope="col" class="px-4 py-3">Started</th>
                                <th scope="col" class="px-4 py-3">Due</th>
                                <th scope="col" class="px-4 py-3">Ended</th>
                                <th scope="col" class="px-4 py-3">Time taken</th>
                                <th scope="col" class="px-4 py-3">Late by</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 tabular-nums text-slate-600 dark:divide-slate-800 dark:text-slate-300">
                            <tr v-for="row in violations.data" :key="row.id">
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <Link v-if="row.url" :href="row.url" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ row.number }}</Link>
                                    <span v-else class="font-medium text-slate-900 dark:text-white">{{ row.number }}</span>
                                    <span class="block text-xs text-slate-500">{{ row.form_label }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2.5">{{ row.waiting_for }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">{{ formatDate(row.started_on) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium text-red-700 dark:text-red-300">{{ formatDate(row.due_on) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">{{ formatDate(row.ended_on) || 'Still waiting' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">{{ row.days_taken }} of {{ days(row.limit_days) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <span :class="row.ended_on ? 'ui-badge-warn' : 'ui-badge-overdue'">{{ days(row.days_late) }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div v-else class="ui-card px-6 py-12 text-center">
                <p class="text-base font-semibold text-slate-900 dark:text-white">No violations</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    {{ hasFilters ? 'Nothing went over its limit for these filters.' : 'Nothing has gone over its limit. Steps without a limit are never late.' }}
                </p>
            </div>

            <div v-if="violations.prev_page_url || violations.next_page_url" class="flex items-center justify-between gap-3">
                <Link v-if="violations.prev_page_url" :href="violations.prev_page_url" class="ui-btn-secondary" preserve-scroll>Previous</Link>
                <span v-else />
                <span class="text-sm text-slate-500">{{ violations.from }}–{{ violations.to }} of {{ violations.total }}</span>
                <Link v-if="violations.next_page_url" :href="violations.next_page_url" class="ui-btn-secondary" preserve-scroll>Next</Link>
                <span v-else />
            </div>
        </div>
    </AppLayout>
</template>
