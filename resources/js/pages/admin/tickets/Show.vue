<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CircleCheck, Network } from '@lucide/vue';
import TicketController from '@/actions/App/Http/Controllers/Admin/TicketController';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TicketThread from '@/components/TicketThread.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { show as showCustomer } from '@/routes/admin/customers';
import type { StatusValue } from '@/types';

defineProps<{
    ticket: { id: number; category: string; status: StatusValue };
    customer: {
        id: number;
        code: string | null;
        name: string;
        phone: string;
        address: string;
    };
    messages: InstanceType<typeof TicketThread>['$props']['messages'];
    canAnswer: boolean;
    wantsStaticIp: boolean;
}>();
</script>

<template>
    <Head :title="`Ticket #${ticket.id}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            :title="`${ticket.category} #${ticket.id}`"
            description="The customer gets an SMS for each answer and sees the company name, not yours."
            class="mb-0"
        >
            <StatusBadge
                :tone="ticket.status.tone"
                :label="ticket.status.label"
            />
        </Heading>

        <div class="grid items-start gap-4 lg:grid-cols-3">
            <TicketThread
                class="lg:col-span-2"
                :messages="messages"
                :reply="
                    canAnswer
                        ? TicketController.reply.form(ticket.id)
                        : undefined
                "
            />

            <div class="grid gap-4">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Link
                                :href="showCustomer(customer.id)"
                                class="underline-offset-4 hover:underline"
                                >{{ customer.name }}</Link
                            >
                        </CardTitle>
                        <CardDescription>{{ customer.code }}</CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 text-sm">
                        <a
                            :href="`tel:${customer.phone}`"
                            class="tabular-nums underline underline-offset-4"
                            >{{ customer.phone }}</a
                        >
                        <p class="text-muted-foreground">
                            {{ customer.address }}
                        </p>
                        <Button v-if="wantsStaticIp" as-child variant="outline">
                            <Link :href="showCustomer(customer.id)">
                                <Network aria-hidden="true" />
                                Assign a static IP
                            </Link>
                        </Button>
                        <Form
                            v-if="canAnswer && ticket.status.value !== 'closed'"
                            v-bind="TicketController.close.form(ticket.id)"
                            v-slot="{ processing }"
                        >
                            <Button
                                type="submit"
                                variant="outline"
                                class="w-full"
                                :disabled="processing"
                            >
                                <Spinner v-if="processing" />
                                <CircleCheck v-else aria-hidden="true" />
                                Close ticket
                            </Button>
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
