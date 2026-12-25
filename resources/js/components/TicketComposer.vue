<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** The box to write on a ticket, with its buttons (the slot) inside. Put it in the reply form. */
defineProps<{
    label: string;
    placeholder: string;
    error?: string;
    hint?: string;
}>();

const body = defineModel<string | number>({ required: true });
</script>

<template>
    <div class="grid gap-2">
        <div
            class="rounded-xl border border-input bg-card p-1 transition-[color,box-shadow] focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50 has-aria-invalid:border-destructive dark:bg-input/30"
        >
            <Label for="ticket-reply" class="sr-only">{{ label }}</Label>
            <Textarea
                id="ticket-reply"
                v-model="body"
                name="body"
                class="max-h-40 resize-none border-0 shadow-none focus-visible:ring-0 dark:bg-transparent"
                required
                maxlength="2000"
                :placeholder="placeholder"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="hint ? 'ticket-reply-hint' : undefined"
            />
            <div class="flex flex-wrap items-center justify-end gap-2 p-1">
                <p
                    v-if="hint"
                    id="ticket-reply-hint"
                    class="mr-auto pl-2 text-xs text-muted-foreground"
                >
                    {{ hint }}
                </p>
                <slot />
            </div>
        </div>
        <InputError :message="error" />
    </div>
</template>
