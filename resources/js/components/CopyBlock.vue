<script setup lang="ts">
import { useClipboard } from '@vueuse/core';
import { Check, Copy } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** Commands or text to paste somewhere else, with a copy button. */
defineProps<{ label: string; text: string }>();

const { copy, copied } = useClipboard();
</script>

<template>
    <div class="min-w-0 rounded-md border bg-muted">
        <div
            class="flex items-center justify-between gap-3 border-b py-1 pr-1 pl-3"
        >
            <span class="text-sm text-muted-foreground">{{ label }}</span>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="max-md:h-11"
                @click="copy(text)"
            >
                <Check v-if="copied" aria-hidden="true" />
                <Copy v-else aria-hidden="true" />
                <span aria-live="polite">{{ copied ? 'Copied' : 'Copy' }}</span>
                <span class="sr-only">{{ label }}</span>
            </Button>
        </div>
        <pre
            tabindex="0"
            role="region"
            :aria-label="label"
            class="max-h-64 overflow-auto p-3 font-mono text-xs/relaxed outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >{{ text }}</pre>
    </div>
</template>
