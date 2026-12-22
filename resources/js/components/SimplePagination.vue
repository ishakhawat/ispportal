<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';
import { t } from '@/lib/i18n';

defineProps<{
    page: Paginated<unknown>;
}>();
</script>

<template>
    <nav
        v-if="page.last_page > 1"
        :aria-label="t('Pages')"
        class="flex flex-wrap items-center justify-between gap-3 text-sm"
    >
        <p class="text-muted-foreground">
            {{
                t(':from–:to of :total', {
                    from: page.from ?? 0,
                    to: page.to ?? 0,
                    total: page.total,
                })
            }}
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
                {{ t('Previous') }}
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="!page.next_page_url"
                :as="page.next_page_url ? Link : 'button'"
                :href="page.next_page_url ?? undefined"
                preserve-scroll
            >
                {{ t('Next') }}
                <ChevronRight aria-hidden="true" />
            </Button>
        </div>
    </nav>
</template>
