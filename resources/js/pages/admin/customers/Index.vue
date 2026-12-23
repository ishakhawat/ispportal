<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    Check,
    Eye,
    MessageSquare,
    Minus,
    Pencil,
    Plus,
    RotateCcw,
    Upload,
} from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import CustomerImportController from '@/actions/App/Http/Controllers/Admin/CustomerImportController';
import BulkChangeDialog from '@/components/BulkChangeDialog.vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { create, edit, index, show } from '@/routes/admin/customers';
import type { BulkAction, Option, Paginated, StatusValue } from '@/types';

type CustomerRow = {
    id: number;
    code: string | null;
    name: string;
    phone: string;
    login: string;
    package: string;
    pop: string;
    status: StatusValue;
    /** What can be done to them from the list. */
    bulk: BulkAction[];
};

const props = defineProps<{
    customers: Paginated<CustomerRow>;
    filters: { search: string; status: string; pop: string };
    total: number;
    counts: Record<string, number>;
    statuses: Option[];
    pops: Option[];
    canCreate: boolean;
    /** Per action, how many customers matching the filters it is for; empty when this role has none. */
    bulk: Partial<Record<BulkAction, number>>;
    /** Above this many at once, a second person must approve. */
    bulkLimit: number;
}>();

// Select boxes cannot hold an empty value, so "all" stands for no filter.
const ALL = 'all';
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const pop = ref(props.filters.pop || ALL);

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

const ACTIONS = [
    { value: 'bulk_sms', label: 'Send SMS', icon: MessageSquare },
    { value: 'bulk_restore', label: 'Restore', icon: RotateCcw },
    { value: 'bulk_suspend', label: 'Suspend', icon: Ban },
] as const;

// Only customers something can be done to can be ticked.
const tickable = computed(() =>
    props.customers.data
        .filter((customer) => customer.bulk.length)
        .map((customer) => customer.id),
);
/** Everyone who can be ticked, on every page. */
const reachable = computed(() =>
    Math.max(
        props.bulk.bulk_sms ?? 0,
        (props.bulk.bulk_suspend ?? 0) + (props.bulk.bulk_restore ?? 0),
    ),
);
const ticked = ref<number[]>([]);
/** Everyone who matches the filters, not only this page. */
const everyone = ref(false);
const changing = ref<BulkAction | null>(null);
const chosen = computed(() =>
    everyone.value ? reachable.value : ticked.value.length,
);
const pageTicked = computed(() =>
    ticked.value.length === 0
        ? false
        : ticked.value.length === tickable.value.length || 'indeterminate',
);

/** How many of the chosen customers an action is for. */
const counted = (action: BulkAction) =>
    everyone.value
        ? (props.bulk[action] ?? 0)
        : props.customers.data.filter(
              (customer) =>
                  ticked.value.includes(customer.id) &&
                  customer.bulk.includes(action),
          ).length;

function tick(ids: number[], on: boolean | 'indeterminate') {
    everyone.value = false;
    ticked.value = on
        ? [...new Set([...ticked.value, ...ids])]
        : ticked.value.filter((id) => !ids.includes(id));
}

// Another page, search or status shows other people: never keep hidden ones ticked.
watch(
    () => props.customers,
    () => tick(ticked.value, false),
);

const people = (count: number) =>
    `${count.toLocaleString()} ${count === 1 ? 'customer' : 'customers'}`;

// Counts change as customers do, so the buttons follow the props.
const chips = computed(() => [
    { value: '', label: 'All', count: props.total },
    ...props.statuses.map((option) => ({
        value: option.value,
        // "Waiting for installation" is long for a chip.
        label: option.value === 'pending' ? 'Waiting' : option.label,
        count: props.counts[option.value] ?? 0,
    })),
]);
</script>

<template>
    <Head title="Customers" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Customers"
            :description="`${(counts.active ?? 0).toLocaleString()} active · ${(counts.suspended ?? 0).toLocaleString()} suspended`"
            class="mb-0"
        >
            <div v-if="canCreate" class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="CustomerImportController.show()">
                        <Upload aria-hidden="true" />
                        Import
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="create()">
                        <Plus aria-hidden="true" />
                        Add customer
                    </Link>
                </Button>
            </div>
        </Heading>

        <ListFilters
            id="customer-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Name, mobile, customer ID or router username"
            label="Show customers by status"
            :chips="chips"
        >
            <SelectField
                id="customer-pop-filter"
                v-model="pop"
                label="POP"
                :options="[{ value: ALL, label: 'All POPs' }, ...pops]"
            />
        </ListFilters>

        <Card class="gap-0 overflow-hidden py-0">
            <div
                v-if="tickable.length"
                class="flex min-h-14 flex-wrap items-center gap-x-4 gap-y-2 border-b px-4 py-2"
            >
                <div class="flex items-center gap-3">
                    <Checkbox
                        id="tick-page"
                        :model-value="pageTicked"
                        @update:model-value="(on) => tick(tickable, on)"
                    >
                        <Minus
                            v-if="pageTicked === 'indeterminate'"
                            class="size-3.5 text-foreground"
                        />
                        <Check v-else class="size-3.5" />
                    </Checkbox>
                    <Label for="tick-page" class="py-2">
                        {{
                            chosen
                                ? `${people(chosen)} selected`
                                : 'Select customers'
                        }}
                    </Label>
                </div>
                <Button
                    v-if="
                        pageTicked === true &&
                        !everyone &&
                        reachable > tickable.length
                    "
                    variant="link"
                    size="sm"
                    class="px-0"
                    @click="everyone = true"
                >
                    Select all {{ reachable.toLocaleString() }} that match
                </Button>
                <div v-if="chosen" class="ml-auto flex flex-wrap gap-2">
                    <template v-for="action in ACTIONS" :key="action.value">
                        <Button
                            v-if="counted(action.value)"
                            variant="outline"
                            size="sm"
                            @click="changing = action.value"
                        >
                            <component :is="action.icon" aria-hidden="true" />
                            {{ action.label }}
                        </Button>
                    </template>
                </div>
            </div>
            <ListTable class="min-w-[52rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Customer</TableHead>
                        <TableHead>Mobile</TableHead>
                        <TableHead>Package</TableHead>
                        <TableHead>POP</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="customer in customers.data"
                        :key="customer.id"
                    >
                        <TableCell>
                            <div class="flex items-start gap-3">
                                <Checkbox
                                    v-if="tickable.length"
                                    class="relative mt-0.5 before:absolute before:-inset-3"
                                    :aria-label="`Select ${customer.name}`"
                                    :disabled="!customer.bulk.length"
                                    :model-value="ticked.includes(customer.id)"
                                    @update:model-value="
                                        (on) => tick([customer.id], on)
                                    "
                                />
                                <div class="min-w-0">
                                    <Link
                                        :href="show(customer.id)"
                                        class="row-link font-medium underline-offset-4 hover:underline"
                                        >{{ customer.name }}</Link
                                    >
                                    <div class="text-muted-foreground">
                                        {{ customer.code }} ·
                                        {{ customer.login }}
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="tabular-nums">
                            <a
                                :href="`tel:${customer.phone}`"
                                class="underline-offset-4 hover:underline max-md:underline"
                                >{{ customer.phone }}</a
                            >
                        </TableCell>
                        <TableCell>{{ customer.package }}</TableCell>
                        <TableCell>{{ customer.pop }}</TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="customer.status.tone"
                                :label="customer.status.label"
                            />
                        </TableCell>
                        <!-- On phones the whole row opens the customer, and Edit is there. -->
                        <TableCell class="max-md:hidden">
                            <div class="flex justify-end gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(customer.id)">
                                        <Eye aria-hidden="true" />
                                        View
                                        <span class="sr-only">{{
                                            customer.name
                                        }}</span>
                                    </Link>
                                </Button>
                                <Button
                                    v-if="canCreate"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <Link :href="edit(customer.id)">
                                        <Pencil aria-hidden="true" />
                                        Edit
                                        <span class="sr-only">{{
                                            customer.name
                                        }}</span>
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!customers.data.length" :colspan="6">
                        {{
                            total
                                ? 'No customers match. Try a shorter search or another status.'
                                : 'No customers yet.'
                        }}
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="customers" />

        <BulkChangeDialog
            :action="changing"
            :count="changing ? counted(changing) : 0"
            :limit="bulkLimit"
            :ids="everyone ? null : ticked"
            :filters="filters"
            @close="changing = null"
            @done="
                changing = null;
                tick(ticked, false);
            "
        />
    </div>
</template>
