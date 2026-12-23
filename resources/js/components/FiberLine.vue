<script setup lang="ts">
import { CircleQuestionMark, TriangleAlert } from '@lucide/vue';
import type { FiberPartState } from '@/types';

/** The four parts of a fiber line, with the one to check in red. */
defineProps<{
    parts: Record<'zone' | 'main' | 'box' | 'home', FiberPartState>;
}>();

const PARTS = [
    { key: 'zone', label: 'Zone' },
    { key: 'main', label: 'Main cable' },
    { key: 'box', label: 'Box' },
    { key: 'home', label: 'Home cable' },
] as const;

const bars: Record<FiberPartState, string> = {
    ok: 'bg-primary',
    check: 'bg-destructive',
    unknown: 'bg-input',
};
const words: Record<FiberPartState, string> = {
    ok: 'works',
    check: 'check this',
    unknown: 'not known',
};
</script>

<template>
    <ol class="grid grid-cols-4 gap-1 text-xs">
        <li
            v-for="part in PARTS"
            :key="part.key"
            class="grid content-start gap-1.5"
        >
            <span
                class="h-1 rounded-full"
                :class="bars[parts[part.key]]"
                aria-hidden="true"
            />
            <span
                class="flex items-start gap-1"
                :class="
                    parts[part.key] === 'check'
                        ? 'font-medium text-destructive-foreground'
                        : 'text-muted-foreground'
                "
            >
                <TriangleAlert
                    v-if="parts[part.key] === 'check'"
                    class="mt-0.5 size-3 shrink-0"
                    aria-hidden="true"
                />
                <CircleQuestionMark
                    v-else-if="parts[part.key] === 'unknown'"
                    class="mt-0.5 size-3 shrink-0"
                    aria-hidden="true"
                />
                {{ part.label }}
                <span class="sr-only">: {{ words[parts[part.key]] }}</span>
            </span>
        </li>
    </ol>
</template>
