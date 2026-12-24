<script setup lang="ts">
import { t } from '@/lib/i18n';

const year = new Date().getFullYear();
</script>

<template>
    <!-- mt-auto: at the bottom of the screen when the page is short. -->
    <footer
        class="mt-auto text-center text-xs text-muted-foreground print:hidden"
    >
        © {{ year }} Sabiha IT. {{ t('All rights reserved.') }}
    </footer>
</template>
