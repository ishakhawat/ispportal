<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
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
import { jobs as index } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import { show } from '@/routes/admin/jobs';
import type { FieldJobSummary, Paginated } from '@/types';

const props = defineProps<{
    jobs: Paginated<
        FieldJobSummary & {
            customer: {
                id: number;
                code: string | null;
                name: string;
                phone: string;
                address: string;
            };
        }
    >;
    open: number;
    filters: { search: string; status: string };
}>();

const chips = computed(() => [
    { value: '', label: 'All' },
    { value: 'open', label: 'To do', count: props.open },
    { value: 'done', label: 'Done' },
    { value: 'cancelled', label: 'Cancelled' },
]);

const search = ref(props.filters.search);
const status = ref(props.filters.status);

function reload() {
    router.get(
        index.url({
            query: {
                search: search.value.trim() || undefined,
                status: status.value || undefined,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch(status, reload);
</script>

<template>
    <Head title="Technician jobs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Technician jobs"
            description="New connections, repairs and other visits. Add one from the customer's page."
            class="mb-0"
        />

        <ListFilters
            id="job-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer name, mobile or ID"
            label="Show jobs by status"
            :chips="chips"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[44rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Job</TableHead>
                        <TableHead>Customer</TableHead>
                        <TableHead>Technician</TableHead>
                        <TableHead>Date</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="job in jobs.data" :key="job.id">
                        <TableCell>
                            <Link
                                :href="show(job.id)"
                                class="row-link font-medium underline-offset-4 hover:underline"
                                >{{ job.type }}</Link
                            >
                            <div class="text-muted-foreground">
                                #{{ job.id }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <Link
                                :href="showCustomer(job.customer.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ job.customer.name }}</Link
                            >
                            <div
                                class="max-w-72 truncate text-muted-foreground"
                            >
                                {{ job.customer.address }}
                            </div>
                        </TableCell>
                        <TableCell data-label="Technician">{{
                            job.technician ?? 'Not taken yet'
                        }}</TableCell>
                        <TableCell data-label="Date">{{
                            job.due ?? 'Any day'
                        }}</TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="job.late ? 'danger' : job.status.tone"
                                :label="job.late ? 'Late' : job.status.label"
                            />
                        </TableCell>
                        <!-- On phones the whole row opens the job. -->
                        <TableCell class="max-md:hidden">
                            <div class="flex justify-end">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(job.id)">
                                        <Eye aria-hidden="true" />
                                        Open
                                        <span class="sr-only"
                                            >job {{ job.id }}</span
                                        >
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!jobs.data.length" :colspan="6">
                        {{
                            filters.search || filters.status
                                ? 'No jobs match. Try a shorter search or another status.'
                                : 'No jobs yet. Open a customer and press "Send a technician".'
                        }}
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="jobs" />
    </div>
</template>
