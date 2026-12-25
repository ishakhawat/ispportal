<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import { PopoverRoot, PopoverTrigger } from 'reka-ui';
import { ref } from 'vue';
import Calendar from '@/components/Calendar.vue';
import InputError from '@/components/InputError.vue';
import PickerPopup from '@/components/PickerPopup.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatDay } from '@/lib/format';

/** Label, date box with our calendar, hint and error in one. The value is "2026-12-28", or '' for no date. */
defineProps<{
    id: string;
    label: string;
    /** Form field name; a hidden input sends the value with Inertia's <Form>. */
    name: string;
    error?: string;
    hint?: string;
}>();

const model = defineModel<string>({ default: '' });
const open = ref(false);

function choose(day: string) {
    model.value = day;
    open.value = false;
}
</script>

<template>
    <div class="grid min-w-0 content-start gap-2">
        <Label :id="`${id}-label`" :for="id">{{ label }}</Label>
        <PopoverRoot v-model:open="open">
            <PopoverTrigger as-child>
                <!-- Named by the label and its own text, so a screen reader says the date too. -->
                <Button
                    :id="id"
                    type="button"
                    variant="outline"
                    class="w-full justify-between border-input bg-transparent px-3 font-normal"
                    :class="{ 'text-muted-foreground': !model }"
                    :aria-labelledby="`${id}-label ${id}`"
                    :aria-describedby="hint ? `${id}-hint` : undefined"
                    :aria-invalid="error ? true : undefined"
                >
                    {{ model ? formatDay(model) : 'Choose a date' }}
                    <CalendarDays class="text-muted-foreground" />
                </Button>
            </PopoverTrigger>
            <PickerPopup :aria-labelledby="`${id}-label`">
                <Calendar :model-value="model" @update:model-value="choose" />
            </PickerPopup>
        </PopoverRoot>
        <input type="hidden" :name="name" :value="model" />
        <p v-if="hint" :id="`${id}-hint`" class="text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
