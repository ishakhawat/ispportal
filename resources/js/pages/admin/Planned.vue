<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Hammer } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Card, CardContent } from '@/components/ui/card';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { adminBreadcrumbs } from '@/navigation/admin';

// shortcut: one placeholder for every admin screen not built yet; each slice
// in docs/WORKFLOW.md replaces its route with a real page.
defineProps<{
    slice: string;
}>();

const { currentUrl } = useCurrentUrl();
const title = computed(
    () => adminBreadcrumbs(currentUrl.value).at(-1)?.title ?? 'Admin',
);
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading :level="1" :title="title" />

        <Card>
            <CardContent
                class="flex flex-col items-center gap-3 py-12 text-center"
            >
                <span
                    class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"
                >
                    <Hammer class="size-6" aria-hidden="true" />
                </span>
                <p class="font-display text-lg font-semibold">Not built yet</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    This screen is built in {{ slice }} of the build plan.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
