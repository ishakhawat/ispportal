<script setup lang="ts">
import { Languages } from '@lucide/vue';
import { setCookie } from '@/composables/useAppearance';
import { locale } from '@/lib/i18n';

/** Switches customer pages between English and Bangla. The button names the other language, in that language. */
const other =
    locale() === 'bn'
        ? { code: 'en', name: 'English' }
        : { code: 'bn', name: 'বাংলা' };

function change() {
    setCookie('locale', other.code);
    window.location.reload();
}
</script>

<template>
    <button type="button" :lang="other.code" @click="change">
        <Languages class="size-4" aria-hidden="true" />
        <span>{{ other.name }}</span>
    </button>
</template>
