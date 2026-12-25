<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    ChartColumn,
    Check,
    Copy,
    EllipsisVertical,
    KeyRound,
    LogIn,
    Mail,
    MapPin,
    Package,
    Pencil,
    Phone,
    ReceiptText,
    RotateCw,
    Wifi,
    Wrench,
} from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed, ref } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import CustomerAvatar from '@/components/CustomerAvatar.vue';
import CustomerJobsCard from '@/components/CustomerJobsCard.vue';
import ListCard from '@/components/ListCard.vue';
import MeterBar from '@/components/MeterBar.vue';
import NewTicketDialog from '@/components/NewTicketDialog.vue';
import ReleaseStaticIpButton from '@/components/ReleaseStaticIpButton.vue';
import StaticIpDialog from '@/components/StaticIpDialog.vue';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatBytes } from '@/lib/format';
import { directionsUrl } from '@/lib/maps';
import { ticketIcons } from '@/lib/ticketIcons';
import { toneText } from '@/lib/tones';
import { staticIps, tickets as ticketsPage } from '@/routes/admin';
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

type Note = Pick<StatusValue, 'label' | 'tone'>;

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
    /** Online, or why not. */
    line: Note;
    canEdit: boolean;
    canKick: boolean;
    canOpenPortal: boolean;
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
    /** Null for staff who may not see bills. */
    billing: {
        note: Note;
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
    tickets: {
        id: number;
        kind: string;
        category: string;
        status: StatusValue;
        updated: string;
        message: string;
        /** Set while the customer waits for an answer. */
        waited: string | null;
    }[];
    ticketKinds: Option[];
}>();

// Other pages open a window here at once: ?technician=1 (or =box), ?static_ip=1.
const page = usePage();
const asked = new URLSearchParams(page.url.split('?')[1]);
const sending = ref(asked.has('technician') && props.jobs.canPlan);
const addingIp = ref(asked.has('static_ip') && props.ipBlocks.length > 0);
const writing = ref(false);

// Sent once, right after a save that set a new router password.
const routerPassword = computed(
    () => (page.flash as { router_password?: string }).router_password,
);

const { copy, copied } = useClipboard();

const usedPercent = computed(() =>
    props.customer.fair_use
        ? Math.min(
              100,
              props.customer.used_this_month / 1e7 / props.customer.fair_use.gb,
          )
        : 0,
);

/** The customer as the "New ticket" window shows them. */
const person = computed(() => ({
    ...props.customer,
    line: props.line,
    waiting: props.tickets.flatMap(({ id, category, waited }) =>
        waited ? [{ id, category, waited }] : [],
    ),
}));

const connection = computed(() =>
    [
        { label: 'Type', value: props.customer.connection_type },
        { label: 'Username', value: props.customer.pppoe_username },
        { label: 'Router MAC', value: props.customer.mac_address },
        { label: 'Speed', value: props.customer.package.speed },
        {
            label: 'POP',
            value: `${props.customer.pop}, ${props.customer.region}`,
        },
        {
            label: 'Fiber box',
            value:
                props.customer.fiber_box &&
                `${props.customer.fiber_box.code}, port ${props.customer.fiber_port}`,
            href:
                props.customer.fiber_box && props.canSeeNetwork
                    ? showBox(props.customer.fiber_box.id)
                    : undefined,
        },
        {
            label: 'Cable to the home',
            value:
                props.customer.drop_length && `${props.customer.drop_length} m`,
        },
        { label: 'Sold by', value: props.customer.reseller },
    ].filter((fact) => fact.value),
);

const address = computed(
    () =>
        props.staticIp && [
            { label: 'Static IP', value: props.staticIp.ip },
            {
                label: 'Subnet mask',
                value: `${props.staticIp.netmask} /${props.staticIp.prefix}`,
            },
            { label: 'Gateway', value: props.staticIp.gateway },
            { label: 'DNS', value: props.staticIp.dns ?? 'Not set' },
            { label: 'Price a month', value: props.staticIp.price },
            { label: 'Since', value: props.staticIp.since ?? 'Not known' },
        ],
);

const kycReady = computed(
    () =>
        !!props.customer.kyc.nid &&
        props.customer.kyc.documents
            .filter((document) => document.key !== 'photo')
            .every((document) => document.url),
);

const restartConnection = () =>
    router.post(
        CustomerController.kick.url(props.customer.id),
        {},
        { preserveScroll: true },
    );
</script>

<template>
    <Head :title="customer.name" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Alert v-if="routerPassword">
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

        <Card class="gap-0 overflow-hidden py-0">
            <header
                class="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-6"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <CustomerAvatar
                        :name="customer.name"
                        :tone="line.tone"
                        class="size-12"
                    />
                    <div class="min-w-0 wrap-anywhere">
                        <h1 class="text-xl font-semibold tracking-tight">
                            {{ customer.name }}
                        </h1>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="customer.code"
                                >{{ customer.code }}, </template
                            >customer since {{ customer.since }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 max-md:*:h-11">
                    <Button
                        v-if="jobs.canPlan"
                        variant="outline"
                        @click="sending = true"
                    >
                        <Wrench aria-hidden="true" />
                        Send technician
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="edit(customer.id)">
                            <Pencil aria-hidden="true" />
                            Edit
                        </Link>
                    </Button>
                    <DropdownMenu v-if="canKick || canOpenPortal">
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="outline"
                                size="icon"
                                class="max-md:w-11"
                                aria-label="More"
                            >
                                <EllipsisVertical aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-64">
                            <DropdownMenuItem
                                v-if="canOpenPortal"
                                class="items-start"
                                @select="
                                    router.post(
                                        CustomerController.openPortal.url(
                                            customer.id,
                                        ),
                                    )
                                "
                            >
                                <LogIn class="mt-0.5" aria-hidden="true" />
                                <span>
                                    Log in as customer
                                    <span class="block text-muted-foreground"
                                        >Opens their portal. Changes are saved
                                        under your name.</span
                                    >
                                </span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="canKick"
                                class="items-start"
                                @select="restartConnection"
                            >
                                <RotateCw class="mt-0.5" aria-hidden="true" />
                                <span>
                                    Restart connection
                                    <span class="block text-muted-foreground"
                                        >The internet is off for a few
                                        seconds.</span
                                    >
                                </span>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>

            <!-- The 1 px gaps are the lines between the facts. An odd last one fills its row. -->
            <dl
                class="grid grid-cols-2 gap-px border-t bg-border text-sm *:bg-card *:p-4 max-lg:*:last:odd:col-span-2 sm:*:px-6 lg:auto-cols-fr lg:grid-flow-col lg:grid-cols-none [&_dt]:flex [&_dt]:items-center [&_dt]:gap-1.5 [&_dt]:text-muted-foreground [&_dt_svg]:size-4"
            >
                <div>
                    <dt><Wifi aria-hidden="true" />Internet</dt>
                    <dd
                        class="mt-1 text-base font-semibold"
                        :class="toneText[line.tone]"
                    >
                        {{ line.label }}
                    </dd>
                    <dd
                        v-if="customer.status.value === 'active'"
                        class="text-muted-foreground"
                    >
                        Active customer
                    </dd>
                </div>
                <div v-if="billing">
                    <dt><ReceiptText aria-hidden="true" />Bill</dt>
                    <dd
                        class="mt-1 text-base font-semibold tabular-nums"
                        :class="
                            billing.note.tone !== 'neutral' &&
                            toneText[billing.note.tone]
                        "
                    >
                        {{ billing.note.label }}
                    </dd>
                    <dd
                        v-if="
                            billing.note.tone !== 'neutral' &&
                            billing.paid_until
                        "
                        class="text-muted-foreground"
                    >
                        Paid until {{ billing.paid_until }}
                    </dd>
                </div>
                <div>
                    <dt><Package aria-hidden="true" />Package</dt>
                    <dd class="mt-1 text-base font-semibold wrap-anywhere">
                        {{ customer.package.name }}
                    </dd>
                    <dd class="text-muted-foreground">
                        {{ customer.package.price }} a month
                    </dd>
                </div>
                <div>
                    <dt><ChartColumn aria-hidden="true" />Data this month</dt>
                    <dd class="mt-1 text-base font-semibold tabular-nums">
                        {{ formatBytes(customer.used_this_month) }}
                    </dd>
                    <dd v-if="customer.fair_use" class="text-muted-foreground">
                        <MeterBar
                            :percent="usedPercent"
                            :high="usedPercent >= 90"
                            class="my-1"
                        />
                        of {{ customer.fair_use.gb }} GB fair use
                        <span
                            v-if="
                                customer.fair_use.over &&
                                customer.fair_use.speed
                            "
                            class="block text-warning"
                            >Slowed to {{ customer.fair_use.speed }} until
                            {{ customer.fair_use.resets }}</span
                        >
                    </dd>
                </div>
            </dl>
        </Card>

        <!-- On phones the contact comes first, then what changes, then what stays the same. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:grid-rows-[auto_1fr]"
        >
            <Card class="gap-4 lg:col-start-2">
                <CardHeader>
                    <CardTitle>Contact</CardTitle>
                </CardHeader>
                <CardContent
                    class="grid gap-3 text-sm [&_svg]:size-4 [&_svg]:shrink-0 [&>div]:flex [&>div]:items-start [&>div]:gap-3 [&>div>svg]:mt-0.5 [&>div>svg]:text-muted-foreground"
                >
                    <div>
                        <Phone aria-hidden="true" />
                        <a
                            :href="`tel:${customer.phone}`"
                            class="flex-1 font-medium tabular-nums underline-offset-4 hover:underline"
                            >{{ customer.phone }}</a
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="-my-2 -mr-2 max-md:-my-3 max-md:size-11"
                            @click="copy(customer.phone)"
                        >
                            <Check
                                v-if="copied"
                                class="text-success"
                                aria-hidden="true"
                            />
                            <Copy v-else aria-hidden="true" />
                            <span class="sr-only" aria-live="polite">{{
                                copied ? 'Copied' : 'Copy mobile number'
                            }}</span>
                        </Button>
                    </div>
                    <div v-if="customer.email">
                        <Mail aria-hidden="true" />
                        <a
                            :href="`mailto:${customer.email}`"
                            class="min-w-0 break-all underline-offset-4 hover:underline"
                            >{{ customer.email }}</a
                        >
                    </div>
                    <div>
                        <MapPin aria-hidden="true" />
                        <div class="min-w-0 wrap-anywhere">
                            <p class="whitespace-pre-line">
                                {{ customer.address }}
                            </p>
                            <a
                                :href="directionsUrl(customer)"
                                target="_blank"
                                rel="noreferrer"
                                class="inline-flex font-medium text-primary underline-offset-4 hover:underline max-md:min-h-11 max-md:items-center"
                                >Directions<span class="sr-only">
                                    (new tab)</span
                                ></a
                            >
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div
                class="grid min-w-0 gap-4 lg:col-start-1 lg:row-span-2 lg:row-start-1"
            >
                <ListCard
                    v-if="billing"
                    title="Bills"
                    :empty="
                        !billing.invoices.length &&
                        'No bills yet. The first goes out within the hour once the customer is active.'
                    "
                >
                    <template v-if="billing.paid_until" #action>
                        <p class="text-muted-foreground">
                            Paid until {{ billing.paid_until }}
                        </p>
                    </template>
                    <li v-for="invoice in billing.invoices" :key="invoice.id">
                        <div class="min-w-0 flex-1 wrap-anywhere">
                            <Link
                                :href="showInvoice(invoice.id)"
                                class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline"
                                >{{ invoice.period }}</Link
                            >
                            <p class="text-muted-foreground">
                                {{ invoice.number }}
                            </p>
                        </div>
                        <div
                            class="flex items-center gap-3 max-sm:flex-col max-sm:items-end max-sm:gap-1"
                        >
                            <span class="font-medium tabular-nums">{{
                                invoice.total
                            }}</span>
                            <StatusBadge
                                :tone="invoice.status.tone"
                                :label="invoice.status.label"
                            />
                        </div>
                    </li>
                </ListCard>

                <CustomerJobsCard
                    v-model:open="sending"
                    :customer-id="customer.id"
                    :jobs="jobs"
                    :fiber-box="customer.fiber_box?.code"
                />

                <ListCard
                    title="Support tickets"
                    :empty="!tickets.length && 'No tickets yet.'"
                >
                    <template v-if="canEdit" #action>
                        <Button
                            variant="link"
                            class="px-0 max-md:h-11"
                            @click="writing = true"
                            >New ticket</Button
                        >
                    </template>
                    <li v-for="ticket in tickets" :key="ticket.id">
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"
                            aria-hidden="true"
                        >
                            <component
                                :is="ticketIcons[ticket.kind]"
                                class="size-1/2"
                            />
                        </span>
                        <div class="min-w-0 flex-1 wrap-anywhere">
                            <Link
                                :href="
                                    ticketsPage({
                                        query: { ticket: ticket.id },
                                    })
                                "
                                class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline"
                                >{{ ticket.category }}</Link
                            >
                            <p class="line-clamp-1 text-muted-foreground">
                                {{ ticket.message }}
                            </p>
                        </div>
                        <StatusBadge
                            :tone="ticket.status.tone"
                            :label="
                                ticket.waited
                                    ? `Waiting ${ticket.waited}`
                                    : ticket.status.label
                            "
                        />
                    </li>
                </ListCard>
            </div>

            <div class="grid min-w-0 gap-4 lg:col-start-2">
                <Card class="gap-4">
                    <CardHeader>
                        <CardTitle>Connection</CardTitle>
                    </CardHeader>
                    <CardContent
                        class="grid gap-4 text-sm [&_dd]:text-right [&_dd]:font-medium [&_dd]:wrap-anywhere [&_dl]:grid [&_dl]:gap-2 [&_dl>div]:flex [&_dl>div]:justify-between [&_dl>div]:gap-4 [&_dt]:shrink-0 [&_dt]:text-muted-foreground"
                    >
                        <dl>
                            <div v-for="fact in connection" :key="fact.label">
                                <dt>{{ fact.label }}</dt>
                                <dd>
                                    <Link
                                        v-if="fact.href"
                                        :href="fact.href"
                                        class="text-primary underline-offset-4 hover:underline"
                                        >{{ fact.value }}</Link
                                    >
                                    <template v-else>{{ fact.value }}</template>
                                </dd>
                            </div>
                        </dl>
                        <div
                            v-if="staticIp && address"
                            class="grid gap-3 border-t pt-4"
                        >
                            <dl>
                                <div v-for="fact in address" :key="fact.label">
                                    <dt>{{ fact.label }}</dt>
                                    <dd class="tabular-nums">
                                        {{ fact.value }}
                                    </dd>
                                </div>
                            </dl>
                            <div v-if="canManageIps" class="text-right">
                                <ReleaseStaticIpButton
                                    :static-ip="staticIp"
                                    :customer="customer.name"
                                    :rest-days="restDays"
                                />
                            </div>
                        </div>
                        <div
                            v-else-if="canManageIps"
                            class="flex flex-wrap items-center justify-between gap-x-4 border-t pt-4"
                        >
                            <span class="text-muted-foreground">Static IP</span>
                            <Button
                                v-if="ipBlocks.length"
                                variant="link"
                                class="h-auto p-0 max-md:h-11"
                                @click="addingIp = true"
                                >Add static IP</Button
                            >
                            <p v-else class="text-right">
                                No IP block at {{ customer.pop }}.
                                <Link
                                    :href="staticIps()"
                                    class="font-medium text-primary underline-offset-4 hover:underline"
                                    >Add a block</Link
                                >
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card class="gap-4">
                    <CardHeader>
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <CardTitle>NID and photo</CardTitle>
                            <StatusBadge
                                :tone="
                                    customer.kyc.verified_at
                                        ? 'success'
                                        : 'warning'
                                "
                                :label="
                                    customer.kyc.verified_at
                                        ? 'Checked'
                                        : 'Not checked'
                                "
                            />
                        </div>
                        <CardDescription v-if="customer.kyc.verified_at">
                            By {{ customer.kyc.verified_by ?? 'staff' }} on
                            {{ customer.kyc.verified_at }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="grid gap-4 text-sm">
                        <p class="flex justify-between gap-4">
                            <span class="text-muted-foreground"
                                >NID number</span
                            >
                            <span class="font-medium">{{
                                customer.kyc.nid ?? 'Not added'
                            }}</span>
                        </p>
                        <ul class="grid grid-cols-3 gap-2 text-center text-xs">
                            <li
                                v-for="document in customer.kyc.documents"
                                :key="document.key"
                                class="grid content-start gap-1"
                            >
                                <a
                                    v-if="document.url"
                                    :href="document.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="block aspect-4/3 overflow-hidden rounded-lg border bg-white"
                                >
                                    <img
                                        :src="document.url"
                                        :alt="document.label"
                                        class="size-full object-contain"
                                        loading="lazy"
                                    />
                                    <span class="sr-only"
                                        >(opens full size)</span
                                    >
                                </a>
                                <div
                                    v-else
                                    class="grid aspect-4/3 place-items-center rounded-lg border border-dashed text-muted-foreground"
                                >
                                    None yet
                                </div>
                                {{ document.label }}
                            </li>
                        </ul>
                        <Form
                            v-if="canEdit && !customer.kyc.verified_at"
                            v-bind="
                                CustomerController.verifyKyc.form(customer.id)
                            "
                            :options="{ preserveScroll: true }"
                            class="grid gap-2"
                            v-slot="{ processing }"
                        >
                            <Button
                                type="submit"
                                variant="outline"
                                class="max-md:h-11"
                                :disabled="processing || !kycReady"
                            >
                                <BadgeCheck aria-hidden="true" />
                                Mark as checked
                            </Button>
                            <p v-if="!kycReady" class="text-muted-foreground">
                                Needs the NID number and both sides of the card.
                            </p>
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>

    <NewTicketDialog
        v-if="canEdit"
        v-model:open="writing"
        :kinds="ticketKinds"
        :person="person"
    />
    <StaticIpDialog
        v-if="ipBlocks.length"
        v-model:open="addingIp"
        :customer="customer"
        :blocks="ipBlocks"
        :currency="currency"
    />
</template>
