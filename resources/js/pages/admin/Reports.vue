<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Download,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import LineGraph from '@/components/LineGraph.vue';
import ListTable from '@/components/ListTable.vue';
import MeterBar from '@/components/MeterBar.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import SelectField from '@/components/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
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

type MoneyPoint = {
    name: string;
    label: string;
    billed: number;
    collected: number;
    billed_text: string;
    collected_text: string;
};
type Row = { count: number; amount: string; value: number };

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
        /** Six months, the picked one last. */
        trend: MoneyPoint[];
        /** Each day of the picked month, up to today. */
        days: MoneyPoint[];
        currency: string;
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

/** The list is newest first. */
const position = computed(() =>
    props.months.findIndex((option) => option.value === props.month),
);
const step = (by: number) => {
    month.value = props.months[position.value + by].value;
};

const percent = (value: number | null) => (value === null ? '—' : `${value}%`);

const change = computed(() => {
    const net = props.totals.joined - props.totals.left;

    return `${net > 0 ? '+' : net < 0 ? '−' : ''}${Math.abs(net).toLocaleString()}`;
});

const movement = (row: { joined: number; left: number }) =>
    [
        row.joined && `${row.joined.toLocaleString()} joined`,
        row.left && `${row.left.toLocaleString()} left`,
    ]
        .filter(Boolean)
        .join(', ');

/** The month before, beside a month that may not be over yet. */
const before = computed(() => {
    const last = props.money?.trend.at(-2);

    return last
        ? `${position.value === 0 ? 'All of ' : ''}${last.name}: ${last.collected_text}`
        : '';
});

const toPoint = (p: MoneyPoint) => ({
    name: p.name,
    // Paisa to whole money, so the scale has round steps.
    values: [p.billed / 100, p.collected / 100],
    texts: [p.billed_text, p.collected_text],
});
const view = ref('days');
const graph = computed(() => {
    const { trend, days } = props.money!;

    if (view.value === 'months') {
        return {
            points: trend.map(toPoint),
            ticks: trend.map((p) => p.label),
        };
    }

    const [year, number] = props.month.split('-').map(Number);
    const length = new Date(year, number, 0).getDate();
    const name = trend[trend.length - 1].label;

    return {
        points: days.map(toPoint),
        ticks: Array.from({ length }, (_, index) => `${index + 1} ${name}`),
    };
});

const biggest = computed(() =>
    Math.max(1, ...(props.money?.methods.map((row) => row.value) ?? [])),
);

const ageColors = [
    'bg-chart-5/60',
    'bg-warning',
    'bg-destructive/60',
    'bg-destructive/80',
    'bg-destructive',
];
const unpaid = computed(() =>
    (props.money?.ageing ?? [])
        .map((row, index) => ({ ...row, color: ageColors[index] }))
        .filter((row) => row.count > 0),
);
/** The first two bands are "not due yet" and "1–30 days late". */
const nothingOld = computed(
    () => !props.money?.ageing.slice(2).some((row) => row.count > 0),
);
</script>

<template>
    <Head title="Reports" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Reports"
            description="For the areas you look after."
            class="mb-0"
        >
            <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                <div class="flex flex-1 gap-2">
                    <Button
                        variant="outline"
                        size="icon"
                        class="max-md:size-11"
                        aria-label="Month before"
                        :disabled="position === months.length - 1"
                        @click="step(1)"
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Button>
                    <SelectField
                        id="report-month"
                        v-model="month"
                        label="Month"
                        :options="months"
                        class="flex-1 sm:w-44 sm:flex-none max-md:[&_button]:h-11! [&_label]:sr-only"
                    />
                    <Button
                        variant="outline"
                        size="icon"
                        class="max-md:size-11"
                        aria-label="Next month"
                        :disabled="position === 0"
                        @click="step(-1)"
                    >
                        <ChevronRight aria-hidden="true" />
                    </Button>
                </div>
                <DropdownMenu v-if="money">
                    <DropdownMenuTrigger as-child>
                        <Button class="max-md:h-11 max-sm:w-full">
                            <Download aria-hidden="true" />
                            Download
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-72">
                        <DropdownMenuItem
                            as-child
                            class="cursor-pointer flex-col items-start gap-0.5 py-2.5"
                        >
                            <a :href="bills.url(month)" download>
                                <span class="font-medium">Bills and VAT</span>
                                <span class="text-muted-foreground"
                                    >Every bill, for the VAT return</span
                                >
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            as-child
                            class="cursor-pointer flex-col items-start gap-0.5 py-2.5"
                        >
                            <a :href="payments.url(month)" download>
                                <span class="font-medium">Payments</span>
                                <span class="text-muted-foreground"
                                    >With transaction IDs, to match with bank
                                    statements</span
                                >
                            </a>
                        </DropdownMenuItem>
                        <p
                            class="border-t px-2 pt-2 pb-1 text-xs text-muted-foreground"
                        >
                            Excel files with customer names. Share them with
                            care.
                        </p>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </Heading>

        <h2 class="mt-2 text-base font-semibold">
            In {{ months[position]?.label }}
        </h2>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <template v-if="money">
                <Card class="gap-1 p-5">
                    <h3 class="text-sm text-muted-foreground">Billed</h3>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money.billed }}
                    </p>
                    <template v-if="money.paid_percent !== null">
                        <MeterBar :percent="money.paid_percent" class="my-1" />
                        <p class="text-sm text-muted-foreground">
                            {{ money.paid_percent }}% paid so far
                        </p>
                    </template>
                    <p v-else class="text-sm text-muted-foreground">
                        No bills in this month
                    </p>
                </Card>
                <Card class="gap-1 p-5">
                    <h3 class="text-sm text-muted-foreground">Collected</h3>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money.collected }}
                    </p>
                    <p class="text-sm text-muted-foreground tabular-nums">
                        {{ before }}
                    </p>
                </Card>
            </template>
            <Card class="gap-1 p-5">
                <h3 class="text-sm text-muted-foreground">Customers</h3>
                <p class="text-2xl font-semibold tabular-nums">{{ change }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ movement(totals) || 'Nobody joined or left' }}
                </p>
            </Card>
        </div>

        <div v-if="money" class="grid gap-4 xl:grid-cols-3">
            <Card class="gap-4 p-5 xl:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle>Billed and collected</CardTitle>
                    <SegmentedChoice
                        v-model="view"
                        name="graph"
                        label="Show the graph"
                        :options="[
                            { value: 'days', label: 'By day' },
                            { value: 'months', label: '6 months' },
                        ]"
                        class="max-sm:w-full"
                    />
                </div>
                <LineGraph
                    v-bind="graph"
                    label="Billed and collected"
                    :series="[
                        { label: 'Billed' },
                        { label: 'Collected', main: true },
                    ]"
                    :summary="toPoint(money.trend[money.trend.length - 1])"
                    :format="
                        (value) => money!.currency + value.toLocaleString()
                    "
                />
            </Card>
            <Card class="gap-4 p-5">
                <CardTitle>How customers paid</CardTitle>
                <ul v-if="money.methods.length" class="grid gap-4 text-sm">
                    <li
                        v-for="row in money.methods"
                        :key="row.method"
                        class="grid gap-1.5"
                    >
                        <div class="flex justify-between gap-3">
                            <span>
                                {{ row.method }}
                                <span class="block text-muted-foreground">
                                    {{ row.count.toLocaleString() }}
                                    {{
                                        row.count === 1 ? 'payment' : 'payments'
                                    }}
                                </span>
                            </span>
                            <span class="font-medium tabular-nums">{{
                                row.amount
                            }}</span>
                        </div>
                        <MeterBar :percent="(row.value / biggest) * 100" />
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    No payments in this month.
                </p>
            </Card>
        </div>

        <div class="mt-2">
            <h2 class="text-base font-semibold">Right now</h2>
            <p class="text-sm text-muted-foreground">
                Today's figures, whichever month you pick.
            </p>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card class="gap-1 p-5">
                <h3 class="text-sm text-muted-foreground">Active customers</h3>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ totals.active.toLocaleString() }}
                </p>
                <template v-if="money">
                    <h3
                        class="mt-3 border-t pt-4 text-sm text-muted-foreground"
                    >
                        Worth each month
                    </h3>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money.monthly_value }}
                    </p>
                    <p class="text-sm text-muted-foreground tabular-nums">
                        {{ money.average }} for each customer
                    </p>
                </template>
            </Card>

            <Card v-if="money" class="gap-1 p-5">
                <h3 class="text-sm text-muted-foreground">Unpaid bills</h3>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ money.unpaid }}
                </p>
                <template v-if="unpaid.length">
                    <div
                        class="my-3 flex h-2 gap-0.5 overflow-hidden rounded-full"
                        aria-hidden="true"
                    >
                        <div
                            v-for="row in unpaid"
                            :key="row.label"
                            class="min-w-1"
                            :class="row.color"
                            :style="{ flexGrow: row.value }"
                        />
                    </div>
                    <ul class="grid gap-2 text-sm">
                        <li
                            v-for="row in unpaid"
                            :key="row.label"
                            class="flex justify-between gap-3"
                        >
                            <span>
                                <span
                                    class="mr-1.5 inline-block size-2.5 rounded-sm"
                                    :class="row.color"
                                    aria-hidden="true"
                                />
                                {{ row.label }}
                                <span class="text-muted-foreground">
                                    {{ row.count.toLocaleString() }}
                                    {{ row.count === 1 ? 'bill' : 'bills' }}
                                </span>
                            </span>
                            <span class="font-medium tabular-nums">{{
                                row.amount
                            }}</span>
                        </li>
                    </ul>
                </template>
                <p
                    v-if="nothingOld"
                    class="mt-2 flex items-center gap-1.5 text-sm text-success"
                >
                    <Check class="size-4 shrink-0" aria-hidden="true" />
                    {{
                        unpaid.length
                            ? 'Nothing more than 30 days late'
                            : 'Every bill is paid'
                    }}
                </p>
            </Card>
        </div>

        <Card class="gap-3 overflow-hidden pt-5 pb-0">
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-4 px-5"
            >
                <CardTitle>By POP</CardTitle>
                <p v-if="money" class="text-sm text-muted-foreground">
                    Most unpaid first
                </p>
            </div>
            <ListTable
                class="[--list-padding:1.25rem] [&_td:first-child]:pl-5 [&_td:last-child]:pr-5 [&_th:first-child]:pl-5 [&_th:last-child]:pr-5"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>POP</TableHead>
                        <TableHead class="text-right">Active now</TableHead>
                        <template v-if="money">
                            <TableHead class="text-right">Billed</TableHead>
                            <TableHead class="text-right">Collected</TableHead>
                            <TableHead class="text-right">Paid</TableHead>
                            <TableHead class="text-right">Unpaid now</TableHead>
                        </template>
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableRow v-for="pop in pops" :key="pop.id">
                        <TableCell>
                            <div class="font-medium">{{ pop.name }}</div>
                            <div class="text-muted-foreground">
                                {{ pop.region }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right" data-label="Active now">
                            {{ pop.active.toLocaleString() }}
                            <span
                                v-if="movement(pop)"
                                class="text-muted-foreground max-md:before:content-['('] max-md:after:content-[')'] md:block"
                                >{{ movement(pop) }}</span
                            >
                        </TableCell>
                        <template v-if="pop.money">
                            <TableCell class="text-right" data-label="Billed">{{
                                pop.money.billed
                            }}</TableCell>
                            <TableCell
                                class="text-right"
                                data-label="Collected"
                                >{{ pop.money.collected }}</TableCell
                            >
                            <TableCell class="text-right" data-label="Paid">
                                {{ percent(pop.money.paid_percent) }}
                                <MeterBar
                                    v-if="pop.money.paid_percent !== null"
                                    :percent="pop.money.paid_percent"
                                    class="mt-1 ml-auto h-1.5 w-16 max-md:hidden"
                                />
                            </TableCell>
                            <TableCell
                                class="text-right font-medium"
                                data-label="Unpaid now"
                                data-top
                                >{{ pop.money.unpaid }}</TableCell
                            >
                        </template>
                    </TableRow>
                    <TableEmpty v-if="!pops.length" :colspan="money ? 6 : 2">
                        No POPs in your area yet.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>
    </div>
</template>
