<script setup lang="ts">
import LanguageSwitch from '@/components/LanguageSwitch.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { t } from '@/lib/i18n';

/** Customer sign-in and quick pay. Pages give their title and description in English. */
const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <AuthLayout :title="t(title)" :description="t(description)">
        <slot />
        <LanguageSwitch
            class="mx-auto flex min-h-10 items-center gap-2 rounded-md px-3 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        />
    </AuthLayout>
</template>
