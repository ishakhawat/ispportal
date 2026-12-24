<script setup lang="ts">
import { Eye, Pencil } from '@lucide/vue';

/** What a role can change and see, by area name. */
defineProps<{
    role: { is_owner: boolean; manages: string[]; views: string[] };
}>();

/** Up to three areas by name; the role's own page has them all. */
const summary = (areas: string[]) =>
    areas.length > 3
        ? `${areas.slice(0, 2).join(', ')} and ${areas.length - 2} more`
        : areas.join(', ');
</script>

<template>
    <div class="grid gap-2 text-sm">
        <p v-if="role.manages.length" class="flex gap-2">
            <Pencil
                class="mt-0.5 size-4 shrink-0 text-primary"
                aria-hidden="true"
            />
            <span>
                <span class="text-muted-foreground">Can change</span>
                {{ role.is_owner ? 'everything' : summary(role.manages) }}
            </span>
        </p>
        <p v-if="role.views.length" class="flex gap-2">
            <Eye
                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <span>
                <span class="text-muted-foreground">Can only see</span>
                {{ summary(role.views) }}
            </span>
        </p>
        <p
            v-if="!role.manages.length && !role.views.length"
            class="text-muted-foreground"
        >
            No access yet.
        </p>
    </div>
</template>
