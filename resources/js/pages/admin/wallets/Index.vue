<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SimplePagination from '@/components/SimplePagination.vue';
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
import { show } from '@/routes/admin/wallets';
import type { Paginated } from '@/types';

defineProps<{
    resellers: Paginated<{
        id: number;
        name: string;
        active: boolean;
        customers: number;
        balance: string;
        low: boolean;
    }>;
}>();
</script>

<template>
    <Head title="Reseller wallets" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Reseller wallets"
            description="Resellers pay you ahead and pay their customers' bills from here at the reseller price."
            class="mb-0"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[36rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Reseller</TableHead>
                        <TableHead>Customers</TableHead>
                        <TableHead class="text-right">Balance</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="reseller in resellers.data"
                        :key="reseller.id"
                    >
                        <TableCell>
                            <Link
                                :href="show(reseller.id)"
                                class="row-link font-medium underline-offset-4 hover:underline"
                                >{{ reseller.name }}</Link
                            >
                            <div
                                v-if="!reseller.active"
                                class="text-muted-foreground"
                            >
                                Access turned off
                            </div>
                        </TableCell>
                        <TableCell data-label="Customers">{{
                            reseller.customers.toLocaleString()
                        }}</TableCell>
                        <TableCell
                            data-top
                            class="text-right font-medium tabular-nums"
                            :class="
                                reseller.low && 'text-destructive-foreground'
                            "
                            >{{ reseller.balance }}</TableCell
                        >
                        <!-- On phones the whole row opens the wallet. -->
                        <TableCell class="max-md:hidden">
                            <div class="flex justify-end">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(reseller.id)">
                                        <Eye aria-hidden="true" />
                                        Open
                                        <span class="sr-only"
                                            >wallet of {{ reseller.name }}</span
                                        >
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!resellers.data.length" :colspan="4">
                        No resellers yet. Invite one on the Staff page with a
                        role that sees only its own customers.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="resellers" />
    </div>
</template>
