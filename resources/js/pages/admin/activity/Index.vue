<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Card } from '@/components/ui/card';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { index } from '@/routes/admin/activity';
import type { Option, Paginated } from '@/types';

type LogEntry = {
    id: number;
    at: string;
    by: string;
    action: string;
    subject: string;
    changes: { field: string; from: string | null; to: string | null }[];
    ip: string | null;
};

const props = defineProps<{
    logs: Paginated<LogEntry>;
    filters: { action: string | null; user: number | null };
    actions: Option[];
    staff: Option[];
}>();

// Select boxes cannot hold an empty value, so "all" stands for no filter.
const ALL = 'all';
const action = ref(props.filters.action ?? ALL);
const user = ref(props.filters.user ? String(props.filters.user) : ALL);

watch([action, user], () => {
    router.get(
        index.url({
            query: {
                action: action.value === ALL ? undefined : action.value,
                user: user.value === ALL ? undefined : user.value,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

const when = (iso: string): string =>
    new Date(iso).toLocaleString('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        hour12: true,
    });
</script>

<template>
    <Head title="Activity log" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Activity log"
            description="Who signed in and what they changed. Entries cannot be edited or deleted."
        />

        <div class="grid gap-4 sm:max-w-xl sm:grid-cols-2">
            <SelectField
                id="filter-action"
                v-model="action"
                label="What"
                :options="[{ value: ALL, label: 'Everything' }, ...actions]"
            />
            <SelectField
                id="filter-user"
                v-model="user"
                label="Who"
                :options="[{ value: ALL, label: 'Everyone' }, ...staff]"
            />
        </div>

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[48rem] [&_td]:align-top">
                <TableHeader>
                    <TableRow>
                        <TableHead>When</TableHead>
                        <TableHead>Who</TableHead>
                        <TableHead>What</TableHead>
                        <TableHead>Changes</TableHead>
                        <TableHead>IP address</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="log in logs.data" :key="log.id">
                        <TableCell class="whitespace-nowrap">
                            <time :datetime="log.at">{{ when(log.at) }}</time>
                        </TableCell>
                        <TableCell class="font-medium">{{ log.by }}</TableCell>
                        <TableCell>
                            {{ log.action }}
                            <span class="text-muted-foreground">
                                · {{ log.subject }}
                            </span>
                        </TableCell>
                        <TableCell
                            class="whitespace-normal max-md:w-full"
                            :class="{ 'max-md:hidden': !log.changes.length }"
                        >
                            <ul v-if="log.changes.length" class="grid gap-0.5">
                                <li
                                    v-for="change in log.changes"
                                    :key="change.field"
                                >
                                    <span class="text-muted-foreground">
                                        {{ change.field }}:
                                    </span>
                                    <template v-if="change.from">
                                        {{ change.from }}
                                        <span aria-label="changed to"> → </span>
                                    </template>
                                    {{ change.to ?? 'none' }}
                                </li>
                            </ul>
                            <span v-else class="text-muted-foreground">—</span>
                        </TableCell>
                        <TableCell
                            class="font-mono text-xs text-muted-foreground"
                        >
                            {{ log.ip ?? '—' }}
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="logs.data.length === 0" :colspan="5">
                        Nothing logged yet.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="logs" />
    </div>
</template>
