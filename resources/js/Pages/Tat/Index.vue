<script setup>
import AppLayout from '../../Layouts/AppLayout.vue';
import UiDateInput from '../../Components/UiDateInput.vue';
import { router, useForm } from '@inertiajs/vue3';
import { formatDate } from '../../lib/dateFormat';

const props = defineProps({
    limits: { type: Array, required: true },
    holidays: { type: Array, required: true },
});

const limitForm = useForm({
    limits: props.limits.map(({ form, status, days }) => ({ form, status, days })),
});

const groups = Object.entries(Object.groupBy(
    props.limits.map((limit, index) => ({ ...limit, index })),
    (limit) => limit.form_label,
));

const holidayForm = useForm({ date: '', name: '' });

const saveLimits = () => limitForm.put(route('app.tat.update'), { preserveScroll: true });

const addHoliday = () => holidayForm.post(route('app.tat.holidays.store'), {
    preserveScroll: true,
    onSuccess: () => holidayForm.reset(),
});

const removeHoliday = (holiday) => {
    if (! window.confirm(`Remove ${holiday.name} (${formatDate(holiday.date)})?`)) return;
    router.delete(route('app.tat.holidays.destroy', holiday.id), { preserveScroll: true });
};
</script>

<template>
    <AppLayout title="TAT & Holidays">
        <template #header>TAT &amp; Holidays</template>

        <div class="mx-auto grid max-w-5xl items-start gap-5 lg:grid-cols-5">
            <form
                class="rounded-xl border border-slate-200/90 bg-surface p-5 dark:border-slate-800 lg:col-span-3"
                @submit.prevent="saveLimits"
            >
                <h2 class="text-base font-semibold text-slate-900 dark:text-white">Days allowed per status</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Working days, counted from the day after a record enters the status. Leave blank for no limit.
                </p>

                <fieldset v-for="[label, rows] in groups" :key="label" class="mt-5">
                    <legend class="text-sm font-semibold text-slate-900 dark:text-white">{{ label }}</legend>
                    <div class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                        <div v-for="row in rows" :key="row.index" class="py-2.5">
                            <div class="flex items-center justify-between gap-4">
                                <label :for="`limit-${row.index}`" class="text-sm text-slate-700 dark:text-slate-300">
                                    {{ row.status_label }}
                                    <span class="block text-xs text-slate-500">Waiting for: {{ row.waiting_for }}</span>
                                </label>
                                <input
                                    :id="`limit-${row.index}`"
                                    v-model="limitForm.limits[row.index].days"
                                    type="number"
                                    min="1"
                                    max="365"
                                    step="1"
                                    placeholder="Days"
                                    class="ui-input w-24 shrink-0"
                                />
                            </div>
                            <p v-if="limitForm.errors[`limits.${row.index}.days`]" class="mt-1 text-sm text-rose-600">
                                {{ limitForm.errors[`limits.${row.index}.days`] }}
                            </p>
                        </div>
                    </div>
                </fieldset>

                <div class="mt-5 flex justify-end">
                    <button type="submit" class="ui-btn-primary" :disabled="limitForm.processing">
                        {{ limitForm.processing ? 'Saving…' : 'Save limits' }}
                    </button>
                </div>
            </form>

            <section class="rounded-xl border border-slate-200/90 bg-surface p-5 dark:border-slate-800 lg:col-span-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-white">Holidays</h2>
                <p class="mt-1 text-sm text-slate-500">Not counted as working days. Fridays and Saturdays are already off.</p>

                <form class="mt-4 space-y-3" @submit.prevent="addHoliday">
                    <UiDateInput id="holiday-date" v-model="holidayForm.date" label="Date" :error="holidayForm.errors.date" required />
                    <div>
                        <label for="holiday-name" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Name</label>
                        <input id="holiday-name" v-model="holidayForm.name" type="text" maxlength="255" required class="ui-input w-full" />
                        <p v-if="holidayForm.errors.name" class="mt-1 text-sm text-rose-600">{{ holidayForm.errors.name }}</p>
                    </div>
                    <button type="submit" class="ui-btn-secondary" :disabled="holidayForm.processing">Add holiday</button>
                </form>

                <ul v-if="holidays.length" class="mt-5 divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                    <li v-for="holiday in holidays" :key="holiday.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                        <span class="min-w-0 text-slate-700 dark:text-slate-300">
                            <span class="block truncate font-medium">{{ holiday.name }}</span>
                            <span class="text-xs tabular-nums text-slate-500">{{ formatDate(holiday.date) }}</span>
                        </span>
                        <button
                            type="button"
                            class="shrink-0 text-sm text-rose-600 hover:underline"
                            :aria-label="`Remove ${holiday.name}`"
                            @click="removeHoliday(holiday)"
                        >
                            Remove
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-5 text-sm text-slate-500">No holidays added yet.</p>
            </section>
        </div>
    </AppLayout>
</template>
