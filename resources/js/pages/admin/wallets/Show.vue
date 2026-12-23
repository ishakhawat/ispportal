<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WalletController from '@/actions/App/Http/Controllers/Admin/WalletController';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatTiles from '@/components/StatTiles.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as showInvoice } from '@/routes/admin/invoices';
import type { Option, Paginated } from '@/types';

const props = defineProps<{
    reseller: { id: number; name: string };
    /** The reseller is looking at their own wallet. */
    mine: boolean;
    stats: { balance: string; earned: string; to_pay: string };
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
    types: Option[];
    currency: string;
}>();

const TOP_UP = 'top_up';
const type = ref(TOP_UP);

const tiles = computed(() => [
    { label: 'Balance', value: props.stats.balance },
    {
        label: 'Unpaid bills',
        value: props.stats.to_pay,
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
        />

        <StatTiles :tiles="tiles" />

        <Card v-if="canChange">
            <CardHeader>
                <CardTitle>Add or take out money</CardTitle>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="WalletController.store.form(reseller.id)"
                    :options="{ preserveScroll: true }"
                    reset-on-success
                    class="grid items-start gap-4 md:grid-cols-3"
                    v-slot="{ errors, processing }"
                >
                    <SelectField
                        id="wallet-type"
                        v-model="type"
                        name="type"
                        label="What happened"
                        :options="types"
                        :error="errors.type"
                    />
                    <TextField
                        id="wallet-amount"
                        name="amount"
                        label="Amount"
                        inputmode="decimal"
                        required
                        :prefix="currency"
                        :error="errors.amount"
                    />
                    <TextField
                        v-if="type === TOP_UP"
                        id="wallet-reference"
                        key="reference"
                        name="reference"
                        label="Receipt or transaction number"
                        required
                        maxlength="100"
                        :error="errors.reference"
                    />
                    <TextField
                        v-else
                        id="wallet-note"
                        key="note"
                        name="note"
                        label="Reason"
                        required
                        maxlength="255"
                        :error="errors.note"
                    />
                    <Button
                        type="submit"
                        class="justify-self-start"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Save
                    </Button>
                </Form>
            </CardContent>
        </Card>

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
