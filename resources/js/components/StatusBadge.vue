<script setup lang="ts">
export type Tone = 'success' | 'warning' | 'info' | 'danger' | 'neutral';

defineProps<{
    tone: Tone;
    label: string;
}>();

// Tinted background, coloured text and a dot: state is never shown by colour alone.
const tones: Record<Tone, string> = {
    success: 'bg-success/10 text-success',
    warning: 'bg-warning/10 text-warning',
    info: 'bg-info/10 text-info',
    danger: 'bg-destructive/10 text-destructive-foreground',
    neutral: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tones[tone]"
    >
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ label }}
    </span>
</template>
