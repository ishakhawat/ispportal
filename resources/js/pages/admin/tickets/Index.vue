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
import { tickets as index } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import { show } from '@/routes/admin/tickets';
import type { Paginated, StatusValue } from '@/types';

const props = defineProps<{
    tickets: Paginated<{
        id: number;
        category: string;
        status: StatusValue;
        updated: string;
        customer: { id: number; code: string | null; name: string };
    }>;
    waiting: number;
    filters: { search: string; status: string };
}>();

const chips = computed(() => [
    { value: '', label: 'All' },
    { value: 'open', label: 'Waiting for reply', count: props.waiting },
    { value: 'answered', label: 'Answered' },
    { value: 'closed', label: 'Closed' },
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
    <Head title="Support tickets" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Support tickets"
            description="Customers write from My account › Support. They get an SMS when you answer."
            class="mb-0"
        />

        <ListFilters
            id="ticket-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer name, mobile or ID"
            label="Show tickets by status"
            :chips="chips"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[44rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Ticket</TableHead>
                        <TableHead>Customer</TableHead>
                        <TableHead>Last message</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="ticket in tickets.data" :key="ticket.id">
                        <TableCell>
                            <Link
                                :href="show(ticket.id)"
                                class="row-link font-medium underline-offset-4 hover:underline"
                                >{{ ticket.category }}</Link
                            >
                            <div class="text-muted-foreground">
                                #{{ ticket.id }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <Link
                                :href="showCustomer(ticket.customer.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ ticket.customer.name }}</Link
                            >
                            <div class="text-muted-foreground">
                                {{ ticket.customer.code }}
                            </div>
                        </TableCell>
                        <TableCell>{{ ticket.updated }}</TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="ticket.status.tone"
                                :label="ticket.status.label"
                            />
                        </TableCell>
                        <!-- On phones the whole row opens the ticket. -->
                        <TableCell class="max-md:hidden">
                            <div class="flex justify-end">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(ticket.id)">
                                        <Eye aria-hidden="true" />
                                        Open
                                        <span class="sr-only"
                                            >ticket {{ ticket.id }}</span
                                        >
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!tickets.data.length" :colspan="5">
                        {{
                            filters.search || filters.status
                                ? 'No tickets match. Try a shorter search or another status.'
                                : 'No tickets yet. Customers open them from their portal.'
                        }}
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="tickets" />
    </div>
</template>
