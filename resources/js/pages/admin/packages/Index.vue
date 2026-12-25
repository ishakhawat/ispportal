<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Archive, ChevronDown, Plus } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import PackageLine from '@/components/PackageLine.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { create } from '@/routes/admin/packages';
import type { Option, PackageRow } from '@/types';

const props = defineProps<{
    /** Slowest first. */
    packages: PackageRow[];
    types: Option[];
    canManage: boolean;
}>();

const groups = computed(() =>
    props.types
        .map((type) => ({
            ...type,
            packages: props.packages.filter(
                (pkg) => pkg.type === type.value && pkg.status !== 'archived',
            ),
        }))
        .filter((group) => group.packages.length),
);
const archived = computed(() =>
    props.packages.filter((pkg) => pkg.status === 'archived'),
);
const customers = computed(() =>
    props.packages.reduce((sum, pkg) => sum + pkg.customers, 0),
);
const percent = (pkg: PackageRow) =>
    customers.value ? (pkg.customers / customers.value) * 100 : 0;

const description = computed(() => {
    const onSale = props.packages.filter(
        (pkg) => pkg.status === 'active',
    ).length;
    const count = `${onSale} on sale, ${customers.value.toLocaleString()} ${customers.value === 1 ? 'customer' : 'customers'}.`;

    return props.canManage
        ? `${count} Switch one off to hide it from customers.`
        : count;
});
</script>

<template>
    <Head title="Packages" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            :level="1"
            title="Packages"
            :description="description"
            class="mb-0"
        >
            <Button v-if="canManage" as-child class="max-sm:h-11 max-sm:w-full">
                <Link :href="create()">
                    <Plus aria-hidden="true" />
                    New package
                </Link>
            </Button>
        </Heading>

        <section
            v-for="group in groups"
            :key="group.value"
            class="grid gap-3"
            :aria-labelledby="`packages-${group.value}`"
        >
            <h2 :id="`packages-${group.value}`" class="text-lg font-semibold">
                {{ group.label }}
            </h2>
            <Card class="py-0">
                <ul class="divide-y">
                    <PackageLine
                        v-for="pkg in group.packages"
                        :key="pkg.id"
                        :pkg="pkg"
                        :percent="percent(pkg)"
                        :can-manage="canManage"
                    />
                </ul>
            </Card>
        </section>

        <Card v-if="archived.length" class="py-0">
            <details class="group">
                <summary
                    class="flex cursor-pointer list-none items-center gap-3 rounded-xl p-4 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-details-marker]:hidden"
                >
                    <Archive
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="font-medium"
                            >Archived ({{ archived.length }})</span
                        >
                        <span class="block text-muted-foreground"
                            >Not for new customers. Packages are never deleted:
                            customers and old bills keep them.</span
                        >
                    </span>
                    <ChevronDown
                        class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                        aria-hidden="true"
                    />
                </summary>
                <ul class="divide-y border-t">
                    <PackageLine
                        v-for="pkg in archived"
                        :key="pkg.id"
                        :pkg="pkg"
                        :percent="percent(pkg)"
                        :can-manage="canManage"
                    />
                </ul>
            </details>
        </Card>

        <Card
            v-if="packages.length === 0"
            class="items-center p-8 text-center text-sm text-muted-foreground"
        >
            No packages yet.
        </Card>
    </div>
</template>
