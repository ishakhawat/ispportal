<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import StaticIpController from '@/actions/App/Http/Controllers/Admin/StaticIpController';
import SelectField from '@/components/SelectField.vue';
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
import { Spinner } from '@/components/ui/spinner';
import type { Option } from '@/types';

/** Gives a customer a public address from a block at their POP. */
const props = defineProps<{
    customer: { id: number; pop: string };
    blocks: (Option & { price: string; next_free: string | null })[];
    currency: string;
}>();
const open = defineModel<boolean>('open', { required: true });

// The block picks the default price and the address offered.
const blockId = ref(props.blocks[0]?.value ?? '');
const block = computed(() =>
    props.blocks.find((option) => option.value === blockId.value),
);
const price = ref(block.value?.price ?? '');
watch(block, (picked) => (price.value = picked?.price ?? ''));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Add static IP</DialogTitle>
                <DialogDescription>
                    A public address from a block on a router at
                    {{ customer.pop }}. If they are online, their router
                    reconnects once to get it.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="StaticIpController.assign.form(customer.id)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <SelectField
                        id="static-ip-block"
                        v-model="blockId"
                        label="Block"
                        name="ip_block_id"
                        :options="blocks"
                        :error="errors.ip_block_id"
                    />
                    <TextField
                        id="static-ip-address"
                        label="IP address (optional)"
                        name="ip"
                        :error="errors.ip"
                        :hint="
                            block?.next_free
                                ? `Leave blank for the next free: ${block.next_free}.`
                                : 'This block has no free address.'
                        "
                        inputmode="decimal"
                        autocomplete="off"
                        spellcheck="false"
                        :placeholder="block?.next_free ?? ''"
                    />
                    <TextField
                        id="static-ip-price"
                        v-model="price"
                        label="Price a month"
                        name="price"
                        :error="errors.price"
                        :prefix="currency"
                        required
                        inputmode="decimal"
                    />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Add static IP
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
