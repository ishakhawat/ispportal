<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import type { Option } from '@/types';

/** Two or three choices as cards, each with an optional line that explains it. Put it in a fieldset with a legend. */
defineProps<{
    name: string;
    options: (Option & { hint?: string })[];
    error?: string;
}>();

const model = defineModel<string>();
</script>

<template>
    <div
        class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-3"
    >
        <label
            v-for="option in options"
            :key="option.value"
            class="flex cursor-pointer items-start gap-3 rounded-lg border border-input p-4 text-sm transition-colors has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 has-disabled:cursor-not-allowed has-disabled:opacity-60"
        >
            <input
                v-model="model"
                type="radio"
                :name="name"
                :value="option.value"
                class="mt-0.5 size-4 shrink-0 accent-primary outline-none"
            />
            <span class="grid gap-1">
                <span class="font-medium">{{ option.label }}</span>
                <span v-if="option.hint" class="text-muted-foreground">{{
                    option.hint
                }}</span>
            </span>
        </label>
        <InputError :message="error" class="col-span-full" />
    </div>
</template>
