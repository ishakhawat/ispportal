<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { LifeBuoy, Search } from '@lucide/vue';
import { useEventListener, watchDebounced } from '@vueuse/core';
import {
    ListboxContent,
    ListboxFilter,
    ListboxGroup,
    ListboxGroupLabel,
    ListboxItem,
    ListboxRoot,
} from 'reka-ui';
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogBody,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { getInitials } from '@/composables/useInitials';
import { tickets as ticketsIndex } from '@/routes/admin';
import { index as customersIndex, show } from '@/routes/admin/customers';
import { search as find } from '@/routes/admin/header';
import type { StatusValue } from '@/types';

/** Find a customer or a ticket from any admin page: the button in the header, or Ctrl K. */
type Badge = Pick<StatusValue, 'label' | 'tone'>;
type Found = {
    customers: {
        id: number;
        code: string | null;
        name: string;
        phone: string;
        line: Badge;
    }[];
    tickets: {
        id: number;
        category: string;
        customer: string;
        status: Badge;
    }[];
};

/** The most the server sends of each, HeaderController::FOUND: there may be more. */
const FULL = 5;

const http = useHttp();
const list = useTemplateRef('list');
const open = ref(false);
const search = ref('');
const shortcut = ref('Ctrl K');
/** The last answer and the text it belongs to; found is null when it failed. */
const answer = ref<{ text: string; found: Found | null } | null>(null);

const text = computed(() => search.value.trim());
const found = computed(() =>
    answer.value?.text === text.value ? answer.value.found : undefined,
);

const groups = computed(() => {
    if (text.value.length < 2 || !found.value) {
        return [];
    }

    const { customers, tickets } = found.value;

    return [
        {
            label: 'Customers',
            rows: customers.map((customer) => ({
                key: `customer-${customer.id}`,
                initials: getInitials(customer.name),
                title: customer.name,
                detail: [customer.code, customer.phone]
                    .filter(Boolean)
                    .join(', '),
                badge: customer.line,
                url: show.url(customer.id),
            })),
            all: customersIndex.url({ query: { search: text.value } }),
        },
        {
            label: 'Tickets',
            rows: tickets.map((ticket) => ({
                key: `ticket-${ticket.id}`,
                initials: null,
                title: `#${ticket.id} ${ticket.category}`,
                detail: ticket.customer,
                badge: ticket.status,
                url: ticketsIndex.url({
                    query: { status: 'all', ticket: ticket.id },
                }),
            })),
            all: ticketsIndex.url({
                query: { status: 'all', search: text.value },
            }),
        },
    ].filter((group) => group.rows.length);
});

/** What the window says when there is nothing to list. */
const message = computed(() => {
    if (text.value.length < 2) {
        return 'Type a name, part of a mobile number, a customer ID or a ticket number like #12.';
    }

    if (found.value === undefined) {
        return 'Searching…';
    }

    if (found.value === null) {
        return 'The search did not work. Try again.';
    }

    return groups.value.length ? '' : 'Nothing matches. Try a shorter search.';
});

watchDebounced(
    text,
    async (asked) => {
        if (asked.length < 2) {
            return;
        }

        let result: Found | null = null;

        try {
            result = (await http.submit(
                find({ query: { search: asked } }),
            )) as Found;
        } catch {
            // Said in the window.
        }

        // A slow answer to an earlier search must not replace the newer one.
        if (asked === text.value) {
            answer.value = { text: asked, found: result };
            await nextTick();
            list.value?.highlightFirstItem();
        }
    },
    { debounce: 300 },
);

function toggle(value: boolean) {
    open.value = value;

    if (value) {
        search.value = '';
        answer.value = null;
    }
}

function go(url: string) {
    open.value = false;
    router.visit(url);
}

useEventListener('keydown', (event: KeyboardEvent) => {
    if (
        event.key.toLowerCase() !== 'k' ||
        !(event.ctrlKey || event.metaKey) ||
        event.shiftKey ||
        event.altKey
    ) {
        return;
    }

    event.preventDefault();

    // Not over another window: what was typed there would be lost.
    if (open.value || !document.querySelector('[role=dialog]')) {
        toggle(!open.value);
    }
});

// The server cannot know the keyboard, so this waits for the browser.
onMounted(() => {
    if (/Mac|iPhone|iPad/.test(navigator.userAgent)) {
        shortcut.value = '⌘ K';
    }
});
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        class="size-11 rounded-full lg:hidden"
        @click="toggle(true)"
    >
        <Search class="size-5" aria-hidden="true" />
        <span class="sr-only">Search</span>
    </Button>
    <Button
        variant="outline"
        class="h-10 w-64 justify-start font-normal text-muted-foreground max-lg:hidden"
        @click="toggle(true)"
    >
        <Search aria-hidden="true" />
        Search
        <kbd
            class="ml-auto rounded border bg-muted px-1.5 py-0.5 font-sans text-xs"
            >{{ shortcut }}</kbd
        >
    </Button>

    <Dialog :open="open" @update:open="toggle">
        <!-- Held at the top, so it does not jump when the results come. -->
        <DialogContent
            class="top-4 max-h-[min(36rem,calc(100dvh-2rem))] translate-y-0 not-has-data-[slot=dialog-footer]:pb-0 sm:top-[12vh] sm:max-h-[min(36rem,76vh)] sm:max-w-xl"
        >
            <DialogTitle class="sr-only">Search</DialogTitle>
            <DialogDescription class="sr-only"
                >Find a customer or a ticket.</DialogDescription
            >
            <!-- Nothing stays chosen: picking a row opens its page. -->
            <ListboxRoot
                ref="list"
                :model-value="undefined"
                highlight-on-hover
                class="flex min-h-0 flex-col"
            >
                <div
                    class="flex shrink-0 items-center gap-3 border-b pr-12 pl-4"
                >
                    <Search
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <ListboxFilter
                        v-model="search"
                        auto-focus
                        role="combobox"
                        aria-autocomplete="list"
                        aria-controls="header-found"
                        :aria-expanded="groups.length > 0"
                        aria-label="Find a customer or a ticket"
                        placeholder="Name, mobile, ID or ticket number"
                        maxlength="100"
                        autocomplete="off"
                        enterkeyhint="go"
                        class="h-13 w-full min-w-0 bg-transparent text-base outline-none placeholder:text-muted-foreground"
                    />
                </div>

                <DialogBody class="gap-0 p-2">
                    <ListboxContent id="header-found" aria-label="Results">
                        <ListboxGroup
                            v-for="group in groups"
                            :key="group.label"
                            class="pb-1"
                        >
                            <ListboxGroupLabel
                                class="px-3 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                                >{{ group.label }}</ListboxGroupLabel
                            >
                            <ListboxItem
                                v-for="row in group.rows"
                                :key="row.key"
                                :value="row.key"
                                class="flex min-h-13 cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                                @select="go(row.url)"
                            >
                                <Avatar class="size-8" aria-hidden="true">
                                    <AvatarFallback
                                        class="border bg-card text-xs font-medium text-muted-foreground"
                                    >
                                        <template v-if="row.initials">{{
                                            row.initials
                                        }}</template>
                                        <LifeBuoy v-else class="size-4" />
                                    </AvatarFallback>
                                </Avatar>
                                <span class="grid min-w-0 flex-1">
                                    <span class="truncate font-medium">{{
                                        row.title
                                    }}</span>
                                    <span
                                        class="truncate text-xs text-muted-foreground"
                                        >{{ row.detail }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :tone="row.badge.tone"
                                    :label="row.badge.label"
                                />
                            </ListboxItem>
                            <ListboxItem
                                v-if="group.rows.length === FULL"
                                :value="group.label"
                                class="flex min-h-11 cursor-pointer items-center rounded-lg px-3 py-2 text-sm text-muted-foreground outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                                @select="go(group.all)"
                            >
                                Show all {{ group.label.toLowerCase() }} that
                                match
                            </ListboxItem>
                        </ListboxGroup>
                    </ListboxContent>
                    <p
                        role="status"
                        class="text-center text-sm text-balance text-muted-foreground"
                        :class="message ? 'px-4 py-8' : 'sr-only'"
                    >
                        {{ message }}
                    </p>
                </DialogBody>

                <p
                    class="flex shrink-0 gap-4 border-t px-4 py-2.5 text-xs text-muted-foreground max-md:hidden"
                    aria-hidden="true"
                >
                    <span
                        v-for="[key, does] in [
                            ['↑ ↓', 'move'],
                            ['Enter', 'open'],
                            ['Esc', 'close'],
                        ]"
                        :key="key"
                    >
                        <kbd
                            class="mr-1 rounded border bg-muted px-1.5 py-0.5 font-sans"
                            >{{ key }}</kbd
                        >
                        {{ does }}
                    </span>
                </p>
            </ListboxRoot>
        </DialogContent>
    </Dialog>
</template>
