<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

defineProps<{
    page: Paginated<unknown>;
}>();
</script>

<template>
    <nav
        v-if="page.last_page > 1"
        aria-label="Pages"
        class="flex flex-wrap items-center justify-between gap-3 text-sm"
    >
        <p class="text-muted-foreground">
            {{ page.from }}–{{ page.to }} of {{ page.total }}
        </p>
        <div class="flex gap-2">
            <Button
                variant="outline"
                size="sm"
                :disabled="!page.prev_page_url"
                :as="page.prev_page_url ? Link : 'button'"
                :href="page.prev_page_url ?? undefined"
                preserve-scroll
            >
                <ChevronLeft aria-hidden="true" />
                Previous
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="!page.next_page_url"
                :as="page.next_page_url ? Link : 'button'"
                :href="page.next_page_url ?? undefined"
                preserve-scroll
            >
                Next
                <ChevronRight aria-hidden="true" />
            </Button>
        </div>
    </nav>
</template>
