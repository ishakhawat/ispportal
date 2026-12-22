<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { ref } from 'vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';

/** A ticket's messages and the box to answer; the portal and the console each pass their own reply route. */
defineProps<{
    messages: {
        id: number;
        /** Written by the viewer's side: shown on the right. */
        mine: boolean;
        author: string;
        body: string;
        at: string;
    }[];
    /** Where a reply is posted; leave out for viewers who may only read. */
    reply?: { action: string; method: 'post' };
}>();

const body = ref('');
</script>

<template>
    <Card>
        <CardContent class="grid gap-6">
            <ol class="grid gap-4">
                <li
                    v-for="message in messages"
                    :key="message.id"
                    class="grid max-w-[85%] gap-1"
                    :class="message.mine ? 'justify-self-end' : ''"
                >
                    <p
                        class="text-xs text-muted-foreground"
                        :class="message.mine ? 'text-right' : ''"
                    >
                        {{ message.author }} · {{ message.at }}
                    </p>
                    <p
                        class="rounded-lg px-4 py-2.5 text-sm break-words whitespace-pre-line"
                        :class="message.mine ? 'bg-primary/10' : 'bg-muted'"
                    >
                        {{ message.body }}
                    </p>
                </li>
            </ol>
            <Form
                v-if="reply"
                v-bind="reply"
                class="grid gap-3 border-t pt-6"
                :options="{ preserveScroll: true }"
                @success="body = ''"
                v-slot="{ errors, processing }"
            >
                <TextField
                    id="ticket-reply"
                    v-model="body"
                    :label="t('Your message')"
                    name="body"
                    multiline
                    rows="4"
                    required
                    maxlength="2000"
                    :error="errors.body"
                />
                <Button
                    type="submit"
                    class="min-h-11 w-full sm:w-fit"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    <Send v-else aria-hidden="true" />
                    {{ t('Send') }}
                </Button>
            </Form>
        </CardContent>
    </Card>
</template>
