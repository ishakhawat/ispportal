<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import CopyrightLine from '@/components/CopyrightLine.vue';
import NavUser from '@/components/NavUser.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { adminBreadcrumbs, visibleNavigation } from '@/navigation/admin';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const { currentUrl } = useCurrentUrl();
const page = usePage();
const navigation = computed(() => visibleNavigation(page.props.auth.access));

// Pages may pass their own trail; otherwise it comes from the admin menu.
const trail = computed(() =>
    props.breadcrumbs.length
        ? props.breadcrumbs
        : adminBreadcrumbs(currentUrl.value),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar :groups="navigation" :home="dashboard()">
            <template #footer>
                <NavUser />
            </template>
        </AppSidebar>
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="trail" />
            <slot />
            <CopyrightLine class="px-4 pb-4 md:px-6" />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
