<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import {
    NumberFieldDecrement,
    NumberFieldIncrement,
    NumberFieldInput,
    NumberFieldRoot,
} from 'reka-ui';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

/** A small whole number with minus and plus buttons; it can also be typed. */
defineProps<{
    id: string;
    label: string;
    name: string;
    min: number;
    max: number;
    /** Shown after the number, e.g. "day" gives "2 days". */
    unit?: string;
    hint?: string;
    error?: string;
}>();

const model = defineModel<number>();
const button =
    'grid w-11 shrink-0 place-items-center text-muted-foreground hover:bg-accent hover:text-accent-foreground disabled:pointer-events-none disabled:opacity-40 sm:w-9 [&_svg]:size-4';
</script>

<template>
    <div class="grid min-w-0 content-start gap-2">
        <Label :for="id">{{ label }}</Label>
        <NumberFieldRoot
            :id="id"
            v-model="model"
            :name="name"
            :min="min"
            :max="max"
            locale="en"
            :format-options="
                unit ? { style: 'unit', unit, unitDisplay: 'long' } : undefined
            "
            class="flex h-11 overflow-hidden rounded-md border border-input shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 has-[input:disabled]:opacity-60 sm:h-9 dark:bg-input/30"
            :class="{ 'border-destructive': error }"
        >
            <NumberFieldDecrement
                :class="button"
                :aria-label="`Less: ${label}`"
            >
                <Minus aria-hidden="true" />
            </NumberFieldDecrement>
            <NumberFieldInput
                class="w-full min-w-0 border-x border-input bg-transparent text-center text-base outline-none md:text-sm"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="hint ? `${id}-hint` : undefined"
            />
            <NumberFieldIncrement
                :class="button"
                :aria-label="`More: ${label}`"
            >
                <Plus aria-hidden="true" />
            </NumberFieldIncrement>
        </NumberFieldRoot>
        <p v-if="hint" :id="`${id}-hint`" class="text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
