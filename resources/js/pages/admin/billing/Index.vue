<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Search } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatTiles from '@/components/StatTiles.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { billing } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import { show } from '@/routes/admin/invoices';
import type { Paginated, StatusValue } from '@/types';

type InvoiceRow = {
    id: number;
    number: string | null;
    customer: { id: number; code: string | null; name: string };
    total: string;
    due: string;
    status: StatusValue;
};

const props = defineProps<{
    stats: {
        collected: string;
        payments: number;
        unpaid: string;
        unpaid_count: number;
        overdue: string;
        overdue_count: number;
    };
    invoices: Paginated<InvoiceRow>;
    refunds: {
        id: number;
        reference: string;
        transaction: string | null;
        method: string;
        amount: string;
        customer: { id: number; code: string | null; name: string };
    }[];
    filters: { search: string; status: string };
}>();

const tiles = [
    {
        label: 'Collected this month',
        value: props.stats.collected,
        of: `${props.stats.payments.toLocaleString()} payments`,
    },
    {
        label: 'Unpaid',
        value: props.stats.unpaid,
        of: `${props.stats.unpaid_count.toLocaleString()} bills`,
    },
    {
        label: 'Overdue',
        value: props.stats.overdue,
        of: `${props.stats.overdue_count.toLocaleString()} bills`,
    },
];

const chips = [
    { value: '', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
];

const search = ref(props.filters.search);
const status = ref(props.filters.status);

function reload() {
    router.get(
        billing.url({
            query: {
                search: search.value.trim() || undefined,
                status: status.value || undefined,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch(status, reload);
</script>

<template>
    <Head title="Billing" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Billing"
            description="Bills go out by themselves 5 days before each customer's paid time runs out. Open a bill to record cash."
            class="mb-0"
        />

        <StatTiles :tiles="tiles" />

        <Alert v-if="refunds.length" variant="destructive">
            <AlertTitle>Refund these online payments</AlertTitle>
            <AlertDescription>
                <p>
                    They arrived after the bill was paid another way. Refund
                    each from the gateway's merchant panel.
                </p>
                <ul class="mt-2 grid gap-1">
                    <li v-for="refund in refunds" :key="refund.id">
                        <Link
                            :href="showCustomer(refund.customer.id)"
                            class="font-medium underline underline-offset-4"
                            >{{ refund.customer.name }}</Link
                        >
                        · {{ refund.amount }} by {{ refund.method }} ·
                        <span class="font-mono select-all">{{
                            refund.transaction
                        }}</span>
                    </li>
                </ul>
            </AlertDescription>
        </Alert>

        <div class="grid gap-2 md:max-w-md">
            <Label for="invoice-search">Search</Label>
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="invoice-search"
                    v-model="search"
                    type="search"
                    class="pl-9"
                    placeholder="Customer name, mobile or ID"
                    autocomplete="off"
                />
            </div>
        </div>

        <div
            role="group"
            aria-label="Show bills by status"
            class="flex flex-wrap gap-2"
        >
            <Button
                v-for="chip in chips"
                :key="chip.value"
                type="button"
                size="sm"
                :variant="status === chip.value ? 'default' : 'outline'"
                :aria-pressed="status === chip.value"
                @click="status = chip.value"
            >
                {{ chip.label }}
            </Button>
        </div>

        <Card class="overflow-hidden py-0">
            <Table
                class="min-w-[44rem] [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>Bill</TableHead>
                        <TableHead>Customer</TableHead>
                        <TableHead>Due</TableHead>
                        <TableHead class="text-right">Amount</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="invoice in invoices.data"
                        :key="invoice.id"
                    >
                        <TableCell class="font-mono">{{
                            invoice.number
                        }}</TableCell>
                        <TableCell>
                            <Link
                                :href="showCustomer(invoice.customer.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ invoice.customer.name }}</Link
                            >
                            <div class="text-muted-foreground">
                                {{ invoice.customer.code }}
                            </div>
                        </TableCell>
                        <TableCell>{{ invoice.due }}</TableCell>
                        <TableCell
                            class="text-right font-medium tabular-nums"
                            >{{ invoice.total }}</TableCell
                        >
                        <TableCell>
                            <StatusBadge
                                :tone="invoice.status.tone"
                                :label="invoice.status.label"
                            />
                        </TableCell>
                        <TableCell>
                            <div class="flex justify-end">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(invoice.id)">
                                        <Eye aria-hidden="true" />
                                        Open
                                        <span class="sr-only">{{
                                            invoice.number
                                        }}</span>
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!invoices.data.length" :colspan="6">
                        {{
                            filters.search || filters.status
                                ? 'No bills match. Try a shorter search or another status.'
                                : 'No bills yet. They go out by themselves for active customers.'
                        }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </Card>

        <SimplePagination :page="invoices" />
    </div>
</template>
