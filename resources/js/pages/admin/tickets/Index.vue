<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Plus, WifiOff } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import NewTicketDialog from '@/components/NewTicketDialog.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TicketDialog from '@/components/TicketDialog.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ticketIcons } from '@/lib/ticketIcons';
import { tickets as index } from '@/routes/admin';
import type { Option, Paginated, StatusValue } from '@/types';

type Ticket = {
    id: number;
    kind: string;
    category: string;
    status: StatusValue;
    updated: string;
    customer: { code: string | null; name: string };
    message: string;
    /** Who wrote the last message; null when it was the customer. */
    answered_by: string | null;
    /** Their internet right now; null when they do not wait for us. */
    line: Pick<StatusValue, 'label' | 'tone'> | null;
    waited: string;
    late: boolean;
};

const props = defineProps<{
    tickets: Paginated<Ticket>;
    waiting: number;
    /** How long the oldest one has waited. */
    oldest: string | null;
    filters: { search: string; status: string; kind: string };
    kinds: Option[];
    canAnswer: boolean;
    /** The one open in the window. */
    ticket: InstanceType<typeof TicketDialog>['$props']['ticket'];
}>();

const chips = computed(() => [
    { value: 'open', label: 'Waiting', count: props.waiting },
    { value: 'answered', label: 'Answered' },
    { value: 'closed', label: 'Closed' },
    { value: 'all', label: 'All' },
]);

const description = computed(() =>
    props.waiting
        ? `${props.waiting} ${props.waiting === 1 ? 'ticket waits' : 'tickets wait'} for a reply. The oldest has waited ${props.oldest}.`
        : 'Nobody waits for a reply.',
);

const empty = computed(() => {
    if (props.filters.search || props.filters.kind !== 'all') {
        return 'No tickets match. Try a shorter search or another button.';
    }

    return props.filters.status === 'open'
        ? 'Nobody waits for a reply.'
        : 'No tickets here.';
});

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const kind = ref(props.filters.kind);
// "New ticket" in the header opens the window at once: ?new=1.
const adding = ref(
    props.canAnswer &&
        new URLSearchParams(usePage().url.split('?')[1]).has('new'),
);

const address = (
    filters: typeof props.filters,
    more: { page?: number; ticket?: number } = {},
) =>
    index.url({
        query: {
            search: filters.search || undefined,
            status: filters.status === 'open' ? undefined : filters.status,
            kind: filters.kind === 'all' ? undefined : filters.kind,
            ...more,
        },
    });

/** This list as it is now, with a ticket open or none. */
const here = (ticket?: number) => {
    const page = props.tickets.current_page;

    return address(props.filters, {
        page: page > 1 ? page : undefined,
        ticket,
    });
};

const visit = { preserveState: true, preserveScroll: true, replace: true };

function reload() {
    router.get(
        address({
            search: search.value.trim(),
            status: status.value,
            kind: kind.value,
        }),
        {},
        visit,
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch([status, kind], reload);

/** Waiting tickets come with "No internet" first; the other lists are one group without a heading. */
const groups = computed(() => {
    const all = props.tickets.data;

    if (props.filters.status !== 'open') {
        return [{ title: null, urgent: false, tickets: all }];
    }

    const urgent = all.filter((ticket) => ticket.kind === 'no_internet');
    const rest = all.filter((ticket) => ticket.kind !== 'no_internet');

    return [
        { title: 'No internet', urgent: true, tickets: urgent },
        { title: 'Other questions', urgent: false, tickets: rest },
    ].filter((group) => group.tickets.length);
});
</script>

<template>
    <Head title="Support tickets" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Support tickets"
            :description="description"
            class="mb-0"
        >
            <Button
                v-if="canAnswer"
                class="max-md:h-11 max-sm:w-full"
                @click="adding = true"
            >
                <Plus aria-hidden="true" />
                New ticket
            </Button>
        </Heading>

        <ListFilters
            id="ticket-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer name, mobile or ID"
            label="Show tickets"
            :chips="chips"
        >
            <SelectField
                id="ticket-kind"
                v-model="kind"
                label="Kind"
                :options="[{ value: 'all', label: 'All kinds' }, ...kinds]"
            />
        </ListFilters>

        <template v-if="tickets.data.length">
            <section
                v-for="group in groups"
                :key="group.title ?? 'all'"
                class="grid gap-3"
                :aria-label="group.title ?? 'Tickets'"
            >
                <h2
                    v-if="group.title"
                    class="flex items-center gap-2 text-lg font-semibold"
                    :class="{ 'text-destructive-foreground': group.urgent }"
                >
                    <WifiOff
                        v-if="group.urgent"
                        class="size-5"
                        aria-hidden="true"
                    />
                    {{ group.title }}
                </h2>
                <Card class="overflow-hidden py-0">
                    <ul class="divide-y">
                        <li
                            v-for="ticket in group.tickets"
                            :key="ticket.id"
                            class="relative grid grid-cols-[2.25rem_minmax(0,1fr)] items-center gap-x-3 gap-y-3 p-4 text-sm transition-colors focus-within:bg-muted/50 hover:bg-muted/50 md:grid-cols-[2.25rem_minmax(0,1fr)_13rem_5.5rem]"
                        >
                            <span
                                class="grid size-9 place-items-center self-start rounded-full"
                                :class="
                                    ticket.line && ticket.kind === 'no_internet'
                                        ? 'bg-destructive/10 text-destructive-foreground'
                                        : 'bg-muted text-muted-foreground'
                                "
                                aria-hidden="true"
                            >
                                <component
                                    :is="ticketIcons[ticket.kind]"
                                    class="size-1/2"
                                />
                            </span>
                            <div class="min-w-0 wrap-anywhere">
                                <h3 class="text-base font-medium">
                                    <Link
                                        :href="here(ticket.id)"
                                        :only="['ticket']"
                                        preserve-state
                                        preserve-scroll
                                        class="outline-none after:absolute after:inset-0 focus-visible:underline"
                                        >{{ ticket.customer.name }}</Link
                                    >
                                </h3>
                                <p class="text-muted-foreground">
                                    {{ ticket.category }},
                                    {{ ticket.customer.code }}
                                </p>
                                <p class="mt-1 line-clamp-2">
                                    {{ ticket.message }}
                                </p>
                            </div>
                            <div
                                class="col-start-2 grid justify-items-start gap-1 md:col-start-auto"
                            >
                                <template v-if="ticket.line">
                                    <StatusBadge
                                        :tone="ticket.line.tone"
                                        :label="ticket.line.label"
                                    />
                                    <p
                                        :class="
                                            ticket.late
                                                ? 'font-medium text-destructive-foreground'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        Waiting {{ ticket.waited }}
                                    </p>
                                </template>
                                <template v-else>
                                    <StatusBadge
                                        :tone="ticket.status.tone"
                                        :label="ticket.status.label"
                                    />
                                    <p class="text-muted-foreground">
                                        <template v-if="ticket.answered_by"
                                            >{{ ticket.answered_by }},
                                        </template>
                                        {{ ticket.updated }}
                                    </p>
                                </template>
                            </div>
                            <!-- On phones the whole row opens the ticket; only the answer has a button there. -->
                            <div
                                class="relative z-1 col-span-full flex md:col-span-1 md:justify-end"
                                :class="{
                                    'max-md:hidden': !(
                                        canAnswer && ticket.line
                                    ),
                                }"
                            >
                                <Button
                                    :variant="
                                        canAnswer && ticket.line
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="max-md:h-11 max-md:w-full md:h-8"
                                    as-child
                                >
                                    <Link
                                        :href="here(ticket.id)"
                                        :only="['ticket']"
                                        preserve-state
                                        preserve-scroll
                                    >
                                        {{
                                            canAnswer && ticket.line
                                                ? 'Answer'
                                                : 'Open'
                                        }}
                                        <span class="sr-only">{{
                                            ticket.customer.name
                                        }}</span>
                                    </Link>
                                </Button>
                            </div>
                        </li>
                    </ul>
                </Card>
            </section>
        </template>
        <Card v-else class="p-8 text-center text-sm text-muted-foreground">
            {{ empty }}
        </Card>

        <SimplePagination :page="tickets" />
    </div>

    <NewTicketDialog v-model:open="adding" :kinds="kinds" />
    <TicketDialog
        :ticket="ticket"
        :can-answer="canAnswer"
        @close="router.get(here(), {}, { ...visit, only: ['ticket'] })"
    />
</template>
