<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { CircleCheck, CircleX, Clock } from '@lucide/vue';
import { computed, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

defineOptions({
    layout: { title: 'Payment' },
});

const props = defineProps<{
    status: 'pending' | 'paid' | 'failed' | 'refund_due';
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
                title: `${props.amount} received. Thank you.`,
                text: props.paidUntil
                    ? `Your internet is paid until ${props.paidUntil}. If it was paused, it comes back within a minute.`
                    : 'Your bill is paid.',
            },
            pending: {
                icon: Clock,
                tone: 'text-warning',
                title: 'We are checking your payment',
                text: `${props.method} has not confirmed it yet. Do not pay again; this page and your SMS will show the result.`,
            },
            failed: {
                icon: CircleX,
                tone: 'text-destructive-foreground',
                title: 'The payment did not go through',
                text: props.failure ?? 'No money was taken.',
            },
            refund_due: {
                icon: Clock,
                tone: 'text-warning',
                title: 'This bill was already paid',
                text: 'Your payment arrived after the bill was settled another way. We will refund it; quote the reference below.',
            },
        })[props.status],
);
</script>

<template>
    <Head title="Payment" />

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
                Reference
                <span class="font-mono select-all">{{ reference }}</span>
            </p>
        </CardContent>
    </Card>

    <Button v-if="retry && status !== 'paid'" as-child class="w-full">
        <Link :href="retry">Try again</Link>
    </Button>
</template>
