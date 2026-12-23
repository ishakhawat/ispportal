<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { ref, watch } from 'vue';
import FiberBoxDialog from '@/components/FiberBoxDialog.vue';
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
import { index, show } from '@/routes/admin/fiber-boxes';
import type { Option, Paginated } from '@/types';

type BoxRow = {
    id: number;
    code: string;
    place: string | null;
    pop: string;
    ports: number;
    used: number;
    online: number;
    offline: number;
};

const props = defineProps<{
    boxes: Paginated<BoxRow>;
    filters: { search: string; status: string; pop: string };
    pops: Option[];
    sizes: number[];
    canManage: boolean;
}>();

// Select boxes cannot hold an empty value, so "all" stands for no filter.
const ALL = 'all';
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const pop = ref(props.filters.pop || ALL);
const adding = ref(false);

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

function state(box: BoxRow) {
    if (box.offline) {
        return { tone: 'danger' as const, label: `${box.offline} offline` };
    }

    return box.online
        ? { tone: 'success' as const, label: 'All online' }
        : { tone: 'neutral' as const, label: 'Nobody reports' };
}
</script>

<template>
    <Head title="Fiber boxes" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Fiber boxes"
            description="Where the main cable is split into one cable for each home."
            class="mb-0"
        >
            <Button v-if="canManage" @click="adding = true">
                <Plus aria-hidden="true" />
                Add box
            </Button>
        </Heading>

        <ListFilters
            id="box-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Code or place"
            label="Show boxes"
            :chips="[
                { value: '', label: 'All boxes' },
                { value: 'free', label: 'With a free port' },
            ]"
        >
            <SelectField
                id="box-filter-pop"
                v-model="pop"
                label="Zone (POP)"
                :options="[{ value: ALL, label: 'All zones' }, ...pops]"
            />
        </ListFilters>

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[36rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Box</TableHead>
                        <TableHead>Zone</TableHead>
                        <TableHead>Where</TableHead>
                        <TableHead>Free ports</TableHead>
                        <TableHead>Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="box in boxes.data" :key="box.id">
                        <TableCell>
                            <Link
                                :href="show(box.id)"
                                class="row-link font-medium underline-offset-4 hover:underline"
                                >{{ box.code }}</Link
                            >
                        </TableCell>
                        <TableCell>{{ box.pop }}</TableCell>
                        <TableCell class="text-muted-foreground">{{
                            box.place
                        }}</TableCell>
                        <TableCell data-label="Free ports" class="tabular-nums"
                            >{{ box.ports - box.used }} of
                            {{ box.ports }}</TableCell
                        >
                        <TableCell data-top>
                            <StatusBadge
                                :tone="state(box).tone"
                                :label="state(box).label"
                            />
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!boxes.data.length" :colspan="5">
                        {{
                            filters.search || filters.status || filters.pop
                                ? 'No box matches.'
                                : 'No fiber boxes yet. Add the first one, then connect customers to its ports.'
                        }}
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="boxes" />
    </div>

    <FiberBoxDialog v-model:open="adding" :pops="pops" :sizes="sizes" />
</template>
