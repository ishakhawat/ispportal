<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

defineOptions({ inheritAttrs: false });

/**
 * Label, input, hint and error in one. Other attributes (name, type,
 * default-value, maxlength…) go to the input itself. type="password" gets a
 * show/hide button.
 */
const props = defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    /** Shown inside the start of the box, e.g. a currency symbol. */
    prefix?: string;
    /** Shown inside the end of the box, e.g. "%". */
    suffix?: string;
    multiline?: boolean;
}>();

const model = defineModel<string | number>();
const hintId = `${props.id}-hint`;
</script>

<template>
    <div class="grid content-start gap-2">
        <Label :for="id">{{ label }}</Label>
        <div class="relative">
            <span
                v-if="prefix"
                class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground"
                aria-hidden="true"
                >{{ prefix }}</span
            >
            <component
                :is="
                    multiline
                        ? Textarea
                        : $attrs.type === 'password'
                          ? PasswordInput
                          : Input
                "
                :id="id"
                v-model="model"
                v-bind="$attrs"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="hint ? hintId : undefined"
                :class="{ 'pl-7': prefix, 'pr-9': suffix }"
            />
            <span
                v-if="suffix"
                class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground"
                aria-hidden="true"
                >{{ suffix }}</span
            >
        </div>
        <p v-if="hint" :id="hintId" class="text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
