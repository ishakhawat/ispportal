<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronDown,
    Globe,
    House,
    RadioTower,
    Search,
    TriangleAlert,
    WifiOff,
} from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import LineAdvice from '@/components/LineAdvice.vue';
import MapPin from '@/components/MapPin.vue';
import MeterBar from '@/components/MeterBar.vue';
import SlippyMap from '@/components/SlippyMap.vue';
import type { Tone } from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { useLivePage } from '@/composables/useWhileHere';
import { toneText } from '@/lib/tones';
import { liveMap, network } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import {
    index as fiberBoxes,
    show as showBox,
} from '@/routes/admin/fiber-boxes';
import { index as popsPage } from '@/routes/admin/pops';
import type { FiberGuide, MapLine, MapPoint } from '@/types';

type Place = { latitude: number | null; longitude: number | null };

type Pop = Place & {
    id: number;
    name: string;
    code: string;
    region: string;
    customers: number;
    online: number;
    router_down: boolean;
    outage: { dropped: number; since: string; hint: string } | null;
};

type Box = Place & {
    id: number;
    code: string;
    place: string | null;
    customers: number;
    online: number;
    offline: number;
    fault: string;
};

type Customer = Place & {
    id: number;
    name: string;
    code: string | null;
    phone: string;
    fiber_box_id: number | null;
    fiber_port: number | null;
    /** Null for a static IP, which does not report. */
    online: boolean | null;
    fault: string;
};

type State = { tone: Tone; label: string };

const props = defineProps<{
    pops: Pop[];
    /** The POP that is open. */
    chosen: number | null;
    boxes: Box[];
    customers: Customer[];
    guide: FiberGuide;
    canPlan: boolean;
    recent: {
        id: number;
        pop: string;
        dropped: number;
        started: string;
        lasted: string;
    }[];
    tiles: { url: string; credit: string };
}>();

/** Customers listed at once; the search finds the others. */
const SHOWN = 50;

useLivePage(['pops', 'boxes', 'customers', 'recent']);

const wide = useMediaQuery('(width >= 40rem)');
const title = useTemplateRef<HTMLElement>('title');

const zone = computed(() => props.pops.find((pop) => pop.id === props.chosen));
const counted = computed(() =>
    (zone.value ? [zone.value] : props.pops).reduce(
        (sum, pop) => ({
            online: sum.online + pop.online,
            customers: sum.customers + pop.customers,
        }),
        { online: 0, customers: 0 },
    ),
);

const text = ref('');
/** The region whose zones are shown one by one. */
const region = ref<string | null>(null);
/** What was pressed last; "rest" are the customers without a box. */
const selected = ref<{ kind: 'box' | 'rest' | 'customer'; id: number } | null>(
    null,
);

const customer = computed(() =>
    selected.value?.kind === 'customer'
        ? props.customers.find((one) => one.id === selected.value?.id)
        : undefined,
);
/** The box that is open, with its homes on the map; 0 for the customers without one. */
const opened = computed(() => {
    if (selected.value?.kind === 'box') {
        return selected.value.id;
    }

    return customer.value
        ? (customer.value.fiber_box_id ?? 0)
        : selected.value && 0;
});
/** What the map moved to: a new one moves it again. A home on the open box does not. */
const focus = ref<{ kind: 'box' | 'customer'; id: number } | null>(null);

async function select(kind: 'box' | 'rest' | 'customer', id: number) {
    text.value = '';
    selected.value = { kind, id };

    if (kind === 'box') {
        focus.value = { kind, id };
    } else if (customer.value) {
        focus.value = customer.value.fiber_box_id
            ? { kind: 'box', id: customer.value.fiber_box_id }
            : { kind: 'customer', id };
    }

    await nextTick();
    document
        .getElementById(`${kind}-${id}`)
        ?.scrollIntoView({ block: 'nearest' });
}

function clear() {
    selected.value = null;
    focus.value = null;
    region.value = null;
    text.value = '';
}

/** Opens a box, or closes the one that is open. */
const toggle = (id: number) =>
    opened.value === id ? clear() : select(id ? 'box' : 'rest', id);

function open(pop: number | null) {
    clear();
    router.get(
        liveMap.url({ query: { pop: pop ?? undefined } }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // The pressed row is gone now.
            onSuccess: () => title.value?.focus({ preventScroll: true }),
        },
    );
}

const hasPlace = <T extends Place>(
    thing: T,
): thing is T & { latitude: number; longitude: number } =>
    thing.latitude !== null && thing.longitude !== null;

const placedPops = computed(() => props.pops.filter(hasPlace));
const placedBoxes = computed(() => props.boxes.filter(hasPlace));
/** Homes on a box stay hidden until it is pressed; the others have no box to press. */
const homes = computed(() =>
    props.customers
        .filter(hasPlace)
        .filter(
            (one) =>
                one.fiber_box_id === opened.value ||
                !placedBoxes.value.some(({ id }) => id === one.fiber_box_id),
        ),
);

/** Something that stands on the map: one of the four. */
type Point = MapPoint & {
    pop?: Pop;
    box?: Box;
    home?: Customer;
    /** A region whose zones share a pin. */
    group?: {
        name: string;
        zones: number;
        online: number;
        customers: number;
        troubled: number;
    };
};
type Placed<T> = T & { latitude: number; longitude: number };
const at = ({ latitude, longitude }: Placed<Place>) => ({
    latitude,
    longitude,
});

/** Zones of one region share a pin until it is pressed: from far away they lie on top of each other. */
const zonePoints = computed<Point[]>(() => {
    const regions = new Map<string, Placed<Pop>[]>();
    placedPops.value.forEach((pop) =>
        regions.set(pop.region, [...(regions.get(pop.region) ?? []), pop]),
    );

    return [...regions].flatMap(([name, pops]): Point[] => {
        if (pops.length === 1 || regions.size === 1 || name === region.value) {
            return pops.map((pop) => ({
                ...at(pop),
                key: `pop-${pop.id}`,
                pop,
            }));
        }

        const sum = (value: (pop: Placed<Pop>) => number) =>
            pops.reduce((total, pop) => total + value(pop), 0);

        return [
            {
                key: `region-${name}`,
                latitude: sum((pop) => pop.latitude) / pops.length,
                longitude: sum((pop) => pop.longitude) / pops.length,
                group: {
                    name,
                    zones: pops.length,
                    online: sum((pop) => pop.online),
                    customers: sum((pop) => pop.customers),
                    troubled: pops.filter(isTroubled).length,
                },
            },
        ];
    });
});

const points = computed<Point[]>(() => {
    if (!zone.value) {
        return zonePoints.value;
    }

    return [
        ...homes.value.map((home) => ({
            ...at(home),
            key: `home-${home.id}`,
            home,
        })),
        ...placedBoxes.value.map((box) => ({
            ...at(box),
            key: `box-${box.id}`,
            box,
        })),
        ...placedPops.value
            .filter((pop) => pop.id === props.chosen)
            .map((pop) => ({
                ...at(pop),
                key: `pop-${pop.id}`,
                pop,
            })),
    ];
});

const lines = computed<MapLine[]>(() => {
    const pop = placedPops.value.find(({ id }) => id === props.chosen);
    const from = placedBoxes.value.find(({ id }) => id === opened.value);

    return [
        ...(pop
            ? placedBoxes.value.map((one) => ({
                  key: `main-${one.id}`,
                  from: pop,
                  to: one,
                  broken: ['box', 'zone'].includes(one.fault),
              }))
            : []),
        ...(from
            ? homes.value
                  .filter((home) => home.fiber_box_id === from.id)
                  .map((home) => ({
                      key: `drop-${home.id}`,
                      from,
                      to: home,
                      broken: home.online === false,
                  }))
            : []),
    ];
});

const fit = computed<MapPoint[]>(() => {
    if (region.value) {
        return points.value.filter(({ pop }) => pop?.region === region.value);
    }

    if (focus.value?.kind === 'customer') {
        return points.value.filter(({ home }) => home?.id === focus.value?.id);
    }

    if (focus.value) {
        return points.value.filter(
            (point) =>
                // A phone is too small for the zone and the homes at once.
                (point.pop && wide.value) ||
                point.box?.id === focus.value?.id ||
                point.home?.fiber_box_id === focus.value?.id,
        );
    }

    return points.value;
});
const fitKey = computed(() =>
    [props.chosen, region.value, focus.value?.kind, focus.value?.id].join('-'),
);

const isTroubled = (pop: Pop) => !!pop.outage || pop.router_down;

function popState(pop: Pop): State {
    if (pop.outage) {
        return { tone: 'danger', label: 'Outage' };
    }

    return pop.router_down
        ? { tone: 'warning', label: 'Router unreachable' }
        : { tone: 'success', label: 'Normal' };
}

function boxState(one: Pick<Box, 'online' | 'offline' | 'customers'>): State {
    if (one.offline) {
        return {
            tone: 'danger',
            label: `${one.offline} of ${one.customers} offline`,
        };
    }

    if (one.online) {
        return { tone: 'success', label: 'All online' };
    }

    return {
        tone: 'neutral',
        label: one.customers ? 'Does not report' : 'No customers',
    };
}

function homeState(one: Customer): State {
    if (one.online === null) {
        return { tone: 'neutral', label: 'Does not report' };
    }

    return one.online
        ? { tone: 'success', label: 'Online' }
        : { tone: 'danger', label: 'Offline' };
}

const allDown = (one: Box) => one.offline > 0 && one.online === 0;
/** "MRP-B4" as "B4" on the map of zone MRP. */
const short = (one: Box) =>
    one.code.startsWith(`${zone.value?.code}-`)
        ? one.code.slice(zone.value!.code.length + 1)
        : one.code;

const words = computed(() => text.value.trim().toLowerCase());
const has = (...values: (string | null)[]) =>
    values.some((value) => value?.toLowerCase().includes(words.value));

/** Outages first, then routers that do not answer, then by name. */
const zones = computed(() => {
    const rank = (pop: Pop) => (pop.outage ? 0 : pop.router_down ? 1 : 2);

    return props.pops
        .filter((pop) => !words.value || has(pop.name, pop.region))
        .sort((a, b) => rank(a) - rank(b));
});
const otherOutages = computed(() =>
    props.pops.filter((pop) => pop.outage && pop.id !== props.chosen),
);

const offline = (list: Customer[]) =>
    list.filter((one) => one.online === false);

/** The boxes of the zone with their customers, most trouble first, then the customers without a box. */
const groups = computed(() => {
    const members = (id: number | null) =>
        props.customers.filter((one) => one.fiber_box_id === id);
    const boxes = props.boxes
        .map((box) => ({
            id: box.id,
            key: `box-${box.id}`,
            title: `Box ${box.code}`,
            subtitle: box.place,
            state: boxState(box),
            box,
            customers: members(box.id).sort(
                (a, b) => (a.fiber_port ?? 0) - (b.fiber_port ?? 0),
            ),
        }))
        .sort(
            (a, b) =>
                Number(allDown(b.box)) - Number(allDown(a.box)) ||
                b.box.offline - a.box.offline,
        );
    const rest = members(null).sort(
        (a, b) => Number(b.online === false) - Number(a.online === false),
    );

    return [
        ...boxes,
        ...(rest.length
            ? [
                  {
                      id: 0,
                      key: 'rest-0',
                      title: 'Not on a box',
                      subtitle: 'Add their box to see which cable to check',
                      state: boxState({
                          customers: rest.length,
                          offline: offline(rest).length,
                          online: rest.filter((one) => one.online).length,
                      }),
                      box: null,
                      customers: rest,
                  },
              ]
            : []),
    ];
});

type Group = (typeof groups.value)[number];

/** The first ones, and always the one that is open. */
function shown({ customers }: Group) {
    const first = customers.slice(0, SHOWN);

    return customer.value && !first.includes(customer.value)
        ? [customer.value, ...first]
        : first;
}

/** Customers of the group that are not in the list: too many, or not this person's to see. */
const missing = (group: Group) =>
    Math.max(group.box?.customers ?? 0, group.customers.length) -
    Math.min(SHOWN, group.customers.length);

/** A job needs a customer: anyone without internet on this box. */
function sendToBox(box: Box): string | undefined {
    const waiting = offline(props.customers).find(
        ({ fiber_box_id }) => fiber_box_id === box.id,
    );

    return box.fault === 'box' && props.canPlan && waiting
        ? showCustomer.url(waiting.id, { query: { technician: 'box' } })
        : undefined;
}

/** Boxes and customers that match the text. */
const results = computed(() => {
    const digits = words.value.replace(/\D/g, '');

    return [
        ...props.boxes
            .filter((one) => has(one.code, one.place))
            .map((one) => ({
                key: `found-box-${one.id}`,
                title: `Box ${one.code}`,
                subtitle: one.place,
                state: boxState(one),
                pick: () => select('box', one.id),
            })),
        ...props.customers
            .filter(
                (one) =>
                    has(one.name, one.code) ||
                    (digits.length > 2 && one.phone.includes(digits)),
            )
            .map((one) => ({
                key: `found-customer-${one.id}`,
                title: one.name,
                subtitle: one.code,
                state: homeState(one),
                pick: () => select('customer', one.id),
            })),
    ].slice(0, SHOWN);
});

/** What is wrong with the whole zone, or missing to show it. */
const notice = computed(() => {
    const pop = zone.value;

    if (!pop) {
        return null;
    }

    const isDown = [...props.boxes, ...props.customers].some(
        ({ fault }) => fault === 'zone',
    );

    if (isDown || isTroubled(pop)) {
        return {
            urgent: true,
            title: pop.outage
                ? `${pop.outage.dropped.toLocaleString()} customers went offline together`
                : isDown
                  ? 'Nobody is online'
                  : 'Router unreachable',
            text: pop.outage
                ? `Since ${pop.outage.since}. ${pop.outage.hint}`
                : isDown
                  ? props.guide.zone.advice
                  : 'The router of this zone does not answer. Check it first.',
            action: 'Open network page',
            href: network(),
        };
    }

    if (!hasPlace(pop)) {
        return {
            urgent: false,
            title: 'Not on the map yet',
            text: 'This zone has no place on the map.',
            action: 'Add it on the POPs page',
            href: popsPage(),
        };
    }

    return props.boxes.length
        ? null
        : {
              urgent: false,
              title: 'No fiber boxes yet',
              text: 'Add the fiber boxes of this zone to see which cable to check.',
              action: 'Add fiber boxes',
              href: fiberBoxes(),
          };
});

const rowClass =
    'flex min-h-14 w-full items-center justify-between gap-3 px-4 py-2.5 text-left outline-none transition-colors hover:bg-muted/50 focus-visible:bg-muted';
</script>

<template>
    <Head title="Live map" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <!-- One card: the list beside the map; on phones the map lies between the title and the list. -->
        <Card
            class="grid gap-0 overflow-hidden py-0 text-sm lg:h-[calc(100svh-9rem)] lg:min-h-128 lg:grid-cols-[21rem_minmax(0,1fr)] lg:grid-rows-[auto_minmax(0,1fr)]"
        >
            <header class="flex items-start gap-2 p-4 lg:border-r">
                <Button
                    v-if="zone"
                    variant="ghost"
                    size="icon"
                    class="-mt-1 -ml-2 shrink-0 max-md:size-11"
                    aria-label="All zones"
                    @click="open(null)"
                >
                    <ArrowLeft aria-hidden="true" />
                </Button>
                <div class="min-w-0">
                    <h1
                        ref="title"
                        tabindex="-1"
                        class="text-xl font-semibold tracking-tight wrap-anywhere outline-none"
                    >
                        {{ zone?.name ?? 'Live map' }}
                    </h1>
                    <p class="text-muted-foreground tabular-nums">
                        {{ counted.online.toLocaleString() }} of
                        {{ counted.customers.toLocaleString() }} customers
                        online
                    </p>
                    <template v-if="zone">
                        <button
                            v-for="pop in otherOutages"
                            :key="pop.id"
                            type="button"
                            class="mt-1 flex items-center gap-1.5 text-left font-medium text-destructive-foreground underline-offset-4 hover:underline max-md:min-h-11"
                            @click="open(pop.id)"
                        >
                            <TriangleAlert
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Outage at {{ pop.name }}
                        </button>
                    </template>
                </div>
            </header>

            <div class="relative max-lg:border-y lg:row-span-2">
                <SlippyMap
                    v-slot="{ point }"
                    label="Map of zones, fiber boxes and customers"
                    class="h-[42svh] min-h-72 lg:h-full"
                    :url="tiles.url"
                    :credit="tiles.credit"
                    :points="points"
                    :lines="lines"
                    :fit="fit"
                    :fit-key="fitKey"
                >
                    <button
                        v-if="point.group"
                        type="button"
                        class="relative grid size-11 translate-y-1/2 place-items-center rounded-full border-2 border-card font-display text-base font-semibold tabular-nums shadow-md outline-none hover:scale-105 focus-visible:ring-3 focus-visible:ring-ring motion-safe:transition-transform"
                        :class="
                            point.group.troubled
                                ? 'bg-destructive text-white'
                                : 'bg-primary text-primary-foreground'
                        "
                        :aria-label="`${point.group.name}, ${point.group.zones} zones, ${point.group.online} of ${point.group.customers} online${point.group.troubled ? `, ${point.group.troubled} with a problem` : ''}. Show each zone`"
                        @click="region = point.group.name"
                    >
                        {{ point.group.zones }}
                        <span
                            class="absolute top-full left-1/2 mt-0.5 -translate-x-1/2 rounded-md bg-card px-1.5 py-0.5 font-sans text-xs font-medium whitespace-nowrap text-card-foreground shadow-sm"
                            >{{ point.group.name
                            }}<span class="max-sm:hidden"
                                >, {{ point.group.zones }} zones</span
                            >
                            {{ point.group.online }}/{{
                                point.group.customers
                            }}</span
                        >
                    </button>

                    <button
                        v-else-if="point.pop"
                        type="button"
                        class="group relative block rounded-md outline-none focus-visible:ring-3 focus-visible:ring-ring"
                        :aria-label="`${point.pop.name}, ${popState(point.pop).label}, ${point.pop.online} of ${point.pop.customers} online`"
                        @click="zone ? clear() : open(point.pop.id)"
                    >
                        <MapPin
                            :tone="
                                popState(point.pop).tone === 'success'
                                    ? 'info'
                                    : popState(point.pop).tone
                            "
                            :icon="RadioTower"
                            class="h-12 origin-bottom transition-transform group-hover:scale-110 motion-reduce:transition-none"
                        />
                        <span
                            class="absolute top-full left-1/2 mt-0.5 -translate-x-1/2 rounded-md bg-card px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-card-foreground tabular-nums shadow-sm"
                            >{{ point.pop.name }}
                            <template v-if="!zone"
                                >{{ point.pop.online }}/{{
                                    point.pop.customers
                                }}</template
                            ></span
                        >
                    </button>

                    <button
                        v-else-if="point.box"
                        type="button"
                        class="relative grid h-11 min-w-11 translate-y-1/2 place-items-center rounded-full border-2 px-1.5 font-display text-sm font-semibold whitespace-nowrap shadow-md outline-none hover:scale-105 focus-visible:ring-3 focus-visible:ring-ring aria-pressed:ring-4 aria-pressed:ring-primary/35 motion-safe:transition-transform"
                        :class="
                            allDown(point.box)
                                ? 'border-card bg-destructive text-white'
                                : 'border-primary bg-card text-card-foreground'
                        "
                        :aria-pressed="point.box.id === opened"
                        :aria-label="`Box ${point.box.code}, ${boxState(point.box).label}`"
                        @click="select('box', point.box.id)"
                    >
                        {{ short(point.box) }}
                        <span
                            v-if="point.box.offline"
                            class="absolute top-full left-1/2 mt-0.5 -translate-x-1/2 rounded-md bg-card px-1.5 py-0.5 font-sans text-xs font-medium whitespace-nowrap text-destructive-foreground tabular-nums shadow-sm"
                            >{{ point.box.offline }} offline</span
                        >
                    </button>

                    <button
                        v-else-if="point.home"
                        type="button"
                        class="group grid size-11 translate-y-1/2 place-items-center rounded-full outline-none"
                        :aria-pressed="point.home.id === customer?.id"
                        :aria-label="`${point.home.name}, ${homeState(point.home).label}`"
                        @click="select('customer', point.home.id)"
                    >
                        <span
                            class="grid size-7 place-items-center rounded-full border-2 shadow-sm group-hover:scale-110 group-focus-visible:ring-3 group-focus-visible:ring-ring group-aria-pressed:ring-4 group-aria-pressed:ring-primary/35 motion-safe:transition-transform"
                            :class="
                                point.home.online === false
                                    ? 'border-card bg-destructive text-white'
                                    : point.home.online
                                      ? 'border-primary bg-card text-primary'
                                      : 'border-muted-foreground bg-card text-muted-foreground'
                            "
                        >
                            <component
                                :is="
                                    point.home.online === false
                                        ? WifiOff
                                        : point.home.online
                                          ? House
                                          : Globe
                                "
                                class="size-3.5"
                                aria-hidden="true"
                            />
                        </span>
                    </button>
                </SlippyMap>

                <Button
                    v-if="region"
                    variant="outline"
                    class="absolute top-3 left-3 bg-card shadow-sm max-md:h-11 dark:bg-card"
                    @click="region = null"
                >
                    <ArrowLeft aria-hidden="true" />
                    All zones
                </Button>
                <!-- Above the credit of the map on phones: both do not fit on one line. -->
                <ul
                    v-if="zone"
                    class="pointer-events-none absolute bottom-3 left-3 flex gap-3 rounded-md border bg-card px-2.5 py-1 text-xs max-sm:bottom-8"
                    aria-label="Colours"
                >
                    <li class="flex items-center gap-1.5">
                        <House
                            class="size-3.5 text-primary"
                            aria-hidden="true"
                        />
                        Online
                    </li>
                    <li class="flex items-center gap-1.5">
                        <WifiOff
                            class="size-3.5 text-destructive-foreground"
                            aria-hidden="true"
                        />
                        Offline
                    </li>
                    <li class="flex items-center gap-1.5">
                        <Globe
                            class="size-3.5 text-muted-foreground"
                            aria-hidden="true"
                        />
                        Does not report
                    </li>
                </ul>
            </div>

            <div class="flex min-h-0 flex-col lg:border-r">
                <div class="relative px-4 pb-4 max-lg:pt-4">
                    <Search
                        class="pointer-events-none absolute bottom-6.5 left-7 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="text"
                        type="search"
                        class="pl-9"
                        :aria-label="
                            zone ? 'Find a customer or box' : 'Find a zone'
                        "
                        :placeholder="
                            zone ? 'Find a customer or box' : 'Find a zone'
                        "
                        autocomplete="off"
                    />
                </div>

                <div
                    class="min-h-0 flex-1 overflow-y-auto border-t"
                    tabindex="-1"
                >
                    <!-- All zones -->
                    <template v-if="!zone">
                        <ul v-if="zones.length" class="divide-y">
                            <li v-for="pop in zones" :key="pop.id">
                                <button
                                    type="button"
                                    :class="[
                                        rowClass,
                                        pop.outage && 'bg-destructive/10',
                                    ]"
                                    @click="open(pop.id)"
                                >
                                    <span class="grid min-w-0 flex-1 gap-0.5">
                                        <span
                                            class="flex flex-wrap items-baseline justify-between gap-x-3"
                                        >
                                            <span class="font-medium">{{
                                                pop.name
                                            }}</span>
                                            <span
                                                v-if="isTroubled(pop)"
                                                class="flex items-center gap-1 font-medium"
                                                :class="
                                                    toneText[popState(pop).tone]
                                                "
                                            >
                                                <TriangleAlert
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                {{ popState(pop).label }}
                                            </span>
                                            <span v-else class="tabular-nums"
                                                >{{
                                                    pop.online.toLocaleString()
                                                }}/{{
                                                    pop.customers.toLocaleString()
                                                }}<span class="sr-only">
                                                    online</span
                                                ></span
                                            >
                                        </span>
                                        <span
                                            class="text-muted-foreground tabular-nums"
                                            >{{ pop.region
                                            }}<template v-if="isTroubled(pop)"
                                                >,
                                                {{
                                                    pop.online.toLocaleString()
                                                }}
                                                of
                                                {{
                                                    pop.customers.toLocaleString()
                                                }}
                                                online</template
                                            ></span
                                        >
                                        <span v-if="pop.outage" class="mt-1">
                                            {{
                                                pop.outage.dropped.toLocaleString()
                                            }}
                                            customers went offline together,
                                            {{ pop.outage.since }}.
                                            {{ pop.outage.hint }}
                                        </span>
                                        <MeterBar
                                            v-else
                                            class="mt-1"
                                            :percent="
                                                pop.customers
                                                    ? (pop.online /
                                                          pop.customers) *
                                                      100
                                                    : 0
                                            "
                                        />
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p v-else class="p-4 text-muted-foreground">
                            {{
                                text
                                    ? 'No zone matches. Open a zone to find its customers.'
                                    : 'No zones yet. Add them on the POPs page.'
                            }}
                        </p>
                        <Collapsible v-if="recent.length" class="border-t">
                            <CollapsibleTrigger :class="[rowClass, 'group']">
                                Past outages
                                <ChevronDown
                                    class="size-4 text-muted-foreground group-data-[state=open]:rotate-180 motion-safe:transition-transform"
                                    aria-hidden="true"
                                />
                            </CollapsibleTrigger>
                            <CollapsibleContent>
                                <ul class="grid gap-3 px-4 pb-4">
                                    <li
                                        v-for="outage in recent"
                                        :key="outage.id"
                                    >
                                        <span class="font-medium">{{
                                            outage.pop
                                        }}</span>
                                        <span
                                            class="block text-muted-foreground"
                                            >{{
                                                outage.dropped.toLocaleString()
                                            }}
                                            customers, {{ outage.started }}, for
                                            {{ outage.lasted }}</span
                                        >
                                    </li>
                                </ul>
                            </CollapsibleContent>
                        </Collapsible>
                    </template>

                    <!-- One zone, while something is typed -->
                    <template v-else-if="words">
                        <ul v-if="results.length" class="divide-y">
                            <li v-for="result in results" :key="result.key">
                                <button
                                    type="button"
                                    :class="rowClass"
                                    @click="result.pick()"
                                >
                                    <span class="min-w-0 wrap-anywhere">
                                        <span class="block font-medium">{{
                                            result.title
                                        }}</span>
                                        <span
                                            class="block text-muted-foreground"
                                            >{{ result.subtitle }}</span
                                        >
                                    </span>
                                    <span
                                        class="shrink-0"
                                        :class="toneText[result.state.tone]"
                                        >{{ result.state.label }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                        <p v-else class="p-4 text-muted-foreground">
                            Nothing in this zone matches.
                        </p>
                    </template>

                    <!-- One zone -->
                    <template v-else>
                        <div
                            v-if="notice"
                            class="grid justify-items-start gap-2 border-b p-4"
                            :class="{ 'bg-destructive/10': notice.urgent }"
                        >
                            <h2
                                class="flex items-center gap-1.5 font-medium"
                                :class="{
                                    'text-destructive-foreground':
                                        notice.urgent,
                                }"
                            >
                                <TriangleAlert
                                    v-if="notice.urgent"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ notice.title }}
                            </h2>
                            <p>{{ notice.text }}</p>
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-md:h-11"
                                as-child
                            >
                                <Link :href="notice.href">{{
                                    notice.action
                                }}</Link>
                            </Button>
                        </div>

                        <ul class="divide-y">
                            <li
                                v-for="group in groups"
                                :key="group.key"
                                :class="{
                                    'bg-primary/5': group.id === opened,
                                }"
                            >
                                <div :id="group.key" class="scroll-mt-16">
                                    <button
                                        type="button"
                                        :class="rowClass"
                                        :aria-expanded="group.id === opened"
                                        @click="toggle(group.id)"
                                    >
                                        <span class="min-w-0 wrap-anywhere">
                                            <span class="block font-medium">{{
                                                group.title
                                            }}</span>
                                            <span
                                                class="block text-muted-foreground"
                                                >{{ group.subtitle }}</span
                                            >
                                        </span>
                                        <span
                                            class="shrink-0 tabular-nums"
                                            :class="toneText[group.state.tone]"
                                            >{{ group.state.label }}</span
                                        >
                                    </button>
                                    <LineAdvice
                                        v-if="
                                            group.id === opened &&
                                            group.box &&
                                            !customer
                                        "
                                        class="px-4 pt-1 pb-3"
                                        :guide="guide[group.box.fault]"
                                        :technician="sendToBox(group.box)"
                                        :details="{
                                            label: 'Open box',
                                            href: showBox.url(group.box.id),
                                        }"
                                    />
                                </div>

                                <template v-if="group.id === opened">
                                    <ul class="border-t">
                                        <li
                                            v-for="one in shown(group)"
                                            :id="`customer-${one.id}`"
                                            :key="one.id"
                                            class="scroll-mt-16"
                                        >
                                            <button
                                                type="button"
                                                class="flex min-h-9 w-full items-center gap-2 px-4 py-1.5 text-left outline-none hover:bg-muted/50 focus-visible:bg-muted max-md:min-h-11"
                                                :aria-expanded="
                                                    one.id === customer?.id
                                                "
                                                @click="
                                                    one.id === customer?.id
                                                        ? select(
                                                              group.box
                                                                  ? 'box'
                                                                  : 'rest',
                                                              group.id,
                                                          )
                                                        : select(
                                                              'customer',
                                                              one.id,
                                                          )
                                                "
                                            >
                                                <span
                                                    v-if="one.fiber_port"
                                                    class="w-5 shrink-0 text-muted-foreground tabular-nums"
                                                    ><span class="sr-only"
                                                        >Port </span
                                                    >{{ one.fiber_port }}</span
                                                >
                                                <span
                                                    class="min-w-0 flex-1 wrap-anywhere"
                                                    :class="{
                                                        'font-medium':
                                                            one.id ===
                                                            customer?.id,
                                                    }"
                                                    >{{ one.name }}</span
                                                >
                                                <span
                                                    class="shrink-0"
                                                    :class="
                                                        toneText[
                                                            homeState(one).tone
                                                        ]
                                                    "
                                                    >{{
                                                        homeState(one).label
                                                    }}</span
                                                >
                                            </button>
                                            <LineAdvice
                                                v-if="one.id === customer?.id"
                                                class="px-4 pt-1 pb-4"
                                                :guide="guide[one.fault]"
                                                :technician="
                                                    one.online === false &&
                                                    canPlan
                                                        ? showCustomer.url(
                                                              one.id,
                                                              {
                                                                  query: {
                                                                      technician: 1,
                                                                  },
                                                              },
                                                          )
                                                        : undefined
                                                "
                                                :details="{
                                                    label: 'View details',
                                                    href: showCustomer.url(
                                                        one.id,
                                                    ),
                                                }"
                                            />
                                        </li>
                                    </ul>
                                    <p
                                        v-if="missing(group) > 0"
                                        class="px-4 py-2 text-muted-foreground"
                                    >
                                        {{ missing(group).toLocaleString() }}
                                        {{
                                            group.box
                                                ? 'not listed here. Open the box to see its ports.'
                                                : 'more. Search to find them.'
                                        }}
                                    </p>
                                </template>
                            </li>
                        </ul>
                    </template>
                </div>
            </div>
        </Card>
    </div>
</template>
