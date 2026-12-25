<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-2 border-b border-border bg-background px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:h-16 print:hidden"
    >
        <div class="flex min-w-0 items-center gap-2">
            <!-- Beside the admin buttons a narrow phone has no room for the word "Menu". -->
            <SidebarTrigger
                class="-ml-2 md:-ml-1"
                :class="$slots.default && '[&>span]:max-[24rem]:sr-only'"
            />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div
            v-if="$slots.default"
            class="-mr-1.5 ml-auto flex items-center justify-end gap-1 lg:flex-1"
        >
            <slot />
        </div>
    </header>
</template>
