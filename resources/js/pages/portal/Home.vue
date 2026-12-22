<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { KeyRound, LifeBuoy, Phone } from '@lucide/vue';
import type { Bill } from '@/components/BillList.vue';
import BillList from '@/components/BillList.vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatBytes } from '@/lib/format';
import { bills, packages, router, support, usage } from '@/routes/portal';
import { pay } from '@/routes/portal/bills';
import type { FairUse, StatusValue } from '@/types';
import { t } from '@/lib/i18n';

defineProps<{
    account: {
        name: string;
        status: StatusValue;
        package: string;
        speed: string;
        paid_until: string | null;
        connection: string;
        username: string | null;
    };
    due: Bill | null;
    invoices: Bill[];
    usedThisMonth: number;
    fairUse: FairUse | null;
    hotline: string | null;
}>();

const firstName = (name: string) => name.split(' ')[0] || name;
</script>

<template>
    <Head :title="t('My account')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Hello, :name', { name: firstName(account.name) })"
        />

        <div class="grid gap-4 lg:grid-cols-5">
            <!-- Always a dark card, so it uses the dark theme's colours in light mode too. -->
            <Card class="dark bg-sidebar text-sidebar-foreground lg:col-span-3">
                <CardHeader>
                    <CardDescription
                        class="flex flex-wrap items-center justify-between gap-2 text-sidebar-foreground/80"
                    >
                        <span>{{ account.package }} · {{ account.speed }}</span>
                        <StatusBadge
                            :tone="account.status.tone"
                            :label="account.status.label"
                        />
                    </CardDescription>
                    <CardTitle
                        class="text-base font-medium text-sidebar-foreground/80"
                    >
                        {{ due ? t('Next bill') : t('Your internet') }}
                    </CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <template v-if="due">
                        <div>
                            <p
                                class="font-display text-4xl font-bold tabular-nums"
                            >
                                {{ due.total }}
                            </p>
                            <p class="text-sm text-sidebar-foreground/80">
                                {{ due.period }} ·
                                {{
                                    due.status.value === 'overdue'
                                        ? t('was due :date', { date: due.due })
                                        : t('due :date', { date: due.due })
                                }}
                            </p>
                        </div>
                        <Button
                            as-child
                            size="lg"
                            class="min-h-11 w-full sm:w-fit"
                        >
                            <Link :href="pay(due.id)">{{ t('Pay now') }}</Link>
                        </Button>
                    </template>
                    <p v-else class="text-2xl font-semibold">
                        {{
                            account.paid_until
                                ? t('Paid until :date', {
                                      date: account.paid_until,
                                  })
                                : t('Nothing to pay right now')
                        }}
                    </p>
                    <p v-if="fairUse?.over && fairUse.speed" class="text-sm">
                        {{
                            t(
                                'You used up your fair use for this month. Your speed is :speed until :date.',
                                { speed: fairUse.speed, date: fairUse.resets },
                            )
                        }}
                    </p>
                    <p class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                        <Link
                            :href="usage()"
                            class="underline underline-offset-4"
                            >{{
                                t(':amount used this month', {
                                    amount: formatBytes(usedThisMonth),
                                })
                            }}</Link
                        >
                        <Link
                            :href="packages()"
                            class="underline underline-offset-4"
                            >{{ t('Change package') }}</Link
                        >
                    </p>
                </CardContent>
            </Card>

            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>{{
                        t('Internet login for your router')
                    }}</CardTitle>
                    <CardDescription>{{ account.connection }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <dl
                        v-if="account.username"
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm"
                    >
                        <dt class="text-muted-foreground">
                            {{ t('Username') }}
                        </dt>
                        <dd class="font-mono font-medium break-all">
                            {{ account.username }}
                        </dd>
                        <dt class="text-muted-foreground">
                            {{ t('Password') }}
                        </dt>
                        <dd class="font-medium">{{ t('Hidden') }}</dd>
                    </dl>
                    <p v-else class="text-sm text-muted-foreground">
                        {{
                            t('Your connection needs no username or password.')
                        }}
                    </p>
                    <Button
                        v-if="account.username"
                        as-child
                        variant="outline"
                        class="h-auto min-h-11 w-full whitespace-normal"
                    >
                        <Link :href="router()">
                            <KeyRound aria-hidden="true" />
                            {{ t('Change password') }}
                        </Link>
                    </Button>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-5">
            <Card class="lg:col-span-3">
                <CardHeader
                    class="flex flex-row flex-wrap items-center justify-between gap-2"
                >
                    <CardTitle>{{ t('Bills & receipts') }}</CardTitle>
                    <Link
                        :href="bills()"
                        class="text-sm font-medium underline-offset-4 hover:underline"
                    >
                        {{ t('See all') }}
                    </Link>
                </CardHeader>
                <CardContent class="px-0">
                    <BillList :bills="invoices" />
                </CardContent>
            </Card>

            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>{{ t('Need help?') }}</CardTitle>
                    <CardDescription>{{
                        t(
                            'Write to us or call if your internet is slow or down.',
                        )
                    }}</CardDescription>
                </CardHeader>
                <CardContent class="flex flex-wrap gap-3">
                    <Button as-child class="min-h-11 w-full sm:w-fit">
                        <Link :href="support()">
                            <LifeBuoy aria-hidden="true" />
                            {{ t('Ask for support') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="hotline"
                        as-child
                        variant="outline"
                        class="min-h-11 w-full sm:w-fit"
                    >
                        <a :href="`tel:${hotline}`">
                            <Phone aria-hidden="true" />
                            {{ hotline }}
                        </a>
                    </Button>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
