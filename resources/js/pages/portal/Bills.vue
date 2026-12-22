<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { Bill } from '@/components/BillList.vue';
import BillList from '@/components/BillList.vue';
import Heading from '@/components/Heading.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Card, CardContent } from '@/components/ui/card';
import type { Paginated } from '@/types';
import { t } from '@/lib/i18n';

defineProps<{ invoices: Paginated<Bill> }>();
</script>

<template>
    <Head :title="t('Bills & payments')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Bills & payments')"
            :description="
                t(
                    'Pay online in a minute. Open a bill to print it or its receipt.',
                )
            "
        />
        <Card>
            <CardContent class="px-0">
                <BillList :bills="invoices.data" />
            </CardContent>
        </Card>
        <SimplePagination :page="invoices" />
    </div>
</template>
