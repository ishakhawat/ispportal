<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import { computed } from 'vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { adminBreadcrumbs } from '@/navigation/admin';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const { currentUrl } = useCurrentUrl();

// Pages may pass their own trail; otherwise it comes from the admin menu.
const trail = computed(() =>
    props.breadcrumbs.length
        ? props.breadcrumbs
        : adminBreadcrumbs(currentUrl.value),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="trail" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
