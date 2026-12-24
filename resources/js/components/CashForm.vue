<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Banknote } from '@lucide/vue';
import BillingController from '@/actions/App/Http/Controllers/Admin/BillingController';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { DialogBody, DialogFooter } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/** Records cash for a bill, always the full amount. In a popup, the slots take what stands above the field and a button beside "Received". */
defineProps<{ billId: number; total: string }>();
defineEmits<{ success: [] }>();
</script>

<template>
    <Form
        v-bind="BillingController.pay.form(billId)"
        :class="!$slots.default && 'grid gap-4'"
        :options="{ preserveScroll: true }"
        @success="$emit('success')"
        v-slot="{ errors, processing }"
    >
        <!-- Only a popup passes a second button. -->
        <component :is="$slots.default ? DialogBody : 'div'">
            <slot name="intro" />
            <TextField
                id="payment-reference"
                label="Receipt number (optional)"
                name="reference"
                maxlength="100"
                autocomplete="off"
                :error="errors.reference ?? errors.invoice"
            />
        </component>
        <component
            :is="$slots.default ? DialogFooter : 'div'"
            class="flex flex-wrap justify-end gap-2"
        >
            <slot />
            <Button type="submit" :disabled="processing">
                <Spinner v-if="processing" />
                <Banknote v-else aria-hidden="true" />
                Received {{ total }}
            </Button>
        </component>
    </Form>
</template>
