<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatTiles from '@/components/StatTiles.vue';
import type { Wallet, WalletChange } from '@/components/WalletDialog.vue';
import WalletDialog from '@/components/WalletDialog.vue';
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
import { show as showInvoice } from '@/routes/admin/invoices';
import type { Paginated } from '@/types';

const props = defineProps<{
    reseller: Wallet;
    /** The reseller is looking at their own wallet. */
    mine: boolean;
    stats: { earned: string };
    entries: Paginated<{
        id: number;
        kind: string;
        amount: string;
        out: boolean;
        invoice: { id: number; number: string | null; customer: string } | null;
        note: string;
        by: string | null;
        at: string;
    }>;
    canChange: boolean;
    types: WalletChange[];
    currency: string;
}>();

const dialogOpen = ref(false);
// Remounts the dialog each time so its fields start fresh.
const dialogKey = ref(0);

function openDialog(): void {
    dialogKey.value++;
    dialogOpen.value = true;
}

const tiles = computed(() => [
    { label: 'Balance', value: props.reseller.balance },
    {
        label: 'Unpaid bills',
        value: props.reseller.unpaid,
        of: 'at the reseller price',
    },
    { label: 'Earned this month', value: props.stats.earned },
]);
</script>

<template>
    <Head :title="mine ? 'My wallet' : `Wallet of ${reseller.name}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            :title="mine ? 'My wallet' : `Wallet of ${reseller.name}`"
            :description="
                mine
                    ? 'Open an unpaid bill to pay it from here at your price. When a customer pays us directly, your margin is added.'
                    : 'Bills paid from here cost the reseller price. When a customer pays you directly, the margin is added.'
            "
            class="mb-0"
        >
            <Button v-if="canChange" @click="openDialog">
                Add or take out money
            </Button>
        </Heading>

        <StatTiles :tiles="tiles" />

        <WalletDialog
            v-if="canChange"
            :key="dialogKey"
            v-model:open="dialogOpen"
            :wallet="reseller"
            :types="types"
            :currency="currency"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[44rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>What</TableHead>
                        <TableHead>Details</TableHead>
                        <TableHead>When</TableHead>
                        <TableHead class="text-right">Amount</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="entry in entries.data" :key="entry.id">
                        <TableCell class="font-medium">{{
                            entry.kind
                        }}</TableCell>
                        <TableCell>
                            <template v-if="entry.invoice">
                                <Link
                                    :href="showInvoice(entry.invoice.id)"
                                    class="font-mono underline-offset-4 hover:underline"
                                    >{{ entry.invoice.number }}</Link
                                >
                                <div class="text-muted-foreground">
                                    {{ entry.invoice.customer }}
                                </div>
                            </template>
                            <template v-else>
                                {{ entry.note }}
                                <div
                                    v-if="entry.by"
                                    class="text-muted-foreground"
                                >
                                    by {{ entry.by }}
                                </div>
                            </template>
                        </TableCell>
                        <TableCell>{{ entry.at }}</TableCell>
                        <TableCell
                            data-top
                            class="text-right font-medium tabular-nums"
                            >{{ entry.out ? '' : '+'
                            }}{{ entry.amount }}</TableCell
                        >
                    </TableRow>
                    <TableEmpty v-if="!entries.data.length" :colspan="4">
                        Nothing yet. The first top-up starts the wallet.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="entries" />
    </div>
</template>
