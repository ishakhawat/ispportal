<script setup lang="ts">
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import type { Option } from '@/types';

/** Two or three short choices side by side, sent with the form as `name`. */
defineProps<{
    name: string;
    /** Read by screen readers; the visible label is next to it. */
    label: string;
    options: (Option & { disabled?: boolean })[];
    /** The value that stands out in the main colour when chosen. */
    strong?: string;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <RadioGroupRoot
        v-model="model"
        :name="name"
        :aria-label="label"
        orientation="horizontal"
        class="flex gap-1 rounded-lg bg-muted p-1"
    >
        <RadioGroupItem
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :disabled="option.disabled"
            class="h-8 flex-1 cursor-pointer rounded-md px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60 data-disabled:line-through data-[state=checked]:font-medium data-[state=checked]:shadow-xs max-md:h-11"
            :class="
                option.value === strong
                    ? 'data-[state=checked]:bg-primary data-[state=checked]:text-primary-foreground'
                    : 'data-[state=checked]:bg-card data-[state=checked]:text-foreground'
            "
        >
            {{ option.label }}
        </RadioGroupItem>
    </RadioGroupRoot>
</template>
