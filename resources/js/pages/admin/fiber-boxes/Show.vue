<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronRight,
    Pencil,
    Search,
    Unplug,
    UserRound,
    WifiOff,
    Wrench,
} from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import FiberBoxController from '@/actions/App/Http/Controllers/Admin/FiberBoxController';
import CustomerAvatar from '@/components/CustomerAvatar.vue';
import FiberBoxDialog from '@/components/FiberBoxDialog.vue';
import FiberLine from '@/components/FiberLine.vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { show as showCustomer } from '@/routes/admin/customers';
import type { FiberGuide, Option } from '@/types';

type Port = {
    number: number;
    used: boolean;
    customer: {
        id: number;
        name: string;
        code: string | null;
        drop_length: number | null;
        /** Null when they do not report, e.g. a static IP. */
        online: boolean | null;
        /** Their account status when it is not Active. */
        status: string | null;
        fault: string;
    } | null;
};

const props = defineProps<{
    box: {
        id: number;
        code: string;
        place: string | null;
        ports: number;
        latitude: number | null;
        longitude: number | null;
        pop_id: string;
        pop: string;
        fault: string;
        online: number;
        offline: number;
    };
    ports: Port[];
    guide: FiberGuide;
    candidates?: {
        id: number;
        name: string;
        code: string | null;
        address: string;
    }[];
    pops: Option[];
    sizes: number[];
    canManage: boolean;
    canPlan: boolean;
}>();

const editing = ref(false);
const deleting = ref(false);
const freeing = ref(false);
const empty = computed(() => props.ports.every((port) => !port.used));

// Someone offline first: that is why people open this page.
const chosen = ref(
    (
        props.ports.find((port) => port.customer?.online === false) ??
        props.ports[0]
    ).number,
);
const port = computed(
    () =>
        props.ports.find((port) => port.number === chosen.value) ??
        props.ports[0],
);

function state(port: Port) {
    const customer = port.customer;

    if (!customer) {
        return port.used
            ? { tone: 'neutral' as const, label: 'In use' }
            : { tone: 'neutral' as const, label: 'Free' };
    }

    if (customer.status) {
        return { tone: 'neutral' as const, label: customer.status };
    }

    if (customer.online === null) {
        return { tone: 'neutral' as const, label: 'Does not report' };
    }

    return customer.online
        ? { tone: 'success' as const, label: 'Online' }
        : { tone: 'danger' as const, label: 'Offline' };
}

const boxState = computed(() =>
    props.box.offline
        ? {
              tone: 'danger' as const,
              label: `${props.box.offline} of ${props.box.online + props.box.offline} offline`,
          }
        : props.box.online
          ? { tone: 'success' as const, label: 'All online' }
          : { tone: 'neutral' as const, label: 'Nobody reports' },
);

const find = ref('');
const searching = ref(false);

function search() {
    router.reload({
        only: ['candidates'],
        data: { find: find.value.trim() || undefined },
        onStart: () => (searching.value = true),
        onFinish: () => (searching.value = false),
    });
}

// People to connect are asked for only when a free port is open.
watch(
    port,
    (now) => {
        if (!now.used && props.canManage && !props.candidates) {
            search();
        }
    },
    { immediate: true },
);
watchDebounced(find, search, { debounce: 300 });

function connect(customer: number) {
    router.put(
        FiberBoxController.connect.url(customer),
        { fiber_box_id: props.box.id, fiber_port: chosen.value },
        {
            preserveScroll: true,
            onStart: () => (searching.value = true),
            onFinish: () => (searching.value = false),
        },
    );
}
</script>

<template>
    <Head :title="`Fiber box ${box.code}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            :title="`Fiber box ${box.code}`"
            :description="[box.pop, box.place].filter(Boolean).join(', ')"
            class="mb-0"
        >
            <div v-if="canManage" class="flex gap-2">
                <Button v-if="empty" variant="outline" @click="deleting = true">
                    Delete
                </Button>
                <Button variant="outline" @click="editing = true">
                    <Pencil aria-hidden="true" />
                    Edit
                </Button>
            </div>
        </Heading>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <Card>
                <CardHeader>
                    <CardTitle class="flex flex-wrap items-center gap-3">
                        Ports
                        <StatusBadge
                            :tone="boxState.tone"
                            :label="boxState.label"
                        />
                    </CardTitle>
                    <CardDescription>{{
                        guide[box.fault].advice
                    }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-6">
                    <FiberLine :parts="guide[box.fault].parts" />
                    <ul
                        class="grid grid-cols-4 gap-2 rounded-xl border bg-muted/50 p-3"
                    >
                        <li v-for="item in ports" :key="item.number">
                            <button
                                type="button"
                                class="grid h-20 w-full content-center justify-items-center gap-0.5 rounded-lg border bg-card px-1 text-center outline-none hover:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-pressed:border-primary aria-pressed:ring-1 aria-pressed:ring-primary"
                                :class="
                                    !item.used &&
                                    'border-dashed bg-transparent text-muted-foreground'
                                "
                                :aria-pressed="item.number === chosen"
                                @click="chosen = item.number"
                            >
                                <span class="sr-only">Port</span>
                                <span
                                    class="flex items-center gap-1.5 font-display text-lg leading-tight font-semibold tabular-nums"
                                >
                                    <WifiOff
                                        v-if="state(item).tone === 'danger'"
                                        class="size-4 text-destructive"
                                        aria-hidden="true"
                                    />
                                    {{ item.number }}
                                </span>
                                <span class="w-full truncate text-xs">{{
                                    item.customer?.name ?? state(item).label
                                }}</span>
                                <span
                                    v-if="item.customer"
                                    class="w-full truncate text-xs"
                                    :class="
                                        state(item).tone === 'danger'
                                            ? 'text-destructive-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ state(item).label }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex flex-wrap items-center gap-3">
                        Port {{ port.number }}
                        <StatusBadge
                            :tone="state(port).tone"
                            :label="state(port).label"
                        />
                    </CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4 text-sm">
                    <template v-if="port.customer">
                        <Link
                            :href="showCustomer(port.customer.id)"
                            class="-mx-3 -mt-3 flex items-center gap-3 rounded-lg px-3 py-2 transition-colors outline-none hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50"
                        >
                            <CustomerAvatar :name="port.customer.name" />
                            <span class="min-w-0 flex-1 wrap-anywhere">
                                <span class="block text-base font-medium">{{
                                    port.customer.name
                                }}</span>
                                <span class="block text-muted-foreground"
                                    >{{ port.customer.code
                                    }}<template v-if="port.customer.drop_length"
                                        >, {{ port.customer.drop_length }} m of
                                        cable</template
                                    ></span
                                >
                            </span>
                            <ChevronRight
                                class="size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Link>
                        <template v-if="port.customer.online === false">
                            <p>{{ guide[port.customer.fault].advice }}</p>
                            <FiberLine
                                :parts="guide[port.customer.fault].parts"
                            />
                        </template>
                        <!-- The buttons share a line, or stand under each other when it is too narrow. -->
                        <div
                            class="flex flex-wrap gap-2 *:flex-1 max-md:*:h-11"
                        >
                            <Button
                                v-if="canPlan && port.customer.online === false"
                                class="basis-full"
                                as-child
                            >
                                <Link
                                    :href="
                                        showCustomer(port.customer.id, {
                                            query: { technician: 1 },
                                        })
                                    "
                                >
                                    <Wrench aria-hidden="true" />
                                    Send technician
                                </Link>
                            </Button>
                            <Button variant="outline" as-child>
                                <Link :href="showCustomer(port.customer.id)">
                                    <UserRound aria-hidden="true" />
                                    View customer
                                </Link>
                            </Button>
                            <Button
                                v-if="canManage"
                                variant="outline"
                                @click="freeing = true"
                            >
                                <Unplug aria-hidden="true" />
                                Free port
                            </Button>
                        </div>
                    </template>
                    <p v-else-if="port.used">
                        A customer you cannot open is on this port.
                    </p>
                    <p v-else-if="!canManage">Nobody is on this port.</p>
                    <template v-else>
                        <div class="grid gap-2">
                            <Label for="port-find">Connect a customer</Label>
                            <div class="relative">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="port-find"
                                    v-model="find"
                                    type="search"
                                    class="pl-9"
                                    placeholder="Name, mobile or customer ID"
                                    autocomplete="off"
                                />
                            </div>
                        </div>
                        <Spinner v-if="!candidates" class="mx-auto" />
                        <ul v-else-if="candidates.length" class="divide-y">
                            <li
                                v-for="customer in candidates"
                                :key="customer.id"
                                class="flex items-center justify-between gap-3 py-2"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate font-medium">{{
                                        customer.name
                                    }}</span>
                                    <span
                                        class="block truncate text-muted-foreground"
                                        >{{ customer.address }}</span
                                    >
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :disabled="searching"
                                    @click="connect(customer.id)"
                                >
                                    Connect
                                    <span class="sr-only">{{
                                        customer.name
                                    }}</span>
                                </Button>
                            </li>
                        </ul>
                        <p v-else class="text-muted-foreground">
                            {{
                                find
                                    ? 'Nobody in this zone without a box matches.'
                                    : 'Every customer of this zone is on a box already.'
                            }}
                        </p>
                    </template>
                </CardContent>
            </Card>
        </div>
    </div>

    <FiberBoxDialog
        v-if="canManage"
        v-model:open="editing"
        :box="box"
        :pops="pops"
        :sizes="sizes"
    />

    <Dialog v-model:open="freeing">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Free port {{ port.number }}?</DialogTitle>
                <DialogDescription>
                    {{ port.customer?.name }} keeps their internet and bills.
                    The portal only forgets which port their cable is in.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-if="port.customer"
                v-bind="FiberBoxController.disconnect.form(port.customer.id)"
                :options="{ preserveScroll: true }"
                @success="freeing = false"
                v-slot="{ processing }"
            >
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Free port
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="deleting">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete box {{ box.code }}?</DialogTitle>
                <DialogDescription>
                    It leaves the list and the live map. This cannot be undone.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="FiberBoxController.destroy.form(box.id)"
                v-slot="{ processing }"
            >
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Delete box
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
