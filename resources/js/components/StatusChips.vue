<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** The status buttons above a list; one is always on. */
defineProps<{
    /** What the buttons are for, read aloud by screen readers. */
    label: string;
    chips: {
        value: string;
        label: string;
        count?: number;
        icon?: LucideIcon;
    }[];
}>();

const status = defineModel<string>({ required: true });
</script>

<template>
    <div role="group" :aria-label="label" class="flex flex-wrap gap-2">
        <Button
            v-for="chip in chips"
            :key="chip.value"
            type="button"
            size="sm"
            :variant="status === chip.value ? 'default' : 'outline'"
            :aria-pressed="status === chip.value"
            @click="status = chip.value"
        >
            <component :is="chip.icon" v-if="chip.icon" aria-hidden="true" />
            {{ chip.label }}
            <span
                v-if="chip.count !== undefined"
                class="tabular-nums opacity-80"
                >{{ chip.count.toLocaleString() }}</span
            >
        </Button>
    </div>
</template>
