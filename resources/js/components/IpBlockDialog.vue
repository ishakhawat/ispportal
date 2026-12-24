<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaticIpController from '@/actions/App/Http/Controllers/Admin/StaticIpController';
import SelectField from '@/components/SelectField.vue';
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
import { describeBlock } from '@/lib/ipBlock';
import type { Option } from '@/types';

export type IpBlock = {
    id: number;
    cidr: string;
    upstream: string | null;
    price_value: string;
};

/** Adds an IP block, or edits the provider and price of one when `block` is set. */
const props = defineProps<{
    block: IpBlock | null;
    routers: Option[];
    currency: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const cidr = ref('');
const routerId = ref(props.routers.length === 1 ? props.routers[0].value : '');
const preview = computed(() => describeBlock(cidr.value));

const action = computed(() =>
    props.block
        ? StaticIpController.updateBlock.form(props.block.id)
        : StaticIpController.storeBlock.form(),
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">
                    {{ block ? `Edit ${block.cidr}` : 'Add IP block' }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        block
                            ? 'A new price is for customers who get an IP from now on. Others keep their price.'
                            : 'Public IPs your provider sends to one of your routers.'
                    }}
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="action"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <template v-if="!block">
                        <TextField
                            id="block-cidr"
                            v-model="cidr"
                            label="IP block"
                            name="cidr"
                            class="font-mono"
                            :error="errors.cidr"
                            hint="Copy it from your provider. It ends with a size, like /27."
                            required
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="203.0.113.0/27"
                        />
                        <div aria-live="polite">
                            <dl
                                v-if="preview"
                                class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded-md bg-muted p-3 text-sm"
                            >
                                <dt class="font-medium">IPs for customers</dt>
                                <dd class="text-right font-medium tabular-nums">
                                    {{ preview.count.toLocaleString() }}
                                </dd>
                                <dt class="text-muted-foreground">First</dt>
                                <dd class="text-right font-mono">
                                    {{ preview.first }}
                                </dd>
                                <dt class="text-muted-foreground">Last</dt>
                                <dd class="text-right font-mono">
                                    {{ preview.last }}
                                </dd>
                                <dt class="text-muted-foreground">
                                    Your router uses
                                </dt>
                                <dd class="text-right font-mono">
                                    {{ preview.router }}
                                </dd>
                            </dl>
                        </div>
                        <SelectField
                            id="block-router"
                            v-model="routerId"
                            label="Router it comes to"
                            name="router_id"
                            :options="routers"
                            :error="errors.router_id"
                        />
                    </template>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="block-upstream"
                            label="Provider (optional)"
                            name="upstream"
                            :default-value="block?.upstream ?? ''"
                            :error="errors.upstream"
                            maxlength="60"
                            placeholder="IIG name"
                        />
                        <TextField
                            id="block-price"
                            label="Price a month"
                            name="price"
                            :default-value="block?.price_value ?? ''"
                            :error="errors.price"
                            :prefix="currency"
                            hint="You can change it for each customer."
                            required
                            inputmode="decimal"
                        />
                    </div>
                </DialogBody>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ block ? 'Save' : 'Add block' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
