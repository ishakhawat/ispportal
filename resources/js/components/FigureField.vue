<script setup lang="ts">
import InputError from '@/components/InputError.vue';

defineOptions({ inheritAttrs: false });

/** A number that matters most on its page, typed straight into a large box. Other attributes go to the input. */
defineProps<{
    id: string;
    label: string;
    prefix?: string;
    suffix?: string;
    error?: string;
}>();

const model = defineModel<string | number>();
</script>

<template>
    <div class="grid min-w-0 content-start gap-2">
        <label
            :for="id"
            class="block cursor-text rounded-lg border border-input px-3 py-2 text-sm text-muted-foreground shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 has-disabled:cursor-not-allowed has-disabled:opacity-60 dark:bg-input/30"
            :class="{ 'border-destructive': error }"
        >
            {{ label }}
            <span class="flex items-baseline gap-1">
                <span v-if="prefix" class="text-lg" aria-hidden="true">{{
                    prefix
                }}</span>
                <input
                    :id="id"
                    v-model="model"
                    v-bind="$attrs"
                    :aria-invalid="error ? true : undefined"
                    :aria-describedby="error ? `${id}-error` : undefined"
                    class="h-9 w-full min-w-0 [appearance:textfield] bg-transparent font-display text-2xl font-semibold text-primary tabular-nums outline-none disabled:cursor-not-allowed [&::-webkit-inner-spin-button]:appearance-none"
                />
                <span v-if="suffix" aria-hidden="true">{{ suffix }}</span>
            </span>
        </label>
        <InputError :id="`${id}-error`" :message="error" />
    </div>
</template>
