<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import StaticIpController from '@/actions/App/Http/Controllers/Admin/StaticIpController';
import Heading from '@/components/Heading.vue';
import ReleaseStaticIpButton from '@/components/ReleaseStaticIpButton.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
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
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show } from '@/routes/admin/customers';
import type { Option, Paginated } from '@/types';

type Block = {
    id: number;
    cidr: string;
    gateway: string;
    router: { id: number; name: string; pop: string };
    upstream: string | null;
    used: number;
    usable: number;
    price: string;
    price_value: string;
};

const props = defineProps<{
    stats: { in_use: number; usable: number; free: number; income: string };
    blocks: Block[];
    assigned: Paginated<{
        id: number;
        ip: string;
        customer: { id: number; code: string | null; name: string };
        since: string | null;
        price: string;
    }>;
    routers: Option[];
    currency: string;
    restDays: number;
    canManage: boolean;
}>();

const tiles = computed(() => [
    {
        label: 'In use',
        value: props.stats.in_use.toLocaleString(),
        of: `of ${props.stats.usable.toLocaleString()}`,
    },
    { label: 'Free to assign', value: props.stats.free.toLocaleString() },
    { label: 'Static IP income a month', value: props.stats.income },
]);

const open = ref(false);
const editing = ref<Block | null>(null);
const routerId = ref('');

function openDialog(block: Block | null) {
    editing.value = block;
    routerId.value = props.routers.length === 1 ? props.routers[0].value : '';
    open.value = true;
}

const action = computed(() =>
    editing.value
        ? StaticIpController.updateBlock.form(editing.value.id)
        : StaticIpController.storeBlock.form(),
);
</script>

<template>
    <Head title="Static IPs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Static IPs"
            description="Public addresses customers rent each month. RADIUS gives them to the customer's router; assign one from the customer's page."
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add IP block
            </Button>
        </Heading>

        <dl class="grid gap-4 sm:grid-cols-3">
            <Card v-for="tile in tiles" :key="tile.label" class="gap-1 px-6">
                <dt class="text-sm text-muted-foreground">{{ tile.label }}</dt>
                <dd class="text-2xl font-semibold tabular-nums">
                    {{ tile.value }}
                    <span
                        v-if="tile.of"
                        class="text-base font-normal text-muted-foreground"
                        >{{ tile.of }}</span
                    >
                </dd>
            </Card>
        </dl>

        <section aria-labelledby="blocks-heading" class="grid gap-3">
            <h2 id="blocks-heading" class="text-lg font-semibold">IP blocks</h2>
            <Card class="overflow-hidden py-0">
                <Table
                    class="min-w-[44rem] [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4"
                >
                    <TableHeader>
                        <TableRow>
                            <TableHead>Block</TableHead>
                            <TableHead>Routed to</TableHead>
                            <TableHead>From upstream</TableHead>
                            <TableHead class="text-right">In use</TableHead>
                            <TableHead class="text-right"
                                >Price a month</TableHead
                            >
                            <TableHead v-if="canManage">
                                <span class="sr-only">Actions</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="block in blocks" :key="block.id">
                            <TableCell>
                                <div class="font-mono font-medium">
                                    {{ block.cidr }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    Gateway {{ block.gateway }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div class="font-medium">
                                    {{ block.router.name }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ block.router.pop }}
                                </div>
                            </TableCell>
                            <TableCell>{{ block.upstream ?? '—' }}</TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ block.used }} of {{ block.usable }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ block.price }}
                            </TableCell>
                            <TableCell v-if="canManage" class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openDialog(block)"
                                >
                                    Edit
                                    <span class="sr-only">{{
                                        block.cidr
                                    }}</span>
                                </Button>
                            </TableCell>
                        </TableRow>
                        <TableEmpty
                            v-if="!blocks.length"
                            :colspan="canManage ? 6 : 5"
                        >
                            No IP blocks yet. Add each public block and the
                            router it is routed to.
                        </TableEmpty>
                    </TableBody>
                </Table>
            </Card>
            <p class="text-sm text-muted-foreground">
                A customer can only get an address from a block on a router at
                their POP.
            </p>
        </section>

        <section aria-labelledby="assigned-heading" class="grid gap-3">
            <h2 id="assigned-heading" class="text-lg font-semibold">
                Assigned
            </h2>
            <Card class="overflow-hidden py-0">
                <Table
                    class="min-w-[40rem] [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4"
                >
                    <TableHeader>
                        <TableRow>
                            <TableHead>Customer</TableHead>
                            <TableHead>IP address</TableHead>
                            <TableHead>Since</TableHead>
                            <TableHead class="text-right">Price</TableHead>
                            <TableHead v-if="canManage">
                                <span class="sr-only">Actions</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in assigned.data" :key="row.id">
                            <TableCell>
                                <Link
                                    :href="show(row.customer.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ row.customer.name }}</Link
                                >
                                <div class="text-sm text-muted-foreground">
                                    {{ row.customer.code }}
                                </div>
                            </TableCell>
                            <TableCell class="font-mono">{{
                                row.ip
                            }}</TableCell>
                            <TableCell>{{ row.since ?? '—' }}</TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ row.price }}
                            </TableCell>
                            <TableCell v-if="canManage" class="text-right">
                                <ReleaseStaticIpButton
                                    :static-ip="row"
                                    :customer="row.customer.name"
                                    :rest-days="restDays"
                                />
                            </TableCell>
                        </TableRow>
                        <TableEmpty
                            v-if="!assigned.data.length"
                            :colspan="canManage ? 5 : 4"
                        >
                            No static IPs assigned yet.
                        </TableEmpty>
                    </TableBody>
                </Table>
            </Card>
            <SimplePagination :page="assigned" />
            <p class="text-sm text-muted-foreground">
                A released IP rests for {{ restDays }} days before anyone else
                can get it, so traffic meant for the old customer never reaches
                a new one.
            </p>
        </section>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editing ? `Edit block ${editing.cidr}` : 'Add IP block'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        editing
                            ? 'The block and its router stay as they are: customers hold addresses from it. A new price is for new assignments.'
                            : 'A public block your upstream routes to one router.'
                    }}
                </DialogDescription>
            </DialogHeader>
            <!-- Keyed so the fields start fresh for each block. -->
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="action"
                class="grid gap-4 sm:grid-cols-2"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <template v-if="!editing">
                    <TextField
                        id="block-cidr"
                        label="Block"
                        name="cidr"
                        :error="errors.cidr"
                        hint="Network and size, from /22 to /30."
                        required
                        inputmode="decimal"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="203.0.113.0/27"
                    />
                    <SelectField
                        id="block-router"
                        v-model="routerId"
                        label="Routed to"
                        name="router_id"
                        :options="routers"
                        :error="errors.router_id"
                    />
                </template>
                <TextField
                    id="block-upstream"
                    label="From upstream (optional)"
                    name="upstream"
                    :default-value="editing?.upstream ?? ''"
                    :error="errors.upstream"
                    maxlength="60"
                    placeholder="IIG name"
                />
                <TextField
                    id="block-price"
                    label="Price a month"
                    name="price"
                    :default-value="editing?.price_value ?? ''"
                    :error="errors.price"
                    :prefix="currency"
                    hint="The default when assigning."
                    required
                    inputmode="decimal"
                />
                <DialogFooter class="sm:col-span-2">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editing ? 'Save' : 'Add block' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
