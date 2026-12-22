<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { CircleCheck, CircleX, Clock } from '@lucide/vue';
import { computed, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { t } from '@/lib/i18n';

defineOptions({
    layout: { title: 'Payment' },
});

const props = defineProps<{
    status: 'pending' | 'paid' | 'failed' | 'refund_due' | 'refunded';
    reference: string;
    method: string;
    amount: string;
    failure: string | null;
    paidUntil: string | null;
    retry: string | null;
}>();

// A late confirmation (SSLCommerz IPN, another callback) shows up without a refresh.
const { stop } = usePoll(5000, {}, { autoStart: props.status === 'pending' });
watch(
    () => props.status,
    (status) => status !== 'pending' && stop(),
);

const view = computed(
    () =>
        ({
            paid: {
                icon: CircleCheck,
                tone: 'text-success',
                title: t(':amount received. Thank you.', {
                    amount: props.amount,
                }),
                text: props.paidUntil
                    ? t(
                          'Your internet is paid until :date. If it was paused, it comes back within a minute.',
                          { date: props.paidUntil },
                      )
                    : t('Your bill is paid.'),
            },
            pending: {
                icon: Clock,
                tone: 'text-warning',
                title: t('We are checking your payment'),
                text: t(
                    ':method has not confirmed it yet. Do not pay again; this page and your SMS will show the result.',
                    { method: props.method },
                ),
            },
            failed: {
                icon: CircleX,
                tone: 'text-destructive-foreground',
                title: t('The payment did not go through'),
                text: props.failure ?? t('No money was taken.'),
            },
            refund_due: {
                icon: Clock,
                tone: 'text-warning',
                title: t('This bill was already paid'),
                text: t(
                    'Your payment arrived after the bill was settled another way. We will refund it; quote the reference below.',
                ),
            },
            refunded: {
                icon: CircleCheck,
                tone: 'text-success',
                title: t('This payment was refunded'),
                text: t(
                    'The bill was already paid another way, so we sent this money back.',
                ),
            },
        })[props.status],
);
</script>

<template>
    <Head :title="t('Payment')" />

    <Card>
        <CardContent class="grid justify-items-center gap-3 text-center">
            <component
                :is="view.icon"
                class="size-10"
                :class="view.tone"
                aria-hidden="true"
            />
            <h2 class="text-lg font-semibold" role="status">
                {{ view.title }}
            </h2>
            <p class="text-sm text-muted-foreground">{{ view.text }}</p>
            <p class="text-xs text-muted-foreground">
                {{ t('Reference') }}
                <span class="font-mono select-all">{{ reference }}</span>
            </p>
        </CardContent>
    </Card>

    <Button v-if="retry && status !== 'paid'" as-child class="w-full">
        <Link :href="retry">{{ t('Try again') }}</Link>
    </Button>
</template>
