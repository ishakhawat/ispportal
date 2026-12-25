<script setup lang="ts">
import { computed, ref } from 'vue';
import DateField from '@/components/DateField.vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import type { Technician } from '@/types';

/** Who goes, when, and what they should know. Used for a new technician job and to change one. */
const props = defineProps<{
    technicians: Technician[];
    errors: Record<string, string>;
    technician?: string;
    dueOn?: string | null;
    note?: string | null;
}>();

// A select box cannot hold an empty value.
const NOBODY = 'nobody';
const technician = ref(props.technician || NOBODY);
const due = ref(props.dueOn ?? '');

function workload(busy: Technician['busy']) {
    const jobs = due.value
        ? (busy[due.value] ?? 0)
        : Object.values(busy).reduce((sum, count) => sum + count, 0);
    const amount = `${jobs || 'no'} ${jobs === 1 ? 'job' : 'jobs'}`;

    return due.value ? `${amount} that day` : `${amount} to do`;
}

const options = computed(() => [
    { value: NOBODY, label: 'Anyone in the region' },
    ...props.technicians.map(({ value, label, busy }) => ({
        value,
        label: `${label}, ${workload(busy)}`,
    })),
]);
</script>

<template>
    <SelectField
        id="job-technician"
        v-model="technician"
        label="Technician"
        :options="options"
        :error="errors.assigned_to"
    />
    <input
        type="hidden"
        name="assigned_to"
        :value="technician === NOBODY ? '' : technician"
    />
    <DateField
        id="job-date"
        v-model="due"
        name="due_on"
        label="Date (optional)"
        :error="errors.due_on"
    />
    <TextField
        id="job-note"
        name="note"
        label="Note for the technician (optional)"
        multiline
        maxlength="500"
        :default-value="note ?? ''"
        :error="errors.note"
    />
</template>
