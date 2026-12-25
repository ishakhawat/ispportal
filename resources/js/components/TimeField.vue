<script setup lang="ts">
import { parseTime } from '@internationalized/date';
import { Clock3 } from '@lucide/vue';
import {
    PopoverAnchor,
    PopoverRoot,
    PopoverTrigger,
    TimeFieldInput,
    TimeFieldRoot,
} from 'reka-ui';
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import Clock from '@/components/Clock.vue';
import InputError from '@/components/InputError.vue';
import PickerPopup from '@/components/PickerPopup.vue';
import { Label } from '@/components/ui/label';

/** Label, a time box to type in, our clock and error in one. The value is "22:30", or '' for no time. */
defineProps<{
    id: string;
    label: string;
    /** Form field name; a hidden input sends the value with Inertia's <Form>. */
    name: string;
    error?: string;
}>();

const model = defineModel<string>({ default: '' });
const open = ref(false);
const time = computed(() => (model.value ? parseTime(model.value) : null));

// A disabled <fieldset> stops real inputs and buttons, but not the typed parts of this box.
const box = useTemplateRef<HTMLElement>('box');
const disabled = ref(false);
onMounted(() => {
    disabled.value = box.value?.closest('fieldset:disabled') != null;
});
</script>

<template>
    <div ref="box" class="grid min-w-0 content-start gap-2">
        <Label :id="`${id}-label`" :for="id">{{ label }}</Label>
        <PopoverRoot v-model:open="open">
            <PopoverAnchor as-child>
                <TimeFieldRoot
                    :id="id"
                    v-slot="{ segments }"
                    :model-value="time"
                    :hour-cycle="12"
                    locale="en"
                    :disabled="disabled"
                    :aria-labelledby="`${id}-label`"
                    class="relative flex h-9 min-w-0 items-center rounded-md border border-input pl-3 text-base shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 data-disabled:opacity-50 md:text-sm dark:bg-input/30"
                    :class="{ 'border-destructive': error }"
                    @update:model-value="
                        (value) =>
                            (model = value ? value.toString().slice(0, 5) : '')
                    "
                >
                    <TimeFieldInput
                        v-for="(segment, index) in segments"
                        :key="index"
                        :part="segment.part"
                        class="rounded-sm tabular-nums caret-transparent outline-none focus:bg-primary focus:text-primary-foreground"
                        :class="{
                            'px-0.5': segment.part !== 'literal',
                            'ml-0.5': segment.part === 'dayPeriod',
                        }"
                    >
                        {{ segment.value }}
                    </TimeFieldInput>
                    <PopoverTrigger
                        class="ml-auto grid h-full w-10 shrink-0 cursor-pointer place-items-center rounded-r-md text-muted-foreground outline-none hover:text-foreground focus-visible:text-primary disabled:cursor-not-allowed"
                        :aria-label="`${label}: open the clock`"
                    >
                        <Clock3 class="size-4" aria-hidden="true" />
                    </PopoverTrigger>
                </TimeFieldRoot>
            </PopoverAnchor>
            <PickerPopup :aria-labelledby="`${id}-label`">
                <Clock v-model="model" @done="open = false" />
            </PickerPopup>
        </PopoverRoot>
        <input type="hidden" :name="name" :value="model" />
        <InputError :message="error" />
    </div>
</template>
