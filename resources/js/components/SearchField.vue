<script setup lang="ts">
import { Search } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** The search box above a list. */
defineProps<{ id: string; placeholder: string }>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="grid min-w-0 gap-2">
        <Label :for="id">Search</Label>
        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                :id="id"
                v-model="model"
                type="search"
                class="pl-9"
                :placeholder="placeholder"
                autocomplete="off"
            />
        </div>
    </div>
</template>
