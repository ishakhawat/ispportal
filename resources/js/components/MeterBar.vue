<script setup lang="ts">
/** A share of a whole as a thin bar. Decoration: always write the number beside it. */
defineProps<{
    percent: number;
    /** Close to full: shown in the warning colour. */
    high?: boolean;
}>();
</script>

<template>
    <div
        class="h-2 overflow-hidden rounded-full bg-primary/15"
        aria-hidden="true"
    >
        <div
            class="h-full rounded-full"
            :class="high ? 'bg-warning' : 'bg-chart-1'"
            :style="{ width: `${percent}%` }"
        />
    </div>
</template>
