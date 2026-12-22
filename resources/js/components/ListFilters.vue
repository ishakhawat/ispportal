<script setup lang="ts">
import { Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** The search box and status buttons above a list. The slot takes one more filter beside the search. */
defineProps<{
    id: string;
    placeholder: string;
    /** What the status buttons are for, read aloud by screen readers. */
    label: string;
    chips: { value: string; label: string; count?: number }[];
}>();

const search = defineModel<string>('search', { required: true });
const status = defineModel<string>('status', { required: true });
</script>

<template>
    <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_16rem]">
        <div class="grid min-w-0 gap-2">
            <Label :for="id">Search</Label>
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    :id="id"
                    v-model="search"
                    type="search"
                    class="pl-9"
                    :placeholder="placeholder"
                    autocomplete="off"
                />
            </div>
        </div>
        <slot />
    </div>

    <div role="group" :aria-label="label" class="flex flex-wrap gap-2">
        <Button
            v-for="chip in chips"
            :key="chip.value"
            type="button"
            size="sm"
            :variant="status === chip.value ? 'default' : 'outline'"
            :aria-pressed="status === chip.value"
            @click="status = chip.value"
        >
            {{ chip.label }}
            <span
                v-if="chip.count !== undefined"
                class="tabular-nums opacity-80"
                >{{ chip.count.toLocaleString() }}</span
            >
        </Button>
    </div>
</template>
