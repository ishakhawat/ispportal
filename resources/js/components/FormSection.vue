<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

/** One part of a long form card: an icon, a title and its fields. A line keeps it apart from the part above. */
defineProps<{ id: string; title: string; icon: LucideIcon }>();
</script>

<template>
    <section
        class="@container grid gap-4 border-t pt-6 first:border-t-0 first:pt-0"
        :aria-labelledby="id"
    >
        <h2 :id="id" class="flex items-center gap-2 font-display font-semibold">
            <component
                :is="icon"
                class="size-4 text-muted-foreground"
                aria-hidden="true"
            />
            {{ title }}
        </h2>
        <slot />
    </section>
</template>
