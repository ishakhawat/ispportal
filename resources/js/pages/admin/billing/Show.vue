<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Banknote } from '@lucide/vue';
import BillingController from '@/actions/App/Http/Controllers/Admin/BillingController';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as showCustomer } from '@/routes/admin/customers';
import type { StatusValue } from '@/types';

defineProps<{
    invoice: {
        id: number;
        number: string | null;
        total: string;
        due: string;
        status: StatusValue;
        period: string;
        issued: string;
        subtotal: string;
        vat: string | null;
        vat_included: boolean;
        lines: { id: number; description: string; amount: string }[];
        payments: {
            id: number;
            method: string;
            reference: string | null;
            amount: string;
            by: string | null;
            at: string;
        }[];
        customer: {
            id: number;
            code: string | null;
            name: string;
            phone: string;
            address: string;
            paid_until: string | null;
        };
    };
    canPay: boolean;
    company: string;
    footer: string | null;
    vatNumber: string | null;
}>();
</script>

<template>
    <Head :title="`Bill ${invoice.number}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            :title="`Bill ${invoice.number}`"
            :description="`${invoice.period} · issued ${invoice.issued} · due ${invoice.due}`"
            class="mb-0"
        >
            <StatusBadge
                :tone="invoice.status.tone"
                :label="invoice.status.label"
            />
        </Heading>

        <div class="grid gap-4 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>{{ company }}</CardTitle>
                    <CardDescription v-if="vatNumber">
                        VAT registration {{ vatNumber }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="px-0">
                    <Table
                        class="[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead>Description</TableHead>
                                <TableHead class="text-right">Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="line in invoice.lines"
                                :key="line.id"
                            >
                                <TableCell class="whitespace-normal">{{
                                    line.description
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    line.amount
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                        <TableFooter>
                            <TableRow
                                v-if="invoice.vat && !invoice.vat_included"
                            >
                                <TableCell>Subtotal</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    invoice.subtotal
                                }}</TableCell>
                            </TableRow>
                            <TableRow v-if="invoice.vat">
                                <TableCell>
                                    VAT{{
                                        invoice.vat_included
                                            ? ' (included)'
                                            : ''
                                    }}
                                </TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    invoice.vat
                                }}</TableCell>
                            </TableRow>
                            <TableRow>
                                <TableCell class="font-semibold"
                                    >Total</TableCell
                                >
                                <TableCell
                                    class="text-right font-semibold tabular-nums"
                                    >{{ invoice.total }}</TableCell
                                >
                            </TableRow>
                        </TableFooter>
                    </Table>
                    <p
                        v-if="footer"
                        class="mt-4 px-6 text-sm whitespace-pre-line text-muted-foreground"
                    >
                        {{ footer }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Customer</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-3 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Name</dt>
                            <dd>
                                <Link
                                    :href="showCustomer(invoice.customer.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ invoice.customer.name }}</Link
                                >
                                <span class="text-muted-foreground">
                                    · {{ invoice.customer.code }}</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Mobile</dt>
                            <dd class="tabular-nums">
                                {{ invoice.customer.phone }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Address</dt>
                            <dd>{{ invoice.customer.address }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Paid until</dt>
                            <dd>{{ invoice.customer.paid_until ?? '—' }}</dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card v-if="canPay" class="lg:col-span-3">
                <CardHeader>
                    <CardTitle>Record cash payment</CardTitle>
                    <CardDescription>
                        Only the full amount, {{ invoice.total }}. Their paid
                        time moves to the end of this bill's period.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Form
                        v-bind="BillingController.pay.form(invoice.id)"
                        class="flex flex-wrap items-end gap-4"
                        :options="{ preserveScroll: true }"
                        v-slot="{ errors, processing }"
                    >
                        <div class="min-w-0 flex-1 sm:max-w-xs">
                            <TextField
                                id="payment-reference"
                                label="Receipt number (optional)"
                                name="reference"
                                maxlength="100"
                                :error="errors.reference ?? errors.invoice"
                            />
                        </div>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            <Banknote v-else aria-hidden="true" />
                            Received {{ invoice.total }}
                        </Button>
                    </Form>
                </CardContent>
            </Card>

            <Card v-if="invoice.payments.length" class="lg:col-span-3">
                <CardHeader>
                    <CardTitle>Payments</CardTitle>
                </CardHeader>
                <CardContent class="px-0">
                    <Table
                        class="min-w-[36rem] [&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead>When</TableHead>
                                <TableHead>Method</TableHead>
                                <TableHead>Reference</TableHead>
                                <TableHead>Received by</TableHead>
                                <TableHead class="text-right">Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="payment in invoice.payments"
                                :key="payment.id"
                            >
                                <TableCell>{{ payment.at }}</TableCell>
                                <TableCell>{{ payment.method }}</TableCell>
                                <TableCell class="font-mono">{{
                                    payment.reference ?? '—'
                                }}</TableCell>
                                <TableCell>{{ payment.by ?? '—' }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    payment.amount
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
