<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { pay, show } from '@/routes/portal/bills';
import type { StatusValue } from '@/types';
import { t } from '@/lib/i18n';

export type Bill = {
    id: number;
    number: string | null;
    period: string;
    total: string;
    due: string;
    paid: string | null;
    status: StatusValue;
};

/** A customer's bills in the portal, each unpaid one with its Pay button. */
defineProps<{ bills: Bill[] }>();
</script>

<template>
    <ul v-if="bills.length" class="divide-y">
        <li
            v-for="bill in bills"
            :key="bill.id"
            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-6 py-3 text-sm"
        >
            <span class="grid gap-0.5">
                <Link
                    :href="show(bill.id)"
                    class="font-medium underline underline-offset-4"
                    >{{ bill.period }}</Link
                >
                <span class="text-xs text-muted-foreground">
                    {{ bill.number }} ·
                    {{
                        bill.paid
                            ? t('Paid :date', { date: bill.paid })
                            : t('Due :date', { date: bill.due })
                    }}
                </span>
            </span>
            <span class="flex items-center gap-3">
                <span class="font-medium tabular-nums">{{ bill.total }}</span>
                <StatusBadge
                    :tone="bill.status.tone"
                    :label="bill.status.label"
                />
                <Button
                    v-if="!bill.paid"
                    as-child
                    size="sm"
                    class="min-h-10 md:min-h-8"
                >
                    <Link :href="pay(bill.id)">{{ t('Pay') }}</Link>
                </Button>
            </span>
        </li>
    </ul>
    <p v-else class="px-6 text-sm text-muted-foreground">
        {{
            t(
                'No bills yet. Your first bill comes by SMS a few days before it is due.',
            )
        }}
    </p>
</template>
