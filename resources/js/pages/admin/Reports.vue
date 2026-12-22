<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import SelectField from '@/components/SelectField.vue';
import StatTiles from '@/components/StatTiles.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { reports } from '@/routes/admin';
import { bills, payments } from '@/routes/admin/reports';
import type { Option } from '@/types';

type Row = { count: number; amount: string };

const props = defineProps<{
    month: string;
    months: Option[];
    totals: { active: number; joined: number; left: number };
    /** Null when this role has no access to Invoices & payments. */
    money: {
        billed: string;
        collected: string;
        unpaid: string;
        paid_percent: number | null;
        monthly_value: string;
        average: string;
        methods: (Row & { method: string })[];
        ageing: (Row & { label: string })[];
    } | null;
    pops: {
        id: number;
        name: string;
        region: string;
        active: number;
        joined: number;
        left: number;
        money: {
            billed: string;
            paid_percent: number | null;
            collected: string;
            unpaid: string;
        } | null;
    }[];
}>();

const month = computed({
    get: () => props.month,
    set: (value) =>
        router.get(
            reports.url({ query: { month: value } }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        ),
});

const percent = (value: number | null) => (value === null ? '—' : `${value}%`);

const customerTiles = computed(() => [
    { label: 'Active now', value: props.totals.active.toLocaleString() },
    {
        label: 'Joined in the month',
        value: props.totals.joined.toLocaleString(),
    },
    { label: 'Left in the month', value: props.totals.left.toLocaleString() },
]);

const moneyTiles = computed(() =>
    props.money
        ? [
              {
                  label: 'Billed in the month',
                  value: props.money.billed,
                  of: `${percent(props.money.paid_percent)} paid`,
              },
              {
                  label: 'Collected in the month',
                  value: props.money.collected,
              },
              { label: 'Unpaid now', value: props.money.unpaid },
              {
                  label: 'Monthly value of active customers',
                  value: props.money.monthly_value,
                  of: `${props.money.average} each`,
              },
          ]
        : [],
);
</script>

<template>
    <Head title="Reports" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Reports"
            description="One month at a time, for the areas you look after."
            class="mb-0"
        >
            <SelectField
                id="report-month"
                v-model="month"
                label="Month"
                :options="months"
                class="w-full sm:w-52"
            />
        </Heading>

        <StatTiles :tiles="customerTiles" />

        <template v-if="money">
            <StatTiles :tiles="moneyTiles" />

            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
                <Card class="gap-2 pb-2">
                    <CardHeader>
                        <CardTitle>Unpaid bills today, by age</CardTitle>
                    </CardHeader>
                    <Table
                        class="[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead>Due</TableHead>
                                <TableHead class="text-right">Bills</TableHead>
                                <TableHead class="text-right">Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody class="tabular-nums">
                            <TableRow
                                v-for="row in money.ageing"
                                :key="row.label"
                            >
                                <TableCell>{{ row.label }}</TableCell>
                                <TableCell class="text-right">{{
                                    row.count.toLocaleString()
                                }}</TableCell>
                                <TableCell class="text-right font-medium">{{
                                    row.amount
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </Card>

                <Card class="gap-2 pb-2">
                    <CardHeader>
                        <CardTitle>Collected, by payment method</CardTitle>
                    </CardHeader>
                    <Table
                        class="[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead>Method</TableHead>
                                <TableHead class="text-right"
                                    >Payments</TableHead
                                >
                                <TableHead class="text-right">Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody class="tabular-nums">
                            <TableRow
                                v-for="row in money.methods"
                                :key="row.method"
                            >
                                <TableCell>{{ row.method }}</TableCell>
                                <TableCell class="text-right">{{
                                    row.count.toLocaleString()
                                }}</TableCell>
                                <TableCell class="text-right font-medium">{{
                                    row.amount
                                }}</TableCell>
                            </TableRow>
                            <TableEmpty
                                v-if="!money.methods.length"
                                :colspan="3"
                            >
                                No payments in this month.
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </Card>
            </div>
        </template>

        <Card class="gap-2 overflow-hidden pb-0">
            <CardHeader>
                <CardTitle>By POP</CardTitle>
            </CardHeader>
            <Table
                class="[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                :class="money ? 'min-w-[54rem]' : 'min-w-[28rem]'"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>POP</TableHead>
                        <TableHead class="text-right">Active now</TableHead>
                        <TableHead class="text-right">Joined</TableHead>
                        <TableHead class="text-right">Left</TableHead>
                        <template v-if="money">
                            <TableHead class="text-right">Billed</TableHead>
                            <TableHead class="text-right">Paid</TableHead>
                            <TableHead class="text-right">Collected</TableHead>
                            <TableHead class="text-right">Unpaid now</TableHead>
                        </template>
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableRow v-for="pop in pops" :key="pop.id">
                        <TableCell>
                            <span class="font-medium">{{ pop.name }}</span>
                            <div class="text-muted-foreground">
                                {{ pop.region }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right">{{
                            pop.active.toLocaleString()
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            pop.joined.toLocaleString()
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            pop.left.toLocaleString()
                        }}</TableCell>
                        <template v-if="pop.money">
                            <TableCell class="text-right">{{
                                pop.money.billed
                            }}</TableCell>
                            <TableCell class="text-right">{{
                                percent(pop.money.paid_percent)
                            }}</TableCell>
                            <TableCell class="text-right">{{
                                pop.money.collected
                            }}</TableCell>
                            <TableCell class="text-right">{{
                                pop.money.unpaid
                            }}</TableCell>
                        </template>
                    </TableRow>
                    <TableEmpty v-if="!pops.length" :colspan="money ? 8 : 4">
                        No POPs in your area yet.
                    </TableEmpty>
                </TableBody>
            </Table>
        </Card>

        <Card v-if="money">
            <CardHeader>
                <CardTitle>Download for Excel</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <p class="text-sm text-muted-foreground">
                    Bills list the VAT of each bill, for the VAT return.
                    Payments list each transaction ID, to match with the bank
                    and gateway statements. Both hold customer names: share them
                    with care.
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button variant="outline" as-child>
                        <a :href="bills.url(month)" download>
                            <Download aria-hidden="true" />
                            Bills and VAT
                        </a>
                    </Button>
                    <Button variant="outline" as-child>
                        <a :href="payments.url(month)" download>
                            <Download aria-hidden="true" />
                            Payments
                        </a>
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
