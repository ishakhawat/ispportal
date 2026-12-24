<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

defineProps<{
    groups: NavGroup[];
}>();

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

// A customer's page lights up "Customers"; the Dashboard only lights up itself.
const isActive = (item: NavItem): boolean =>
    isCurrentUrl(item.href) ||
    (!item.exact && isCurrentOrParentUrl(`${toUrl(item.href)}/`));

const hasActiveChild = (item: NavItem): boolean =>
    item.children?.some((child) => isCurrentUrl(child.href)) ?? false;

// The brand colour marks the current page; rows are 40 px tall on phones for touch.
const rowClass =
    'h-10 md:h-8 data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground';
</script>

<template>
    <SidebarGroup v-for="group in groups" :key="group.label" class="py-1">
        <SidebarGroupLabel>{{ group.label }}</SidebarGroupLabel>
        <SidebarMenu>
            <template v-for="item in group.items" :key="item.title">
                <Collapsible
                    v-if="item.children"
                    as-child
                    :default-open="hasActiveChild(item)"
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="item.title"
                                :is-active="hasActiveChild(item)"
                                :class="rowClass"
                            >
                                <component :is="item.icon" aria-hidden="true" />
                                <span>{{ item.title }}</span>
                                <ChevronRight
                                    aria-hidden="true"
                                    class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="child in item.children"
                                    :key="child.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="isCurrentUrl(child.href)"
                                        class="h-10 md:h-7"
                                    >
                                        <Link
                                            :href="child.href"
                                            :aria-current="
                                                isCurrentUrl(child.href)
                                                    ? 'page'
                                                    : undefined
                                            "
                                        >
                                            <span>{{ child.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>

                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="isActive(item)"
                        :tooltip="item.title"
                        :class="rowClass"
                    >
                        <Link
                            :href="item.href"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            <component :is="item.icon" aria-hidden="true" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
