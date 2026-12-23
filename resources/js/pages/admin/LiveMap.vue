<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import SlippyMap from '@/components/SlippyMap.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { liveMap } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import { index as pops } from '@/routes/admin/pops';
import type { StatusValue } from '@/types';

type Pop = {
    id: number;
    name: string;
    region: string;
    latitude: number | null;
    longitude: number | null;
    customers: number;
    online: number;
    router_down: boolean;
    outage: { dropped: number; since: string; hint: string } | null;
};

type Customer = {
    id: number;
    name: string;
    code: string | null;
    latitude: number;
    longitude: number;
    /** Null for a static IP, which does not report. */
    online: boolean | null;
};

const props = defineProps<{
    pops: Pop[];
    /** The POP whose customers are on the map. */
    chosen: number | null;
    customers: Customer[];
    recent: {
        id: number;
        pop: string;
        dropped: number;
        started: string;
        lasted: string;
    }[];
    tiles: { url: string; credit: string };
}>();

usePoll(30000, { only: ['pops', 'customers', 'recent'] });

const down = computed(() => props.pops.filter((pop) => pop.outage));

const popPoints = computed(() =>
    props.pops.flatMap((pop) =>
        pop.latitude === null || pop.longitude === null
            ? []
            : [
                  {
                      key: `pop-${pop.id}`,
                      latitude: pop.latitude,
                      longitude: pop.longitude,
                      pop,
                      customer: null,
                  },
              ],
    ),
);
const customerPoints = computed(() =>
    props.customers.map((customer) => ({
        key: `customer-${customer.id}`,
        latitude: customer.latitude,
        longitude: customer.longitude,
        pop: null,
        customer,
    })),
);
// POPs last, so their names lie over the dots.
const points = computed(() => [...customerPoints.value, ...popPoints.value]);
const fit = computed(() =>
    props.chosen === null
        ? popPoints.value
        : [
              ...customerPoints.value,
              ...popPoints.value.filter(({ pop }) => pop.id === props.chosen),
          ],
);

const choose = (id: number | null) =>
    router.get(
        liveMap.url({ query: { pop: id ?? undefined } }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );

function state(pop: Pop): Pick<StatusValue, 'label' | 'tone'> {
    if (pop.outage) {
        return { label: 'Outage', tone: 'danger' };
    }

    return pop.router_down
        ? { label: 'Router unreachable', tone: 'warning' }
        : { label: 'Normal', tone: 'success' };
}

const dot = (online: boolean | null) =>
    online === null
        ? 'rounded-full bg-muted-foreground'
        : online
          ? 'rounded-full bg-success'
          : 'rotate-45 bg-destructive';
</script>

<template>
    <Head title="Live map" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Live map"
            description="Who is online at each POP, from the routers' reports every 5 minutes."
            class="mb-0"
        />

        <Alert v-for="pop in down" :key="pop.id" variant="destructive">
            <TriangleAlert />
            <AlertTitle
                >{{ pop.outage!.dropped.toLocaleString() }} customers at
                {{ pop.name }} went offline together</AlertTitle
            >
            <AlertDescription>
                Since {{ pop.outage!.since }}. {{ pop.outage!.hint }}
            </AlertDescription>
        </Alert>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <Card class="gap-0 overflow-hidden py-0">
                <SlippyMap
                    v-slot="{ point }"
                    label="Map of POPs and customers"
                    class="h-[55svh] min-h-80 lg:h-[70svh]"
                    :url="tiles.url"
                    :credit="tiles.credit"
                    :points="points"
                    :fit="fit"
                    :fit-key="String(chosen)"
                >
                    <button
                        v-if="point.pop"
                        type="button"
                        class="flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-sm font-medium whitespace-nowrap shadow-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                        :class="
                            point.pop.id === chosen
                                ? 'border-primary'
                                : 'hover:border-input'
                        "
                        @click="choose(point.pop.id)"
                    >
                        <span
                            class="size-2.5"
                            :class="
                                dot(!point.pop.outage && !point.pop.router_down)
                            "
                            aria-hidden="true"
                        />
                        {{ point.pop.name }}
                        <span class="text-muted-foreground tabular-nums">
                            {{ point.pop.online }}/{{ point.pop.customers }}
                        </span>
                        <span class="sr-only"
                            >online, {{ state(point.pop).label }}</span
                        >
                    </button>
                    <Link
                        v-else-if="point.customer"
                        :href="showCustomer(point.customer.id)"
                        :title="`${point.customer.name} (${point.customer.code})`"
                        class="grid size-6 place-items-center rounded-full outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                    >
                        <span
                            class="size-3 border border-card"
                            :class="dot(point.customer.online)"
                        />
                        <span class="sr-only"
                            >{{ point.customer.name }},
                            {{
                                point.customer.online === null
                                    ? 'static IP'
                                    : point.customer.online
                                      ? 'online'
                                      : 'offline'
                            }}</span
                        >
                    </Link>
                </SlippyMap>
                <CardContent
                    class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t py-3 text-sm text-muted-foreground"
                >
                    <template v-if="chosen !== null">
                        <span class="flex items-center gap-2">
                            <span class="size-3" :class="dot(true)" />Online
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="size-3" :class="dot(false)" />Offline
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="size-3" :class="dot(null)" />Static IP,
                            does not report
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            class="ml-auto"
                            @click="choose(null)"
                            >All POPs</Button
                        >
                        <p v-if="!customers.length" class="w-full">
                            No customer here has a place yet. A technician saves
                            it when finishing a job at their home.
                        </p>
                    </template>
                    <template v-else>
                        Press a POP to see its customers.
                    </template>
                </CardContent>
            </Card>

            <div class="grid gap-4">
                <Card class="gap-3">
                    <CardHeader>
                        <CardTitle>POPs</CardTitle>
                    </CardHeader>
                    <CardContent class="px-0">
                        <ul class="divide-y">
                            <li v-for="pop in props.pops" :key="pop.id">
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 px-6 py-3 text-left text-sm outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                                    :aria-pressed="pop.id === chosen"
                                    :class="pop.id === chosen && 'bg-muted'"
                                    @click="choose(pop.id)"
                                >
                                    <span class="min-w-0">
                                        <span
                                            class="block truncate font-medium"
                                            >{{ pop.name }}</span
                                        >
                                        <span
                                            class="block text-muted-foreground tabular-nums"
                                        >
                                            {{ pop.online.toLocaleString() }} of
                                            {{ pop.customers.toLocaleString() }}
                                            online
                                        </span>
                                        <span
                                            v-if="pop.latitude === null"
                                            class="block text-muted-foreground"
                                            >Not on the map yet</span
                                        >
                                    </span>
                                    <StatusBadge
                                        :tone="state(pop).tone"
                                        :label="state(pop).label"
                                    />
                                </button>
                            </li>
                        </ul>
                        <p
                            v-if="popPoints.length < props.pops.length"
                            class="px-6 pt-3 text-sm text-muted-foreground"
                        >
                            Add a location on the
                            <Link
                                :href="pops()"
                                class="font-medium text-foreground underline underline-offset-4"
                                >POPs page</Link
                            >
                            to put a POP on the map.
                        </p>
                    </CardContent>
                </Card>

                <Card v-if="recent.length" class="gap-3">
                    <CardHeader>
                        <CardTitle>Past outages</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul class="grid gap-3 text-sm">
                            <li v-for="outage in recent" :key="outage.id">
                                <span class="font-medium">{{
                                    outage.pop
                                }}</span>
                                <span class="block text-muted-foreground">
                                    {{ outage.dropped.toLocaleString() }}
                                    customers, {{ outage.started }}, for
                                    {{ outage.lasted }}
                                </span>
                            </li>
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
