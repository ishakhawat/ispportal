<script setup lang="ts">
import { Form, Link, router } from '@inertiajs/vue3';
import {
    CircleCheck,
    Ellipsis,
    Network,
    Phone,
    Send,
    Wrench,
} from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import TicketController from '@/actions/App/Http/Controllers/Admin/TicketController';
import StatusBadge from '@/components/StatusBadge.vue';
import TicketComposer from '@/components/TicketComposer.vue';
import TicketMessages from '@/components/TicketMessages.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogBody,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { show as showCustomer } from '@/routes/admin/customers';
import type { StatusValue } from '@/types';

/** One ticket over the list: who asks, the messages, and the answer. Open while the address has ?ticket=. */
const props = defineProps<{
    ticket: {
        id: number;
        category: string;
        status: StatusValue;
        /** How long since the last message. */
        waited: string;
        customer: {
            id: number;
            code: string | null;
            name: string;
            phone: string;
            address: string;
            line: Pick<StatusValue, 'label' | 'tone'>;
        };
        messages: InstanceType<typeof TicketMessages>['$props']['messages'];
        wantsStaticIp: boolean;
    } | null;
    canAnswer: boolean;
}>();

const emit = defineEmits<{ close: [] }>();

// Kept after the address changes, so the window is not empty while it fades out.
const shown = ref(props.ticket);
const open = ref(props.ticket !== null);
const body = ref('');
const closing = ref(false);
const thread = useTemplateRef('thread');

/** The newest message is at the bottom. */
const toNewest = () =>
    thread.value?.lastElementChild?.scrollIntoView({ block: 'end' });

watch(
    () => props.ticket,
    async (ticket) => {
        open.value = ticket !== null;

        if (!ticket) {
            return;
        }

        if (ticket.id !== shown.value?.id) {
            body.value = '';
        }

        shown.value = ticket;
        await nextTick();
        toNewest();
    },
);

function focusAnswer(event: Event) {
    toNewest();

    // Not on phones, where the keyboard would cover the question.
    if (props.canAnswer && matchMedia('(pointer: fine)').matches) {
        event.preventDefault();
        document.getElementById('ticket-reply')?.focus();
    }
}

function leave() {
    open.value = false;
    emit('close');
}

/** "Send and close" also closes the window; a plain answer always reopens a closed ticket. */
function sent() {
    body.value = '';

    if (props.ticket?.status.value === 'closed') {
        leave();
    }
}

const links = computed(() => {
    const id = shown.value?.customer.id ?? 0;

    return [
        props.canAnswer && {
            label: 'Send technician',
            icon: Wrench,
            href: showCustomer(id, { query: { technician: 1 } }),
        },
        shown.value?.wantsStaticIp && {
            label: 'Assign a static IP',
            icon: Network,
            href: showCustomer(id, { query: { static_ip: 1 } }),
        },
    ].filter((link) => link !== false && link !== undefined);
});

function closeTicket(id: number) {
    router.post(
        TicketController.close.url(id),
        {},
        {
            preserveScroll: true,
            onStart: () => (closing.value = true),
            onSuccess: leave,
            onFinish: () => (closing.value = false),
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="leave">
        <DialogContent
            v-if="shown"
            class="bg-card not-has-data-[slot=dialog-footer]:pb-0 sm:max-w-3xl"
            @open-auto-focus="focusAnswer"
        >
            <DialogHeader
                class="flex-row flex-wrap items-center gap-x-3 gap-y-1 border-b px-4 py-3.5 pr-12 text-left after:hidden"
            >
                <DialogTitle>
                    {{ shown.category }}
                    <span class="font-normal text-muted-foreground"
                        >#{{ shown.id }}</span
                    >
                </DialogTitle>
                <DialogDescription class="sr-only">
                    Ticket of {{ shown.customer.name }}
                </DialogDescription>
                <StatusBadge
                    :tone="shown.status.tone"
                    :label="
                        shown.status.value === 'open'
                            ? `Waiting ${shown.waited}`
                            : shown.status.label
                    "
                />
            </DialogHeader>

            <!-- On phones the customer is one short row, so the messages get the screen. -->
            <div
                class="flex shrink-0 items-center gap-2 border-b px-4 py-2 text-sm md:hidden"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <Link
                            :href="showCustomer(shown.customer.id)"
                            class="font-medium wrap-anywhere underline underline-offset-4"
                            >{{ shown.customer.name }}</Link
                        >
                        <StatusBadge
                            :tone="shown.customer.line.tone"
                            :label="shown.customer.line.label"
                        />
                    </p>
                    <p class="mt-0.5 truncate text-xs text-muted-foreground">
                        {{ shown.customer.address }}
                    </p>
                </div>
                <Button variant="outline" size="icon" class="size-11" as-child>
                    <a :href="`tel:${shown.customer.phone}`">
                        <Phone aria-hidden="true" />
                        <span class="sr-only"
                            >Call {{ shown.customer.name }}</span
                        >
                    </a>
                </Button>
                <DropdownMenu v-if="canAnswer">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="icon"
                            class="size-11"
                            :disabled="closing"
                        >
                            <Spinner v-if="closing" />
                            <Ellipsis v-else aria-hidden="true" />
                            <span class="sr-only">More</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-52">
                        <DropdownMenuItem
                            v-for="link in links"
                            :key="link.label"
                            as-child
                            class="min-h-11"
                        >
                            <Link :href="link.href">
                                <component :is="link.icon" aria-hidden="true" />
                                {{ link.label }}
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="shown.status.value !== 'closed'"
                            class="min-h-11"
                            @select="closeTicket(shown.id)"
                        >
                            <CircleCheck aria-hidden="true" />
                            Close ticket
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <div class="flex min-h-0">
                <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                    <DialogBody
                        class="min-h-[min(17rem,30dvh)] flex-1 content-start bg-background px-4 py-4"
                    >
                        <div ref="thread">
                            <TicketMessages :messages="shown.messages" />
                        </div>
                    </DialogBody>
                    <Form
                        v-if="canAnswer"
                        v-bind="TicketController.reply.form(shown.id)"
                        class="shrink-0 border-t p-4"
                        :options="{ preserveScroll: true }"
                        @success="sent"
                        v-slot="{ errors, processing }"
                    >
                        <TicketComposer
                            v-model="body"
                            label="Your answer"
                            placeholder="Write your answer…"
                            hint="The customer gets an SMS"
                            :error="errors.body"
                        >
                            <Button
                                v-if="shown.status.value !== 'closed'"
                                type="submit"
                                name="close"
                                value="1"
                                variant="outline"
                                class="max-md:h-11 max-sm:flex-1"
                                :disabled="processing || closing"
                            >
                                Send and close
                            </Button>
                            <Button
                                type="submit"
                                class="max-md:h-11 max-sm:flex-1"
                                :disabled="processing || closing"
                            >
                                <Spinner v-if="processing" />
                                <Send v-else aria-hidden="true" />
                                Send
                            </Button>
                        </TicketComposer>
                    </Form>
                </div>

                <aside
                    class="flex w-56 shrink-0 flex-col gap-4 overflow-y-auto border-l p-4 text-sm max-md:hidden"
                    aria-label="Customer"
                >
                    <div class="wrap-anywhere">
                        <Link
                            :href="showCustomer(shown.customer.id)"
                            class="font-medium underline underline-offset-4"
                            >{{ shown.customer.name }}</Link
                        >
                        <p class="text-muted-foreground">
                            {{ shown.customer.code }}
                        </p>
                    </div>
                    <dl class="grid gap-4 wrap-anywhere">
                        <div>
                            <dt class="mb-1 text-xs text-muted-foreground">
                                Line
                            </dt>
                            <dd>
                                <StatusBadge
                                    :tone="shown.customer.line.tone"
                                    :label="shown.customer.line.label"
                                />
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Phone</dt>
                            <dd>
                                <a
                                    :href="`tel:${shown.customer.phone}`"
                                    class="tabular-nums underline-offset-4 hover:underline"
                                    >{{ shown.customer.phone }}</a
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Address
                            </dt>
                            <dd>{{ shown.customer.address }}</dd>
                        </div>
                    </dl>
                    <div class="mt-auto grid gap-2">
                        <Button
                            v-for="link in links"
                            :key="link.label"
                            variant="outline"
                            class="justify-start"
                            as-child
                        >
                            <Link :href="link.href">
                                <component :is="link.icon" aria-hidden="true" />
                                {{ link.label }}
                            </Link>
                        </Button>
                        <Button
                            v-if="canAnswer && shown.status.value !== 'closed'"
                            variant="outline"
                            class="justify-start"
                            :disabled="closing"
                            @click="closeTicket(shown.id)"
                        >
                            <Spinner v-if="closing" />
                            <CircleCheck v-else aria-hidden="true" />
                            Close ticket
                        </Button>
                    </div>
                </aside>
            </div>
        </DialogContent>
    </Dialog>
</template>
