<script setup lang="ts">
import { Form, Head, usePoll } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import UpstreamController from '@/actions/App/Http/Controllers/Admin/UpstreamController';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import StatTiles from '@/components/StatTiles.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatSpeed } from '@/lib/format';
import type { Option, StatusValue } from '@/types';

type LinkRow = {
    id: number;
    name: string;
    type: Option;
    provider: string | null;
    router: { id: number; name: string; pop: string };
    interface: string;
    capacity_mbps: number;
    price: string;
    cost: string;
    contract_ends_at: string | null;
    contract_ends: string | null;
    renew: boolean;
    in_use: boolean;
    status: StatusValue;
    download_bps: number | null;
    upload_bps: number | null;
    checked: string | null;
};

type Capacity = { count: number; mbps: number; download_bps: number };

const props = defineProps<{
    totals: { iig: Capacity; local: Capacity; cost: string; renewals: number };
    links: LinkRow[];
    routers: Option[];
    types: Option[];
    currency: string;
    canManage: boolean;
}>();

usePoll(30000, { only: ['totals', 'links'] });

const percent = (bits: number, mbps: number) =>
    mbps === 0 ? 0 : Math.round(bits / (mbps * 10_000));
const capacity = (value: Capacity) => ({
    value: formatSpeed(value.mbps * 1e6),
    of: value.count
        ? `${percent(value.download_bps, value.mbps)}% used`
        : undefined,
});

const tiles = computed(() => [
    { label: 'IIG capacity', ...capacity(props.totals.iig) },
    { label: 'BDIX and cache capacity', ...capacity(props.totals.local) },
    { label: 'Cost a month', value: props.totals.cost },
    {
        label: 'Contracts to renew in 30 days',
        value: props.totals.renewals.toLocaleString(),
    },
]);

const open = ref(false);
const editing = ref<LinkRow | null>(null);
const routerId = ref('');
const type = ref('');
const inUse = ref(true);

function openDialog(link: LinkRow | null) {
    editing.value = link;
    routerId.value = link
        ? String(link.router.id)
        : props.routers.length === 1
          ? props.routers[0].value
          : '';
    type.value = link?.type.value ?? props.types[0].value;
    inUse.value = link?.in_use ?? true;
    open.value = true;
}

const action = computed(() =>
    editing.value
        ? UpstreamController.update.form(editing.value.id)
        : UpstreamController.store.form(),
);
</script>

<template>
    <Head title="Upstream & IIG" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Upstream & IIG"
            description="Every bandwidth link you buy, the router port it lands on, and how much of it is in use."
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add link
            </Button>
        </Heading>

        <StatTiles :tiles="tiles" />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[60rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Link</TableHead>
                        <TableHead>Lands on</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="w-56">In use now</TableHead>
                        <TableHead>Contract ends</TableHead>
                        <TableHead class="text-right">Cost a month</TableHead>
                        <TableHead v-if="canManage">
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="link in links" :key="link.id">
                        <TableCell>
                            <div class="font-medium">{{ link.name }}</div>
                            <div class="text-sm text-muted-foreground">
                                {{ link.type.label
                                }}<template v-if="link.provider">
                                    · {{ link.provider }}</template
                                >
                            </div>
                        </TableCell>
                        <TableCell>
                            <div>{{ link.router.name }}</div>
                            <div
                                class="font-mono text-sm text-muted-foreground"
                            >
                                {{ link.interface }}
                            </div>
                        </TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="link.status.tone"
                                :label="link.status.label"
                            />
                            <div
                                v-if="link.in_use && link.checked"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ link.checked }}
                            </div>
                        </TableCell>
                        <TableCell class="tabular-nums max-md:w-full">
                            <template v-if="link.download_bps !== null">
                                <div
                                    class="h-2 overflow-hidden rounded-full bg-muted"
                                    aria-hidden="true"
                                >
                                    <div
                                        class="h-full rounded-full bg-chart-1"
                                        :style="{
                                            width: `${Math.min(100, percent(link.download_bps, link.capacity_mbps))}%`,
                                        }"
                                    />
                                </div>
                                <div class="mt-1 text-sm">
                                    {{ formatSpeed(link.download_bps) }} of
                                    {{ formatSpeed(link.capacity_mbps * 1e6) }}
                                    ({{
                                        percent(
                                            link.download_bps,
                                            link.capacity_mbps,
                                        )
                                    }}%)
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    Upload
                                    {{ formatSpeed(link.upload_bps ?? 0) }}
                                </div>
                            </template>
                            <template v-else>
                                — of {{ formatSpeed(link.capacity_mbps * 1e6) }}
                            </template>
                        </TableCell>
                        <TableCell data-label="Contract ends">
                            {{ link.contract_ends ?? '—' }}
                            <div v-if="link.renew" class="mt-1">
                                <StatusBadge tone="warning" label="Renew" />
                            </div>
                        </TableCell>
                        <TableCell
                            data-label="A month"
                            class="text-right tabular-nums"
                            >{{ link.cost }}</TableCell
                        >
                        <TableCell v-if="canManage">
                            <div class="flex justify-end">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openDialog(link)"
                                >
                                    Edit
                                    <span class="sr-only">{{ link.name }}</span>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty
                        v-if="!links.length"
                        :colspan="canManage ? 7 : 6"
                    >
                        No links yet. Add each IIG, BDIX and cache link and the
                        router port it lands on.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <p class="text-sm text-muted-foreground">
            Read from each router every 30 seconds. "Port up" means the cable to
            the provider works; a fault further away shows as little or no use.
            Sharing traffic between links and switching to a backup are set on
            the router itself.
        </p>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editing
                            ? `Edit link: ${editing.name}`
                            : 'Add upstream link'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Saving reads the port straight away.
                </DialogDescription>
            </DialogHeader>
            <!-- Keyed so the fields start fresh for each link. -->
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="action"
                class="grid gap-4 sm:grid-cols-2"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <TextField
                    id="link-name"
                    label="Name"
                    name="name"
                    :default-value="editing?.name"
                    :error="errors.name"
                    required
                    maxlength="60"
                    placeholder="IIG link A"
                />
                <SelectField
                    id="link-type"
                    v-model="type"
                    label="Type"
                    name="type"
                    :options="types"
                    :error="errors.type"
                />
                <TextField
                    id="link-provider"
                    label="Provider (optional)"
                    name="provider"
                    :default-value="editing?.provider ?? undefined"
                    :error="errors.provider"
                    maxlength="60"
                />
                <SelectField
                    id="link-router"
                    v-model="routerId"
                    label="Router it lands on"
                    name="router_id"
                    :options="routers"
                    :error="errors.router_id"
                />
                <TextField
                    id="link-interface"
                    label="Port on the router"
                    name="interface"
                    :default-value="editing?.interface"
                    :error="errors.interface"
                    hint="As Winbox shows it under Interfaces."
                    required
                    maxlength="64"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    placeholder="sfp-sfpplus1"
                />
                <TextField
                    id="link-capacity"
                    label="Capacity in Mbps"
                    name="capacity_mbps"
                    type="number"
                    :default-value="editing?.capacity_mbps"
                    :error="errors.capacity_mbps"
                    hint="1000 is 1 Gbps."
                    required
                    min="1"
                    max="1000000"
                />
                <TextField
                    id="link-price"
                    label="Price per Mbps a month"
                    name="price"
                    :prefix="currency"
                    :default-value="editing?.price"
                    :error="errors.price"
                    hint="0 if it is free."
                    required
                    inputmode="decimal"
                    autocomplete="off"
                />
                <TextField
                    id="link-contract"
                    label="Contract ends (optional)"
                    name="contract_ends_at"
                    type="date"
                    :default-value="editing?.contract_ends_at ?? undefined"
                    :error="errors.contract_ends_at"
                />
                <div class="sm:col-span-2">
                    <SwitchField
                        id="link-in-use"
                        v-model="inUse"
                        label="In use"
                        name="in_use"
                        description="Turn off when the contract ends. The link stays listed but is not checked or counted."
                        :error="errors.in_use"
                    />
                </div>
                <DialogFooter class="sm:col-span-2">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editing ? 'Save and check' : 'Add and check' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
