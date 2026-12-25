<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Building2,
    CircleCheck,
    CircleDashed,
    Pencil,
    Plus,
    RefreshCw,
    Settings,
    TriangleAlert,
    Unplug,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardActions from '@/components/CardActions.vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import MeterBar from '@/components/MeterBar.vue';
import NetworkSettingsDialog from '@/components/NetworkSettingsDialog.vue';
import RouterDialog from '@/components/RouterDialog.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useLivePage } from '@/composables/useWhileHere';
import { index as pops } from '@/routes/admin/pops';
import type {
    NetworkSettings,
    Option,
    RouterConnection,
    RouterRow,
    RouterStep,
} from '@/types';

const props = defineProps<{
    routers: RouterRow[];
    /** When the oldest check ran, if that is too long ago. */
    stale: string | null;
    pops: Option[];
    apis: (Option & { port: number })[];
    connections: RouterConnection[];
    canManage: boolean;
    /** Null for staff who may not see settings. */
    settings: NetworkSettings | null;
    canManageSettings: boolean;
}>();

// The same pace as the router checks.
useLivePage(['routers', 'stale']);

/** In the order they need someone. */
const looks = {
    unreachable: {
        icon: Unplug,
        class: 'text-destructive-foreground',
        text: 'The portal cannot reach it. Check its power and its link.',
    },
    high_load: {
        icon: TriangleAlert,
        class: 'text-warning',
        text: 'The processor is almost full. Customers here may feel slow internet.',
    },
    unknown: {
        icon: CircleDashed,
        class: 'text-muted-foreground',
        text: 'Run its setup commands, then check it.',
    },
    online: { icon: CircleCheck, class: 'text-success', text: null },
};
const order = Object.keys(looks);
const look = (router: RouterRow) => looks[router.status.value];

const search = ref('');
const status = ref('');

const filters: Record<string, (router: RouterRow) => boolean> = {
    '': () => true,
    attention: (router) => router.status.value !== 'online',
    online: (router) => router.status.value === 'online',
};

const found = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.routers.filter((router) =>
        [router.name, router.pop.name, router.host].some((word) =>
            word.toLowerCase().includes(text),
        ),
    );
});

const chips = computed(() =>
    [
        { value: '', label: 'All' },
        { value: 'attention', label: 'Needs attention' },
        { value: 'online', label: 'Online' },
    ].map((chip) => ({
        ...chip,
        count: found.value.filter(filters[chip.value]).length,
    })),
);

const shown = computed(() =>
    found.value
        .filter(filters[status.value])
        .sort(
            (a, b) =>
                order.indexOf(a.status.value) - order.indexOf(b.status.value),
        ),
);

const description = computed(() => {
    const sessions = props.routers.reduce(
        (sum, router) => sum + (router.sessions ?? 0),
        0,
    );

    return props.routers.length
        ? `${props.routers.length.toLocaleString()} ${props.routers.length === 1 ? 'router' : 'routers'}, ${sessions.toLocaleString()} ${sessions === 1 ? 'session' : 'sessions'}. Checked every 30 seconds.`
        : 'The MikroTik routers your customers connect to.';
});

const open = ref(false);
const step = ref<RouterStep>('details');
const editingId = ref<number | null>(null);
/** A new number for each opening, so nothing typed or shown before stays. */
const opening = ref(0);
const editing = computed(
    () => props.routers.find((router) => router.id === editingId.value) ?? null,
);

function openDialog(router: RouterRow | null, at: RouterStep = 'details') {
    editingId.value = router?.id ?? null;
    step.value = at;
    opening.value++;
    open.value = true;
}

const settingsOpen = ref(false);
const settingsOpening = ref(0);
const forWireguard = ref(false);

function openSettings(wireguard = false) {
    forWireguard.value = wireguard;
    settingsOpening.value++;
    settingsOpen.value = true;
}
</script>

<template>
    <Head title="Network & bandwidth" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Network & bandwidth"
            :description="description"
            class="mb-0"
        >
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="settings"
                    variant="outline"
                    @click="openSettings()"
                >
                    <Settings aria-hidden="true" />
                    Settings
                </Button>
                <Button v-if="canManage" @click="openDialog(null)">
                    <Plus aria-hidden="true" />
                    Add router
                </Button>
            </div>
        </Heading>

        <p
            v-if="stale"
            class="flex items-start gap-2 text-sm text-warning"
            role="status"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span
                >Some of these numbers are old ({{ stale }}), so a router may be
                down now. Check that the scheduler is running on the
                server.</span
            >
        </p>

        <template v-if="routers.length">
            <ListFilters
                id="router-search"
                v-model:search="search"
                v-model:status="status"
                placeholder="Router, POP or address"
                label="Show routers"
                :chips="chips"
            />

            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <li v-for="router in shown" :key="router.id" class="min-w-0">
                    <Card class="h-full gap-3 p-4 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h2
                                    class="text-base font-semibold wrap-anywhere"
                                >
                                    {{ router.name }}
                                </h2>
                                <p class="text-muted-foreground">
                                    {{ router.pop.name }}
                                </p>
                            </div>
                            <Button
                                v-if="canManage"
                                variant="ghost"
                                size="icon"
                                class="-mt-1.5 -mr-1.5 shrink-0 max-md:size-11"
                                @click="openDialog(router)"
                            >
                                <Pencil aria-hidden="true" />
                                <span class="sr-only"
                                    >Edit {{ router.name }}</span
                                >
                            </Button>
                        </div>

                        <div class="grid gap-1">
                            <p
                                class="flex items-center gap-1.5 font-medium"
                                :class="look(router).class"
                            >
                                <component
                                    :is="look(router).icon"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ router.status.label }}
                            </p>
                            <p
                                v-if="router.problem ?? look(router).text"
                                class="wrap-anywhere"
                            >
                                {{ router.problem ?? look(router).text }}
                            </p>
                        </div>

                        <div v-if="router.cpu_load !== null" class="grid gap-2">
                            <dl class="grid grid-cols-2 gap-4 tabular-nums">
                                <div class="flex flex-col-reverse">
                                    <dt class="text-muted-foreground">
                                        Processor (CPU)
                                    </dt>
                                    <dd class="text-2xl font-semibold">
                                        {{ router.cpu_load }}%
                                    </dd>
                                </div>
                                <div class="flex flex-col-reverse">
                                    <dt class="text-muted-foreground">
                                        Sessions
                                    </dt>
                                    <dd class="text-2xl font-semibold">
                                        {{
                                            (
                                                router.sessions ?? 0
                                            ).toLocaleString()
                                        }}
                                    </dd>
                                </div>
                            </dl>
                            <MeterBar
                                :percent="router.cpu_load"
                                :high="router.status.value === 'high_load'"
                            />
                        </div>

                        <dl
                            class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 [&_dd]:text-right [&_dd]:wrap-anywhere [&_dt]:text-muted-foreground"
                        >
                            <dt>Connection</dt>
                            <dd>{{ router.connection.label }}</dd>
                            <dt>Address</dt>
                            <dd class="font-mono">{{ router.host }}</dd>
                            <template v-if="router.model">
                                <dt>Model</dt>
                                <dd>{{ router.model }}</dd>
                            </template>
                            <template v-if="router.version">
                                <dt>RouterOS</dt>
                                <dd>{{ router.version }}</dd>
                            </template>
                            <dt>Last check</dt>
                            <dd>{{ router.checked ?? 'Not yet' }}</dd>
                        </dl>

                        <CardActions>
                            <template v-if="canManage">
                                <Button
                                    variant="ghost"
                                    @click="openDialog(router, 'check')"
                                >
                                    <RefreshCw aria-hidden="true" />
                                    Check
                                    <span class="sr-only">{{
                                        router.name
                                    }}</span>
                                </Button>
                                <Button
                                    variant="ghost"
                                    @click="openDialog(router, 'commands')"
                                >
                                    <Settings aria-hidden="true" />
                                    Setup
                                    <span class="sr-only">{{
                                        router.name
                                    }}</span>
                                </Button>
                            </template>
                            <Button variant="ghost" as-child>
                                <Link
                                    :href="
                                        pops({
                                            query: { search: router.pop.name },
                                        })
                                    "
                                    ><Building2 aria-hidden="true" />POP
                                    <span class="sr-only">{{
                                        router.pop.name
                                    }}</span></Link
                                >
                            </Button>
                        </CardActions>
                    </Card>
                </li>
            </ul>
        </template>

        <Card
            v-if="!shown.length"
            class="p-8 text-center text-sm text-muted-foreground"
        >
            {{
                routers.length
                    ? 'No router matches.'
                    : 'No routers yet. Add the MikroTik at each POP so customers can get online.'
            }}
        </Card>
    </div>

    <RouterDialog
        v-if="canManage"
        :key="opening"
        v-model:open="open"
        v-model:step="step"
        :router="editing"
        :pops="props.pops"
        :apis="apis"
        :connections="connections"
        @saved="editingId = $event"
        @settings="openSettings"
    />

    <!-- After the router popup, so it opens on top and nothing typed there is lost. -->
    <NetworkSettingsDialog
        v-if="settings"
        :key="`settings-${settingsOpening}`"
        v-model:open="settingsOpen"
        :settings="settings"
        :connections="connections"
        :can-manage="canManageSettings"
        :wireguard="forWireguard"
    />
</template>
