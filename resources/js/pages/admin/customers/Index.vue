<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    CalendarClock,
    Check,
    EllipsisVertical,
    Eye,
    LogIn,
    MessageSquare,
    Minus,
    Pencil,
    Plus,
    RotateCcw,
    RotateCw,
    Upload,
    WifiOff,
} from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import CustomerImportController from '@/actions/App/Http/Controllers/Admin/CustomerImportController';
import BulkChangeDialog from '@/components/BulkChangeDialog.vue';
import CustomerAvatar from '@/components/CustomerAvatar.vue';
import Heading from '@/components/Heading.vue';
import SearchField from '@/components/SearchField.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusChips from '@/components/StatusChips.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import { toneText } from '@/lib/tones';
import { create, edit, index, show } from '@/routes/admin/customers';
import type { BulkAction, Option, Paginated, StatusValue } from '@/types';

type Note = Pick<StatusValue, 'label' | 'tone'>;

type CustomerRow = {
    id: number;
    code: string | null;
    name: string;
    login: string;
    package: string;
    pop: string;
    line: Note;
    /** What they owe or until when they paid; null for staff who may not see bills. */
    bill: Note | null;
    /** What can be done to them from the list. */
    bulk: BulkAction[];
    /** Their connection can be restarted. */
    canKick: boolean;
};

const props = defineProps<{
    customers: Paginated<CustomerRow>;
    filters: { search: string; status: string; pop: string };
    total: number;
    counts: Record<string, number>;
    /** Active, but their internet is off now. */
    offline: number;
    /** Active, and their paid time ends in a few days. */
    ending: number;
    statuses: Option[];
    pops: Option[];
    canCreate: boolean;
    canOpenPortal: boolean;
    /** Per action, how many customers matching the filters it is for; empty when this role has none. */
    bulk: Partial<Record<BulkAction, number>>;
    /** Above this many at once, a second person must approve. */
    bulkLimit: number;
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
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            except: ['offline'],
        },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch([status, pop], reload);

/** Into the customer's own portal; what staff do there is saved under their name. */
const logIn = (id: number) =>
    router.post(CustomerController.openPortal.url(id));

const restartConnection = (id: number) =>
    router.post(
        CustomerController.kick.url(id),
        {},
        { preserveScroll: true, preserveState: true },
    );

const ACTIONS = [
    { value: 'bulk_sms', label: 'Send SMS', icon: MessageSquare },
    { value: 'bulk_restore', label: 'Restore', icon: RotateCcw },
    { value: 'bulk_suspend', label: 'Suspend', icon: Ban },
] as const;

// Only customers something can be done to can be ticked.
const tickable = computed(() =>
    props.customers.data
        .filter((customer) => customer.bulk.length)
        .map((customer) => customer.id),
);
/** Everyone who can be ticked, on every page. */
const reachable = computed(() =>
    Math.max(
        props.bulk.bulk_sms ?? 0,
        (props.bulk.bulk_suspend ?? 0) + (props.bulk.bulk_restore ?? 0),
    ),
);
const ticked = ref<number[]>([]);
/** Everyone who matches the filters, not only this page. */
const everyone = ref(false);
const changing = ref<BulkAction | null>(null);
const chosen = computed(() =>
    everyone.value ? reachable.value : ticked.value.length,
);
const pageTicked = computed(() =>
    ticked.value.length === 0
        ? false
        : ticked.value.length === tickable.value.length || 'indeterminate',
);

/** How many of the chosen customers an action is for. */
const counted = (action: BulkAction) =>
    everyone.value
        ? (props.bulk[action] ?? 0)
        : props.customers.data.filter(
              (customer) =>
                  ticked.value.includes(customer.id) &&
                  customer.bulk.includes(action),
          ).length;

function tick(ids: number[], on: boolean | 'indeterminate') {
    everyone.value = false;
    ticked.value = on
        ? [...new Set([...ticked.value, ...ids])]
        : ticked.value.filter((id) => !ids.includes(id));
}

// Another page, search or status shows other people: never keep hidden ones ticked.
watch(
    () => props.customers,
    () => tick(ticked.value, false),
);

const people = (count: number) =>
    `${count.toLocaleString()} ${count === 1 ? 'customer' : 'customers'}`;

// Counts change as customers do, so the buttons follow the props.
const chips = computed(() => [
    { value: '', label: 'All', count: props.total },
    {
        value: 'offline',
        label: 'Offline now',
        count: props.offline,
        icon: WifiOff,
    },
    {
        value: 'ending',
        label: 'Ends soon',
        count: props.ending,
        icon: CalendarClock,
    },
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
            :description="`${people(total)}, ${offline.toLocaleString()} offline now`"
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

        <Card class="gap-0 overflow-hidden py-0">
            <div class="grid gap-3 border-b p-4">
                <StatusChips
                    v-model="status"
                    label="Show customers by status"
                    :chips="chips"
                />
                <!-- The boxes say what they are for; their labels are for screen readers. -->
                <div
                    class="grid gap-3 md:grid-cols-[minmax(0,1fr)_14rem] [&_label]:sr-only"
                >
                    <SearchField
                        id="customer-search"
                        v-model="search"
                        placeholder="Name, mobile, customer ID or username"
                    />
                    <SelectField
                        id="customer-pop-filter"
                        v-model="pop"
                        label="POP"
                        :options="[{ value: ALL, label: 'All POPs' }, ...pops]"
                    />
                </div>
            </div>
            <div
                v-if="tickable.length"
                class="flex min-h-13 flex-wrap items-center gap-x-4 gap-y-2 border-b bg-muted/50 px-4 py-2"
            >
                <div class="flex items-center gap-3">
                    <Checkbox
                        id="tick-page"
                        :model-value="pageTicked"
                        @update:model-value="(on) => tick(tickable, on)"
                    >
                        <Minus
                            v-if="pageTicked === 'indeterminate'"
                            class="size-3.5 text-foreground"
                        />
                        <Check v-else class="size-3.5" />
                    </Checkbox>
                    <Label for="tick-page" class="py-2">
                        {{
                            chosen ? `${people(chosen)} selected` : 'Select all'
                        }}
                    </Label>
                </div>
                <Button
                    v-if="
                        pageTicked === true &&
                        !everyone &&
                        reachable > tickable.length
                    "
                    variant="link"
                    size="sm"
                    class="px-0"
                    @click="everyone = true"
                >
                    Select all {{ reachable.toLocaleString() }} that match
                </Button>
                <div v-if="chosen" class="ml-auto flex flex-wrap gap-2">
                    <template v-for="action in ACTIONS" :key="action.value">
                        <Button
                            v-if="counted(action.value)"
                            variant="outline"
                            size="sm"
                            @click="changing = action.value"
                        >
                            <component :is="action.icon" aria-hidden="true" />
                            {{ action.label }}
                        </Button>
                    </template>
                </div>
            </div>
            <!-- isolate: the tick boxes and menus sit above their line, not above the page header. -->
            <ul
                v-if="customers.data.length"
                class="@container isolate divide-y"
            >
                <li
                    v-for="customer in customers.data"
                    :key="customer.id"
                    class="relative grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-4 py-3 text-sm transition-colors @2xl:grid-cols-[auto_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_auto] @2xl:gap-x-4"
                    :class="
                        ticked.includes(customer.id)
                            ? 'bg-primary/10'
                            : 'focus-within:bg-muted/50 hover:bg-muted/50'
                    "
                >
                    <div
                        class="flex items-center gap-3 self-start @2xl:self-center"
                    >
                        <!-- before: a 44 px touch area round the small box. -->
                        <Checkbox
                            v-if="tickable.length"
                            class="relative z-10 before:absolute before:-inset-3.5"
                            :aria-label="`Select ${customer.name}`"
                            :disabled="!customer.bulk.length"
                            :model-value="ticked.includes(customer.id)"
                            @update:model-value="
                                (on) => tick([customer.id], on)
                            "
                        />
                        <CustomerAvatar
                            :name="customer.name"
                            :tone="customer.line.tone"
                        />
                    </div>
                    <div class="min-w-0 wrap-anywhere">
                        <!-- after: the whole line opens the customer. -->
                        <Link
                            :href="show(customer.id)"
                            class="text-base font-medium outline-none after:absolute after:inset-0 focus-visible:underline"
                            >{{ customer.name }}</Link
                        >
                        <p class="text-muted-foreground">
                            {{ customer.code }}, {{ customer.login }}
                        </p>
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap gap-x-2 wrap-anywhere @max-2xl:col-start-2 @2xl:flex-col"
                    >
                        <p>{{ customer.package }}</p>
                        <p class="text-muted-foreground">{{ customer.pop }}</p>
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap gap-x-2 wrap-anywhere @max-2xl:col-start-2 @2xl:flex-col"
                    >
                        <p :class="toneText[customer.line.tone]">
                            {{ customer.line.label }}
                        </p>
                        <p
                            v-if="customer.bill"
                            class="tabular-nums"
                            :class="toneText[customer.bill.tone]"
                        >
                            {{ customer.bill.label }}
                        </p>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="z-10 -mr-2 max-sm:size-11 @max-2xl:col-start-3 @max-2xl:row-start-1"
                                :aria-label="`More for ${customer.name}`"
                            >
                                <EllipsisVertical aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem as-child class="max-sm:min-h-11">
                                <Link :href="show(customer.id)">
                                    <Eye aria-hidden="true" />
                                    View
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="canCreate"
                                as-child
                                class="max-sm:min-h-11"
                            >
                                <Link :href="edit(customer.id)">
                                    <Pencil aria-hidden="true" />
                                    Edit
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="canOpenPortal"
                                class="max-sm:min-h-11"
                                @select="logIn(customer.id)"
                            >
                                <LogIn aria-hidden="true" />
                                Log in as customer
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="customer.canKick"
                                class="max-sm:min-h-11"
                                @select="restartConnection(customer.id)"
                            >
                                <RotateCw aria-hidden="true" />
                                Restart connection
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </li>
            </ul>
            <p
                v-else
                class="px-4 py-10 text-center text-sm text-muted-foreground"
            >
                {{
                    total
                        ? 'No customers match. Try a shorter search or another status.'
                        : 'No customers yet.'
                }}
            </p>
        </Card>

        <SimplePagination :page="customers" />

        <BulkChangeDialog
            :action="changing"
            :count="changing ? counted(changing) : 0"
            :limit="bulkLimit"
            :ids="everyone ? null : ticked"
            :filters="filters"
            @close="changing = null"
            @done="
                changing = null;
                tick(ticked, false);
            "
        />
    </div>
</template>
