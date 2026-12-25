<script setup lang="ts">
import { Link, router, useHttp, usePage } from '@inertiajs/vue3';
import { Bell, Check } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useWhileHere } from '@/composables/useWhileHere';
import { attentionLooks } from '@/lib/attention';
import { attention } from '@/routes/admin/header';
import type { AttentionItem } from '@/types';

/** The bell: the dashboard's "Do now" list on every admin page. */
const http = useHttp();
const open = ref(false);
const items = ref<AttentionItem[] | null>(null);
const failed = ref(false);
/**
 * The lines this person has seen, with their mark. Lines that went away are forgotten, so they are new when they return.
 * shortcut: kept in this browser, move it to the users table when people ask for one bell on phone and computer.
 */
const seen = useLocalStorage<Record<string, string>>(
    `bell-seen:${usePage().props.auth.user.id}`,
    {},
);

const marks = (list: AttentionItem[]) =>
    Object.fromEntries(list.map((item) => [item.key, item.mark]));
/** "Good to know" is never new: it asks for nothing. */
const isNew = (item: AttentionItem) =>
    item.tone !== 'neutral' &&
    (!(item.key in seen.value) || item.mark > seen.value[item.key]);

// On closing, so the new lines stay marked while the panel is open.
watch(open, (opened) => {
    if (!opened && items.value) {
        seen.value = marks(items.value);
    }
});

async function load() {
    try {
        items.value = (await http.submit(attention())) as AttentionItem[];
        failed.value = false;
        const here = marks(items.value);
        seen.value = Object.fromEntries(
            Object.entries(seen.value).filter(([key]) => key in here),
        );
    } catch {
        failed.value = true;
    }
}

onMounted(load);

// Opening a page or saving something may have solved one. A search or a refresh of the same page does not count.
onUnmounted(
    router.on('finish', ({ detail: { visit } }) => {
        const samePage = visit.method === 'get' && visit.preserveState;

        if (!visit.prefetch && !samePage) {
            void load();
        }
    }),
);

useWhileHere(load, 60_000);

const groups = computed(() =>
    [
        {
            title: 'Fix now',
            tone: 'danger',
            color: 'text-destructive-foreground',
        },
        { title: 'To do', tone: 'warning', color: 'text-warning' },
        {
            title: 'Good to know',
            tone: 'neutral',
            color: 'text-muted-foreground',
        },
    ]
        .map((group) => ({
            ...group,
            items: (items.value ?? []).filter(
                (item) => item.tone === group.tone,
            ),
        }))
        .filter((group) => group.items.length),
);

const count = computed(() => (items.value ?? []).filter(isNew).length);
/** Still broken, though seen: a dot without a number. */
const urgent = computed(() =>
    (items.value ?? []).some((item) => item.tone === 'danger'),
);
</script>

<template>
    <Sheet v-model:open="open">
        <SheetTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative size-11 rounded-full"
            >
                <Bell class="size-5" aria-hidden="true" />
                <span class="sr-only"
                    >Notifications<template v-if="count"
                        >, {{ count }} new</template
                    ><template v-else-if="urgent"
                        >, something to fix</template
                    ></span
                >
                <span
                    v-if="count"
                    class="absolute top-0.5 right-0.5 grid h-4.5 min-w-4.5 place-items-center rounded-full bg-destructive px-1 text-[0.6875rem] leading-none text-white tabular-nums"
                    aria-hidden="true"
                    >{{ count }}</span
                >
                <span
                    v-else-if="urgent"
                    class="absolute top-2 right-2 size-2.5 rounded-full border-2 border-background bg-destructive"
                    aria-hidden="true"
                />
            </Button>
        </SheetTrigger>
        <SheetContent class="w-full gap-0 bg-card sm:max-w-sm">
            <SheetHeader class="border-b py-3.5 pr-12">
                <SheetTitle>Notifications</SheetTitle>
                <SheetDescription class="sr-only">
                    What needs action now. A line goes away when it is solved.
                </SheetDescription>
            </SheetHeader>
            <div class="grid flex-1 content-start gap-5 overflow-y-auto p-4">
                <p
                    v-if="failed"
                    class="text-sm text-muted-foreground"
                    role="status"
                >
                    Could not load the newest list. It tries again in a minute.
                </p>
                <section
                    v-for="group in groups"
                    :key="group.title"
                    class="grid gap-2"
                >
                    <h3 class="text-sm font-medium" :class="group.color">
                        {{ group.title }}
                        <span class="font-normal text-muted-foreground">{{
                            group.items.length
                        }}</span>
                    </h3>
                    <ul class="grid gap-2">
                        <li
                            v-for="item in group.items"
                            :key="item.key"
                            class="flex items-center gap-3 rounded-xl border p-3 text-sm"
                        >
                            <component
                                :is="attentionLooks[item.kind].icon"
                                class="size-5 shrink-0"
                                :class="group.color"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 flex-1 wrap-anywhere">
                                <p class="font-medium">
                                    {{ item.title }}
                                    <span
                                        v-if="isNew(item)"
                                        class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs whitespace-nowrap text-primary"
                                        >New</span
                                    >
                                </p>
                                <p class="text-muted-foreground">
                                    {{ item.text }}
                                </p>
                            </div>
                            <Button
                                v-if="item.url"
                                variant="outline"
                                size="sm"
                                class="max-md:h-11"
                                as-child
                            >
                                <Link :href="item.url" @click="open = false">
                                    {{ attentionLooks[item.kind].go }}
                                    <span class="sr-only"
                                        >: {{ item.title }}</span
                                    >
                                </Link>
                            </Button>
                        </li>
                    </ul>
                </section>
                <div
                    v-if="items?.length === 0"
                    class="grid justify-items-center gap-1 py-10 text-center text-sm"
                >
                    <span
                        class="mb-2 grid size-10 place-items-center rounded-full bg-success/10 text-success"
                    >
                        <Check class="size-5" aria-hidden="true" />
                    </span>
                    <p class="font-medium">All good</p>
                    <p class="text-muted-foreground">Nothing needs you now.</p>
                </div>
                <p
                    v-else-if="!items && !failed"
                    class="text-sm text-muted-foreground"
                >
                    Loading…
                </p>
            </div>
        </SheetContent>
    </Sheet>
</template>
