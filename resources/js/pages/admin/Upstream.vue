<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleAlert, Clock, Plus, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import MeterBar from '@/components/MeterBar.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import type { UpstreamLink } from '@/components/UpstreamLinkDialog.vue';
import UpstreamLinkDialog from '@/components/UpstreamLinkDialog.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useLivePage } from '@/composables/useWhileHere';
import { formatSpeed } from '@/lib/format';
import type { Option, StatusValue } from '@/types';

type LinkRow = UpstreamLink & {
    /** Null when it is free. */
    cost: string | null;
    price_each: string;
    contract_ends: string | null;
    /** Below zero when it already ended; null when there is no hurry. */
    renew_days: number | null;
    down: boolean;
    status: StatusValue;
    download_bps: number | null;
    upload_bps: number | null;
};

/** Only links that work count in `working`, `mbps` and `download_bps`. */
type Capacity = {
    working: number;
    mbps: number;
    download_bps: number;
    down_mbps: number;
    unknown_mbps: number;
    cost: string;
};

const props = defineProps<{
    totals: {
        iig: Capacity;
        local: Capacity;
        cost: string;
        checked: string | null;
        stale: boolean;
    };
    /** What needs someone first. */
    links: LinkRow[];
    routers: Option[];
    types: Option[];
    currency: string;
    canManage: boolean;
}>();

useLivePage(['totals', 'links']);

const IIG = 'iig';
/** Percent from which a link is called nearly full. */
const NEARLY_FULL = 80;

const percent = (bits: number, mbps: number) =>
    mbps === 0 ? 0 : Math.round(bits / (mbps * 10_000));

const used = computed(() => props.links.filter((link) => link.in_use));
const down = computed(() => used.value.filter((link) => link.down));

function group(title: string, total: Capacity, links: LinkRow[]) {
    const bits = total.mbps * 1e6;
    const full = percent(total.download_bps, total.mbps);
    const high = full >= NEARLY_FULL;

    return {
        title,
        total,
        links,
        full,
        high,
        parts: [
            {
                label: 'In use',
                bits: total.download_bps,
                color: high ? 'bg-warning' : 'bg-chart-1',
            },
            {
                label: 'Free',
                bits: Math.max(0, bits - total.download_bps),
                color: 'bg-primary/15',
            },
            // Striped, so it is told apart without colour.
            {
                label: 'Down',
                bits: total.down_mbps * 1e6,
                color: 'bg-[repeating-linear-gradient(135deg,var(--destructive)_0_4px,transparent_4px_8px)]',
            },
            {
                label: 'Not known',
                bits: total.unknown_mbps * 1e6,
                color: 'bg-chart-5/60',
            },
        ].filter((part) => part.bits > 0),
    };
}

const groups = computed(() =>
    [
        group(
            'International (IIG)',
            props.totals.iig,
            used.value.filter((link) => link.type.value === IIG),
        ),
        group(
            'Local (BDIX and cache)',
            props.totals.local,
            used.value.filter((link) => link.type.value !== IIG),
        ),
        {
            title: 'Not in use',
            total: null,
            links: props.links.filter((link) => !link.in_use),
        },
    ].filter((part) => part.links.length),
);

/** What to do about a link that is down. */
function advice(link: LinkRow): string {
    const { working, unknown_mbps } = props.totals.iig;
    const steps =
        link.status.value === 'missing'
            ? `${link.router.name} has no port ${link.interface}. Check the port name.`
            : `Check the cable in port ${link.interface} on ${link.router.name}, then call ${link.provider ?? 'the provider'}.`;

    // Links that could not be read may still work, so nothing is said about a backup.
    if (link.type.value !== IIG || unknown_mbps > 0 || working > 1) {
        return steps;
    }

    return `${working ? 'Only one IIG link is working, so there is no backup.' : 'No IIG link is working.'} ${steps}`;
}

function renewal(days: number): string {
    if (days === 0) {
        return 'Ends today';
    }

    const count = `${Math.abs(days)} ${Math.abs(days) === 1 ? 'day' : 'days'}`;

    return days > 0 ? `Ends in ${count}` : `Ended ${count} ago`;
}

const dialogOpen = ref(false);
const editing = ref<LinkRow | null>(null);
// Remounts the dialog each time so its fields start fresh.
const dialogKey = ref(0);

function openDialog(link: LinkRow | null): void {
    editing.value = link;
    dialogKey.value++;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Upstream & IIG" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Upstream & IIG"
            :description="`The bandwidth you buy. It costs ${totals.cost} a month.`"
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add link
            </Button>
        </Heading>

        <Card v-if="down.length" class="gap-0 py-0">
            <h2 class="sr-only">Links that are down</h2>
            <ul class="divide-y">
                <li
                    v-for="link in down"
                    :key="link.id"
                    class="flex items-start gap-3 px-5 py-4 text-sm"
                >
                    <CircleAlert
                        class="mt-0.5 size-5 shrink-0 text-destructive-foreground"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 wrap-anywhere">
                        <p class="font-medium">{{ link.name }} is down</p>
                        <p class="text-muted-foreground">{{ advice(link) }}</p>
                    </div>
                </li>
            </ul>
        </Card>

        <Card
            v-for="part in groups"
            :key="part.title"
            class="gap-0 overflow-hidden py-0"
        >
            <div class="grid gap-2 p-4">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-x-4"
                >
                    <h2 class="font-medium">{{ part.title }}</h2>
                    <p v-if="part.total" class="text-sm text-muted-foreground">
                        {{ part.total.cost }} a month
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        Not checked or counted
                    </p>
                </div>
                <template v-if="part.total">
                    <p
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm"
                    >
                        <template v-if="part.total.mbps">
                            <span class="text-2xl font-semibold tabular-nums"
                                >{{ part.full }}% full</span
                            >
                            <span
                                v-if="part.high"
                                class="flex items-center gap-1.5 self-center text-warning"
                            >
                                <TriangleAlert
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Nearly full
                            </span>
                            <span class="text-muted-foreground">
                                {{ formatSpeed(part.total.download_bps) }} of
                                {{ formatSpeed(part.total.mbps * 1e6)
                                }}{{
                                    part.total.down_mbps
                                        ? ' that works now'
                                        : ''
                                }}
                            </span>
                        </template>
                        <span v-else class="text-2xl font-semibold">{{
                            part.total.unknown_mbps
                                ? 'No speed read yet'
                                : 'Nothing works'
                        }}</span>
                    </p>
                    <div
                        class="flex h-3 gap-0.5 overflow-hidden rounded-full"
                        aria-hidden="true"
                    >
                        <div
                            v-for="piece in part.parts"
                            :key="piece.label"
                            class="min-w-1"
                            :class="piece.color"
                            :style="{ flexGrow: piece.bits / 1e6 }"
                        />
                    </div>
                    <ul class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                        <li v-for="piece in part.parts" :key="piece.label">
                            <span
                                class="mr-1.5 inline-block size-2.5 rounded-sm"
                                :class="piece.color"
                                aria-hidden="true"
                            />
                            {{ piece.label }}
                            <span class="tabular-nums">{{
                                formatSpeed(piece.bits)
                            }}</span>
                        </li>
                    </ul>
                </template>
            </div>

            <ListTable class="min-w-[52rem] table-fixed border-t">
                <!-- Both groups line up, whatever is in them. -->
                <colgroup>
                    <col class="w-[28%]" />
                    <col class="w-[26%]" />
                    <col />
                    <col />
                    <col v-if="canManage" class="w-24" />
                </colgroup>
                <TableHeader class="sr-only">
                    <TableRow>
                        <TableHead>Link</TableHead>
                        <TableHead>In use now</TableHead>
                        <TableHead>Contract</TableHead>
                        <TableHead>Cost a month</TableHead>
                        <TableHead v-if="canManage">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="link in part.links" :key="link.id">
                        <TableCell class="whitespace-normal max-md:w-full">
                            <div class="font-medium">{{ link.name }}</div>
                            <div class="text-muted-foreground">
                                {{ link.provider ?? link.type.label }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ link.router.name }},
                                <span class="font-mono whitespace-nowrap">{{
                                    link.interface
                                }}</span>
                            </div>
                        </TableCell>
                        <TableCell class="tabular-nums max-md:w-full">
                            <template
                                v-if="
                                    link.in_use &&
                                    !link.down &&
                                    link.download_bps !== null
                                "
                            >
                                <MeterBar
                                    :percent="
                                        Math.min(
                                            100,
                                            percent(
                                                link.download_bps,
                                                link.capacity_mbps,
                                            ),
                                        )
                                    "
                                    :high="
                                        percent(
                                            link.download_bps,
                                            link.capacity_mbps,
                                        ) >= NEARLY_FULL
                                    "
                                />
                                <div class="mt-1">
                                    <span class="font-medium"
                                        >{{
                                            percent(
                                                link.download_bps,
                                                link.capacity_mbps,
                                            )
                                        }}% full</span
                                    >
                                    <span
                                        v-if="
                                            percent(
                                                link.download_bps,
                                                link.capacity_mbps,
                                            ) >= NEARLY_FULL
                                        "
                                        class="text-warning"
                                        >, nearly full</span
                                    >
                                </div>
                                <div class="text-muted-foreground">
                                    {{ formatSpeed(link.download_bps) }} of
                                    {{ formatSpeed(link.capacity_mbps * 1e6) }}
                                </div>
                                <div class="text-muted-foreground">
                                    Upload
                                    {{ formatSpeed(link.upload_bps ?? 0) }}
                                </div>
                            </template>
                            <template v-else>
                                <StatusBadge
                                    :tone="link.status.tone"
                                    :label="link.status.label"
                                />
                                <div class="mt-1 text-muted-foreground">
                                    {{ formatSpeed(link.capacity_mbps * 1e6)
                                    }}{{ link.down ? ' not usable' : '' }}
                                </div>
                            </template>
                        </TableCell>
                        <TableCell>
                            <template v-if="link.renew_days !== null">
                                <div class="font-medium text-warning">
                                    {{ renewal(link.renew_days) }}
                                </div>
                                <div class="text-muted-foreground">
                                    Renew by {{ link.contract_ends }}
                                </div>
                            </template>
                            <template v-else>
                                <div class="text-muted-foreground">
                                    Contract
                                </div>
                                <div>
                                    {{
                                        link.contract_ends
                                            ? `Ends ${link.contract_ends}`
                                            : 'No end date'
                                    }}
                                </div>
                            </template>
                        </TableCell>
                        <TableCell class="tabular-nums">
                            <template v-if="link.cost">
                                <div class="font-medium">
                                    {{ link.cost }} a month
                                </div>
                                <div class="text-muted-foreground">
                                    {{ link.price_each }} per Mbps
                                </div>
                            </template>
                            <template v-else>Free</template>
                        </TableCell>
                        <TableCell v-if="canManage" class="max-md:w-full">
                            <div class="flex justify-end">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="max-md:h-11"
                                    @click="openDialog(link)"
                                >
                                    Edit
                                    <span class="sr-only">{{ link.name }}</span>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </ListTable>
        </Card>

        <Card
            v-if="!links.length"
            class="p-8 text-center text-sm text-muted-foreground"
        >
            No links yet. Add each IIG, BDIX and cache link and the router port
            it lands on.
        </Card>

        <p
            v-if="totals.checked"
            class="flex items-start gap-2 text-sm"
            :class="totals.stale ? 'text-warning' : 'text-muted-foreground'"
        >
            <component
                :is="totals.stale ? TriangleAlert : Clock"
                class="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span v-if="totals.stale">
                Some readings are old ({{ totals.checked }}), so this may have
                changed. They normally come every 30 seconds: check that the
                scheduler is running on the server.
            </span>
            <span v-else>
                Read from the routers every 30 seconds, last
                {{ totals.checked }}. A fault further away than the cable shows
                as little or no use.
            </span>
        </p>
    </div>

    <UpstreamLinkDialog
        :key="dialogKey"
        v-model:open="dialogOpen"
        :link="editing"
        :routers="routers"
        :types="types"
        :currency="currency"
    />
</template>
