<script setup lang="ts">
import { computed, ref } from 'vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import type { Option } from '@/types';

/** Who goes, when, and what they should know. Used for a new technician job and to change one. */
const props = defineProps<{
    technicians: Option[];
    errors: Record<string, string>;
    technician?: string;
    dueOn?: string | null;
    note?: string | null;
}>();

// A select box cannot hold an empty value.
const NOBODY = 'nobody';
const technician = ref(props.technician || NOBODY);
const options = computed(() => [
    { value: NOBODY, label: 'Anyone in the region' },
    ...props.technicians,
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
    <TextField
        id="job-date"
        type="date"
        name="due_on"
        label="Date (optional)"
        :default-value="dueOn ?? ''"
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
