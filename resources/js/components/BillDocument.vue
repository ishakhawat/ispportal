<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { t } from '@/lib/i18n';
import type { BillDocument } from '@/types';

/** A bill, and its receipt once paid. Staff and customers see and print the same one. */
defineProps<{ bill: BillDocument }>();
</script>

<template>
    <Card class="print:border-0 print:shadow-none">
        <CardHeader class="flex flex-wrap items-start justify-between gap-4">
            <div class="text-sm">
                <p class="font-display text-lg font-semibold">
                    {{ bill.company.name }}
                </p>
                <p
                    v-if="bill.company.address"
                    class="whitespace-pre-line text-muted-foreground"
                >
                    {{ bill.company.address }}
                </p>
                <p v-if="bill.company.phone" class="text-muted-foreground">
                    {{ bill.company.phone }}
                </p>
                <p v-if="bill.company.vat_number" class="text-muted-foreground">
                    {{ t('VAT registration') }} {{ bill.company.vat_number }}
                </p>
            </div>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt class="text-muted-foreground">{{ t('Bill') }}</dt>
                <dd class="font-mono">{{ bill.number }}</dd>
                <dt class="text-muted-foreground">{{ t('Period') }}</dt>
                <dd>{{ bill.period }}</dd>
                <dt class="text-muted-foreground">{{ t('Issued') }}</dt>
                <dd>{{ bill.issued }}</dd>
                <dt class="text-muted-foreground">{{ t('Due') }}</dt>
                <dd>{{ bill.due }}</dd>
                <dt class="text-muted-foreground">{{ t('Status') }}</dt>
                <dd>
                    <StatusBadge
                        :tone="bill.status.tone"
                        :label="bill.status.label"
                    />
                </dd>
            </dl>
        </CardHeader>
        <CardContent class="grid gap-6 px-0">
            <div class="px-6 text-sm">
                <p class="text-muted-foreground">{{ t('Bill to') }}</p>
                <p class="font-medium">
                    {{ bill.customer.name }} · {{ bill.customer.code }}
                </p>
                <p>{{ bill.customer.phone }}</p>
                <p>{{ bill.customer.address }}</p>
            </div>

            <Table
                class="[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('Description') }}</TableHead>
                        <TableHead class="text-right">{{
                            t('Amount')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="line in bill.lines" :key="line.id">
                        <TableCell class="whitespace-normal">{{
                            line.description
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            line.amount
                        }}</TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter>
                    <TableRow v-if="bill.vat && !bill.vat_included">
                        <TableCell>{{ t('Subtotal') }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            bill.subtotal
                        }}</TableCell>
                    </TableRow>
                    <TableRow v-if="bill.vat">
                        <TableCell>{{
                            bill.vat_included ? t('VAT (included)') : t('VAT')
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            bill.vat
                        }}</TableCell>
                    </TableRow>
                    <TableRow>
                        <TableCell class="font-semibold">{{
                            t('Total')
                        }}</TableCell>
                        <TableCell
                            class="text-right font-semibold tabular-nums"
                            >{{ bill.total }}</TableCell
                        >
                    </TableRow>
                </TableFooter>
            </Table>

            <div v-if="bill.payments.length" class="px-6 text-sm">
                <h2 class="mb-2 font-semibold">{{ t('Payments received') }}</h2>
                <ul class="grid gap-2">
                    <li
                        v-for="payment in bill.payments"
                        :key="payment.id"
                        class="flex flex-wrap justify-between gap-x-4"
                    >
                        <span>
                            {{ payment.at }} · {{ payment.method }}
                            <span
                                v-if="payment.reference"
                                class="font-mono break-all select-all"
                                >· {{ payment.reference }}</span
                            >
                            <span v-if="payment.by">
                                · received by {{ payment.by }}</span
                            >
                        </span>
                        <span class="font-medium tabular-nums">{{
                            payment.amount
                        }}</span>
                    </li>
                </ul>
            </div>

            <p
                v-if="bill.company.footer"
                class="px-6 text-sm whitespace-pre-line text-muted-foreground"
            >
                {{ bill.company.footer }}
            </p>
        </CardContent>
    </Card>
</template>
