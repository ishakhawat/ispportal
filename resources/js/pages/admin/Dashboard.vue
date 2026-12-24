<script setup lang="ts">
import { Deferred, Form, Head, Link, usePoll } from '@inertiajs/vue3';
import { ChevronRight, Plus, Search } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import LineGraph from '@/components/LineGraph.vue';
import ListTable from '@/components/ListTable.vue';
import StatTiles from '@/components/StatTiles.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { UsageBar } from '@/lib/usageGraph';
import { usageGraph } from '@/lib/usageGraph';
import { billing, network } from '@/routes/admin';
import {
    create as createCustomer,
    index as customersIndex,
} from '@/routes/admin/customers';
import { show as showInvoice } from '@/routes/admin/invoices';
import type { StatusValue } from '@/types';

const props = defineProps<{
    today: string;
    /** Each part is null when this role has no access to it. */
    customers: {
        active: number;
        new: number;
        online: number;
        expiring: number;
    } | null;
    money: { collected: string; billed: string } | null;
    payments:
        | {
              id: number;
              invoice_id: number;
              customer: { name: string; code: string | null };
              method: string;
              amount: string;
              at: string;
          }[]
        | null;
    routers:
        | {
              id: number;
              name: string;
              pop: string;
              status: StatusValue;
              cpu_load: number | null;
              sessions: number | null;
          }[]
        | null;
    attention: {
        title: string;
        text: string;
        tone: StatusValue['tone'];
        url: string | null;
    }[];
    canCreate: boolean;
    traffic?: UsageBar[] | null;
}>();

// Routers are checked every 30 seconds. The traffic chart stays as it was loaded.
usePoll(30000, {
    only: ['today', 'customers', 'money', 'payments', 'routers', 'attention'],
});

const tiles = computed(() => [
    ...(props.customers
        ? [
              {
                  label: 'Active customers',
                  value: props.customers.active.toLocaleString(),
                  of: `+${props.customers.new.toLocaleString()} new this month`,
              },
              {
                  label: 'Online now',
                  value: props.customers.online.toLocaleString(),
              },
          ]
        : []),
    ...(props.money
        ? [
              {
                  label: 'Collected this month',
                  value: props.money.collected,
                  of: `${props.money.billed} billed`,
              },
          ]
        : []),
    ...(props.customers
        ? [
              {
                  label: 'Paid time ends in 3 days',
                  value: props.customers.expiring.toLocaleString(),
              },
          ]
        : []),
]);

const graph = computed(() => usageGraph(props.traffic ?? [], 'All 30 days'));

const badges: Record<StatusValue['tone'], string> = {
    danger: 'Urgent',
    warning: 'To do',
    info: 'Note',
    success: 'Done',
    neutral: 'Note',
};
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading :level="1" title="Dashboard" :description="today" class="mb-0">
            <div v-if="customers" class="flex w-full gap-2 sm:w-auto">
                <Form
                    v-bind="customersIndex.form()"
                    class="relative flex-1 sm:w-72"
                    role="search"
                >
                    <Search
                        class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        name="search"
                        type="search"
                        maxlength="100"
                        class="pl-9"
                        aria-label="Find a customer"
                        placeholder="Name, mobile, ID or login"
                    />
                </Form>
                <Button v-if="canCreate" as-child>
                    <Link :href="createCustomer()">
                        <Plus aria-hidden="true" />
                        Add customer
                    </Link>
                </Button>
            </div>
        </Heading>

        <StatTiles v-if="tiles.length" :tiles="tiles" />

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
            <div class="grid grid-cols-1 gap-4 lg:col-span-2">
                <Card v-if="customers">
                    <CardHeader>
                        <CardTitle>Traffic, last 30 days</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Deferred data="traffic">
                            <template #fallback>
                                <Skeleton class="h-81 w-full" />
                            </template>
                            <LineGraph
                                v-if="traffic"
                                v-bind="graph"
                                label="Traffic, last 30 days"
                            />
                        </Deferred>
                    </CardContent>
                </Card>

                <Card v-if="payments" class="gap-2 pb-0">
                    <CardHeader>
                        <CardTitle>Latest payments</CardTitle>
                        <CardAction>
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="
                                        billing({ query: { status: 'all' } })
                                    "
                                    >All bills</Link
                                >
                            </Button>
                        </CardAction>
                    </CardHeader>
                    <ListTable
                        class="min-w-[32rem] [--list-padding:1.5rem] [&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead>Customer</TableHead>
                                <TableHead>Method</TableHead>
                                <TableHead>When</TableHead>
                                <TableHead class="text-right">Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="payment in payments"
                                :key="payment.id"
                            >
                                <TableCell>
                                    <Link
                                        :href="showInvoice(payment.invoice_id)"
                                        class="font-medium underline-offset-4 hover:underline"
                                        >{{ payment.customer.name }}</Link
                                    >
                                    <div class="text-muted-foreground">
                                        {{ payment.customer.code }}
                                    </div>
                                </TableCell>
                                <TableCell>{{ payment.method }}</TableCell>
                                <TableCell>{{ payment.at }}</TableCell>
                                <TableCell
                                    data-top
                                    class="text-right font-medium tabular-nums"
                                    >{{ payment.amount }}</TableCell
                                >
                            </TableRow>
                            <TableEmpty v-if="!payments.length" :colspan="4">
                                No payments yet.
                            </TableEmpty>
                        </TableBody>
                    </ListTable>
                </Card>
            </div>

            <!-- First on phones, where the columns stack. -->
            <div class="grid grid-cols-1 gap-4 max-lg:-order-1">
                <Card>
                    <CardHeader>
                        <CardTitle>Needs attention</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul v-if="attention.length" class="grid gap-2">
                            <li v-for="item in attention" :key="item.title">
                                <component
                                    :is="item.url ? Link : 'div'"
                                    :href="item.url"
                                    class="flex items-center gap-3 rounded-lg border p-3"
                                    :class="{ 'hover:bg-accent': item.url }"
                                >
                                    <span class="grid min-w-0 flex-1 gap-1">
                                        <StatusBadge
                                            :tone="item.tone"
                                            :label="badges[item.tone]"
                                            class="justify-self-start"
                                        />
                                        <span class="font-medium">{{
                                            item.title
                                        }}</span>
                                        <span
                                            class="text-sm text-muted-foreground"
                                            >{{ item.text }}</span
                                        >
                                    </span>
                                    <ChevronRight
                                        v-if="item.url"
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </component>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            Nothing needs you right now.
                        </p>
                    </CardContent>
                </Card>

                <Card v-if="routers">
                    <CardHeader>
                        <CardTitle>Routers</CardTitle>
                        <CardAction>
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="network()">Open</Link>
                            </Button>
                        </CardAction>
                    </CardHeader>
                    <CardContent>
                        <ul v-if="routers.length" class="divide-y">
                            <li
                                v-for="router in routers"
                                :key="router.id"
                                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0"
                            >
                                <div class="min-w-0">
                                    <p class="font-medium">{{ router.name }}</p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ router.pop
                                        }}<template
                                            v-if="router.sessions !== null"
                                        >
                                            ·
                                            {{
                                                router.sessions.toLocaleString()
                                            }}
                                            online</template
                                        ><template
                                            v-if="router.cpu_load !== null"
                                        >
                                            · CPU {{ router.cpu_load }}%
                                        </template>
                                    </p>
                                </div>
                                <StatusBadge
                                    :tone="router.status.tone"
                                    :label="router.status.label"
                                />
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            No routers yet.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
