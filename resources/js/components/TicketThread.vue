<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { ref } from 'vue';
import TicketComposer from '@/components/TicketComposer.vue';
import TicketMessages from '@/components/TicketMessages.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';

/** The customer's view of a ticket: the messages and the box to write back. Staff use TicketDialog. */
defineProps<{
    messages: InstanceType<typeof TicketMessages>['$props']['messages'];
    /** Where a reply is posted. */
    reply: { action: string; method: 'post' };
}>();

const body = ref('');
</script>

<template>
    <Card>
        <CardContent class="grid gap-6">
            <TicketMessages :messages="messages" />
            <Form
                v-bind="reply"
                :options="{ preserveScroll: true }"
                @success="body = ''"
                v-slot="{ errors, processing }"
            >
                <TicketComposer
                    v-model="body"
                    :label="t('Your message')"
                    :placeholder="t('Write your message…')"
                    :error="errors.body"
                >
                    <Button
                        type="submit"
                        class="max-md:h-11"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        <Send v-else aria-hidden="true" />
                        {{ t('Send') }}
                    </Button>
                </TicketComposer>
            </Form>
        </CardContent>
    </Card>
</template>
