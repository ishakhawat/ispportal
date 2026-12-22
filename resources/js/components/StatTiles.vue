<script setup lang="ts">
import { Card } from '@/components/ui/card';

defineProps<{
    tiles: { label: string; value: string; of?: string }[];
}>();
</script>

<template>
    <dl
        class="grid grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))] gap-3 md:grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] md:gap-4"
    >
        <Card
            v-for="tile in tiles"
            :key="tile.label"
            class="gap-1 px-4 py-4 md:px-6 md:py-5"
        >
            <dt class="text-sm text-muted-foreground">{{ tile.label }}</dt>
            <dd class="text-xl font-semibold tabular-nums md:text-2xl">
                {{ tile.value }}
                <span
                    v-if="tile.of"
                    class="block text-sm font-normal text-muted-foreground"
                    >{{ tile.of }}</span
                >
            </dd>
        </Card>
    </dl>
</template>
