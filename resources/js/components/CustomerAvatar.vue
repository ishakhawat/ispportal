<script setup lang="ts">
import type { Tone } from '@/components/StatusBadge.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { toneText } from '@/lib/tones';

/** A customer's initials, with a dot for their connection when `tone` is given. Decoration: write the state beside it. */
defineProps<{ name: string; tone?: Tone }>();
</script>

<template>
    <span class="relative size-10 shrink-0" aria-hidden="true">
        <Avatar class="size-full">
            <AvatarFallback class="font-medium">{{
                getInitials(name)
            }}</AvatarFallback>
        </Avatar>
        <span
            v-if="tone"
            class="absolute right-0 bottom-0 size-3 rounded-full bg-current ring-2 ring-card"
            :class="toneText[tone]"
        />
    </span>
</template>
