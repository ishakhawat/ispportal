<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import type { Tone } from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { create, edit } from '@/routes/admin/packages';

defineProps<{
    packages: {
        id: number;
        name: string;
        type: string;
        status: { label: string; tone: Tone };
        speed: string;
        burst: string | null;
        customers: number;
        price: string;
        night_boost: string | null;
    }[];
    canManage: boolean;
}>();
</script>

<template>
    <Head title="Packages" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading
            :level="1"
            title="Packages"
            description="Speeds and prices customers can sign up for."
        >
            <Button v-if="canManage" as-child>
                <Link :href="create()">
                    <Plus aria-hidden="true" />
                    New package
                </Link>
            </Button>
        </Heading>

        <Card class="overflow-hidden py-0">
            <Table
                class="min-w-[48rem] [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>Package</TableHead>
                        <TableHead>Down / Up</TableHead>
                        <TableHead>Burst</TableHead>
                        <TableHead>Price / month</TableHead>
                        <TableHead>Night boost</TableHead>
                        <TableHead class="text-right">Customers</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead
                            ><span class="sr-only">Actions</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="pkg in packages" :key="pkg.id">
                        <TableCell>
                            <!-- The name links too, so phones need not scroll to the button. -->
                            <Link
                                :href="edit(pkg.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ pkg.name }}</Link
                            >
                            <div class="text-muted-foreground">
                                {{ pkg.type }}
                            </div>
                        </TableCell>
                        <TableCell>{{ pkg.speed }}</TableCell>
                        <TableCell>{{ pkg.burst ?? '—' }}</TableCell>
                        <TableCell class="tabular-nums">{{
                            pkg.price
                        }}</TableCell>
                        <TableCell>{{ pkg.night_boost ?? '—' }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            pkg.customers.toLocaleString()
                        }}</TableCell>
                        <TableCell>
                            <StatusBadge
                                :tone="pkg.status.tone"
                                :label="pkg.status.label"
                            />
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="edit(pkg.id)">
                                    {{ canManage ? 'Edit' : 'View' }}
                                    <span class="sr-only">{{ pkg.name }}</span>
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="packages.length === 0" :colspan="7">
                        No packages yet.
                    </TableEmpty>
                </TableBody>
            </Table>
        </Card>

        <p class="mt-4 max-w-3xl text-sm text-muted-foreground">
            Packages are never deleted. Archive one to stop offering it: its
            customers and old invoices keep it.
        </p>
    </div>
</template>
