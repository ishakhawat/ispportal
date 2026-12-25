import type { Tone } from '@/components/StatusBadge.vue';

/** The text colour of a state. The words beside it say the state too, never the colour alone. */
export const toneText: Record<Tone, string> = {
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-destructive-foreground',
    info: 'text-info',
    neutral: 'text-muted-foreground',
};
