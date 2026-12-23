<script setup lang="ts">
import { useEventListener } from '@vueuse/core';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * A box to drop one file on, or click to choose it. A real file input lies over
 * the box, so the browser does the dropping, the keyboard and the form. Put the
 * box's picture in the default slot and what goes under it in `details`.
 */
const props = defineProps<{
    id: string;
    name: string;
    /** As for a file input: types and .extensions. */
    accept: string;
    /** `accept` in words, for the message about a wrong file. */
    types: string;
    maxMb: number;
    error?: string;
    required?: boolean;
    describedby?: string;
    boxClass?: string;
}>();

const file = defineModel<File | null>({ required: true });
const input = ref<HTMLInputElement>();
const over = ref(false);
const problem = ref('');

/** Told at once; the server checks again when it is saved. */
function problemWith(picked: File): string {
    const allowed = props.accept
        .split(',')
        .some(
            (type) =>
                picked.type === type ||
                (type.startsWith('.') &&
                    picked.name.toLowerCase().endsWith(type)),
        );

    if (!allowed) {
        return t(':file cannot be used. Choose a :types file.', {
            file: picked.name,
            types: props.types,
        });
    }

    return picked.size > props.maxMb * 1024 * 1024
        ? t(':file is larger than :size MB.', {
              file: picked.name,
              size: props.maxMb,
          })
        : '';
}

function clear() {
    if (input.value) {
        input.value.value = '';
    }
}

function choose() {
    const picked = input.value?.files?.[0] ?? null;

    problem.value = picked ? problemWith(picked) : '';
    file.value = problem.value ? null : picked;

    if (problem.value) {
        clear();
    }
}

watch(file, (now) => {
    if (!now) {
        clear();
    }
});

// A file dropped beside the box would open in the browser and lose the form.
useEventListener(['dragover', 'drop'], (event: DragEvent) => {
    const onFileInput =
        event.target instanceof HTMLInputElement &&
        event.target.type === 'file';

    if (event.dataTransfer?.types.includes('Files') && !onFileInput) {
        event.preventDefault();
    }
});
</script>

<template>
    <div class="grid min-w-0 content-start gap-2">
        <div
            :class="
                cn(
                    'relative flex items-center justify-center overflow-hidden rounded-lg border-2 border-dashed border-input bg-muted transition-colors hover:border-primary has-focus-visible:border-ring has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 has-disabled:pointer-events-none has-disabled:opacity-60',
                    (problem || error) && 'border-destructive',
                    over && 'border-primary bg-primary/10',
                    boxClass,
                )
            "
        >
            <slot :over="over" />
            <input
                :id="id"
                ref="input"
                type="file"
                :name="name"
                :accept="accept"
                :required="required"
                :aria-invalid="problem || error ? true : undefined"
                :aria-describedby="
                    [describedby, `${id}-error`].filter(Boolean).join(' ')
                "
                class="absolute inset-0 size-full cursor-pointer opacity-0"
                @change="choose"
                @dragenter="over = true"
                @dragleave="over = false"
                @drop="over = false"
            />
        </div>
        <slot name="details" />
        <div :id="`${id}-error`" aria-live="polite" class="break-words">
            <InputError :message="problem || error" />
        </div>
    </div>
</template>
