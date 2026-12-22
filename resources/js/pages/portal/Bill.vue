<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import BillDocument from '@/components/BillDocument.vue';
import Heading from '@/components/Heading.vue';
import PrintButton from '@/components/PrintButton.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { pay } from '@/routes/portal/bills';
import type { BillDocument as Bill } from '@/types';

defineProps<{ bill: Bill }>();
</script>

<template>
    <Head :title="`${t('Bill')} ${bill.number}`" />

    <div
        class="flex w-full max-w-4xl flex-1 flex-col gap-4 p-4 md:p-6 print:p-0"
    >
        <Heading
            :level="1"
            :title="bill.status.value === 'paid' ? t('Receipt') : t('Bill')"
            class="mb-0"
        >
            <div class="flex flex-wrap gap-2 print:hidden">
                <Button
                    v-if="bill.status.value !== 'paid'"
                    as-child
                    class="min-h-10"
                >
                    <Link :href="pay(bill.id)">{{ t('Pay now') }}</Link>
                </Button>
                <PrintButton />
            </div>
        </Heading>
        <BillDocument :bill="bill" />
    </div>
</template>
