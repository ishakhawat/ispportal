<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import AccountMenu from '@/components/AccountMenu.vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import CopyrightLine from '@/components/CopyrightLine.vue';
import HeaderActions from '@/components/HeaderActions.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { getInitials } from '@/composables/useInitials';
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
                <SidebarMenu>
                    <SidebarMenuItem>
                        <AccountMenu side="top" align="start">
                            <SidebarMenuButton
                                size="lg"
                                class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                            >
                                <Avatar class="size-8" aria-hidden="true">
                                    <AvatarFallback
                                        class="bg-primary font-medium text-primary-foreground"
                                        >{{
                                            getInitials(
                                                page.props.auth.user.name,
                                            )
                                        }}</AvatarFallback
                                    >
                                </Avatar>
                                <span class="grid min-w-0 flex-1 leading-tight">
                                    <span class="truncate font-medium">{{
                                        page.props.auth.user.name
                                    }}</span>
                                    <span
                                        class="truncate text-xs text-sidebar-foreground/70"
                                        >My account</span
                                    >
                                </span>
                                <ChevronsUpDown aria-hidden="true" />
                            </SidebarMenuButton>
                        </AccountMenu>
                    </SidebarMenuItem>
                </SidebarMenu>
            </template>
        </AppSidebar>
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="trail">
                <HeaderActions />
            </AppSidebarHeader>
            <slot />
            <CopyrightLine class="px-4 pb-4 md:px-6" />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
