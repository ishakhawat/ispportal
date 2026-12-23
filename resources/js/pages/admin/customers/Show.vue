<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { BadgeCheck, KeyRound, Navigation, Pencil, Unplug } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import StaticIpController from '@/actions/App/Http/Controllers/Admin/StaticIpController';
import CustomerJobsCard from '@/components/CustomerJobsCard.vue';
import Heading from '@/components/Heading.vue';
import ReleaseStaticIpButton from '@/components/ReleaseStaticIpButton.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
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
import { staticIps } from '@/routes/admin';
import { edit } from '@/routes/admin/customers';
import { show as showBox } from '@/routes/admin/fiber-boxes';
import { show as showInvoice } from '@/routes/admin/invoices';
import type {
    CustomerJobs,
    CustomerKyc,
    FairUse,
    Option,
    StatusValue,
} from '@/types';
import { formatBytes } from '@/lib/format';
import { directionsUrl } from '@/lib/maps';

const props = defineProps<{
    customer: {
        id: number;
        code: string | null;
        name: string;
        phone: string;
        email: string | null;
        address: string;
        latitude: number | null;
        longitude: number | null;
        fiber_box: { id: number; code: string } | null;
        fiber_port: number | null;
        drop_length: number | null;
        status: StatusValue;
        connection_type: string;
        pppoe_username: string | null;
        mac_address: string | null;
        package: { name: string; speed: string; price: string };
        used_this_month: number;
        fair_use: FairUse | null;
        pop: string;
        region: string;
        reseller: string | null;
        since: string;
        kyc: CustomerKyc;
    };
    canEdit: boolean;
    canKick: boolean;
    staticIp: {
        id: number;
        ip: string;
        netmask: string;
        prefix: number;
        gateway: string;
        dns: string | null;
        price: string;
        since: string | null;
    } | null;
    ipBlocks: (Option & { price: string; next_free: string | null })[];
    canManageIps: boolean;
    canSeeNetwork: boolean;
    currency: string;
    restDays: number;
    billing: {
        paid_until: string | null;
        invoices: {
            id: number;
            number: string | null;
            period: string;
            total: string;
            status: StatusValue;
        }[];
    } | null;
    jobs: CustomerJobs;
}>();

// Assigning: the block picks the default price and the address offered.
const blockId = ref(props.ipBlocks[0]?.value ?? '');
const block = computed(() =>
    props.ipBlocks.find((option) => option.value === blockId.value),
);
const price = ref(block.value?.price ?? '');
watch(block, (picked) => (price.value = picked?.price ?? ''));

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
                            <dt class="text-muted-foreground">
                                Data this month
                            </dt>
                            <dd class="font-medium">
                                {{ formatBytes(customer.used_this_month) }}
                                <template v-if="customer.fair_use">
                                    of {{ customer.fair_use.gb }} GB fair use
                                </template>
                            </dd>
                            <dd
                                v-if="
                                    customer.fair_use?.over &&
                                    customer.fair_use.speed
                                "
                                class="text-muted-foreground"
                            >
                                Slowed to {{ customer.fair_use.speed }} until
                                {{ customer.fair_use.resets }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">POP</dt>
                            <dd class="font-medium">{{ customer.pop }}</dd>
                            <dd class="text-muted-foreground">
                                {{ customer.region }}
                            </dd>
                        </div>
                        <div v-if="customer.fiber_box">
                            <dt class="text-muted-foreground">Fiber box</dt>
                            <dd class="font-medium">
                                <Link
                                    v-if="canSeeNetwork"
                                    :href="showBox(customer.fiber_box.id)"
                                    class="underline underline-offset-4"
                                    >{{ customer.fiber_box.code }}</Link
                                >
                                <template v-else>{{
                                    customer.fiber_box.code
                                }}</template>
                                port {{ customer.fiber_port }}
                            </dd>
                            <dd
                                v-if="customer.drop_length"
                                class="text-muted-foreground"
                            >
                                {{ customer.drop_length }} m of cable to the
                                home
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
                        <div v-if="customer.email">
                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="font-medium break-all">
                                <a
                                    :href="`mailto:${customer.email}`"
                                    class="underline-offset-4 hover:underline"
                                    >{{ customer.email }}</a
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Address</dt>
                            <dd class="font-medium whitespace-pre-line">
                                {{ customer.address }}
                            </dd>
                            <dd class="mt-3">
                                <Button variant="outline" size="sm" as-child>
                                    <a
                                        :href="directionsUrl(customer)"
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Navigation aria-hidden="true" />
                                        Directions
                                        <span class="sr-only">(new tab)</span>
                                    </a>
                                </Button>
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card v-if="billing" class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Billing</CardTitle>
                    <CardDescription>
                        Paid until
                        {{ billing.paid_until ?? '— (no payment yet)' }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="px-0">
                    <ul v-if="billing.invoices.length" class="divide-y">
                        <li
                            v-for="invoice in billing.invoices"
                            :key="invoice.id"
                            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-6 py-3 text-sm"
                        >
                            <Link
                                :href="showInvoice(invoice.id)"
                                class="font-mono font-medium underline-offset-4 hover:underline"
                                >{{ invoice.number }}</Link
                            >
                            <span class="text-muted-foreground">{{
                                invoice.period
                            }}</span>
                            <span class="flex items-center gap-3">
                                <span class="font-medium tabular-nums">{{
                                    invoice.total
                                }}</span>
                                <StatusBadge
                                    :tone="invoice.status.tone"
                                    :label="invoice.status.label"
                                />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="px-6 text-sm text-muted-foreground">
                        No bills yet. The first goes out within the hour once
                        the customer is active.
                    </p>
                </CardContent>
            </Card>

            <CustomerJobsCard
                class="lg:col-span-2"
                :customer-id="customer.id"
                :jobs="jobs"
                :fiber-box="customer.fiber_box?.code"
            />

            <Card v-if="staticIp || canManageIps" class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Static IP</CardTitle>
                    <CardDescription v-if="staticIp">
                        Since {{ staticIp.since ?? '—' }} · {{ staticIp.price }}
                        a month. A static IP connection types these into its
                        router; PPPoE and DHCP routers get them by RADIUS.
                    </CardDescription>
                    <CardDescription v-else>
                        A public address from a block on a router at
                        {{ customer.pop }}. If they are online, their router
                        reconnects once to get it.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div
                        v-if="staticIp"
                        class="flex flex-wrap items-end justify-between gap-4"
                    >
                        <dl
                            class="grid flex-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-4"
                        >
                            <div>
                                <dt class="text-muted-foreground">
                                    IP address
                                </dt>
                                <dd class="font-mono font-medium select-all">
                                    {{ staticIp.ip }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Subnet mask
                                </dt>
                                <dd class="font-mono font-medium">
                                    {{ staticIp.netmask }}
                                    <span class="text-muted-foreground"
                                        >/{{ staticIp.prefix }}</span
                                    >
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Gateway</dt>
                                <dd class="font-mono font-medium select-all">
                                    {{ staticIp.gateway }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">DNS</dt>
                                <dd class="font-mono font-medium">
                                    {{ staticIp.dns ?? '—' }}
                                </dd>
                            </div>
                        </dl>
                        <ReleaseStaticIpButton
                            v-if="canManageIps"
                            :static-ip="staticIp"
                            :customer="customer.name"
                            :rest-days="restDays"
                        />
                    </div>
                    <Form
                        v-else-if="ipBlocks.length"
                        v-bind="StaticIpController.assign.form(customer.id)"
                        class="grid gap-4 sm:grid-cols-3"
                        :options="{ preserveScroll: true }"
                        v-slot="{ errors, processing }"
                    >
                        <SelectField
                            id="static-ip-block"
                            v-model="blockId"
                            label="Block"
                            name="ip_block_id"
                            :options="ipBlocks"
                            :error="errors.ip_block_id"
                        />
                        <TextField
                            id="static-ip-address"
                            label="IP address (optional)"
                            name="ip"
                            :error="errors.ip"
                            :hint="
                                block?.next_free
                                    ? `Leave blank for the next free: ${block.next_free}.`
                                    : 'This block has no free address.'
                            "
                            inputmode="decimal"
                            autocomplete="off"
                            spellcheck="false"
                            :placeholder="block?.next_free ?? ''"
                        />
                        <TextField
                            id="static-ip-price"
                            v-model="price"
                            label="Price a month"
                            name="price"
                            :error="errors.price"
                            :prefix="currency"
                            required
                            inputmode="decimal"
                        />
                        <div class="sm:col-span-3">
                            <Button type="submit" :disabled="processing">
                                <Spinner v-if="processing" />
                                Assign static IP
                            </Button>
                        </div>
                    </Form>
                    <p v-else class="text-sm text-muted-foreground">
                        No IP block is routed to a router at {{ customer.pop }}
                        yet.
                        <Link
                            :href="staticIps()"
                            class="font-medium text-foreground underline underline-offset-4"
                            >Add a block</Link
                        >
                        first.
                    </p>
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
                    <p class="flex flex-wrap gap-x-1 text-sm">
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
