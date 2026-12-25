<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, UserRound } from '@lucide/vue';
import { DropdownMenuRadioItem } from 'reka-ui';
import { computed } from 'vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { appearances, useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

/**
 * The signed-in staff member: who they are, light or dark, their account and
 * signing out. The slot is another button to open it than the round one.
 */
withDefaults(
    defineProps<{ side?: 'top' | 'bottom'; align?: 'start' | 'end' }>(),
    { side: 'bottom', align: 'end' },
);

const page = usePage();
const auth = computed(() => page.props.auth);
const { appearance, updateAppearance } = useAppearance();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <slot>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11 rounded-full"
                >
                    <Avatar class="size-9" aria-hidden="true">
                        <AvatarFallback
                            class="bg-primary font-medium text-primary-foreground"
                            >{{ getInitials(auth.user.name) }}</AvatarFallback
                        >
                    </Avatar>
                    <span class="sr-only">Account of {{ auth.user.name }}</span>
                </Button>
            </slot>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            :side="side"
            :align="align"
            class="w-72 rounded-xl p-2"
        >
            <DropdownMenuLabel class="grid px-2 pt-1 pb-3 font-normal">
                <span class="truncate font-medium">{{ auth.user.name }}</span>
                <span class="truncate text-muted-foreground">{{
                    auth.user.email
                }}</span>
                <span v-if="auth.role" class="truncate text-muted-foreground">{{
                    auth.role
                }}</span>
            </DropdownMenuLabel>
            <DropdownMenuRadioGroup
                :model-value="appearance"
                aria-label="Light or dark"
                class="mb-2 grid grid-cols-3 gap-1 rounded-lg bg-muted p-1"
            >
                <!-- The menu stays open, so the change can be seen and undone. -->
                <DropdownMenuRadioItem
                    v-for="{ value, Icon, label } in appearances"
                    :key="value"
                    :value="value"
                    class="flex min-h-9 cursor-pointer items-center justify-center gap-1.5 rounded-md text-sm text-muted-foreground outline-none data-highlighted:text-foreground data-highlighted:ring-2 data-highlighted:ring-ring/50 data-[state=checked]:bg-card data-[state=checked]:text-foreground data-[state=checked]:shadow-xs max-md:min-h-11 dark:data-[state=checked]:bg-input"
                    @select.prevent="updateAppearance(value)"
                >
                    <component :is="Icon" class="size-4" aria-hidden="true" />
                    {{ label }}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
            <DropdownMenuItem as-child class="min-h-10 max-md:min-h-11">
                <Link class="w-full cursor-pointer" :href="edit()" prefetch>
                    <UserRound aria-hidden="true" />
                    My account
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem as-child class="min-h-10 max-md:min-h-11">
                <Link
                    class="w-full cursor-pointer"
                    :href="logout()"
                    as="button"
                    data-test="logout-button"
                    @click="router.flushAll()"
                >
                    <LogOut aria-hidden="true" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
