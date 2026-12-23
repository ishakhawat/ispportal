<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import type { Tone } from '@/components/StatusBadge.vue';

/** A map pin whose tip marks the place. The icon says the state too, never the colour alone. */
defineProps<{ tone: Tone; icon: LucideIcon }>();

const colours: Record<Tone, string> = {
    success: 'text-success',
    warning: 'text-warning',
    info: 'text-primary',
    danger: 'text-destructive',
    neutral: 'text-muted-foreground',
};
</script>

<template>
    <span class="relative block aspect-3/4" :class="colours[tone]">
        <svg
            viewBox="0 0 30 40"
            class="size-full stroke-card drop-shadow-md"
            aria-hidden="true"
        >
            <path
                d="M15 1C7.3 1 1 7.2 1 14.9 1 25 15 39 15 39s14-14 14-24.1C29 7.2 22.7 1 15 1Z"
                fill="currentColor"
                stroke-width="1.5"
            />
        </svg>
        <component
            :is="icon"
            class="absolute top-[37%] left-1/2 size-1/2 -translate-1/2 text-card"
            aria-hidden="true"
        />
    </span>
</template>
