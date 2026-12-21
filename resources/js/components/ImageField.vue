<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

/**
 * An image picker with a preview of the saved image or the newly chosen one.
 * The saved image opens full size in a new tab. With `removable`, a Remove
 * button sends `remove_<name>=1` with the form.
 */
const props = defineProps<{
    id: string;
    label: string;
    name: string;
    /** The saved image; a save that changes it resets the preview. */
    url: string | null;
    alt: string;
    error?: string;
    hint?: string;
    removable?: boolean;
}>();

const fileInput = ref<HTMLInputElement>();
const chosen = ref<string | null>(null);
const removed = ref(false);
const preview = computed(() =>
    removed.value ? null : (chosen.value ?? props.url),
);
const linked = computed(() => !!preview.value && !chosen.value);

function forget() {
    if (chosen.value) {
        URL.revokeObjectURL(chosen.value);
    }

    chosen.value = null;
}

function choose(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    forget();
    chosen.value = file ? URL.createObjectURL(file) : null;
    removed.value = false;
}

function remove() {
    if (fileInput.value) {
        fileInput.value.value = '';
    }

    forget();
    removed.value = true;
}

watch(
    () => props.url,
    () => {
        forget();
        removed.value = false;
    },
);

onBeforeUnmount(forget);
</script>

<template>
    <div class="flex min-w-0 flex-wrap items-center gap-4">
        <component
            :is="linked ? 'a' : 'div'"
            v-bind="
                linked
                    ? { href: preview, target: '_blank', rel: 'noopener' }
                    : {}
            "
            class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-white"
        >
            <img
                v-if="preview"
                :src="preview"
                :alt="alt"
                class="size-full object-contain p-1"
            />
            <span v-else class="text-xs text-neutral-600">None yet</span>
            <span v-if="linked" class="sr-only">(opens full size)</span>
        </component>
        <div class="grid min-w-0 gap-2">
            <Label :for="id">{{ label }}</Label>
            <input
                :id="id"
                ref="fileInput"
                type="file"
                :name="name"
                accept="image/png,image/jpeg,image/webp"
                :aria-describedby="hint ? `${id}-hint` : undefined"
                :aria-invalid="error ? true : undefined"
                class="max-w-full text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-background file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-foreground"
                @change="choose"
            />
            <p
                v-if="hint"
                :id="`${id}-hint`"
                class="text-sm text-muted-foreground"
            >
                {{ hint }}
            </p>
            <Button
                v-if="removable && preview"
                type="button"
                variant="outline"
                size="sm"
                class="w-fit"
                @click="remove"
            >
                Remove
            </Button>
            <input
                v-if="removable"
                type="hidden"
                :name="`remove_${name}`"
                :value="removed ? 1 : 0"
            />
            <InputError :message="error" />
        </div>
    </div>
</template>
