<script setup lang="ts">
import { Form, Link, router } from '@inertiajs/vue3';
import { MessageCircle, Search } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { nextTick, ref, watch } from 'vue';
import TicketController from '@/actions/App/Http/Controllers/Admin/TicketController';
import InputError from '@/components/InputError.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogBody,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { tickets } from '@/routes/admin';
import type { Option, StatusValue } from '@/types';

type Found = {
    id: number;
    code: string | null;
    name: string;
    phone: string;
    line: Pick<StatusValue, 'label' | 'tone'>;
    waiting: { id: number; category: string; waited: string }[];
};

/** Staff write down a request from a customer who called or came. Without a `person` it searches, which only the tickets page answers. */
const props = defineProps<{ kinds: Option[]; person?: Found }>();

const open = defineModel<boolean>('open', { required: true });

const find = ref('');
const found = ref<Found[] | null>(null);
const customer = ref<Found | null>(props.person ?? null);

watch(open, () => {
    find.value = '';
    found.value = null;
    customer.value = props.person ?? null;
});

watchDebounced(
    find,
    () => {
        const text = find.value.trim();

        if (!text) {
            found.value = null;

            return;
        }

        router.reload({
            only: ['customers'],
            data: { find: text },
            preserveUrl: true,
            onSuccess: (page) => {
                // A slow answer to an earlier search must not replace the newer one.
                if (text === find.value.trim()) {
                    found.value = page.props.customers as Found[];
                }
            },
        });
    },
    { debounce: 300 },
);

/** The clicked button goes away, so the keyboard moves on to what comes next. */
async function choose(chosen: Found | null) {
    customer.value = chosen;
    await nextTick();
    document
        .getElementById(chosen ? 'ticket-kind-new' : 'ticket-customer')
        ?.focus();
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>New ticket</DialogTitle>
                <DialogDescription>
                    For a customer who called or came to the office.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="TicketController.store.form()"
                :options="{ preserveState: 'errors' }"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <div v-if="customer" class="grid gap-2">
                        <p class="text-sm leading-none font-medium">Customer</p>
                        <div class="grid gap-2 rounded-lg border p-3 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 wrap-anywhere">
                                    <p class="font-medium">
                                        {{ customer.name }}
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{ customer.code }},
                                        {{ customer.phone }}
                                    </p>
                                </div>
                                <Button
                                    v-if="!person"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="max-md:h-11"
                                    @click="choose(null)"
                                >
                                    Change
                                    <span class="sr-only">customer</span>
                                </Button>
                            </div>
                            <StatusBadge
                                class="justify-self-start"
                                :tone="customer.line.tone"
                                :label="customer.line.label"
                            />
                            <p
                                v-for="ticket in customer.waiting"
                                :key="ticket.id"
                                class="flex gap-2 text-warning"
                            >
                                <MessageCircle
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    Already waiting for {{ ticket.waited }}:
                                    {{ ticket.category }}.
                                    <Link
                                        :href="
                                            tickets({
                                                query: { ticket: ticket.id },
                                            })
                                        "
                                        class="font-medium underline underline-offset-4"
                                        >Open it</Link
                                    >
                                </span>
                            </p>
                        </div>
                        <input
                            type="hidden"
                            name="customer_id"
                            :value="customer.id"
                        />
                    </div>
                    <div v-else class="grid gap-2">
                        <Label for="ticket-customer">Customer</Label>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                id="ticket-customer"
                                v-model="find"
                                type="search"
                                class="pl-9"
                                placeholder="Name, mobile or ID"
                                autocomplete="off"
                                :aria-invalid="
                                    errors.customer_id ? true : undefined
                                "
                                @keydown.enter.prevent
                            />
                        </div>
                        <ul
                            v-if="found?.length"
                            class="divide-y overflow-hidden rounded-lg border"
                        >
                            <li v-for="match in found" :key="match.id">
                                <button
                                    type="button"
                                    class="flex min-h-11 w-full flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2 text-left text-sm outline-none hover:bg-muted focus-visible:bg-muted"
                                    @click="choose(match)"
                                >
                                    <span class="min-w-0 wrap-anywhere">
                                        <span class="block font-medium">{{
                                            match.name
                                        }}</span>
                                        <span class="text-muted-foreground"
                                            >{{ match.code }},
                                            {{ match.phone }}</span
                                        >
                                    </span>
                                    <StatusBadge
                                        :tone="match.line.tone"
                                        :label="match.line.label"
                                    />
                                </button>
                            </li>
                        </ul>
                        <p
                            class="text-sm text-muted-foreground"
                            :class="{ 'sr-only': found?.length !== 0 }"
                            role="status"
                        >
                            <template v-if="found">{{
                                found.length
                                    ? `${found.length} found`
                                    : 'No customer found. Try the mobile number.'
                            }}</template>
                        </p>
                        <InputError :message="errors.customer_id" />
                    </div>
                    <SelectField
                        id="ticket-kind-new"
                        label="What is it about?"
                        name="category"
                        :options="kinds"
                        :error="errors.category"
                    />
                    <TextField
                        id="ticket-body"
                        label="What did the customer say?"
                        name="body"
                        multiline
                        rows="4"
                        maxlength="2000"
                        :error="errors.body"
                    />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Create ticket
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
