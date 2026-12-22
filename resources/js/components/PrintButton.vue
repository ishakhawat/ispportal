<script setup lang="ts">
import { Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

const print = () => window.print();
</script>

<template>
    <Button
        type="button"
        variant="outline"
        class="min-h-10 print:hidden"
        @click="print"
    >
        <Printer aria-hidden="true" />
        {{ t('Print or save as PDF') }}
    </Button>
</template>
