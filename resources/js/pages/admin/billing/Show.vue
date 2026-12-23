<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Banknote, Wallet } from '@lucide/vue';
import BillingController from '@/actions/App/Http/Controllers/Admin/BillingController';
import WalletController from '@/actions/App/Http/Controllers/Admin/WalletController';
import BillDocument from '@/components/BillDocument.vue';
import Heading from '@/components/Heading.vue';
import PrintButton from '@/components/PrintButton.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';
import { wallets } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import type { BillDocument as Bill } from '@/types';

defineProps<{
    bill: Bill;
    customer: { id: number; paid_until: string | null };
    canPay: boolean;
    /** Set when their reseller looks at an unpaid bill. */
    wallet: {
        cost: string;
        margin: string;
        balance: string;
        enough: boolean;
    } | null;
}>();
</script>

<template>
    <Head :title="`Bill ${bill.number}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6 print:p-0">
        <Heading :level="1" :title="`Bill ${bill.number}`" class="mb-0">
            <PrintButton />
        </Heading>

        <div class="grid items-start gap-4 lg:grid-cols-3">
            <BillDocument :bill="bill" class="lg:col-span-2" />

            <div class="grid gap-4 print:hidden">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Link
                                :href="showCustomer(customer.id)"
                                class="underline-offset-4 hover:underline"
                                >{{ bill.customer.name }}</Link
                            >
                        </CardTitle>
                        <CardDescription>
                            Paid until {{ customer.paid_until ?? '—' }}
                        </CardDescription>
                    </CardHeader>
                </Card>

                <Card v-if="wallet">
                    <CardHeader>
                        <CardTitle>Pay from your wallet</CardTitle>
                        <CardDescription>
                            Your price is {{ wallet.cost }}. You keep
                            {{ wallet.margin }} of the {{ bill.total }} your
                            customer pays you.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="grid justify-items-start gap-4">
                        <p class="text-sm">
                            Balance:
                            <Link
                                :href="wallets()"
                                class="font-medium tabular-nums underline underline-offset-4"
                                >{{ wallet.balance }}</Link
                            >
                        </p>
                        <Form
                            v-if="wallet.enough"
                            v-bind="WalletController.pay.form(bill.id)"
                            :options="{ preserveScroll: true }"
                            class="grid gap-2"
                            v-slot="{ errors, processing }"
                        >
                            <Button type="submit" :disabled="processing">
                                <Spinner v-if="processing" />
                                <Wallet v-else aria-hidden="true" />
                                Pay {{ wallet.cost }}
                            </Button>
                            <InputError :message="errors.invoice" />
                        </Form>
                        <p v-else class="text-sm text-muted-foreground">
                            Not enough for this bill. Ask the office to top up
                            your wallet.
                        </p>
                    </CardContent>
                </Card>

                <Card v-if="canPay">
                    <CardHeader>
                        <CardTitle>Record cash payment</CardTitle>
                        <CardDescription>
                            Only the full amount, {{ bill.total }}. Their paid
                            time moves to the end of this bill's period.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            v-bind="BillingController.pay.form(bill.id)"
                            class="flex flex-wrap items-end gap-4"
                            :options="{ preserveScroll: true }"
                            v-slot="{ errors, processing }"
                        >
                            <div class="min-w-0 flex-1 sm:max-w-xs">
                                <TextField
                                    id="payment-reference"
                                    label="Receipt number (optional)"
                                    name="reference"
                                    maxlength="100"
                                    :error="errors.reference ?? errors.invoice"
                                />
                            </div>
                            <Button type="submit" :disabled="processing">
                                <Spinner v-if="processing" />
                                <Banknote v-else aria-hidden="true" />
                                Received {{ bill.total }}
                            </Button>
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
