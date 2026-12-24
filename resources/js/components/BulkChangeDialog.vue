<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import InputError from '@/components/InputError.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    DialogBody,
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { BulkAction } from '@/types';

/** Asks for the reason (or the message) and sends the ticked customers, or the filters when `ids` is null. */
const props = defineProps<{
    action: BulkAction | null;
    count: number;
    /** Above this many, a second person must approve. */
    limit: number;
    ids: number[] | null;
    filters: { search: string; status: string; pop: string };
}>();
const emit = defineEmits<{ close: []; done: [] }>();

const TEXTS = {
    bulk_suspend: {
        title: 'Suspend',
        effect: 'They lose internet access within a few minutes. Paying a bill does not bring them back: staff restore them.',
        submit: 'Suspend',
    },
    bulk_restore: {
        title: 'Restore',
        effect: 'They get internet access back within a few minutes. Customers suspended for an unpaid bill come back by paying it.',
        submit: 'Restore',
    },
    bulk_sms: {
        title: 'Send an SMS to',
        effect: 'Sent between 9 AM and 9 PM, once to each mobile number. It cannot be taken back.',
        submit: 'Send',
    },
} as const;

// Kept while the window closes, so its text does not change on the way out.
const shown = ref<BulkAction>('bulk_suspend');
const message = ref('');
watch(
    () => props.action,
    (action) => {
        if (action) {
            shown.value = action;
            message.value = '';
        }
    },
);
const text = computed(() => TEXTS[shown.value]);

/** Bangla and other special characters make an SMS shorter, so it costs more. */
const length = computed(() => {
    const plain = /^[\n\r -~]*$/.test(message.value);
    const [one, part] = plain ? [160, 153] : [70, 67];
    const size = message.value.length;
    const parts = size <= one ? 1 : Math.ceil(size / part);

    return `Use {name}, {customer_id} or {package} to fill in their own. ${size} characters, ${parts} SMS each.`;
});
</script>

<template>
    <Dialog
        :open="action !== null"
        @update:open="(open) => !open && emit('close')"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle
                    >{{ text.title }} {{ count.toLocaleString() }}
                    {{ count === 1 ? 'customer' : 'customers' }}?</DialogTitle
                >
                <DialogDescription>{{ text.effect }}</DialogDescription>
            </DialogHeader>
            <Form
                v-bind="CustomerController.change.form(shown)"
                :options="{ preserveScroll: true }"
                @success="emit('done')"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <p v-if="count > limit" class="text-sm">
                        More than {{ limit }} at once needs a second person.
                        Nothing happens until they approve it.
                    </p>
                    <template v-if="ids === null">
                        <input type="hidden" name="all" value="1" />
                        <input
                            v-for="(value, name) in filters"
                            :key="name"
                            type="hidden"
                            :name="name"
                            :value="value"
                        />
                    </template>
                    <template v-else>
                        <input
                            v-for="id in ids"
                            :key="id"
                            type="hidden"
                            name="ids[]"
                            :value="id"
                        />
                    </template>
                    <TextField
                        v-if="shown === 'bulk_sms'"
                        id="bulk-message"
                        v-model="message"
                        name="message"
                        label="Message"
                        multiline
                        :hint="length"
                        required
                        maxlength="480"
                        :error="errors.message"
                    />
                    <TextField
                        v-else
                        id="bulk-reason"
                        name="reason"
                        label="Reason"
                        hint="Kept in the activity log."
                        required
                        maxlength="255"
                        autocomplete="off"
                        :error="errors.reason"
                    />
                    <InputError :message="errors.ids" />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :variant="
                            shown === 'bulk_suspend' ? 'destructive' : 'default'
                        "
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        {{ count > limit ? 'Ask for approval' : text.submit }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
