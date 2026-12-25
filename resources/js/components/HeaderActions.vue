<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy, Plus, UserPlus } from '@lucide/vue';
import { computed } from 'vue';
import AccountMenu from '@/components/AccountMenu.vue';
import HeaderSearch from '@/components/HeaderSearch.vue';
import NotificationsPanel from '@/components/NotificationsPanel.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { tickets } from '@/routes/admin';
import { create } from '@/routes/admin/customers';

/** The right side of the admin header. Staff see only what their role allows; the server checks again. */
const page = usePage();
const customers = computed(() => page.props.auth.access.customers ?? 'none');

const news = [
    { label: 'New customer', icon: UserPlus, href: create() },
    {
        label: 'New ticket',
        icon: LifeBuoy,
        href: tickets({ query: { new: 1 } }),
    },
];
</script>

<template>
    <HeaderSearch v-if="customers !== 'none'" />
    <!-- On phones a plain icon, like the ones beside it. -->
    <DropdownMenu v-if="customers === 'manage'">
        <DropdownMenuTrigger as-child>
            <Button
                class="mx-1.5 h-10 max-md:mx-0 max-md:size-11 max-md:rounded-full max-md:bg-transparent max-md:text-foreground max-md:shadow-none max-md:hover:bg-accent"
            >
                <Plus class="max-md:size-5" aria-hidden="true" />
                <span class="max-md:sr-only">New</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-48">
            <DropdownMenuItem
                v-for="item in news"
                :key="item.label"
                as-child
                class="min-h-10 cursor-pointer"
            >
                <Link :href="item.href">
                    <component :is="item.icon" aria-hidden="true" />
                    {{ item.label }}
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
    <NotificationsPanel />
    <AccountMenu />
</template>
