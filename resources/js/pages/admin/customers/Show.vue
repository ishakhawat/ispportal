<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { BadgeCheck, KeyRound, Pencil, Unplug } from '@lucide/vue';
import { computed } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/admin/customers';
import type { CustomerKyc, StatusValue } from '@/types';

const props = defineProps<{
    customer: {
        id: number;
        code: string | null;
        name: string;
        phone: string;
        address: string;
        status: StatusValue;
        connection_type: string;
        pppoe_username: string | null;
        mac_address: string | null;
        package: { name: string; speed: string; price: string };
        pop: string;
        region: string;
        reseller: string | null;
        since: string;
        kyc: CustomerKyc;
    };
    canEdit: boolean;
    canKick: boolean;
}>();

// Sent once, right after a save that set a new router password.
const page = usePage();
const routerPassword = computed(
    () => (page.flash as { router_password?: string }).router_password,
);

const kycReady = computed(
    () =>
        !!props.customer.kyc.nid &&
        props.customer.kyc.documents
            .filter((document) => document.key !== 'photo')
            .every((document) => document.url),
);
</script>

<template>
    <Head :title="customer.name" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            :level="1"
            :title="customer.name"
            :description="`${customer.code ?? ''} · customer since ${customer.since}`"
            class="mb-0"
        >
            <div class="flex flex-wrap items-center gap-3">
                <StatusBadge
                    :tone="customer.status.tone"
                    :label="customer.status.label"
                />
                <Form
                    v-if="canKick"
                    v-bind="CustomerController.kick.form(customer.id)"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        <Unplug v-else aria-hidden="true" />
                        Disconnect
                    </Button>
                </Form>
                <Button v-if="canEdit" variant="outline" as-child>
                    <Link :href="edit(customer.id)">
                        <Pencil aria-hidden="true" />
                        Edit
                    </Link>
                </Button>
            </div>
        </Heading>

        <Alert v-if="routerPassword" class="max-w-3xl">
            <KeyRound />
            <AlertTitle>Router password</AlertTitle>
            <AlertDescription>
                <p>
                    <code
                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-base text-foreground select-all"
                        >{{ routerPassword }}</code
                    >
                </p>
                <p>
                    Give it to the customer now. It is not shown again; to
                    change it, edit the customer.
                </p>
            </AlertDescription>
        </Alert>

        <div class="grid max-w-5xl gap-6 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Connection</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-muted-foreground">
                                Connection type
                            </dt>
                            <dd class="font-medium">
                                {{ customer.connection_type }}
                            </dd>
                        </div>
                        <div v-if="customer.pppoe_username">
                            <dt class="text-muted-foreground">
                                Router username
                            </dt>
                            <dd class="font-medium break-all">
                                {{ customer.pppoe_username }}
                            </dd>
                        </div>
                        <div v-if="customer.mac_address">
                            <dt class="text-muted-foreground">
                                Router MAC address
                            </dt>
                            <dd class="font-mono font-medium">
                                {{ customer.mac_address }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Package</dt>
                            <dd class="font-medium">
                                {{ customer.package.name }}
                            </dd>
                            <dd class="text-muted-foreground">
                                {{ customer.package.speed }} ·
                                {{ customer.package.price }} a month
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">POP</dt>
                            <dd class="font-medium">{{ customer.pop }}</dd>
                            <dd class="text-muted-foreground">
                                {{ customer.region }}
                            </dd>
                        </div>
                        <div v-if="customer.reseller">
                            <dt class="text-muted-foreground">Sold by</dt>
                            <dd class="font-medium">
                                {{ customer.reseller }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Contact</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-y-4 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Mobile</dt>
                            <dd class="font-medium">
                                <a
                                    :href="`tel:${customer.phone}`"
                                    class="underline-offset-4 hover:underline"
                                    >{{ customer.phone }}</a
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Address</dt>
                            <dd class="font-medium whitespace-pre-line">
                                {{ customer.address }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>NID and photo</CardTitle>
                    <CardDescription>
                        <template v-if="customer.kyc.verified_at">
                            Checked by
                            {{ customer.kyc.verified_by ?? 'staff' }} on
                            {{ customer.kyc.verified_at }}.
                        </template>
                        <template v-else>Not checked yet.</template>
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-6">
                    <p class="text-sm">
                        <span class="text-muted-foreground">NID number:</span>
                        <span class="font-medium">
                            {{ customer.kyc.nid ?? 'not added' }}
                        </span>
                    </p>
                    <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                        <li
                            v-for="document in customer.kyc.documents"
                            :key="document.key"
                            class="grid gap-2 text-sm"
                        >
                            <a
                                v-if="document.url"
                                :href="document.url"
                                target="_blank"
                                rel="noopener"
                                class="block aspect-[4/3] overflow-hidden rounded-lg border bg-white"
                            >
                                <img
                                    :src="document.url"
                                    :alt="document.label"
                                    class="size-full object-contain"
                                    loading="lazy"
                                />
                                <span class="sr-only">(opens full size)</span>
                            </a>
                            <div
                                v-else
                                class="flex aspect-[4/3] items-center justify-center rounded-lg border border-dashed text-muted-foreground"
                            >
                                None yet
                            </div>
                            <span>{{ document.label }}</span>
                        </li>
                    </ul>
                    <Form
                        v-if="canEdit && !customer.kyc.verified_at"
                        v-bind="CustomerController.verifyKyc.form(customer.id)"
                        :options="{ preserveScroll: true }"
                        class="flex flex-wrap items-center gap-3"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing || !kycReady"
                        >
                            <BadgeCheck aria-hidden="true" />
                            Mark NID as checked
                        </Button>
                        <span
                            v-if="!kycReady"
                            class="text-sm text-muted-foreground"
                        >
                            Needs the NID number and both sides of the card.
                        </span>
                    </Form>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
