<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, LogOut, UserCog } from '@lucide/vue';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import CopyrightLine from '@/components/CopyrightLine.vue';
import LanguageSwitch from '@/components/LanguageSwitch.vue';
import { Button } from '@/components/ui/button';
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
                    <SidebarMenuItem v-if="!customer?.visited">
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
            <div class="sticky top-0 z-10 print:hidden">
                <!-- For staff, so in English like the console. -->
                <div
                    v-if="customer?.visited"
                    lang="en"
                    class="flex items-center gap-3 bg-primary px-4 py-2 text-sm text-primary-foreground"
                >
                    <UserCog class="size-5 shrink-0" aria-hidden="true" />
                    <p class="min-w-0 flex-1 wrap-anywhere">
                        <span class="font-medium"
                            >You are in the portal of {{ customer.name }}
                            <template v-if="customer.code"
                                >({{ customer.code }})</template
                            ></span
                        >
                        <span class="block max-sm:hidden"
                            >Changes are real and saved under your name.</span
                        >
                    </p>
                    <Button
                        as-child
                        size="sm"
                        variant="secondary"
                        class="max-md:h-11"
                    >
                        <Link
                            :href="logout()"
                            as="button"
                            @click="router.flushAll()"
                        >
                            <ArrowLeft aria-hidden="true" />
                            Back to admin
                        </Link>
                    </Button>
                </div>
                <AppSidebarHeader :breadcrumbs="trail" />
            </div>
            <slot />
            <CopyrightLine class="px-4 pb-4 md:px-6" />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
