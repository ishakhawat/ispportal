<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Globe,
    House,
    RadioTower,
    Search,
    TriangleAlert,
    WifiOff,
    Wrench,
    X,
} from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref } from 'vue';
import FiberLine from '@/components/FiberLine.vue';
import Heading from '@/components/Heading.vue';
import MapPin from '@/components/MapPin.vue';
import SlippyMap from '@/components/SlippyMap.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import type { Tone } from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { liveMap, network } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import {
    index as fiberBoxes,
    show as showBox,
} from '@/routes/admin/fiber-boxes';
import { index as popsPage } from '@/routes/admin/pops';
import type { FiberGuide, MapLine, MapPoint } from '@/types';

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

type Box = {
    id: number;
    code: string;
    place: string | null;
    latitude: number | null;
    longitude: number | null;
    customers: number;
    online: number;
    offline: number;
    fault: string;
};

type Customer = {
    id: number;
    name: string;
    code: string | null;
    phone: string;
    latitude: number;
    longitude: number;
    fiber_box_id: number | null;
    fiber_port: number | null;
    /** Null for a static IP, which does not report. */
    online: boolean | null;
    fault: string;
};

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

usePoll(30000, { only: ['pops', 'boxes', 'customers', 'recent'] });

/** On phones the card is under the map instead. */
const cardOnMap = useMediaQuery('(width >= 40rem)');

const down = computed(() => props.pops.filter((pop) => pop.outage));
const zone = computed(() => props.pops.find((pop) => pop.id === props.chosen));

/** What was pressed last. */
const selected = ref<{ kind: 'box' | 'customer'; id: number } | null>(null);
/** What the map moved to: a new one moves it again. */
const focus = ref<{ kind: 'box' | 'customer'; id: number } | null>(null);

const customer = computed(() =>
    selected.value?.kind === 'customer'
        ? props.customers.find((one) => one.id === selected.value?.id)
        : undefined,
);
/** The box that is open, with its homes on the map. */
const box = computed(() => {
    const id =
        selected.value?.kind === 'box'
            ? selected.value.id
            : customer.value?.fiber_box_id;

    return props.boxes.find((one) => one.id === id);
});

function select(kind: 'box' | 'customer', id: number, move: boolean) {
    selected.value = { kind, id };

    if (kind === 'box') {
        focus.value = { kind, id };
    } else if (move) {
        focus.value = box.value
            ? { kind: 'box', id: box.value.id }
            : { kind, id };
    }
}

function clear() {
    selected.value = null;
    focus.value = null;
    text.value = '';
    onlyProblems.value = false;
}

function open(pop: number | null) {
    clear();
    router.get(
        liveMap.url({ query: { pop: pop ?? undefined } }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const hasPlace = <T extends Omit<MapPoint, 'key' | 'latitude' | 'longitude'>>(
    thing: T & { latitude: number | null; longitude: number | null },
): thing is T & { latitude: number; longitude: number } =>
    thing.latitude !== null && thing.longitude !== null;

const placedPops = computed(() => props.pops.filter(hasPlace));
const placedBoxes = computed(() => props.boxes.filter(hasPlace));
/** Homes on a box stay hidden until it is pressed; the others have no box to press. */
const homes = computed(() =>
    props.customers.filter(
        (one) =>
            one.fiber_box_id === box.value?.id ||
            !placedBoxes.value.some(({ id }) => id === one.fiber_box_id),
    ),
);

const zonePoint = (pop: Pop & { latitude: number; longitude: number }) => ({
    key: `pop-${pop.id}`,
    latitude: pop.latitude,
    longitude: pop.longitude,
    pop,
    box: null,
    home: null,
});
const points = computed(() => {
    if (!zone.value) {
        return placedPops.value.map(zonePoint);
    }

    return [
        ...homes.value.map((home) => ({
            key: `home-${home.id}`,
            latitude: home.latitude,
            longitude: home.longitude,
            pop: null,
            box: null,
            home,
        })),
        ...placedBoxes.value.map((one) => ({
            key: `box-${one.id}`,
            latitude: one.latitude,
            longitude: one.longitude,
            pop: null,
            box: one,
            home: null,
        })),
        ...placedPops.value
            .filter((pop) => pop.id === props.chosen)
            .map(zonePoint),
    ];
});

const lines = computed<MapLine[]>(() => {
    const pop = placedPops.value.find(({ id }) => id === props.chosen);
    const from = placedBoxes.value.find(({ id }) => id === box.value?.id);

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
    if (focus.value?.kind === 'customer') {
        return points.value.filter(({ home }) => home?.id === focus.value?.id);
    }

    if (focus.value) {
        return points.value.filter(
            (point) =>
                // A phone is too small for the zone and the homes at once.
                (point.pop && cardOnMap.value) ||
                point.box?.id === focus.value?.id ||
                point.home?.fiber_box_id === focus.value?.id,
        );
    }

    return points.value;
});
const fitKey = computed(() =>
    [props.chosen, focus.value?.kind, focus.value?.id].join('-'),
);

function popState(pop: Pop): { tone: Tone; label: string } {
    if (pop.outage) {
        return { tone: 'danger', label: 'Outage' };
    }

    return pop.router_down
        ? { tone: 'warning', label: 'Router unreachable' }
        : { tone: 'success', label: 'Normal' };
}

function boxState(one: Box): { tone: Tone; label: string } {
    if (one.offline) {
        return {
            tone: 'danger',
            label: one.online ? `${one.offline} offline` : 'All offline',
        };
    }

    return one.online
        ? { tone: 'success', label: 'All online' }
        : { tone: 'neutral', label: 'Nobody reports' };
}

function homeState(one: Customer): { tone: Tone; label: string } {
    if (one.online === null) {
        return { tone: 'neutral', label: 'Does not report' };
    }

    return one.online
        ? { tone: 'success', label: 'Online' }
        : { tone: 'danger', label: 'Offline' };
}

const allDown = (one: Box) => one.offline > 0 && one.online === 0;

// The list under the search box: what matches the text, or everything with a problem.
const text = ref('');
const onlyProblems = ref(false);

const offline = computed(() =>
    props.customers.filter((one) => one.online === false),
);
const troubled = computed(() =>
    props.pops.filter((pop) => pop.outage || pop.router_down),
);
const problems = computed(() =>
    zone.value ? offline.value.length : troubled.value.length,
);

const results = computed(() => {
    const words = text.value.trim().toLowerCase();
    const digits = words.replace(/\D/g, '');

    if (!words && !onlyProblems.value) {
        return null;
    }

    const has = (...values: (string | null)[]) =>
        values.some((value) => value?.toLowerCase().includes(words));

    if (!zone.value) {
        return props.pops
            .filter((pop) =>
                words
                    ? has(pop.name, pop.region)
                    : troubled.value.includes(pop),
            )
            .map((pop) => ({
                key: `pop-${pop.id}`,
                title: pop.name,
                subtitle: pop.region,
                state: popState(pop),
                pick: () => open(pop.id),
            }));
    }

    return [
        ...props.boxes
            .filter((one) => (words ? has(one.code, one.place) : allDown(one)))
            .map((one) => ({
                key: `box-${one.id}`,
                title: `Box ${one.code}`,
                subtitle: one.place ?? '',
                state: boxState(one),
                pick: () => select('box', one.id, true),
            })),
        ...(words ? props.customers : offline.value)
            .filter(
                (one) =>
                    !words ||
                    has(one.name, one.code) ||
                    (digits.length > 2 && one.phone.includes(digits)),
            )
            .map((one) => ({
                key: `customer-${one.id}`,
                title: one.name,
                subtitle: one.code ?? '',
                state: homeState(one),
                pick: () => select('customer', one.id, true),
            })),
    ].slice(0, 50);
});

function pick(result: { pick: () => void }) {
    text.value = '';
    onlyProblems.value = false;
    result.pick();
}

/** The one card: what is open, what to check, and what to do about it. */
const card = computed(() => {
    if (customer.value) {
        const one = customer.value;
        const send = one.online === false && props.canPlan;

        return {
            title: one.name,
            subtitle: [
                one.code,
                box.value && `box ${box.value.code}, port ${one.fiber_port}`,
            ]
                .filter(Boolean)
                .join(', '),
            state: homeState(one),
            advice: props.guide[one.fault].advice,
            parts: props.guide[one.fault].parts,
            technician: send,
            action: send ? 'Send technician' : 'View details',
            href: showCustomer(one.id, {
                query: { technician: send ? 1 : undefined },
            }),
        };
    }

    if (box.value) {
        const one = box.value;
        // A job needs a customer: anyone without internet on this box.
        const waiting = offline.value.find(
            ({ fiber_box_id }) => fiber_box_id === one.id,
        );
        const send = one.fault === 'box' && props.canPlan && waiting;

        return {
            title: `Box ${one.code}`,
            subtitle: one.place ?? '',
            state: boxState(one),
            advice: props.guide[one.fault].advice,
            parts: props.guide[one.fault].parts,
            technician: !!send,
            action: send ? 'Send technician' : 'Open box',
            href: send
                ? showCustomer(send.id, { query: { technician: 'box' } })
                : showBox(one.id),
        };
    }

    if (!zone.value) {
        return null;
    }

    const pop = zone.value;
    const isDown = [...props.boxes, ...props.customers].some(
        ({ fault }) => fault === 'zone',
    );
    const shared = {
        title: pop.name,
        subtitle: `${pop.online.toLocaleString()} of ${pop.customers.toLocaleString()} customers online`,
        state: isDown
            ? { tone: 'danger' as const, label: 'Offline' }
            : popState(pop),
        parts: isDown ? props.guide.zone.parts : null,
        technician: false,
    };

    if (isDown || pop.outage || pop.router_down) {
        return {
            ...shared,
            advice:
                pop.outage?.hint ??
                (isDown
                    ? props.guide.zone.advice
                    : 'The router of this zone does not answer. Check it first.'),
            action: 'Open network page',
            href: network(),
        };
    }

    if (!hasPlace(pop)) {
        return {
            ...shared,
            advice: 'This zone has no place on the map yet.',
            action: 'Add it on the POPs page',
            href: popsPage(),
        };
    }

    return props.boxes.length
        ? {
              ...shared,
              advice: 'Press a box to see its customers.',
              action: null,
              href: null,
          }
        : {
              ...shared,
              advice: 'Add the fiber boxes of this zone to see which cable to check.',
              action: 'Add fiber boxes',
              href: fiberBoxes(),
          };
});
</script>

<template>
    <Head title="Live map" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Live map"
            :description="
                zone
                    ? `${zone.name}, ${zone.region}`
                    : 'Press a zone to see its fiber boxes and customers.'
            "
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

        <div class="relative grid gap-3">
            <SlippyMap
                v-slot="{ point }"
                label="Map of zones, fiber boxes and customers"
                class="h-[60svh] min-h-96 rounded-xl border lg:h-[72svh]"
                :url="tiles.url"
                :credit="tiles.credit"
                :points="points"
                :lines="lines"
                :fit="fit"
                :fit-key="fitKey"
                :covered="cardOnMap && card ? (card.action ? 160 : 100) : 0"
            >
                <button
                    v-if="point.pop"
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
                    class="relative grid size-11 translate-y-1/2 place-items-center rounded-full border-2 bg-card font-display text-base font-semibold text-card-foreground tabular-nums shadow-md outline-none hover:scale-105 focus-visible:ring-3 focus-visible:ring-ring aria-pressed:ring-4 aria-pressed:ring-primary/35 motion-safe:transition-transform"
                    :class="
                        allDown(point.box)
                            ? 'border-card bg-destructive text-white'
                            : 'border-primary'
                    "
                    :aria-pressed="point.box.id === box?.id"
                    :aria-label="`Box ${point.box.code}, ${point.box.customers} customers, ${boxState(point.box).label}`"
                    @click="select('box', point.box.id, true)"
                >
                    {{ point.box.customers }}
                    <span
                        v-if="point.box.offline && point.box.online"
                        class="absolute -top-0.5 -right-0.5 size-3 rounded-full border-2 border-card bg-destructive"
                    />
                </button>

                <button
                    v-else-if="point.home"
                    type="button"
                    class="group grid size-11 translate-y-1/2 place-items-center rounded-full outline-none"
                    :aria-pressed="point.home.id === customer?.id"
                    :aria-label="`${point.home.name}, ${homeState(point.home).label}`"
                    @click="select('customer', point.home.id, false)"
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

            <div
                class="absolute top-3 left-3 grid w-88 max-w-[calc(100%-5rem)] gap-2"
            >
                <div class="flex gap-2">
                    <Button
                        v-if="zone"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card shadow-sm dark:bg-card"
                        aria-label="All zones"
                        @click="open(null)"
                    >
                        <ArrowLeft aria-hidden="true" />
                    </Button>
                    <div class="relative min-w-0 flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="text"
                            type="search"
                            class="bg-card pl-9 shadow-sm dark:bg-card"
                            :aria-label="
                                zone ? 'Find a customer or box' : 'Find a zone'
                            "
                            :placeholder="
                                zone ? 'Find a customer or box' : 'Find a zone'
                            "
                            autocomplete="off"
                        />
                    </div>
                </div>
                <Button
                    v-if="problems"
                    variant="outline"
                    size="sm"
                    class="justify-self-start bg-card shadow-sm dark:bg-card"
                    :aria-expanded="onlyProblems"
                    @click="onlyProblems = !onlyProblems"
                >
                    <span
                        class="size-2 rounded-full bg-destructive"
                        aria-hidden="true"
                    />
                    {{ problems.toLocaleString() }}
                    {{ zone ? 'offline' : 'with a problem' }}
                </Button>
                <div
                    v-if="results"
                    class="max-h-72 overflow-y-auto rounded-lg border bg-popover text-sm text-popover-foreground shadow-lg"
                >
                    <ul v-if="results.length" class="divide-y">
                        <li v-for="result in results" :key="result.key">
                            <button
                                type="button"
                                class="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2 text-left outline-none hover:bg-muted focus-visible:bg-muted"
                                @click="pick(result)"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate font-medium">{{
                                        result.title
                                    }}</span>
                                    <span
                                        class="block truncate text-muted-foreground"
                                        >{{ result.subtitle }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :tone="result.state.tone"
                                    :label="result.state.label"
                                />
                            </button>
                        </li>
                    </ul>
                    <p v-else class="px-3 py-3 text-muted-foreground">
                        {{
                            zone
                                ? 'Nothing in this zone matches.'
                                : 'No zone matches. Open a zone to find its customers.'
                        }}
                    </p>
                </div>
            </div>

            <div
                v-if="card"
                class="relative grid gap-3 rounded-xl border bg-card p-4 text-sm text-card-foreground sm:absolute sm:bottom-3 sm:left-3 sm:w-96 sm:shadow-lg"
                aria-live="polite"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-semibold break-words"
                        >
                            {{ card.title }}
                            <StatusBadge
                                :tone="card.state.tone"
                                :label="card.state.label"
                            />
                        </h2>
                        <p class="text-muted-foreground">{{ card.subtitle }}</p>
                    </div>
                    <Button
                        v-if="selected"
                        variant="ghost"
                        size="icon"
                        class="-mt-2 -mr-2 shrink-0"
                        aria-label="Close"
                        @click="clear"
                    >
                        <X aria-hidden="true" />
                    </Button>
                </div>
                <p>{{ card.advice }}</p>
                <FiberLine v-if="card.parts" :parts="card.parts" />
                <Button
                    v-if="card.href"
                    as-child
                    class="justify-self-start"
                    :variant="card.technician ? 'default' : 'outline'"
                >
                    <Link :href="card.href">
                        <Wrench v-if="card.technician" aria-hidden="true" />
                        {{ card.action }}
                    </Link>
                </Button>
            </div>
        </div>

        <ul class="flex flex-wrap gap-2" aria-label="Zones">
            <li v-for="pop in pops" :key="pop.id">
                <Button
                    variant="outline"
                    size="sm"
                    :aria-pressed="pop.id === chosen"
                    :class="pop.id === chosen && 'border-primary'"
                    @click="open(pop.id)"
                >
                    {{ pop.name }}
                    <span class="text-muted-foreground tabular-nums"
                        >{{ pop.online.toLocaleString() }}/{{
                            pop.customers.toLocaleString()
                        }}</span
                    >
                    <StatusBadge
                        v-if="popState(pop).tone !== 'success'"
                        :tone="popState(pop).tone"
                        :label="popState(pop).label"
                    />
                </Button>
            </li>
        </ul>

        <Card v-if="recent.length && !zone" class="gap-3">
            <CardHeader>
                <CardTitle>Past outages</CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="grid gap-3 text-sm">
                    <li v-for="outage in recent" :key="outage.id">
                        <span class="font-medium">{{ outage.pop }}</span>
                        <span class="block text-muted-foreground">
                            {{ outage.dropped.toLocaleString() }} customers,
                            {{ outage.started }}, for {{ outage.lasted }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
