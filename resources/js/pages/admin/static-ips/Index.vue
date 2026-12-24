<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Info, Pencil, Plus, TriangleAlert } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import type { IpBlock } from '@/components/IpBlockDialog.vue';
import IpBlockDialog from '@/components/IpBlockDialog.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import ReleaseStaticIpButton from '@/components/ReleaseStaticIpButton.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { staticIps } from '@/routes/admin';
import { show } from '@/routes/admin/customers';
import type { Option, Paginated } from '@/types';

type Block = IpBlock & {
    router: { name: string; pop: string };
    used: number;
    /** Released less than `restDays` ago, so nobody can get it yet. */
    resting: number;
    free: number;
    usable: number;
    /** Null when the block is full. */
    next_free: string | null;
    /** Null when no price is set. */
    price: string | null;
};

const USED = 'used';
const RESTING = 'resting';
/** Blocks shown before "Show all". */
const FIRST = 6;

const props = defineProps<{
    income: string | null;
    /** The fullest first. */
    blocks: Block[];
    counts: { used: number; resting: number };
    ips: Paginated<{
        id: number;
        ip: string;
        /** Null for a resting IP, and for a customer this staff member may not see. */
        customer: { id: number; code: string | null; name: string } | null;
        /** When the customer got it, or gave it up. */
        since: string | null;
        /** Set for a resting IP. */
        free_on: string | null;
        /** Null when it is free of charge. */
        price: string | null;
    }>;
    filters: { search: string; status: string };
    routers: Option[];
    currency: string;
    restDays: number;
    canManage: boolean;
}>();

const showAll = ref(false);
const shown = computed(() =>
    showAll.value ? props.blocks : props.blocks.slice(0, FIRST),
);

const resting = computed(() => props.filters.status === RESTING);
const chips = computed(() => [
    { value: USED, label: 'In use', count: props.counts.used },
    { value: RESTING, label: 'Resting', count: props.counts.resting },
]);
const empty = computed(() => {
    if (props.filters.search) {
        return `No IP matches "${props.filters.search}".`;
    }

    return resting.value
        ? 'No IP is resting.'
        : 'No customer has a static IP yet.';
});

const search = ref(props.filters.search);
const status = ref(props.filters.status);

function reload() {
    router.get(
        staticIps.url({
            query: {
                search: search.value.trim() || undefined,
                status: status.value === USED ? undefined : status.value,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch(status, reload);

const dialogOpen = ref(false);
const editing = ref<Block | null>(null);
// Remounts the dialog each time so its fields start fresh.
const dialogKey = ref(0);

function openDialog(block: Block | null): void {
    editing.value = block;
    dialogKey.value++;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Static IPs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Static IPs"
            :description="`Public IPs that customers rent.${income ? ` They bring in ${income} a month.` : ''}`"
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add IP block
            </Button>
        </Heading>

        <h2 class="sr-only">IP blocks</h2>
        <ul
            v-if="blocks.length"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
        >
            <li v-for="block in shown" :key="block.id" class="min-w-0">
                <Card class="h-full gap-3 p-4 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="font-mono font-medium">
                                {{ block.cidr }}
                            </h3>
                            <p class="wrap-anywhere text-muted-foreground">
                                {{ block.router.name }}, {{ block.router.pop }}
                            </p>
                        </div>
                        <Button
                            v-if="canManage"
                            variant="ghost"
                            size="icon"
                            class="-mt-1 -mr-1 shrink-0 max-md:size-11"
                            @click="openDialog(block)"
                        >
                            <Pencil aria-hidden="true" />
                            <span class="sr-only">Edit {{ block.cidr }}</span>
                        </Button>
                    </div>
                    <div class="grid gap-2">
                        <p class="tabular-nums">
                            <span
                                v-if="block.free"
                                class="text-2xl font-semibold"
                                >{{ block.free.toLocaleString() }} free</span
                            >
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 text-2xl font-semibold text-warning"
                            >
                                <TriangleAlert
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                Full
                            </span>
                            <span class="ml-2 text-muted-foreground"
                                >of {{ block.usable.toLocaleString() }}</span
                            >
                        </p>
                        <div
                            class="flex h-2 gap-0.5 overflow-hidden rounded-full bg-primary/15"
                            aria-hidden="true"
                        >
                            <div
                                v-if="block.used"
                                class="min-w-1 bg-chart-1"
                                :style="{
                                    width: `${(block.used / block.usable) * 100}%`,
                                }"
                            />
                            <div
                                v-if="block.resting"
                                class="min-w-1 bg-chart-5/60"
                                :style="{
                                    width: `${(block.resting / block.usable) * 100}%`,
                                }"
                            />
                        </div>
                        <p class="flex flex-wrap gap-x-4 tabular-nums">
                            <span>
                                <span
                                    class="mr-1.5 inline-block size-2.5 rounded-sm bg-chart-1"
                                    aria-hidden="true"
                                />{{ block.used.toLocaleString() }} in use
                            </span>
                            <span v-if="block.resting">
                                <span
                                    class="mr-1.5 inline-block size-2.5 rounded-sm bg-chart-5/60"
                                    aria-hidden="true"
                                />{{ block.resting.toLocaleString() }} resting
                            </span>
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 border-t pt-3 [&_dd]:text-right [&_dt]:text-muted-foreground"
                    >
                        <dt>Next free</dt>
                        <dd :class="{ 'font-mono': block.next_free }">
                            {{ block.next_free ?? 'None' }}
                        </dd>
                        <dt>Provider</dt>
                        <dd class="wrap-anywhere">
                            {{ block.upstream ?? 'Not set' }}
                        </dd>
                        <dt>Price a month</dt>
                        <dd v-if="block.price" class="tabular-nums">
                            {{ block.price }}
                        </dd>
                        <dd
                            v-else
                            class="flex items-center justify-end gap-1.5 text-warning"
                        >
                            <TriangleAlert
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            No price
                        </dd>
                    </dl>
                </Card>
            </li>
        </ul>
        <Card v-else class="p-8 text-center text-sm text-muted-foreground">
            No IP blocks yet. Add the public IPs your provider gave you, and the
            router they come to.
        </Card>
        <Button
            v-if="blocks.length > FIRST"
            variant="outline"
            class="self-start"
            :aria-expanded="showAll"
            @click="showAll = !showAll"
        >
            {{ showAll ? 'Show fewer' : `Show all ${blocks.length} blocks` }}
        </Button>

        <template v-if="blocks.length">
            <h2 class="sr-only">Who has which IP</h2>
            <ListFilters
                id="static-ip-search"
                v-model:search="search"
                v-model:status="status"
                placeholder="IP, customer name or ID"
                label="Show IPs by state"
                :chips="chips"
            />

            <Card class="overflow-hidden py-0">
                <ListTable class="min-w-[40rem]">
                    <TableHeader>
                        <TableRow>
                            <TableHead>IP address</TableHead>
                            <template v-if="resting">
                                <TableHead>Given up</TableHead>
                                <TableHead>Free again</TableHead>
                            </template>
                            <template v-else>
                                <TableHead>Customer</TableHead>
                                <TableHead>Since</TableHead>
                                <TableHead class="text-right"
                                    >Price a month</TableHead
                                >
                                <TableHead v-if="canManage">
                                    <span class="sr-only">Actions</span>
                                </TableHead>
                            </template>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in ips.data" :key="row.id">
                            <TableCell class="font-mono max-md:w-full">{{
                                row.ip
                            }}</TableCell>
                            <template v-if="resting">
                                <TableCell data-label="Given up">{{
                                    row.since
                                }}</TableCell>
                                <TableCell data-label="Free again">{{
                                    row.free_on
                                }}</TableCell>
                            </template>
                            <template v-else>
                                <TableCell
                                    class="whitespace-normal max-md:w-full"
                                >
                                    <template v-if="row.customer">
                                        <Link
                                            :href="show(row.customer.id)"
                                            class="font-medium underline-offset-4 hover:underline max-md:underline"
                                            >{{ row.customer.name }}</Link
                                        >
                                        <div class="text-muted-foreground">
                                            {{ row.customer.code }}
                                        </div>
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >Outside your access</span
                                    >
                                </TableCell>
                                <TableCell data-label="Since">{{
                                    row.since ?? '—'
                                }}</TableCell>
                                <TableCell
                                    data-top
                                    class="text-right tabular-nums"
                                    >{{ row.price ?? 'Free' }}</TableCell
                                >
                                <TableCell
                                    v-if="canManage"
                                    class="max-md:w-full"
                                >
                                    <div class="flex justify-end">
                                        <ReleaseStaticIpButton
                                            v-if="row.customer"
                                            :static-ip="row"
                                            :customer="row.customer.name"
                                            :rest-days="restDays"
                                        />
                                    </div>
                                </TableCell>
                            </template>
                        </TableRow>
                        <TableEmpty
                            v-if="!ips.data.length"
                            :colspan="resting ? 3 : canManage ? 5 : 4"
                            >{{ empty }}</TableEmpty
                        >
                    </TableBody>
                </ListTable>
            </Card>
            <SimplePagination :page="ips" />

            <p class="flex items-start gap-2 text-sm text-muted-foreground">
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span v-if="resting">
                    An IP rests for {{ restDays }} days after a customer gives
                    it up, so traffic meant for them never reaches a new
                    customer.
                </span>
                <span v-else>
                    To give a customer an IP, open the customer's page. They can
                    only get one from a router at their own POP.
                </span>
            </p>
        </template>
    </div>

    <IpBlockDialog
        :key="dialogKey"
        v-model:open="dialogOpen"
        :block="editing"
        :routers="routers"
        :currency="currency"
    />
</template>
