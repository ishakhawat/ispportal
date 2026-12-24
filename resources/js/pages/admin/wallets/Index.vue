<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import StatTiles from '@/components/StatTiles.vue';
import type { Wallet, WalletChange } from '@/components/WalletDialog.vue';
import WalletDialog from '@/components/WalletDialog.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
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
import { getInitials } from '@/composables/useInitials';
import { show } from '@/routes/admin/wallets';

type Reseller = Wallet & {
    active: boolean;
    customers: number;
    bills: number;
    last_top_up: string | null;
    needs_top_up: boolean;
    /** Short of this to pay every bill; null when it is enough. */
    missing: string | null;
    can_change: boolean;
};

const props = defineProps<{
    totals: { balance: string; unpaid: string; bills: number };
    /** Those who need a top-up first. */
    resellers: Reseller[];
    types: WalletChange[];
    currency: string;
}>();

const count = (value: number, one: string) =>
    `${value.toLocaleString()} ${one}${value === 1 ? '' : 's'}`;

const needing = computed(
    () => props.resellers.filter((reseller) => reseller.needs_top_up).length,
);
const tiles = computed(() => [
    {
        label: 'Money in wallets',
        value: props.totals.balance,
        of: count(props.resellers.length, 'reseller'),
    },
    {
        label: 'Unpaid bills',
        value: props.totals.unpaid,
        of: `${count(props.totals.bills, 'bill')}, at the reseller price`,
    },
    {
        label: 'Need a top-up',
        value: needing.value.toLocaleString(),
        of: 'Not enough for their bills, or empty',
    },
]);

/** Whether the money is enough, in words and an icon, never colour alone. */
function state(reseller: Reseller) {
    if (!reseller.active) {
        return null;
    }

    if (reseller.balance_minor <= 0) {
        return {
            icon: CircleAlert,
            tone: 'text-destructive-foreground',
            label: reseller.balance_minor < 0 ? 'Below zero' : 'Empty',
        };
    }

    return reseller.missing
        ? {
              icon: TriangleAlert,
              tone: 'text-warning',
              label: `${reseller.missing} short for the bills`,
          }
        : {
              icon: CircleCheck,
              tone: 'text-success',
              label: 'Enough for all bills',
          };
}

const search = ref('');
const status = ref('');
const chips = computed(() => [
    { value: '', label: 'All', count: props.resellers.length },
    { value: 'low', label: 'Need a top-up', count: needing.value },
]);
const shown = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.resellers
        .filter(
            (reseller) =>
                (!status.value || reseller.needs_top_up) &&
                reseller.name.toLowerCase().includes(text),
        )
        .map((reseller) => ({ ...reseller, state: state(reseller) }));
});

const dialogOpen = ref(false);
const changing = ref<Reseller | null>(null);
// Remounts the dialog each time so its fields start fresh.
const dialogKey = ref(0);

function openDialog(reseller: Reseller): void {
    changing.value = reseller;
    dialogKey.value++;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Reseller wallets" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Reseller wallets"
            description="Resellers pay you ahead. Their customers' bills are paid from this money."
            class="mb-0"
        />

        <template v-if="resellers.length">
            <StatTiles :tiles="tiles" />

            <ListFilters
                id="reseller-search"
                v-model:search="search"
                v-model:status="status"
                placeholder="Reseller name"
                label="Show resellers by balance"
                :chips="chips"
            />
        </template>

        <Card class="overflow-hidden py-0">
            <ListTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>Reseller</TableHead>
                        <TableHead>Balance</TableHead>
                        <TableHead>Unpaid bills</TableHead>
                        <TableHead>Last top-up</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="reseller in shown" :key="reseller.id">
                        <TableCell class="whitespace-normal">
                            <div class="flex items-center gap-3">
                                <Avatar aria-hidden="true">
                                    <AvatarFallback>{{
                                        getInitials(reseller.name)
                                    }}</AvatarFallback>
                                </Avatar>
                                <div class="min-w-0">
                                    <Link
                                        :href="show(reseller.id)"
                                        class="row-link font-medium underline-offset-4 hover:underline"
                                        >{{ reseller.name }}</Link
                                    >
                                    <div class="text-muted-foreground">
                                        {{
                                            count(
                                                reseller.customers,
                                                'customer',
                                            )
                                        }}<template v-if="!reseller.active"
                                            >, access turned off</template
                                        >
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="max-md:w-full max-md:pl-11!">
                            <div class="font-medium tabular-nums">
                                {{ reseller.balance }}
                            </div>
                            <div
                                v-if="reseller.state"
                                class="flex items-center gap-1.5"
                                :class="reseller.state.tone"
                            >
                                <component
                                    :is="reseller.state.icon"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ reseller.state.label }}
                            </div>
                        </TableCell>
                        <TableCell
                            data-label="Unpaid bills"
                            class="tabular-nums max-md:w-full max-md:pl-11!"
                        >
                            {{ reseller.unpaid }}
                            <span
                                v-if="reseller.bills"
                                class="text-muted-foreground max-md:before:content-['('] max-md:after:content-[')'] md:block"
                                >{{ count(reseller.bills, 'bill') }}</span
                            >
                        </TableCell>
                        <TableCell
                            data-label="Last top-up"
                            class="max-md:w-full max-md:pl-11!"
                        >
                            {{ reseller.last_top_up ?? 'None yet' }}
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                v-if="reseller.can_change"
                                variant="outline"
                                size="sm"
                                class="max-md:h-11"
                                :aria-label="`Add money for ${reseller.name}`"
                                @click="openDialog(reseller)"
                            >
                                Add money
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!resellers.length" :colspan="5">
                        No resellers yet. Invite one on the Staff page with a
                        role that sees only its own customers.
                    </TableEmpty>
                    <TableEmpty v-else-if="!shown.length" :colspan="5">
                        Nobody matches. Try another name or filter.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <WalletDialog
            v-if="changing"
            :key="dialogKey"
            v-model:open="dialogOpen"
            :wallet="changing"
            :types="types"
            :currency="currency"
        />
    </div>
</template>
