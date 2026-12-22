<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Upload } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import CustomerImportController from '@/actions/App/Http/Controllers/Admin/CustomerImportController';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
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
import { create, edit, index, show } from '@/routes/admin/customers';
import type { Option, Paginated, StatusValue } from '@/types';

type CustomerRow = {
    id: number;
    code: string | null;
    name: string;
    phone: string;
    login: string;
    package: string;
    pop: string;
    status: StatusValue;
};

const props = defineProps<{
    customers: Paginated<CustomerRow>;
    filters: { search: string; status: string; pop: string };
    total: number;
    counts: Record<string, number>;
    statuses: Option[];
    pops: Option[];
    canCreate: boolean;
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

        <Card class="overflow-hidden py-0">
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
                            <Link
                                :href="show(customer.id)"
                                class="row-link font-medium underline-offset-4 hover:underline"
                                >{{ customer.name }}</Link
                            >
                            <div class="text-muted-foreground">
                                {{ customer.code }} ·
                                {{ customer.login }}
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
    </div>
</template>
