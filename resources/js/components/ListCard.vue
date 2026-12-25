<script setup lang="ts">
import { Card } from '@/components/ui/card';

/** A titled card whose lines go from edge to edge. Each line is an <li>; the action sits beside the title. */
defineProps<{
    title: string;
    /** Shown instead of the lines when there are none. */
    empty?: string | false;
}>();
</script>

<template>
    <Card class="gap-0 overflow-hidden py-0">
        <div
            class="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-1 px-6 py-2 text-sm"
        >
            <h2 class="text-base font-semibold">{{ title }}</h2>
            <slot name="action" />
        </div>
        <p
            v-if="empty"
            class="border-t px-6 py-5 text-sm text-muted-foreground"
        >
            {{ empty }}
        </p>
        <ul
            v-else
            class="divide-y border-t text-sm *:relative *:flex *:items-center *:gap-3 *:px-6 *:py-3 *:transition-colors *:focus-within:bg-muted/50 *:hover:bg-muted/50"
        >
            <slot />
        </ul>
    </Card>
</template>
