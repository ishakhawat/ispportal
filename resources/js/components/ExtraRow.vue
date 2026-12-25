<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import SwitchField from '@/components/SwitchField.vue';

/** Something optional, one line of a list: a switch, and below it the fields it needs, only while it is on. */
defineProps<{
    id: string;
    icon: LucideIcon;
    label: string;
    description: string;
    /** Sends the switch itself with the form. */
    name?: string;
    error?: string;
}>();

const on = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="grid gap-4 p-4">
        <div class="flex gap-3">
            <span
                class="grid size-9 shrink-0 place-items-center rounded-md transition-colors"
                :class="
                    on
                        ? 'bg-primary/10 text-primary'
                        : 'bg-muted text-muted-foreground'
                "
            >
                <component :is="icon" class="size-5" aria-hidden="true" />
            </span>
            <SwitchField
                :id="id"
                v-model="on"
                :name="name"
                :label="label"
                :description="description"
                :error="error"
                class="min-w-0 flex-1"
            />
        </div>
        <div
            v-if="on && $slots.default"
            class="grid grid-cols-1 gap-3 @sm:grid-cols-2 @xl:grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,1.5fr)] @xl:pl-12"
        >
            <slot />
        </div>
    </div>
</template>
