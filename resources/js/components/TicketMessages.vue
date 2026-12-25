<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';

/** What was written on a ticket, oldest first, under the day it was written. */
defineProps<{
    messages: {
        id: number;
        /** Written by the viewer's side: shown on the right. */
        mine: boolean;
        /** Who speaks, for the initials. */
        person: string;
        author: string;
        body: string;
        day: string;
        at: string;
    }[];
}>();
</script>

<template>
    <ol class="grid gap-4 text-sm">
        <template v-for="(message, i) in messages" :key="message.id">
            <li
                v-if="message.day !== messages[i - 1]?.day"
                class="text-center text-xs text-muted-foreground"
            >
                {{ message.day }}
            </li>
            <li
                class="flex max-w-[88%] items-end gap-2"
                :class="message.mine && 'flex-row-reverse justify-self-end'"
            >
                <Avatar class="size-8" aria-hidden="true">
                    <AvatarFallback
                        class="text-xs font-medium"
                        :class="
                            message.mine
                                ? 'bg-primary text-primary-foreground'
                                : 'border bg-card text-muted-foreground'
                        "
                        >{{ getInitials(message.person) }}</AvatarFallback
                    >
                </Avatar>
                <div class="grid min-w-0 gap-1">
                    <p
                        class="text-xs text-muted-foreground"
                        :class="message.mine && 'text-right'"
                    >
                        {{ message.author }}, {{ message.at }}
                    </p>
                    <p
                        class="rounded-2xl border px-4 py-2.5 wrap-anywhere whitespace-pre-line"
                        :class="
                            message.mine
                                ? 'justify-self-end rounded-br-sm border-transparent bg-primary/15'
                                : 'justify-self-start rounded-bl-sm bg-card'
                        "
                    >
                        {{ message.body }}
                    </p>
                </div>
            </li>
        </template>
    </ol>
</template>
