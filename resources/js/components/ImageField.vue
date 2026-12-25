<script setup lang="ts">
import { Eye, ImageUp, Undo2 } from '@lucide/vue';
import { useObjectUrl } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import FileDrop from '@/components/FileDrop.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

/**
 * Drop or choose one image, with a preview of the saved or the newly chosen one.
 * The slot is the drawing shown while there is none.
 */
const props = defineProps<{
    id: string;
    label: string;
    name: string;
    /** The saved image; a save that changes it resets the preview. */
    url: string | null;
    maxMb: number;
    error?: string;
    /** Id of the text that says which files are allowed. */
    describedby?: string;
    boxClass?: string;
}>();

const file = ref<File | null>(null);
const chosen = useObjectUrl(file);
const preview = computed(() => chosen.value ?? props.url);

/** Back to the saved image. */
function undo() {
    file.value = null;
    // The button that was clicked is gone, so keep the keyboard here.
    document.getElementById(props.id)?.focus();
}

watch(
    () => props.url,
    () => {
        file.value = null;
    },
);
</script>

<template>
    <FileDrop
        :id="id"
        v-model="file"
        :name="name"
        accept="image/png,image/jpeg,image/webp"
        types="JPEG, PNG or WebP"
        :max-mb="maxMb"
        :error="error"
        :describedby="describedby"
        :box-class="boxClass"
    >
        <template #default="{ over }">
            <img
                v-if="preview"
                :src="preview"
                alt=""
                class="absolute inset-0 size-full bg-white object-contain"
            />
            <slot v-else>
                <ImageUp
                    aria-hidden="true"
                    class="mb-8 size-8 text-muted-foreground"
                />
            </slot>
            <!-- Not over a picture: the bottom of an NID must stay readable. -->
            <span
                v-if="over || !preview"
                class="absolute bottom-3 rounded-full bg-primary px-2.5 py-1 text-xs font-medium whitespace-nowrap text-primary-foreground"
                aria-hidden="true"
            >
                {{ over ? t('Drop here') : t('Add photo') }}
            </span>
        </template>

        <template #details>
            <Label :for="id">{{ label }}</Label>
            <p v-if="file" class="truncate text-sm text-muted-foreground">
                {{ t('New: :file', { file: file.name }) }}
            </p>
            <div v-if="preview" class="flex flex-wrap gap-2">
                <!-- For mouse and touch; the keyboard has the file input itself. -->
                <Button variant="outline" size="sm" as-child>
                    <label :for="id" class="cursor-pointer">
                        <ImageUp aria-hidden="true" />
                        {{ t('Change') }}
                    </label>
                </Button>
                <Button
                    v-if="file"
                    type="button"
                    variant="outline"
                    size="sm"
                    :aria-label="`${t('Undo')} ${label}`"
                    @click="undo"
                >
                    <Undo2 aria-hidden="true" />
                    {{ t('Undo') }}
                </Button>
                <template v-else>
                    <Button variant="outline" size="sm" as-child>
                        <a
                            :href="url ?? undefined"
                            target="_blank"
                            rel="noopener"
                            :aria-label="`View ${label} full size in a new tab`"
                        >
                            <Eye aria-hidden="true" />
                            View
                        </a>
                    </Button>
                </template>
            </div>
        </template>
    </FileDrop>
</template>
