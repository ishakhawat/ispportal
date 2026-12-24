<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import CopyrightLine from '@/components/CopyrightLine.vue';
import LanguageSwitch from '@/components/LanguageSwitch.vue';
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
import { t } from '@/lib/i18n';

const page = usePage();
const customer = computed(() => page.props.customer);
const { currentUrl } = useCurrentUrl();
const navigation = portalNavigation();
const trail = computed(() => menuBreadcrumbs(navigation, currentUrl.value));
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar :groups="navigation" :home="home()">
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
                        <SidebarMenuButton as-child class="h-10 md:h-8">
                            <LanguageSwitch />
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            as-child
                            :tooltip="t('Log out')"
                            class="h-10 md:h-8"
                        >
                            <Link
                                :href="logout()"
                                as="button"
                                class="w-full"
                                @click="router.flushAll()"
                            >
                                <LogOut aria-hidden="true" />
                                <span>{{ t('Log out') }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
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
