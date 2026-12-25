<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Eye,
    Gauge,
    Hourglass,
    Lock,
    MapPin,
    Moon,
    Pencil,
    Upload,
    Zap,
} from '@lucide/vue';
import MeterBar from '@/components/MeterBar.vue';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { edit, sale } from '@/routes/admin/packages';
import type { PackageRow } from '@/types';

/** One package in the list: speed first, then what it is, who uses it and what it costs. */
defineProps<{
    pkg: PackageRow;
    /** Its part of all customers. */
    percent: number;
    canManage: boolean;
}>();

const icons: Record<PackageRow['facts'][number]['kind'], LucideIcon> = {
    price: Hourglass,
    staff: Lock,
    place: MapPin,
    upload: Upload,
    burst: Zap,
    night: Moon,
    limit: Gauge,
};

function setOnSale(pkg: PackageRow, on: boolean) {
    router.put(sale.url(pkg.id), { on_sale: on }, { preserveScroll: true });
}
</script>

<template>
    <!-- Sized by the card, not the screen: the open menu takes much of a tablet.
         When narrow the whole line opens the package, so the pencil is not needed. -->
    <li class="@container relative">
        <div
            class="grid grid-cols-[auto_minmax(0,1fr)_auto] gap-x-3 gap-y-1 p-3 text-sm sm:p-4 @2xl:grid-cols-[auto_minmax(0,1fr)_8rem_9rem_auto] @2xl:items-center @2xl:gap-x-5"
        >
            <p
                class="row-span-2 min-w-16 self-start rounded-lg px-2 py-1.5 text-center leading-tight @2xl:row-span-1 @2xl:self-center"
                :class="
                    pkg.status === 'active'
                        ? 'bg-primary/10 text-primary'
                        : 'bg-muted text-muted-foreground'
                "
            >
                <span
                    class="block font-display text-xl font-semibold tabular-nums"
                    >{{ pkg.mbps.toLocaleString() }}</span
                >
                <span class="text-xs">Mbps</span>
            </p>

            <div class="min-w-0">
                <h3 class="font-medium wrap-anywhere">
                    <Link
                        :href="edit(pkg.id)"
                        class="rounded-sm underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 @max-2xl:after:absolute @max-2xl:after:inset-0"
                        >{{ pkg.name }}</Link
                    >
                </h3>
                <ul v-if="pkg.facts.length" class="mt-0.5 grid gap-0.5">
                    <li
                        v-for="fact in pkg.facts"
                        :key="fact.kind"
                        class="flex gap-1.5"
                        :class="
                            fact.kind === 'price'
                                ? 'text-warning'
                                : 'text-muted-foreground'
                        "
                    >
                        <component
                            :is="icons[fact.kind]"
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 wrap-anywhere">{{
                            fact.text
                        }}</span>
                    </li>
                </ul>
            </div>

            <div
                class="tabular-nums @max-2xl:col-start-2 @max-2xl:row-start-2"
                :class="{ 'text-muted-foreground': !pkg.customers }"
            >
                {{
                    pkg.customers
                        ? `${pkg.customers.toLocaleString()} ${pkg.customers === 1 ? 'customer' : 'customers'}`
                        : 'No customers'
                }}
                <MeterBar :percent="percent" class="mt-1.5 @max-2xl:hidden" />
            </div>

            <div
                class="text-right tabular-nums @max-2xl:col-start-3 @max-2xl:row-start-1"
            >
                <p class="text-base font-semibold">{{ pkg.price }}</p>
                <p
                    v-if="pkg.reseller_price"
                    class="text-muted-foreground @max-2xl:hidden"
                >
                    Reseller {{ pkg.reseller_price }}
                </p>
            </div>

            <div
                class="flex items-center justify-end gap-3 @max-2xl:col-start-3 @max-2xl:row-start-2 @max-2xl:self-end"
            >
                <!-- after: a 44 px touch area round the small switch. -->
                <Switch
                    v-if="canManage && pkg.status !== 'archived'"
                    :model-value="pkg.status === 'active'"
                    :aria-label="`${pkg.name} on sale`"
                    class="relative after:absolute after:-inset-3.5"
                    @update:model-value="(on: boolean) => setOnSale(pkg, on)"
                />
                <Button
                    variant="ghost"
                    size="icon"
                    class="@max-2xl:hidden"
                    as-child
                >
                    <Link :href="edit(pkg.id)">
                        <component
                            :is="canManage ? Pencil : Eye"
                            aria-hidden="true"
                        />
                        <span class="sr-only"
                            >{{ canManage ? 'Edit' : 'View' }}
                            {{ pkg.name }}</span
                        >
                    </Link>
                </Button>
            </div>
        </div>
    </li>
</template>
