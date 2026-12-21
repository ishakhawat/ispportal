<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { menuBreadcrumbs } from '@/navigation/menu';
import { portalNavigation } from '@/navigation/portal';
import { home, logout } from '@/routes/portal';

const page = usePage();
const customer = computed(() => page.props.customer);
const { currentUrl } = useCurrentUrl();
const trail = computed(() =>
    menuBreadcrumbs(portalNavigation, currentUrl.value),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar :groups="portalNavigation" :home="home()">
            <template #footer>
                <SidebarMenu>
                    <SidebarMenuItem
                        v-if="customer"
                        class="grid px-2 py-1.5 text-sm leading-tight group-data-[collapsible=icon]:hidden"
                    >
                        <span class="truncate font-medium">{{
                            customer.name
                        }}</span>
                        <span
                            class="truncate text-xs text-sidebar-foreground/70"
                            >{{ customer.code }}</span
                        >
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            as-child
                            tooltip="Log out"
                            class="h-10 md:h-8"
                        >
                            <Link
                                :href="logout()"
                                as="button"
                                class="w-full"
                                @click="router.flushAll()"
                            >
                                <LogOut aria-hidden="true" />
                                <span>Log out</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </template>
        </AppSidebar>
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="trail" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
