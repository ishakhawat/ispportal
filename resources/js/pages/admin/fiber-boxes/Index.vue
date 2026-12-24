<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronRight, Plus, WifiOff } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import FiberBoxDialog from '@/components/FiberBoxDialog.vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { index, show } from '@/routes/admin/fiber-boxes';
import type { Option, Paginated } from '@/types';

type PortState = 'online' | 'offline' | 'suspended' | 'unknown' | 'free';

type Box = {
    id: number;
    code: string;
    place: string | null;
    pop_id: number;
    pop: string;
    /** Port 1 first. */
    ports: PortState[];
    online: number;
    offline: number;
    advice: string;
};

const props = defineProps<{
    boxes: Paginated<Box>;
    counts: { all: number; offline: number; free: number; full: number };
    total: { boxes: number; ports: number; used: number };
    filters: { search: string; status: string; pop: string };
    pops: Option[];
    sizes: number[];
    canManage: boolean;
}>();

// Select boxes cannot hold an empty value, so "all" stands for no filter.
const ALL = 'all';
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const pop = ref(props.filters.pop || ALL);
const adding = ref(false);

function reload() {
    router.get(
        index.url({
            query: {
                search: search.value.trim() || undefined,
                status: status.value || undefined,
                pop: pop.value === ALL ? undefined : pop.value,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch([status, pop], reload);

const description = computed(() => {
    const { boxes, ports, used } = props.total;

    return boxes
        ? `${boxes.toLocaleString()} ${boxes === 1 ? 'box' : 'boxes'}. ${(ports - used).toLocaleString()} of ${ports.toLocaleString()} ports are free.`
        : 'Where the main cable is split into one cable for each home.';
});

/** The boxes come sorted by zone. */
const zones = computed(() => {
    const zones: { id: number; name: string; boxes: Box[] }[] = [];

    for (const box of props.boxes.data) {
        if (zones.at(-1)?.id !== box.pop_id) {
            zones.push({ id: box.pop_id, name: box.pop, boxes: [] });
        }

        zones.at(-1)?.boxes.push(box);
    }

    return zones;
});

const looks: Record<PortState, { label: string; class: string }> = {
    online: {
        label: 'Online',
        class: 'border-primary bg-primary text-primary-foreground',
    },
    offline: {
        label: 'Offline',
        class: 'border-destructive bg-destructive text-white',
    },
    suspended: {
        label: 'Suspended',
        class: 'border-highlight/50 bg-highlight/15 text-warning',
    },
    unknown: {
        label: 'Does not report',
        class: 'border-muted-foreground/40 bg-muted text-muted-foreground',
    },
    free: {
        label: 'Free',
        class: 'border-dashed border-muted-foreground/50 text-muted-foreground',
    },
};

const count = (box: Box, state: PortState) =>
    box.ports.filter((port) => port === state).length;

const free = (box: Box) => count(box, 'free');

/** For a box where nobody is offline. */
function calm(box: Box) {
    const suspended = count(box, 'suspended');
    const parts = [
        box.online &&
            (suspended || count(box, 'unknown')
                ? `${box.online} online`
                : 'All online'),
        suspended && `${suspended} suspended`,
    ].filter(Boolean);

    return (
        parts.join(', ') ||
        (free(box) === box.ports.length ? 'Nobody connected' : 'Nobody reports')
    );
}

function offline(box: Box) {
    return box.online || box.offline === 1
        ? `${box.offline} offline`
        : `All ${box.offline} offline`;
}
</script>

<template>
    <Head title="Fiber boxes" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Fiber boxes"
            :description="description"
            class="mb-0"
        >
            <Button v-if="canManage" @click="adding = true">
                <Plus aria-hidden="true" />
                Add box
            </Button>
        </Heading>

        <ListFilters
            id="box-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Code or place"
            label="Show boxes"
            :chips="[
                { value: '', label: 'All', count: counts.all },
                {
                    value: 'offline',
                    label: 'Someone offline',
                    count: counts.offline,
                },
                {
                    value: 'free',
                    label: 'With a free port',
                    count: counts.free,
                },
                { value: 'full', label: 'Full', count: counts.full },
            ]"
        >
            <SelectField
                id="box-filter-pop"
                v-model="pop"
                label="Zone (POP)"
                :options="[{ value: ALL, label: 'All zones' }, ...pops]"
            />
        </ListFilters>

        <template v-if="zones.length">
            <ul
                class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted-foreground"
                aria-hidden="true"
            >
                <li
                    v-for="(look, state) in looks"
                    :key="state"
                    class="flex items-center gap-2"
                >
                    <span
                        class="grid size-5 place-items-center rounded-md border"
                        :class="look.class"
                    >
                        <WifiOff v-if="state === 'offline'" class="size-3" />
                    </span>
                    {{ look.label }}
                </li>
            </ul>

            <section
                v-for="zone in zones"
                :key="zone.id"
                class="grid gap-3"
                :aria-labelledby="`zone-${zone.id}`"
            >
                <h2 :id="`zone-${zone.id}`" class="text-lg font-semibold">
                    {{ zone.name }}
                </h2>
                <ul
                    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4"
                >
                    <li v-for="box in zone.boxes" :key="box.id" class="min-w-0">
                        <Card
                            class="relative h-full gap-3 p-4 text-sm transition-colors focus-within:ring-3 focus-within:ring-ring/50 hover:border-ring"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="text-base font-semibold">
                                        <Link
                                            :href="show(box.id)"
                                            class="wrap-anywhere outline-none after:absolute after:inset-0 after:rounded-xl"
                                            >{{ box.code }}</Link
                                        >
                                    </h3>
                                    <p
                                        class="wrap-anywhere text-muted-foreground"
                                    >
                                        {{ box.place }}
                                    </p>
                                </div>
                                <ChevronRight
                                    class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </div>
                            <div
                                class="grid grid-cols-8 gap-1"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(port, i) in box.ports"
                                    :key="i"
                                    class="grid h-8 place-items-center rounded-md border text-xs tabular-nums"
                                    :class="looks[port].class"
                                >
                                    <WifiOff
                                        v-if="port === 'offline'"
                                        class="size-3.5"
                                    />
                                    <template v-else>{{ i + 1 }}</template>
                                </span>
                            </div>
                            <div
                                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                            >
                                <span
                                    v-if="box.offline"
                                    class="flex items-center gap-1.5 font-medium text-destructive-foreground"
                                >
                                    <WifiOff
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{ offline(box) }}
                                </span>
                                <span
                                    v-else-if="box.online"
                                    class="flex items-center gap-1.5 text-primary"
                                >
                                    <Check class="size-4" aria-hidden="true" />
                                    {{ calm(box) }}
                                </span>
                                <span v-else class="text-muted-foreground">{{
                                    calm(box)
                                }}</span>
                                <span
                                    class="tabular-nums"
                                    :class="{ 'text-warning': !free(box) }"
                                >
                                    {{
                                        free(box) ? `${free(box)} free` : 'Full'
                                    }}
                                    <span class="sr-only"
                                        >of {{ box.ports.length }} ports</span
                                    >
                                </span>
                            </div>
                            <p v-if="box.offline" class="text-muted-foreground">
                                {{ box.advice }}
                            </p>
                        </Card>
                    </li>
                </ul>
            </section>
        </template>
        <Card v-else class="p-8 text-center text-sm text-muted-foreground">
            {{
                total.boxes
                    ? 'No box matches.'
                    : 'No fiber boxes yet. Add the first one, then connect customers to its ports.'
            }}
        </Card>

        <SimplePagination :page="boxes" />
    </div>

    <FiberBoxDialog v-model:open="adding" :pops="pops" :sizes="sizes" />
</template>
