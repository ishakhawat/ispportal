<script setup lang="ts">
import DocumentShape from '@/components/DocumentShape.vue';
import ImageField from '@/components/ImageField.vue';
import type { CustomerKyc } from '@/types';
import { t } from '@/lib/i18n';

/** Both sides of the NID and the photo, to add or replace. Sent with the form around it. */
defineProps<{
    documents: CustomerKyc['documents'];
    errors: Record<string, string>;
}>();
</script>

<template>
    <!-- Each grows by its own shape, so all three are equally high. -->
    <div class="grid gap-6 sm:flex sm:gap-4">
        <ImageField
            v-for="document in documents"
            :id="`customer-${document.key}`"
            :key="document.key"
            :label="document.label"
            :name="document.key"
            :url="document.url"
            :max-mb="5"
            :error="errors[document.key]"
            describedby="customer-documents-hint"
            :class="
                document.key === 'photo'
                    ? 'w-1/2 sm:w-auto sm:flex-[0.75]'
                    : 'sm:flex-[1.586]'
            "
            :box-class="
                document.key === 'photo' ? 'aspect-3/4' : 'aspect-[1.586]'
            "
        >
            <DocumentShape :kind="document.key" />
        </ImageField>
    </div>
    <p id="customer-documents-hint" class="text-sm text-muted-foreground">
        {{
            t(
                'Click a card or drop a picture on it. A clear phone photo is fine: JPEG, PNG or WebP, up to 5 MB each.',
            )
        }}
    </p>
</template>
