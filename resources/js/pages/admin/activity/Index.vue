<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DialogBody,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

const summary = (log: LogEntry): string =>
    log.changes
        .map(
            ({ field, from, to }) =>
                `${field}: ${from ? `${from} → ` : ''}${to ?? 'none'}`,
        )
        .join(', ') || '—';

// `entry` stays set while the popup closes, so its text does not vanish first.
const entry = ref<LogEntry>();
const open = ref(false);

function showDetails(log: LogEntry) {
    entry.value = log;
    open.value = true;
}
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
            <ListTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>When</TableHead>
                        <TableHead>Who</TableHead>
                        <TableHead>What</TableHead>
                        <TableHead>Changes</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="log in logs.data" :key="log.id">
                        <TableCell class="whitespace-nowrap">
                            {{ log.at }}
                        </TableCell>
                        <TableCell class="font-medium">{{ log.by }}</TableCell>
                        <TableCell
                            class="max-xl:whitespace-normal md:max-xl:min-w-40"
                        >
                            {{ log.action }}
                            <span class="text-muted-foreground">
                                · {{ log.subject }}
                            </span>
                        </TableCell>
                        <!-- max-w-0 with w-full: takes the space left over, so long text is cut and never widens the table. -->
                        <TableCell
                            class="max-md:w-[calc(100%-4rem)] md:w-full md:max-w-0 md:min-w-40"
                            :class="{ 'max-md:hidden': !log.changes.length }"
                        >
                            <div class="truncate">{{ summary(log) }}</div>
                        </TableCell>
                        <TableCell>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                class="max-md:size-11"
                                title="Details"
                                :aria-label="`Details: ${log.action}, ${log.subject}, ${log.at}`"
                                @click="showDetails(log)"
                            >
                                <Eye aria-hidden="true" />
                            </Button>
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

    <Dialog v-model:open="open">
        <DialogContent v-if="entry" class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ entry.action }}</DialogTitle>
                <DialogDescription>{{ entry.subject }}</DialogDescription>
            </DialogHeader>
            <DialogBody>
                <dl
                    class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 text-sm wrap-anywhere"
                >
                    <dt class="text-muted-foreground">When</dt>
                    <dd>{{ entry.at }}</dd>
                    <dt class="text-muted-foreground">Who</dt>
                    <dd>{{ entry.by }}</dd>
                    <dt class="text-muted-foreground">IP address</dt>
                    <dd>{{ entry.ip ?? '—' }}</dd>
                </dl>
                <section class="border-t pt-4 text-sm" aria-label="Changes">
                    <dl v-if="entry.changes.length" class="grid gap-3">
                        <div
                            v-for="change in entry.changes"
                            :key="change.field"
                        >
                            <dt class="text-muted-foreground">
                                {{ change.field }}
                            </dt>
                            <dd class="wrap-anywhere">
                                <template v-if="change.from">
                                    {{ change.from }}
                                    <span aria-label="changed to"> → </span>
                                </template>
                                {{ change.to ?? 'none' }}
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="text-muted-foreground">
                        Nothing was changed.
                    </p>
                </section>
            </DialogBody>
        </DialogContent>
    </Dialog>
</template>
