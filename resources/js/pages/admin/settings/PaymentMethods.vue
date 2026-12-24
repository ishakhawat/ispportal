<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Banknote,
    CreditCard,
    Eye,
    Settings,
    Smartphone,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import PaymentMethodController from '@/actions/App/Http/Controllers/Admin/PaymentMethodController';
import Heading from '@/components/Heading.vue';
import PaymentMethodDialog from '@/components/PaymentMethodDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import type { Option, PaymentMethod } from '@/types';

const props = defineProps<{
    methods: PaymentMethod[];
    modes: Option[];
    canManage: boolean;
}>();

const looks: Record<
    PaymentMethod['gateway'],
    { icon: LucideIcon; color: string }
> = {
    bkash: { icon: Smartphone, color: 'bg-gateway-bkash' },
    nagad: { icon: Wallet, color: 'bg-gateway-nagad' },
    sslcommerz: { icon: CreditCard, color: 'bg-gateway-sslcommerz' },
    cash: { icon: Banknote, color: 'bg-gateway-cash' },
};

const open = ref(false);
const turnOn = ref(false);
const chosen = ref<string | null>(null);
const editing = computed(() =>
    props.methods.find((method) => method.gateway === chosen.value),
);

const needsSetup = (method: PaymentMethod) =>
    method.fields.some((field) => !field.is_set);

function hint(method: PaymentMethod): string {
    if (!method.online) {
        return method.enabled
            ? 'Staff can record cash'
            : 'Staff cannot record cash';
    }

    if (method.enabled) {
        return method.mode === 'live'
            ? 'Customers can pay'
            : 'Test payments only';
    }

    return needsSetup(method) ? 'Add the keys first' : 'Hidden from customers';
}

function edit(method: PaymentMethod, andTurnOn = false) {
    chosen.value = method.gateway;
    turnOn.value = andTurnOn;
    open.value = true;
}

function toggle(method: PaymentMethod, enabled: boolean) {
    if (enabled && needsSetup(method)) {
        edit(method, true);

        return;
    }

    router.put(
        PaymentMethodController.update.url(method.gateway),
        { enabled, mode: method.mode },
        {
            preserveScroll: true,
            // The keys were removed meanwhile.
            onError: () => edit(method, enabled),
        },
    );
}
</script>

<template>
    <Head title="Payment methods" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading
            :level="1"
            title="Payment methods"
            description="How customers can pay. Keys are stored encrypted and are never shown again."
        />

        <Alert v-if="!canManage" class="mb-6 max-w-3xl">
            <Eye />
            <AlertDescription>
                You can see these settings but not change them.
            </AlertDescription>
        </Alert>

        <ul class="grid max-w-6xl gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <li v-for="method in methods" :key="method.gateway">
                <Card class="h-full gap-0 rounded-2xl p-2">
                    <div
                        class="flex h-32 flex-col justify-between rounded-xl p-4 transition-colors"
                        :class="
                            method.enabled
                                ? [looks[method.gateway].color, 'text-white']
                                : 'bg-muted'
                        "
                    >
                        <div class="flex items-center justify-between gap-2">
                            <component
                                :is="looks[method.gateway].icon"
                                aria-hidden="true"
                                class="size-6"
                                :class="{
                                    'text-muted-foreground': !method.enabled,
                                }"
                            />
                            <StatusBadge
                                v-if="needsSetup(method)"
                                tone="warning"
                                label="Needs setup"
                            />
                            <span
                                v-else-if="method.online"
                                class="rounded-full border border-current px-2 py-0.5 text-xs font-medium"
                                >{{
                                    method.mode === 'live' ? 'Live' : 'Sandbox'
                                }}</span
                            >
                        </div>
                        <div>
                            <h2 class="font-display text-lg font-semibold">
                                {{ method.label }}
                            </h2>
                            <p class="text-xs">{{ method.description }}</p>
                        </div>
                    </div>

                    <div class="grid gap-4 p-2 pt-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-medium">
                                    {{ method.enabled ? 'On' : 'Off' }}
                                </p>
                                <p
                                    :id="`${method.gateway}-hint`"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ hint(method) }}
                                </p>
                            </div>
                            <!-- after: a 44 px touch area round the small switch. -->
                            <Switch
                                :model-value="method.enabled"
                                :disabled="!canManage"
                                :aria-label="method.label"
                                :aria-describedby="`${method.gateway}-hint`"
                                class="relative after:absolute after:-inset-3.5"
                                @update:model-value="
                                    (enabled: boolean) =>
                                        toggle(method, enabled)
                                "
                            />
                        </div>
                        <Button
                            v-if="method.online"
                            type="button"
                            variant="outline"
                            class="h-11 sm:h-9"
                            @click="edit(method)"
                        >
                            <Settings aria-hidden="true" />
                            {{
                                canManage && needsSetup(method)
                                    ? 'Set up'
                                    : 'Settings'
                            }}
                            <span class="sr-only">{{ method.label }}</span>
                        </Button>
                        <p
                            v-else
                            class="flex h-9 items-center justify-center text-sm text-muted-foreground"
                        >
                            Nothing to set up
                        </p>
                    </div>
                </Card>
            </li>
        </ul>

        <PaymentMethodDialog
            v-if="editing"
            :key="editing.gateway"
            v-model:open="open"
            :method="editing"
            :modes="modes"
            :can-manage="canManage"
            :turn-on="turnOn"
        />
    </div>
</template>
