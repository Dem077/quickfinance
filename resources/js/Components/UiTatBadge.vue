<script setup>
import { computed } from 'vue';
import { formatDate } from '../lib/dateFormat';

const props = defineProps({
    tat: { type: Object, default: null },
});

const label = computed(() => {
    const { days_overdue: late, is_due_today: today, due_on: due } = props.tat;
    if (late > 0) return `Overdue by ${late} day${late === 1 ? '' : 's'}`;
    return today ? 'Due today' : `Due ${formatDate(due)}`;
});

const badgeClass = computed(() => {
    if (props.tat.days_overdue > 0) return 'ui-badge-danger';
    return props.tat.is_due_today ? 'ui-badge-warn' : 'ui-badge-neutral';
});
</script>

<template>
    <span v-if="tat" :class="badgeClass" class="whitespace-nowrap" :title="`Due ${formatDate(tat.due_on)}`">{{ label }}</span>
</template>
