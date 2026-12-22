<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SupportController from '@/actions/App/Http/Controllers/Portal/SupportController';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TicketThread from '@/components/TicketThread.vue';
import { t } from '@/lib/i18n';
import type { StatusValue } from '@/types';

defineProps<{
    ticket: { id: number; category: string; status: StatusValue };
    messages: InstanceType<typeof TicketThread>['$props']['messages'];
}>();
</script>

<template>
    <Head :title="`${ticket.category} #${ticket.id}`" />

    <div class="flex w-full max-w-3xl flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            :title="`${ticket.category} #${ticket.id}`"
            :description="
                ticket.status.value === 'closed'
                    ? t('This request is closed. Write again to reopen it.')
                    : undefined
            "
            class="mb-0"
        >
            <StatusBadge
                :tone="ticket.status.tone"
                :label="ticket.status.label"
            />
        </Heading>
        <TicketThread
            :messages="messages"
            :reply="SupportController.reply.form(ticket.id)"
        />
    </div>
</template>
