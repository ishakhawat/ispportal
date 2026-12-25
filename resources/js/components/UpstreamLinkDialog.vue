<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import UpstreamController from '@/actions/App/Http/Controllers/Admin/UpstreamController';
import DateField from '@/components/DateField.vue';
import SelectField from '@/components/SelectField.vue';
import SwitchField from '@/components/SwitchField.vue';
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

export type UpstreamLink = {
    id: number;
    name: string;
    type: Option;
    provider: string | null;
    router: { id: number; name: string; pop: string };
    interface: string;
    capacity_mbps: number;
    price: string;
    contract_ends_at: string | null;
    in_use: boolean;
};

/** Adds an upstream link, or edits one when `link` is set. */
const props = defineProps<{
    link: UpstreamLink | null;
    routers: Option[];
    types: Option[];
    currency: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const routerId = ref(
    props.link
        ? String(props.link.router.id)
        : props.routers.length === 1
          ? props.routers[0].value
          : '',
);
const type = ref(props.link?.type.value ?? props.types[0].value);
const inUse = ref(props.link?.in_use ?? true);
const capacity = ref<string | number>(props.link?.capacity_mbps ?? '');
const contractEnds = ref(props.link?.contract_ends_at ?? '');
const price = ref<string | number>(props.link?.price ?? '');

const action = computed(() =>
    props.link
        ? UpstreamController.update.form(props.link.id)
        : UpstreamController.store.form(),
);
/** Null until both are filled in with numbers. */
const cost = computed(() => {
    const total =
        Number(capacity.value) * Math.round(Number(price.value) * 100);

    return capacity.value === '' ||
        price.value === '' ||
        !Number.isFinite(total)
        ? null
        : formatMoney(total, props.currency);
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">
                    {{ link ? `Edit ${link.name}` : 'Add upstream link' }}
                </DialogTitle>
                <DialogDescription>
                    Saving reads the port straight away.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="action"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="link-name"
                            label="Name"
                            name="name"
                            :default-value="link?.name"
                            :error="errors.name"
                            required
                            maxlength="60"
                            placeholder="IIG link A"
                        />
                        <SelectField
                            id="link-type"
                            v-model="type"
                            label="Type"
                            name="type"
                            :options="types"
                            :error="errors.type"
                        />
                        <TextField
                            id="link-provider"
                            label="Provider (optional)"
                            name="provider"
                            :default-value="link?.provider ?? undefined"
                            :error="errors.provider"
                            maxlength="60"
                        />
                        <DateField
                            id="link-contract"
                            v-model="contractEnds"
                            label="Contract ends (optional)"
                            name="contract_ends_at"
                            :error="errors.contract_ends_at"
                        />
                    </div>
                    <fieldset class="grid gap-4 border-t pt-4 sm:grid-cols-2">
                        <legend
                            class="float-left mb-1 font-medium sm:col-span-2"
                        >
                            Where it connects
                        </legend>
                        <SelectField
                            id="link-router"
                            v-model="routerId"
                            label="Router it lands on"
                            name="router_id"
                            :options="routers"
                            :error="errors.router_id"
                        />
                        <TextField
                            id="link-interface"
                            label="Port on the router"
                            name="interface"
                            :default-value="link?.interface"
                            :error="errors.interface"
                            hint="As Winbox shows it under Interfaces."
                            required
                            maxlength="64"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            placeholder="sfp-sfpplus1"
                        />
                    </fieldset>
                    <fieldset class="grid gap-4 border-t pt-4 sm:grid-cols-2">
                        <legend
                            class="float-left mb-1 font-medium sm:col-span-2"
                        >
                            Speed and price
                        </legend>
                        <TextField
                            id="link-capacity"
                            v-model="capacity"
                            label="Capacity in Mbps"
                            name="capacity_mbps"
                            type="number"
                            :error="errors.capacity_mbps"
                            hint="1000 is 1 Gbps."
                            required
                            min="1"
                            max="1000000"
                        />
                        <TextField
                            id="link-price"
                            v-model="price"
                            label="Price per Mbps a month"
                            name="price"
                            :prefix="currency"
                            :error="errors.price"
                            hint="0 if it is free."
                            required
                            inputmode="decimal"
                            autocomplete="off"
                        />
                        <p
                            class="flex flex-wrap justify-between gap-x-4 rounded-md bg-muted p-3 text-sm sm:col-span-2"
                            aria-live="polite"
                        >
                            <span class="text-muted-foreground"
                                >Cost a month</span
                            >
                            <span class="font-medium tabular-nums">{{
                                cost ?? '—'
                            }}</span>
                        </p>
                    </fieldset>
                    <div class="border-t pt-4">
                        <SwitchField
                            id="link-in-use"
                            v-model="inUse"
                            label="In use"
                            name="in_use"
                            description="Turn off when the contract ends. The link stays listed but is not checked or counted."
                            :error="errors.in_use"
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
                        {{ link ? 'Save and check' : 'Add and check' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
