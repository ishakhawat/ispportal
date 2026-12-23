<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import PopController from '@/actions/App/Http/Controllers/Admin/PopController';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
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
import type { Option } from '@/types';

type PopRow = {
    id: number;
    name: string;
    code: string;
    location: string | null;
    region: { id: number; name: string };
    customers: number;
};

type Region = { id: number; name: string; code: string };

const props = defineProps<{
    pops: PopRow[];
    regions: Option[];
    canManage: boolean;
    /** Null for regional staff, who do not change regions. */
    allRegions: Region[] | null;
}>();

const open = ref(false);
const editing = ref<PopRow | null>(null);
const regionId = ref('');

function openDialog(pop: PopRow | null) {
    editing.value = pop;
    regionId.value = pop
        ? String(pop.region.id)
        : props.regions.length === 1
          ? props.regions[0].value
          : '';
    open.value = true;
}

const regionOpen = ref(false);
const editingRegion = ref<Region | null>(null);

function openRegion(region: Region | null) {
    editingRegion.value = region;
    regionOpen.value = true;
}

const action = computed(() =>
    editing.value
        ? PopController.update.form(editing.value.id)
        : PopController.store.form(),
);
</script>

<template>
    <Head title="POPs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="POPs"
            description="Points of presence: where customers' lines meet your network in each region."
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add POP
            </Button>
        </Heading>

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[36rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>POP</TableHead>
                        <TableHead>Code</TableHead>
                        <TableHead>Region</TableHead>
                        <TableHead class="text-right">Customers</TableHead>
                        <TableHead v-if="canManage">
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="pop in pops" :key="pop.id">
                        <TableCell class="font-medium">{{
                            pop.name
                        }}</TableCell>
                        <TableCell class="font-mono">{{ pop.code }}</TableCell>
                        <TableCell>{{ pop.region.name }}</TableCell>
                        <TableCell
                            data-label="Customers"
                            class="text-right tabular-nums"
                            >{{ pop.customers.toLocaleString() }}</TableCell
                        >
                        <TableCell v-if="canManage" class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="openDialog(pop)"
                            >
                                Edit
                                <span class="sr-only">{{ pop.name }}</span>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty
                        v-if="!pops.length"
                        :colspan="canManage ? 5 : 4"
                    >
                        No POPs yet. Add one before adding customers.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <p class="text-sm text-muted-foreground">
            POPs are never deleted. The code starts each customer ID, e.g.
            MRP-10234; changing it later keeps existing IDs.
        </p>

        <template v-if="allRegions">
            <Heading
                title="Regions"
                description="Regional staff see only their own region. Moving a POP to another region moves its customers too."
                class="mt-4 mb-0"
            >
                <Button variant="outline" @click="openRegion(null)">
                    <Plus aria-hidden="true" />
                    Add region
                </Button>
            </Heading>
            <ul class="flex flex-wrap gap-2">
                <li v-for="region in allRegions" :key="region.id">
                    <Button
                        variant="outline"
                        size="sm"
                        @click="openRegion(region)"
                    >
                        {{ region.name }}
                        <span class="font-mono text-muted-foreground">{{
                            region.code
                        }}</span>
                        <Pencil aria-hidden="true" />
                        <span class="sr-only">Edit</span>
                    </Button>
                </li>
            </ul>
        </template>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{ editing ? `Edit POP: ${editing.name}` : 'Add POP' }}
                </DialogTitle>
                <DialogDescription>
                    Customers are put on a POP; routers join it later.
                </DialogDescription>
            </DialogHeader>
            <!-- Keyed so the fields start fresh for each POP. -->
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="action"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <SelectField
                    id="pop-region"
                    v-model="regionId"
                    label="Region"
                    name="region_id"
                    :options="regions"
                    :error="errors.region_id"
                />
                <TextField
                    id="pop-name"
                    label="Name"
                    name="name"
                    :default-value="editing?.name"
                    :error="errors.name"
                    required
                    maxlength="60"
                    placeholder="Mirpur"
                />
                <TextField
                    id="pop-code"
                    label="Code"
                    name="code"
                    :default-value="editing?.code"
                    :error="errors.code"
                    hint="2–6 letters."
                    required
                    maxlength="6"
                    autocapitalize="characters"
                    placeholder="MRP"
                />
                <TextField
                    id="pop-location"
                    label="Location (optional)"
                    name="location"
                    :default-value="editing?.location ?? ''"
                    :error="errors.latitude ?? errors.longitude"
                    hint="For the live map. In Google Maps, press and hold the place and copy its two numbers."
                    autocomplete="off"
                    placeholder="23.8042, 90.3667"
                />
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editing ? 'Save changes' : 'Add POP' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="regionOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editingRegion
                            ? `Edit region: ${editingRegion.name}`
                            : 'Add region'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Regions are never deleted: staff, POPs and customers belong
                    to one.
                </DialogDescription>
            </DialogHeader>
            <Form
                :key="editingRegion?.id ?? 'new'"
                v-bind="
                    editingRegion
                        ? RegionController.update.form(editingRegion.id)
                        : RegionController.store.form()
                "
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                @success="regionOpen = false"
                v-slot="{ errors, processing }"
            >
                <TextField
                    id="region-name"
                    label="Name"
                    name="name"
                    :default-value="editingRegion?.name"
                    :error="errors.name"
                    required
                    maxlength="60"
                    placeholder="Dhaka"
                />
                <TextField
                    id="region-code"
                    label="Code"
                    name="code"
                    :default-value="editingRegion?.code"
                    :error="errors.code"
                    hint="2–10 letters."
                    required
                    maxlength="10"
                    autocapitalize="characters"
                    placeholder="DHA"
                />
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editingRegion ? 'Save changes' : 'Add region' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
