<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CreditCard, Smartphone } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { find } from '@/routes/pay';
import type { StatusValue } from '@/types';
import { t } from '@/lib/i18n';

defineOptions({
    layout: { title: 'Your bill' },
});

defineProps<{
    invoice: {
        number: string | null;
        customer: string;
        code: string | null;
        period: string;
        total: string;
        due: string;
        status: StatusValue;
    };
    methods: { value: string; label: string; action: string }[];
}>();
</script>

<template>
    <Head :title="t('Your bill')" />

    <Card>
        <CardContent class="grid gap-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="font-medium">{{ invoice.customer }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ invoice.code }} · {{ invoice.number }}
                    </p>
                </div>
                <StatusBadge
                    :tone="invoice.status.tone"
                    :label="invoice.status.label"
                />
            </div>
            <dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted-foreground">{{ t('Period') }}</dt>
                    <dd>{{ invoice.period }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted-foreground">{{ t('Due') }}</dt>
                    <dd>{{ invoice.due }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-t pt-2">
                    <dt class="font-medium">{{ t('Amount') }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ invoice.total }}
                    </dd>
                </div>
            </dl>
        </CardContent>
    </Card>

    <div v-if="methods.length" class="grid gap-3">
        <Form
            v-for="method in methods"
            :key="method.value"
            :action="method.action"
            method="post"
            v-slot="{ errors, processing }"
        >
            <Button
                type="submit"
                size="lg"
                class="w-full"
                :variant="method.value === 'bkash' ? 'default' : 'outline'"
                :disabled="processing"
            >
                <Spinner v-if="processing" />
                <CreditCard
                    v-else-if="method.value === 'sslcommerz'"
                    aria-hidden="true"
                />
                <Smartphone v-else aria-hidden="true" />
                {{
                    t('Pay :amount with :method', {
                        amount: invoice.total,
                        method: method.label,
                    })
                }}
            </Button>
            <InputError :message="errors.gateway" class="mt-2" />
        </Form>
        <p class="text-center text-xs text-muted-foreground">
            {{
                t(
                    'You finish on the page of the payment company. Card numbers are never typed here.',
                )
            }}
        </p>
    </div>
    <Alert v-else>
        <AlertDescription>
            {{
                t(
                    'Online payment is not available for this bill. Pay our cash collector or at the office.',
                )
            }}
        </AlertDescription>
    </Alert>

    <p class="text-center text-sm">
        <TextLink :href="find()">{{ t('Not your bill?') }}</TextLink>
    </p>
</template>
