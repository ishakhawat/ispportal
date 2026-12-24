<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WalletController from '@/actions/App/Http/Controllers/Admin/WalletController';
import InputError from '@/components/InputError.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    DialogBody,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney } from '@/lib/format';
import type { Option } from '@/types';

export type Wallet = {
    id: number;
    name: string;
    balance: string;
    /** In the smallest unit (paisa), to work out the balance after a change. */
    balance_minor: number;
    unpaid: string;
};
export type WalletChange = Option & { hint: string };

/** Puts money in a reseller's wallet or takes it out. */
const props = defineProps<{
    wallet: Wallet;
    types: WalletChange[];
    currency: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const TOP_UP = 'top_up';
const TAKE_OUT = 'take_out';
const type = ref(TOP_UP);
const amount = ref('');

const hint = computed(
    () => props.types.find((option) => option.value === type.value)?.hint,
);
/** Null until the amount is one the server accepts. */
const minor = computed(() =>
    /^\d{1,9}(\.\d{1,2})?$/.test(amount.value)
        ? Math.round(Number(amount.value) * 100)
        : null,
);
const after = computed(
    () =>
        props.wallet.balance_minor +
        (minor.value ?? 0) * (type.value === TAKE_OUT ? -1 : 1),
);
const money = (value: number) => formatMoney(value, props.currency);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">
                    {{ wallet.name }}
                </DialogTitle>
                <DialogDescription>
                    Balance {{ wallet.balance }}, unpaid bills
                    {{ wallet.unpaid }}
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="WalletController.store.form(wallet.id)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <div class="grid gap-2">
                        <SegmentedChoice
                            v-model="type"
                            name="type"
                            label="What happened"
                            :options="types"
                        />
                        <p
                            class="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {{ hint }}
                        </p>
                        <InputError :message="errors.type" />
                    </div>

                    <TextField
                        id="wallet-amount"
                        v-model="amount"
                        name="amount"
                        label="Amount"
                        inputmode="decimal"
                        autocomplete="off"
                        required
                        :prefix="currency"
                        :error="errors.amount"
                    />
                    <TextField
                        v-if="type === TOP_UP"
                        id="wallet-reference"
                        key="reference"
                        name="reference"
                        label="Receipt or transaction number"
                        autocomplete="off"
                        required
                        maxlength="100"
                        :error="errors.reference"
                    />
                    <TextField
                        v-else
                        id="wallet-note"
                        key="note"
                        name="note"
                        label="Reason"
                        required
                        maxlength="255"
                        :error="errors.note"
                    />

                    <p
                        class="flex flex-wrap justify-between gap-x-4 rounded-md bg-muted p-3 text-sm"
                        aria-live="polite"
                    >
                        <span class="text-muted-foreground"
                            >Balance after this</span
                        >
                        <span
                            class="font-medium tabular-nums"
                            :class="after < 0 && 'text-destructive-foreground'"
                            >{{ money(after) }}</span
                        >
                    </p>
                </DialogBody>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Cancel
                    </Button>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ type === TAKE_OUT ? 'Take out' : 'Add' }}
                        {{ minor ? money(minor) : 'money' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
