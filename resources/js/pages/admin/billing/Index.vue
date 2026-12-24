<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Banknote, Check, CircleAlert } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import BillingController from '@/actions/App/Http/Controllers/Admin/BillingController';
import CashForm from '@/components/CashForm.vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DialogBody,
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
    customer: {
        id: number;
        name: string;
        phone: string;
        /** Null for an active customer. */
        status: StatusValue | null;
    };
    total: string;
    due: string;
    /** Below zero when it is not due yet. */
    days_late: number;
    paid: { at: string | null; method: string | null } | null;
};

/** The list opens on what is still to collect. */
const UNPAID = 'unpaid';
const ALL = 'all';

const props = defineProps<{
    stats: {
        collected: string;
        payments: number;
        unpaid: string;
        overdue: string;
        not_late: string;
        /** Part of the unpaid money that is overdue, 0 to 1. */
        overdue_share: number;
    };
    counts: { unpaid: number; overdue: number; paid: number; all: number };
    canPay: boolean;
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

const plural = (value: number, one: string) =>
    `${value.toLocaleString()} ${one}${value === 1 ? '' : 's'}`;

// Numbers change when cash is taken, so these follow the props.
const parts = computed(() => [
    {
        label: 'Overdue',
        amount: props.stats.overdue,
        count: props.counts.overdue,
        share: props.stats.overdue_share,
        color: 'bg-destructive/80',
    },
    {
        label: 'Not late yet',
        amount: props.stats.not_late,
        count: props.counts.unpaid - props.counts.overdue,
        share: 1 - props.stats.overdue_share,
        color: 'bg-chart-5/60',
    },
]);

const chips = computed(() => [
    { value: UNPAID, label: 'To collect', count: props.counts.unpaid },
    { value: 'overdue', label: 'Overdue', count: props.counts.overdue },
    { value: 'paid', label: 'Paid', count: props.counts.paid },
    { value: ALL, label: 'All', count: props.counts.all },
]);

/** Whether the bill needs chasing, in words and never colour alone. */
function state(invoice: InvoiceRow) {
    if (invoice.paid) {
        return {
            tone: 'text-success',
            label: invoice.paid.at ? `Paid ${invoice.paid.at}` : 'Paid',
            more: invoice.paid.method,
        };
    }

    const more = `Due ${invoice.due}`;
    const days = invoice.days_late;

    if (days > 0) {
        return {
            tone: 'text-destructive-foreground',
            label: `${plural(days, 'day')} late`,
            more,
        };
    }

    return days === 0
        ? { tone: 'text-warning', label: 'Due today', more }
        : { tone: '', label: `Due in ${plural(-days, 'day')}`, more };
}

const rows = computed(() =>
    props.invoices.data.map((invoice) => ({
        ...invoice,
        state: state(invoice),
    })),
);

const dateTitle = computed(
    () =>
        ({ paid: 'Paid', [ALL]: 'Due or paid' })[props.filters.status] ?? 'Due',
);

const collecting = ref<InvoiceRow | null>(null);
const cashOpen = computed({
    get: () => collecting.value !== null,
    set: (open) => {
        if (!open) {
            collecting.value = null;
        }
    },
});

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
                status: status.value === UNPAID ? undefined : status.value,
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
            description="Bills go out by themselves 5 days before each customer's paid time runs out."
            class="mb-0"
        />

        <div class="grid gap-4 md:grid-cols-3">
            <Card class="gap-1 p-5">
                <h2 class="text-sm text-muted-foreground">
                    Collected this month
                </h2>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ stats.collected }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ plural(stats.payments, 'payment') }}
                </p>
            </Card>

            <Card class="gap-1 p-5 md:col-span-2">
                <h2 class="text-sm text-muted-foreground">Still to collect</h2>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ stats.unpaid }}
                </p>
                <p
                    v-if="!counts.unpaid"
                    class="flex items-center gap-1.5 text-sm text-success"
                >
                    <Check class="size-4 shrink-0" aria-hidden="true" />
                    Every bill is paid
                </p>
                <template v-else>
                    <div
                        class="my-2 flex h-2 gap-0.5 overflow-hidden rounded-full"
                        aria-hidden="true"
                    >
                        <template v-for="part in parts" :key="part.label">
                            <div
                                v-if="part.count"
                                class="min-w-1"
                                :class="part.color"
                                :style="{ flexGrow: part.share }"
                            />
                        </template>
                    </div>
                    <ul class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                        <li v-for="part in parts" :key="part.label">
                            <span
                                class="mr-1.5 inline-block size-2.5 rounded-sm"
                                :class="part.color"
                                aria-hidden="true"
                            />
                            {{ part.label }}
                            <span class="font-medium tabular-nums">{{
                                part.amount
                            }}</span
                            >,
                            <span class="text-muted-foreground">{{
                                plural(part.count, 'bill')
                            }}</span>
                        </li>
                    </ul>
                </template>
            </Card>
        </div>

        <Card v-if="refunds.length" class="gap-0 py-0">
            <h2 class="sr-only">Refunds to send</h2>
            <ul class="divide-y">
                <li
                    v-for="refund in refunds"
                    :key="refund.id"
                    class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm"
                >
                    <CircleAlert
                        class="mt-0.5 size-5 shrink-0 self-start text-destructive-foreground"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="font-medium">
                            Refund {{ refund.amount }} to
                            <Link
                                :href="showCustomer(refund.customer.id)"
                                class="underline underline-offset-4"
                                >{{ refund.customer.name }}</Link
                            >
                        </p>
                        <p class="wrap-anywhere text-muted-foreground">
                            Their bill was already paid.
                            <template
                                v-if="
                                    refund.approval &&
                                    refund.approval.status !== 'approved'
                                "
                            >
                                A second person must approve this before anyone
                                sends the money.
                            </template>
                            <template v-else>
                                Send it back in the {{ refund.method }} merchant
                                panel, then record it here.
                            </template>
                            <span class="block">
                                Transaction
                                <span class="font-mono select-all">{{
                                    refund.transaction
                                }}</span>
                            </span>
                        </p>
                    </div>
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
                            v-bind="BillingController.askRefund.form(refund.id)"
                            :options="{ preserveScroll: true }"
                            class="flex flex-wrap items-center gap-2"
                            v-slot="{ processing }"
                        >
                            <span v-if="refund.approval.status === 'declined'"
                                >Declined</span
                            >
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                :disabled="processing"
                            >
                                <Spinner v-if="processing" />
                                Ask for approval
                                <span class="sr-only"
                                    >to refund {{ refund.customer.name }}</span
                                >
                            </Button>
                        </Form>
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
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
        </Card>

        <ListFilters
            id="invoice-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer, mobile or bill number"
            label="Show bills by status"
            :chips="chips"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[44rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Customer</TableHead>
                        <TableHead>Bill</TableHead>
                        <TableHead>{{ dateTitle }}</TableHead>
                        <TableHead class="text-right">Amount</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="invoice in rows" :key="invoice.id">
                        <TableCell class="whitespace-normal">
                            <div class="flex flex-wrap items-center gap-x-2">
                                <Link
                                    :href="showCustomer(invoice.customer.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ invoice.customer.name }}</Link
                                >
                                <StatusBadge
                                    v-if="invoice.customer.status"
                                    :tone="invoice.customer.status.tone"
                                    :label="invoice.customer.status.label"
                                />
                            </div>
                            <a
                                :href="`tel:${invoice.customer.phone}`"
                                class="text-muted-foreground tabular-nums underline-offset-4 hover:underline max-md:underline"
                                >{{ invoice.customer.phone }}</a
                            >
                        </TableCell>
                        <TableCell class="max-md:w-full">
                            <Link
                                :href="show(invoice.id)"
                                class="font-mono underline-offset-4 hover:underline max-md:underline"
                                >{{ invoice.number }}</Link
                            >
                        </TableCell>
                        <TableCell class="max-md:w-full">
                            <div
                                class="font-medium"
                                :class="invoice.state.tone"
                            >
                                {{ invoice.state.label }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ invoice.state.more }}
                            </div>
                        </TableCell>
                        <TableCell
                            data-top
                            class="text-right font-medium tabular-nums"
                            >{{ invoice.total }}</TableCell
                        >
                        <TableCell class="text-right">
                            <Button
                                v-if="canPay && !invoice.paid"
                                variant="outline"
                                size="sm"
                                class="max-md:h-11"
                                @click="collecting = invoice"
                            >
                                <Banknote aria-hidden="true" />
                                Take cash
                                <span class="sr-only"
                                    >from {{ invoice.customer.name }}</span
                                >
                            </Button>
                            <Button
                                v-else
                                variant="outline"
                                size="sm"
                                class="max-md:hidden"
                                as-child
                            >
                                <Link :href="show(invoice.id)">
                                    Open
                                    <span class="sr-only">{{
                                        invoice.number
                                    }}</span>
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!rows.length" :colspan="5">
                        <template v-if="filters.search">
                            No bills match here.
                            <button
                                v-if="filters.status !== ALL"
                                type="button"
                                class="font-medium underline underline-offset-4"
                                @click="status = ALL"
                            >
                                Search all bills
                            </button>
                            <template v-else>Try a shorter search.</template>
                        </template>
                        <template v-else-if="!counts.all">
                            No bills yet. They go out by themselves for active
                            customers.
                        </template>
                        <template v-else>Nothing here right now.</template>
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="invoices" />

        <Dialog v-model:open="cashOpen">
            <DialogContent v-if="collecting" class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Take cash</DialogTitle>
                    <DialogDescription class="wrap-anywhere">
                        {{ collecting.customer.name }}, bill
                        {{ collecting.number }}
                    </DialogDescription>
                </DialogHeader>
                <CashForm
                    :bill-id="collecting.id"
                    :total="collecting.total"
                    @success="collecting = null"
                >
                    <template #intro>
                        <p
                            class="flex flex-wrap items-baseline justify-between gap-x-4 rounded-md bg-muted p-3"
                        >
                            <span class="text-sm text-muted-foreground"
                                >Full amount only</span
                            >
                            <span class="text-xl font-semibold tabular-nums">{{
                                collecting.total
                            }}</span>
                        </p>
                        <p class="text-sm text-muted-foreground">
                            Their paid time moves to the end of this bill's
                            period. This cannot be undone.
                        </p>
                    </template>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                </CashForm>
            </DialogContent>
        </Dialog>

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
                    @success="refunding = null"
                    v-slot="{ errors, processing }"
                >
                    <DialogBody>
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
                    </DialogBody>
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
