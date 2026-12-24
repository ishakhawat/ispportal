<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { BellRing, CalendarClock, FileText, Wifi, WifiOff } from '@lucide/vue';
import { computed } from 'vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatMoney } from '@/lib/format';

/** One example bill, day by day, with the billing rules as they are on the form. */
const props = defineProps<{
    dueDay: number;
    reminderDays: number;
    graceDays: number;
    /** As typed. */
    lateFee: string;
    reconnectionFee: string;
    currencySymbol: string;
    billDaysBefore: number;
}>();

type Step = {
    icon: LucideIcon;
    tone: string;
    title: string;
    detail: string;
};

const money = (amount: number) =>
    formatMoney(Math.round(amount * 100), props.currencySymbol);
const fee = (typed: string) =>
    Math.max(0, Number(typed.replaceAll(',', '')) || 0);

// Any month does: only the days between the steps matter.
const day = (offset: number) =>
    new Date(2027, 0, props.dueDay + offset).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
    });

const steps = computed<Step[]>(() => {
    const late = fee(props.lateFee);
    const reconnection = fee(props.reconnectionFee);

    return [
        {
            icon: FileText,
            tone: 'bg-muted text-muted-foreground',
            title: 'New bill is created',
            detail: `${day(-props.billDaysBefore)}, ${props.billDaysBefore} days before it is due`,
        },
        ...(props.reminderDays
            ? [
                  {
                      icon: BellRing,
                      tone: 'bg-info/10 text-info',
                      title: 'Reminder SMS',
                      detail: `${day(-props.reminderDays)}, if not paid yet`,
                  },
              ]
            : []),
        {
            icon: CalendarClock,
            tone: 'bg-warning/10 text-warning',
            title: 'Payment is due',
            detail: props.graceDays ? `${day(0)}, still online` : day(0),
        },
        {
            icon: WifiOff,
            tone: 'bg-destructive/10 text-destructive-foreground',
            title: 'Internet is suspended',
            detail: `${day(props.graceDays)}, ${late ? `${money(late)} late fee` : 'no late fee'}`,
        },
        {
            icon: Wifi,
            tone: 'bg-success/10 text-success',
            title: 'Back online when they pay',
            detail: reconnection
                ? `${money(reconnection)} reconnection fee`
                : 'No reconnection fee',
        },
    ];
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>What a customer sees</CardTitle>
            <CardDescription>
                Example: a bill due on {{ day(0) }} that is paid late.
            </CardDescription>
        </CardHeader>
        <CardContent class="grid gap-6">
            <ol>
                <li
                    v-for="(step, index) in steps"
                    :key="step.title"
                    class="relative flex gap-3 pb-5 last:pb-0"
                >
                    <span
                        v-if="index < steps.length - 1"
                        class="absolute top-9 bottom-0 left-4.5 w-px bg-border"
                        aria-hidden="true"
                    />
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-full"
                        :class="step.tone"
                    >
                        <component
                            :is="step.icon"
                            aria-hidden="true"
                            class="size-4"
                        />
                    </span>
                    <div class="text-sm">
                        <p class="font-medium">{{ step.title }}</p>
                        <p class="text-muted-foreground">{{ step.detail }}</p>
                    </div>
                </li>
            </ol>
            <p
                class="flex items-center justify-between gap-3 rounded-lg bg-muted px-4 py-3 text-sm"
            >
                <span class="text-muted-foreground"
                    >Fees added to the next bill</span
                >
                <span class="text-base font-semibold" aria-live="polite">{{
                    money(fee(lateFee) + fee(reconnectionFee))
                }}</span>
            </p>
        </CardContent>
    </Card>
</template>
