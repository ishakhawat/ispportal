<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import { Check, TrendingDown, TrendingUp, TriangleAlert } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import LineGraph from '@/components/LineGraph.vue';
import MeterBar from '@/components/MeterBar.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import { Button } from '@/components/ui/button';
import { Card, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLivePage } from '@/composables/useWhileHere';
import { attentionLooks } from '@/lib/attention';
import type { UsageBar } from '@/lib/usageGraph';
import { usageGraph } from '@/lib/usageGraph';
import { billing, liveMap, reports } from '@/routes/admin';
import { index as customerList } from '@/routes/admin/customers';
import { show as showInvoice } from '@/routes/admin/invoices';
import type { AttentionItem } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    today: string;
    /** Each part is null when this role has no access to it. */
    customers: { active: number; new: number; online: number } | null;
    money: {
        today: string;
        yesterday: string;
        month: string;
        collected: string;
        /** Against the same day of last month; null when nothing came in then. */
        difference: { amount: string; sign: number; day: string } | null;
        overdue: string;
        overdue_count: number;
        last_month: string;
        last_so_far: string;
        /** This month and last month, added up to each day. */
        days: { values: (number | null)[]; texts: string[] }[];
        currency: string;
    } | null;
    payments:
        | {
              id: number;
              invoice_id: number;
              customer: string;
              method: string;
              amount: string;
              at: string;
          }[]
        | null;
    /** The few zones with the most trouble. */
    zones: {
        total: number;
        worst: {
            id: number;
            name: string;
            customers: number;
            online: number;
            trouble: string | null;
        }[];
    } | null;
    attention: AttentionItem[];
    canReport: boolean;
    traffic?: UsageBar[] | null;
}>();

// Routers are checked every 30 seconds. The traffic graph stays as it was loaded.
useLivePage(['today', 'customers', 'zones', 'attention']);
// Adds up two months of payments, so less often.
useLivePage(['money', 'payments'], 5 * 60_000);

type Tile = {
    label: string;
    value: string;
    of?: string;
    note?: string;
    icon?: LucideIcon;
    color?: string;
    href: RouteDefinition<'get'>;
};

const tiles = computed((): Tile[] => {
    const { customers, money } = props;
    const paid = billing({ query: { status: 'paid' } });

    return [
        ...(customers
            ? [
                  {
                      label: 'Online now',
                      value: customers.online.toLocaleString(),
                      of: `of ${customers.active.toLocaleString()}`,
                      note: `${customers.new.toLocaleString()} new ${customers.new === 1 ? 'customer' : 'customers'} this month`,
                      href: props.zones ? liveMap() : customerList(),
                  },
              ]
            : []),
        ...(money
            ? [
                  {
                      label: 'Collected today',
                      value: money.today,
                      note: `${money.yesterday} yesterday`,
                      href: paid,
                  },
                  {
                      label: `Collected in ${money.month}`,
                      value: money.collected,
                      ...change(money.difference),
                      href: props.canReport ? reports() : paid,
                  },
                  {
                      label: 'Overdue',
                      value: money.overdue,
                      note: `${money.overdue_count.toLocaleString()} ${money.overdue_count === 1 ? 'bill' : 'bills'}`,
                      href: billing({ query: { status: 'overdue' } }),
                  },
              ]
            : []),
    ];
});

function change(
    difference: NonNullable<typeof props.money>['difference'],
): Pick<Tile, 'note' | 'icon' | 'color'> {
    if (!difference) {
        return {};
    }

    const { amount, sign, day } = difference;

    if (sign === 0) {
        return { note: `Same as by ${day}` };
    }

    return sign > 0
        ? {
              note: `${amount} more than by ${day}`,
              icon: TrendingUp,
              color: 'text-success',
          }
        : {
              note: `${amount} less than by ${day}`,
              icon: TrendingDown,
              color: 'text-warning',
          };
}

const view = ref(props.customers ? 'traffic' : 'money');
const moneyGraph = computed(() => {
    const { month, last_month, last_so_far, collected, days } = props.money!;

    return {
        series: [{ label: month, main: true }, { label: last_month }],
        points: days.map((day, index) => ({
            name: `Day ${index + 1}`,
            ...day,
        })),
        ticks: days.map((_, index) => String(index + 1)),
        summary: { name: 'Until today', texts: [collected, last_so_far] },
        format: (value: number) =>
            props.money!.currency + value.toLocaleString(),
    };
});
const trafficGraph = computed(() =>
    usageGraph(props.traffic ?? [], 'All 30 days'),
);
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Dashboard"
            :description="today"
            class="mb-0"
        />

        <!-- The gaps show the card's border colour as lines, however the numbers wrap. -->
        <Card v-if="tiles.length" class="overflow-hidden bg-border p-0">
            <ul
                class="grid gap-px"
                :class="tiles.length > 1 && 'grid-cols-2 lg:grid-cols-4'"
            >
                <li v-for="tile in tiles" :key="tile.label" class="grid">
                    <Link
                        :href="tile.href"
                        class="bg-card p-4 text-sm text-muted-foreground transition-colors outline-none hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset md:px-6 md:py-5"
                    >
                        {{ tile.label }}
                        <span
                            class="block text-xl font-semibold text-foreground tabular-nums md:text-2xl"
                        >
                            {{ tile.value }}
                            <span
                                v-if="tile.of"
                                class="text-sm font-normal text-muted-foreground"
                                >{{ tile.of }}</span
                            >
                        </span>
                        <span v-if="tile.note" :class="tile.color">
                            <component
                                :is="tile.icon"
                                v-if="tile.icon"
                                class="inline size-4"
                                aria-hidden="true"
                            />
                            {{ tile.note }}
                        </span>
                    </Link>
                </li>
            </ul>
        </Card>

        <!-- On small screens the columns dissolve into one list: do now, zones, graph, payments. -->
        <div
            class="flex flex-col gap-4 lg:grid lg:items-start"
            :class="
                (zones || payments) &&
                'lg:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]'
            "
        >
            <div class="grid min-w-0 grid-cols-1 gap-4 max-lg:contents">
                <Card class="gap-0 overflow-hidden py-0">
                    <div
                        class="flex items-center justify-between gap-3 px-6 py-4"
                    >
                        <CardTitle>Do now</CardTitle>
                        <p
                            v-if="attention.length"
                            class="text-sm text-muted-foreground"
                        >
                            {{ attention.length }}
                            {{ attention.length === 1 ? 'thing' : 'things' }}
                        </p>
                    </div>
                    <ul v-if="attention.length" class="divide-y border-t">
                        <li
                            v-for="item in attention"
                            :key="item.key"
                            class="flex items-center gap-3 px-6 py-3.5 text-sm max-sm:flex-wrap sm:gap-4"
                            :class="
                                item.tone === 'danger' && 'bg-destructive/10'
                            "
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-lg"
                                :class="
                                    item.tone === 'danger'
                                        ? 'bg-card text-destructive-foreground'
                                        : 'bg-muted'
                                "
                            >
                                <component
                                    :is="attentionLooks[item.kind].icon"
                                    class="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div class="min-w-0 flex-1 wrap-anywhere">
                                <p class="font-medium">{{ item.title }}</p>
                                <p class="text-muted-foreground">
                                    {{ item.text }}
                                </p>
                            </div>
                            <Button
                                v-if="item.url"
                                variant="outline"
                                class="max-md:h-11 max-sm:w-full"
                                as-child
                            >
                                <Link :href="item.url">
                                    {{ attentionLooks[item.kind].go }}
                                    <span class="sr-only"
                                        >: {{ item.title }}</span
                                    >
                                </Link>
                            </Button>
                        </li>
                    </ul>
                    <div
                        v-else
                        class="flex items-center gap-3 border-t px-6 py-5 text-sm"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-success/10 text-success"
                        >
                            <Check class="size-4.5" aria-hidden="true" />
                        </span>
                        Nothing needs you right now.
                    </div>
                </Card>

                <Card
                    v-if="customers || money"
                    class="gap-4 p-5 max-lg:order-2 md:p-6"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <CardTitle>{{
                            view === 'money'
                                ? 'Money collected'
                                : 'Traffic, last 30 days'
                        }}</CardTitle>
                        <SegmentedChoice
                            v-if="customers && money"
                            v-model="view"
                            name="graph"
                            label="Show the graph"
                            :options="[
                                { value: 'traffic', label: 'Traffic' },
                                { value: 'money', label: 'Money' },
                            ]"
                            class="max-sm:w-full"
                        />
                    </div>
                    <LineGraph
                        v-if="view === 'money'"
                        v-bind="moneyGraph"
                        label="Money collected, this month and last month"
                    />
                    <Deferred v-else data="traffic">
                        <template #fallback>
                            <Skeleton class="h-81 w-full" />
                        </template>
                        <LineGraph
                            v-if="traffic"
                            v-bind="trafficGraph"
                            label="Traffic, last 30 days"
                        />
                    </Deferred>
                </Card>
            </div>
            <div
                v-if="zones || payments"
                class="grid min-w-0 grid-cols-1 gap-4 max-lg:contents"
            >
                <Card
                    v-if="zones"
                    class="gap-0 overflow-hidden py-0 max-lg:order-1"
                >
                    <div
                        class="flex items-center justify-between gap-3 px-6 py-4"
                    >
                        <CardTitle>Zones</CardTitle>
                        <Link
                            :href="liveMap()"
                            class="text-sm font-medium text-primary underline-offset-4 hover:underline"
                            >Live map</Link
                        >
                    </div>
                    <ul class="divide-y border-t text-sm">
                        <li v-for="zone in zones.worst" :key="zone.id">
                            <Link
                                :href="liveMap({ query: { pop: zone.id } })"
                                class="grid gap-2 px-6 py-3.5 transition-colors outline-none hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            >
                                <span class="flex justify-between gap-3">
                                    <span
                                        class="min-w-0 truncate font-medium"
                                        >{{ zone.name }}</span
                                    >
                                    <span
                                        class="flex shrink-0 items-center gap-1.5 tabular-nums"
                                        :class="
                                            zone.trouble
                                                ? 'text-destructive-foreground'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        <template v-if="zone.trouble">
                                            <TriangleAlert
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            {{ zone.trouble }},
                                        </template>
                                        {{ zone.online.toLocaleString() }} of
                                        {{ zone.customers.toLocaleString() }}
                                        <span class="sr-only">online</span>
                                    </span>
                                </span>
                                <MeterBar
                                    :percent="
                                        (zone.online /
                                            Math.max(1, zone.customers)) *
                                        100
                                    "
                                />
                            </Link>
                        </li>
                        <li
                            v-if="!zones.total"
                            class="px-6 py-5 text-muted-foreground"
                        >
                            No zones yet.
                        </li>
                        <li v-else-if="zones.total > zones.worst.length">
                            <Link
                                :href="liveMap()"
                                class="block px-6 py-3.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                                >{{
                                    (
                                        zones.total - zones.worst.length
                                    ).toLocaleString()
                                }}
                                more on the live map</Link
                            >
                        </li>
                    </ul>
                </Card>

                <Card
                    v-if="payments"
                    class="gap-0 overflow-hidden py-0 max-lg:order-3"
                >
                    <div
                        class="flex items-center justify-between gap-3 px-6 py-4"
                    >
                        <CardTitle>Latest payments</CardTitle>
                        <Link
                            :href="billing({ query: { status: 'all' } })"
                            class="text-sm font-medium text-primary underline-offset-4 hover:underline"
                            >All bills</Link
                        >
                    </div>
                    <ul class="divide-y border-t text-sm">
                        <li v-for="payment in payments" :key="payment.id">
                            <Link
                                :href="showInvoice(payment.invoice_id)"
                                class="flex items-center justify-between gap-3 px-6 py-3 transition-colors outline-none hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate font-medium">{{
                                        payment.customer
                                    }}</span>
                                    <span class="text-muted-foreground"
                                        >{{ payment.method }},
                                        {{ payment.at }}</span
                                    >
                                </span>
                                <span
                                    class="shrink-0 font-medium tabular-nums"
                                    >{{ payment.amount }}</span
                                >
                            </Link>
                        </li>
                        <li
                            v-if="!payments.length"
                            class="px-6 py-5 text-muted-foreground"
                        >
                            No payments yet.
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    </div>
</template>
