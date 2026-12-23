<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import BillingController from '@/actions/App/Http/Controllers/Admin/BillingController';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatTiles from '@/components/StatTiles.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import {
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
    canRefund: boolean;
    refunds: {
        id: number;
        reference: string;
        transaction: string | null;
        method: string;
        amount: string;
        customer: { id: number; code: string | null; name: string };
        /** Set for large refunds, which need a second person's yes first. */
        approval: { status: string; by: string | null } | null;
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

const refunding = ref<(typeof props.refunds)[number] | null>(null);
const refundOpen = computed({
    get: () => refunding.value !== null,
    set: (open) => {
        if (!open) {
            refunding.value = null;
        }
    },
});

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

        <Alert
            v-if="refunds.length"
            variant="destructive"
            class="text-destructive-foreground *:data-[slot=alert-description]:text-foreground"
        >
            <AlertTitle>Refund these online payments</AlertTitle>
            <AlertDescription>
                <p>
                    They arrived after the bill was paid another way. Send each
                    back from the gateway's merchant panel, then record it here.
                    Large refunds need a second person's approval first.
                </p>
                <ul class="mt-2 grid w-full gap-3">
                    <li
                        v-for="refund in refunds"
                        :key="refund.id"
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span>
                            <Link
                                :href="showCustomer(refund.customer.id)"
                                class="font-medium underline underline-offset-4"
                                >{{ refund.customer.name }}</Link
                            >
                            · {{ refund.amount }} by {{ refund.method }} ·
                            <span class="font-mono select-all">{{
                                refund.transaction
                            }}</span>
                        </span>
                        <template v-if="canRefund">
                            <span v-if="refund.approval?.status === 'waiting'">
                                Waiting for approval, asked by
                                {{ refund.approval.by }}
                            </span>
                            <Form
                                v-else-if="
                                    refund.approval &&
                                    refund.approval.status !== 'approved'
                                "
                                v-bind="
                                    BillingController.askRefund.form(refund.id)
                                "
                                :options="{ preserveScroll: true }"
                                class="flex flex-wrap items-center gap-2"
                                v-slot="{ processing }"
                            >
                                <span
                                    v-if="refund.approval.status === 'declined'"
                                    >Declined</span
                                >
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    class="text-foreground"
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    Ask for approval
                                    <span class="sr-only"
                                        >to refund
                                        {{ refund.customer.name }}</span
                                    >
                                </Button>
                            </Form>
                            <Button
                                v-else
                                variant="outline"
                                size="sm"
                                class="text-foreground"
                                @click="refunding = refund"
                            >
                                Record refund
                                <span class="sr-only"
                                    >to {{ refund.customer.name }}</span
                                >
                            </Button>
                        </template>
                    </li>
                </ul>
            </AlertDescription>
        </Alert>

        <ListFilters
            id="invoice-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer name, mobile or ID"
            label="Show bills by status"
            :chips="chips"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[44rem]">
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
                        <TableCell class="font-mono">
                            <Link
                                :href="show(invoice.id)"
                                class="row-link underline-offset-4 hover:underline"
                                >{{ invoice.number }}</Link
                            >
                        </TableCell>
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
                        <TableCell data-label="Due">{{
                            invoice.due
                        }}</TableCell>
                        <TableCell
                            class="text-right font-medium tabular-nums"
                            >{{ invoice.total }}</TableCell
                        >
                        <TableCell data-top>
                            <StatusBadge
                                :tone="invoice.status.tone"
                                :label="invoice.status.label"
                            />
                        </TableCell>
                        <!-- On phones the whole row opens the bill. -->
                        <TableCell class="max-md:hidden">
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
            </ListTable>
        </Card>

        <SimplePagination :page="invoices" />

        <Dialog v-model:open="refundOpen">
            <DialogContent v-if="refunding" class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record this refund?</DialogTitle>
                    <DialogDescription>
                        Only after you sent {{ refunding.amount }} back to
                        {{ refunding.customer.name }} in the
                        {{ refunding.method }} merchant panel. This page does
                        not move any money, and it cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="BillingController.refund.form(refunding.id)"
                    :options="{ preserveScroll: true }"
                    class="grid gap-4"
                    @success="refunding = null"
                    v-slot="{ errors, processing }"
                >
                    <TextField
                        id="refund-reference"
                        name="reference"
                        label="Refund transaction ID"
                        hint="From the merchant panel, so it can be traced later."
                        required
                        maxlength="100"
                        autocomplete="off"
                        :error="errors.reference"
                    />
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline"
                                >Cancel</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Record refund
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
