<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link, router } from '@inertiajs/vue3';
import { onMounted, onUnmounted } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { NavGroup } from '@/types';

/** The sidebar of the admin console and of the customer portal; each passes its own menu and footer. */
defineProps<{
    groups: NavGroup[];
    home: NonNullable<InertiaLinkProps['href']>;
}>();

// On a phone the sidebar lies over the page: a tapped link shows its page.
const { setOpenMobile } = useSidebar();
let stop: (() => void) | undefined;
onMounted(() => (stop = router.on('navigate', () => setOpenMobile(false))));
onUnmounted(() => stop?.());
</script>

<template>
    <Sidebar collapsible="icon">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="home">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="groups" />
        </SidebarContent>

        <SidebarFooter v-if="$slots.footer">
            <slot name="footer" />
        </SidebarFooter>
    </Sidebar>
</template>
