<script setup lang="ts">
import { Card } from '@/components/ui/card';

defineProps<{
    tiles: { label: string; value: string; of?: string }[];
}>();
</script>

<template>
    <dl class="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">
        <Card v-for="tile in tiles" :key="tile.label" class="gap-1 px-6">
            <dt class="text-sm text-muted-foreground">{{ tile.label }}</dt>
            <dd class="text-2xl font-semibold tabular-nums">
                {{ tile.value }}
                <span
                    v-if="tile.of"
                    class="text-base font-normal text-muted-foreground"
                    >{{ tile.of }}</span
                >
            </dd>
        </Card>
    </dl>
</template>
