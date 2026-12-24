<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    MapPinOff,
    Pencil,
    Plus,
    TriangleAlert,
    Unplug,
    WifiOff,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import PopController from '@/actions/App/Http/Controllers/Admin/PopController';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import CardActions from '@/components/CardActions.vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import LocationField from '@/components/LocationField.vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DialogBody,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { liveMap } from '@/routes/admin';
import { index as customers } from '@/routes/admin/customers';
import { index as fiberBoxes } from '@/routes/admin/fiber-boxes';
import type { Option } from '@/types';

type Region = { id: number; name: string; code: string };

type Pop = {
    id: number;
    name: string;
    code: string;
    latitude: number | null;
    longitude: number | null;
    region: Region;
    customers: number;
    online: number;
    offline: number;
    /** The worst state of its routers. */
    routers: {
        label: string;
        tone: 'success' | 'warning' | 'danger' | 'neutral';
    };
    boxes: number;
    free_ports: number;
};

const props = defineProps<{
    pops: Pop[];
    regions: Option[];
    canManage: boolean;
    canSeeCustomers: boolean;
    /** Null for regional staff, who do not change regions. */
    allRegions: Region[] | null;
}>();

// The Network page links here with ?search=.
const search = ref(
    new URL(usePage().url, 'http://localhost').searchParams.get('search') ?? '',
);
const status = ref('');

const filters: Record<string, (pop: Pop) => boolean> = {
    '': () => true,
    router: (pop) => ['warning', 'danger'].includes(pop.routers.tone),
    map: (pop) => pop.latitude === null,
};

const found = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.pops.filter((pop) =>
        [pop.name, pop.code, pop.region.name].some((word) =>
            word.toLowerCase().includes(text),
        ),
    );
});

const chips = computed(() =>
    [
        { value: '', label: 'All' },
        { value: 'router', label: 'Router problem' },
        { value: 'map', label: 'Not on the map' },
    ].map((chip) => ({
        ...chip,
        count: found.value.filter(filters[chip.value]).length,
    })),
);

/** The POPs come sorted by region. */
const groups = computed(() => {
    const groups: { region: Region; pops: Pop[] }[] = [];

    for (const pop of found.value.filter(filters[status.value])) {
        if (groups.at(-1)?.region.id !== pop.region.id) {
            groups.push({ region: pop.region, pops: [] });
        }

        groups.at(-1)?.pops.push(pop);
    }

    return groups;
});

const emptyRegions = computed(() =>
    search.value.trim() || status.value
        ? []
        : (props.allRegions ?? []).filter((region) =>
              props.pops.every((pop) => pop.region.id !== region.id),
          ),
);

const many = (count: number, one: string, more = `${one}s`) =>
    `${count.toLocaleString()} ${count === 1 ? one : more}`;

const description = computed(() =>
    props.pops.length
        ? `${many(props.pops.length, 'POP')} in ${many(new Set(props.pops.map((pop) => pop.region.id)).size, 'region')}, ${many(
              props.pops.reduce((sum, pop) => sum + pop.customers, 0),
              'customer',
          )}.`
        : "Points of presence: where customers' lines meet your network in each region.",
);

const routerLooks = {
    success: { icon: CircleCheck, class: 'text-success' },
    warning: { icon: TriangleAlert, class: 'text-warning' },
    danger: { icon: Unplug, class: 'text-destructive-foreground' },
    neutral: { icon: null, class: 'text-muted-foreground' },
};

const open = ref(false);
const editing = ref<Pop | null>(null);
const regionId = ref('');

function openDialog(pop: Pop | null, region = pop?.region) {
    editing.value = pop;
    regionId.value = region
        ? String(region.id)
        : props.regions.length === 1
          ? props.regions[0].value
          : '';
    open.value = true;
}

const regionOpen = ref(false);
const editingRegion = ref<Region | null>(null);

function openRegion(region: Region | null) {
    editingRegion.value = region;
    regionOpen.value = true;
}

const action = computed(() =>
    editing.value
        ? PopController.update.form(editing.value.id)
        : PopController.store.form(),
);
</script>

<template>
    <Head title="POPs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="POPs"
            :description="description"
            class="mb-0"
        >
            <div v-if="canManage" class="flex flex-wrap gap-2">
                <Button
                    v-if="allRegions"
                    variant="outline"
                    @click="openRegion(null)"
                    >Add region</Button
                >
                <Button @click="openDialog(null)">
                    <Plus aria-hidden="true" />
                    Add POP
                </Button>
            </div>
        </Heading>

        <ListFilters
            v-if="pops.length"
            id="pop-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Name, code or region"
            label="Show POPs"
            :chips="chips"
        />

        <section
            v-for="group in groups"
            :key="group.region.id"
            class="grid gap-3"
            :aria-labelledby="`region-${group.region.id}`"
        >
            <div class="flex items-center gap-2">
                <h2
                    :id="`region-${group.region.id}`"
                    class="text-lg font-semibold wrap-anywhere"
                >
                    {{ group.region.name }}
                </h2>
                <span class="font-mono text-sm text-muted-foreground">{{
                    group.region.code
                }}</span>
                <Button
                    v-if="allRegions"
                    variant="ghost"
                    size="icon"
                    class="shrink-0 max-md:size-11"
                    @click="openRegion(group.region)"
                >
                    <Pencil aria-hidden="true" />
                    <span class="sr-only"
                        >Edit region {{ group.region.name }}</span
                    >
                </Button>
            </div>
            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <li v-for="pop in group.pops" :key="pop.id" class="min-w-0">
                    <Card class="h-full gap-3 p-4 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <h3
                                class="min-w-0 text-base font-semibold wrap-anywhere"
                            >
                                {{ pop.name }}
                                <span
                                    class="ml-1 font-mono text-sm font-normal text-muted-foreground"
                                    >{{ pop.code }}</span
                                >
                            </h3>
                            <Button
                                v-if="canManage"
                                variant="ghost"
                                size="icon"
                                class="-mt-1.5 -mr-1.5 shrink-0 max-md:size-11"
                                @click="openDialog(pop)"
                            >
                                <Pencil aria-hidden="true" />
                                <span class="sr-only">Edit {{ pop.name }}</span>
                            </Button>
                        </div>

                        <div
                            v-if="pop.online + pop.offline"
                            class="grid gap-2 tabular-nums"
                        >
                            <p
                                class="flex flex-wrap items-baseline justify-between gap-x-3"
                            >
                                <span>
                                    <span class="text-2xl font-semibold"
                                        >{{
                                            pop.online.toLocaleString()
                                        }}
                                        online</span
                                    >
                                    <span class="ml-2 text-muted-foreground"
                                        >of
                                        {{
                                            (
                                                pop.online + pop.offline
                                            ).toLocaleString()
                                        }}</span
                                    >
                                </span>
                                <span
                                    v-if="pop.offline"
                                    class="flex items-center gap-1.5 text-destructive-foreground"
                                >
                                    <WifiOff
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{ pop.offline.toLocaleString() }} offline
                                </span>
                            </p>
                            <div
                                class="flex h-2 gap-0.5 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <div
                                    v-if="pop.online"
                                    class="min-w-1 bg-primary"
                                    :style="{ flexGrow: pop.online }"
                                />
                                <div
                                    v-if="pop.offline"
                                    class="min-w-1 bg-destructive"
                                    :style="{ flexGrow: pop.offline }"
                                />
                            </div>
                        </div>
                        <p v-else class="text-muted-foreground">
                            {{
                                pop.customers
                                    ? 'No customer here reports whether they are online.'
                                    : 'No customers yet.'
                            }}
                        </p>

                        <dl
                            class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 tabular-nums [&_dd]:flex [&_dd]:items-center [&_dd]:justify-end [&_dd]:gap-1.5 [&_dd]:text-right [&_dt]:text-muted-foreground"
                        >
                            <dt>All customers</dt>
                            <dd>{{ pop.customers.toLocaleString() }}</dd>
                            <dt>Routers</dt>
                            <dd :class="routerLooks[pop.routers.tone].class">
                                <component
                                    :is="routerLooks[pop.routers.tone].icon"
                                    v-if="routerLooks[pop.routers.tone].icon"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ pop.routers.label }}
                            </dd>
                            <dt>Fiber boxes</dt>
                            <dd>
                                {{
                                    pop.boxes
                                        ? `${pop.boxes.toLocaleString()}, ${many(pop.free_ports, 'port')} free`
                                        : 'None yet'
                                }}
                            </dd>
                            <dt>Map</dt>
                            <dd v-if="pop.latitude !== null">Place saved</dd>
                            <dd v-else class="text-warning">
                                <MapPinOff
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                No place yet
                            </dd>
                        </dl>

                        <CardActions>
                            <Button variant="ghost" as-child>
                                <Link
                                    :href="
                                        fiberBoxes({ query: { pop: pop.id } })
                                    "
                                    >Fiber boxes
                                    <span class="sr-only"
                                        >of {{ pop.name }}</span
                                    ></Link
                                >
                            </Button>
                            <Button
                                v-if="pop.latitude !== null"
                                variant="ghost"
                                as-child
                            >
                                <Link
                                    :href="liveMap({ query: { pop: pop.id } })"
                                    >Live map
                                    <span class="sr-only"
                                        >of {{ pop.name }}</span
                                    ></Link
                                >
                            </Button>
                            <Button
                                v-else-if="canManage"
                                variant="ghost"
                                @click="openDialog(pop)"
                            >
                                Add place
                                <span class="sr-only">of {{ pop.name }}</span>
                            </Button>
                            <Button
                                v-if="canSeeCustomers"
                                variant="ghost"
                                as-child
                            >
                                <Link
                                    :href="
                                        customers({ query: { pop: pop.id } })
                                    "
                                    >Customers
                                    <span class="sr-only"
                                        >of {{ pop.name }}</span
                                    ></Link
                                >
                            </Button>
                        </CardActions>
                    </Card>
                </li>
            </ul>
        </section>

        <Card
            v-if="!groups.length"
            class="p-8 text-center text-sm text-muted-foreground"
        >
            {{
                pops.length
                    ? 'No POP matches.'
                    : 'No POPs yet. Add one before adding customers.'
            }}
        </Card>

        <section
            v-if="emptyRegions.length"
            class="grid gap-3"
            aria-labelledby="empty-regions"
        >
            <h2 id="empty-regions" class="text-lg font-semibold">
                Regions without a POP
            </h2>
            <Card class="gap-0 px-4 py-1 text-sm">
                <ul class="divide-y">
                    <li
                        v-for="region in emptyRegions"
                        :key="region.id"
                        class="flex items-center gap-2 py-2"
                    >
                        <span class="min-w-0 wrap-anywhere">{{
                            region.name
                        }}</span>
                        <span class="font-mono text-muted-foreground">{{
                            region.code
                        }}</span>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="ml-auto shrink-0 max-md:size-11"
                            @click="openRegion(region)"
                        >
                            <Pencil aria-hidden="true" />
                            <span class="sr-only"
                                >Edit region {{ region.name }}</span
                            >
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            @click="openDialog(null, region)"
                        >
                            Add POP
                            <span class="sr-only">in {{ region.name }}</span>
                        </Button>
                    </li>
                </ul>
            </Card>
        </section>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{ editing ? `Edit POP: ${editing.name}` : 'Add POP' }}
                </DialogTitle>
                <DialogDescription>
                    A POP cannot be deleted later. Moving it to another region
                    moves its customers too.
                </DialogDescription>
            </DialogHeader>
            <!-- Keyed so the fields start fresh for each POP. -->
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="action"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <SelectField
                        id="pop-region"
                        v-model="regionId"
                        label="Region"
                        name="region_id"
                        :options="regions"
                        :error="errors.region_id"
                    />
                    <TextField
                        id="pop-name"
                        label="Name"
                        name="name"
                        :default-value="editing?.name"
                        :error="errors.name"
                        required
                        maxlength="60"
                        placeholder="Mirpur"
                    />
                    <TextField
                        id="pop-code"
                        label="Code"
                        name="code"
                        :default-value="editing?.code"
                        :error="errors.code"
                        hint="2–6 letters. It starts each customer ID, e.g. MRP-10234. Changing it keeps the IDs you already have."
                        required
                        maxlength="6"
                        autocapitalize="characters"
                        placeholder="MRP"
                    />
                    <LocationField
                        id="pop-location"
                        :latitude="editing?.latitude"
                        :longitude="editing?.longitude"
                        :errors="errors"
                    />
                </DialogBody>
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editing ? 'Save changes' : 'Add POP' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="regionOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editingRegion
                            ? `Edit region: ${editingRegion.name}`
                            : 'Add region'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Regional staff see only their own region. A region cannot be
                    deleted later.
                </DialogDescription>
            </DialogHeader>
            <Form
                :key="editingRegion?.id ?? 'new'"
                v-bind="
                    editingRegion
                        ? RegionController.update.form(editingRegion.id)
                        : RegionController.store.form()
                "
                :options="{ preserveScroll: true }"
                @success="regionOpen = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <TextField
                        id="region-name"
                        label="Name"
                        name="name"
                        :default-value="editingRegion?.name"
                        :error="errors.name"
                        required
                        maxlength="60"
                        placeholder="Dhaka"
                    />
                    <TextField
                        id="region-code"
                        label="Code"
                        name="code"
                        :default-value="editingRegion?.code"
                        :error="errors.code"
                        hint="2–10 letters."
                        required
                        maxlength="10"
                        autocapitalize="characters"
                        placeholder="DHA"
                    />
                </DialogBody>
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editingRegion ? 'Save changes' : 'Add region' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
