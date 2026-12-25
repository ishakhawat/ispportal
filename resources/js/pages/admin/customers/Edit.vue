<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowRight, Cable, IdCard, UserRound, Wifi } from '@lucide/vue';
import { RadioGroupIndicator, RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import CustomerAvatar from '@/components/CustomerAvatar.vue';
import DateField from '@/components/DateField.vue';
import FiberPortFields from '@/components/FiberPortFields.vue';
import FormPage from '@/components/FormPage.vue';
import FormSection from '@/components/FormSection.vue';
import InputError from '@/components/InputError.vue';
import KycImages from '@/components/KycImages.vue';
import LocationField from '@/components/LocationField.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import type { CustomerKyc, FiberBoxOption, Option } from '@/types';

type PackageOption = Option & { price: number; regions: number[] };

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
        pop_id: string;
        fiber_box_id: number | null;
        fiber_port: number | null;
        drop_length: number | null;
        package_id: string;
        status: string;
        connection_type: string;
        pppoe_username: string | null;
        mac_address: string | null;
        nid: string | null;
    } | null;
    documents: CustomerKyc['documents'];
    pops: (Option & { region: number })[];
    /** The chosen POP's, with a free port. */
    boxes: FiberBoxOption[];
    packages: PackageOption[];
    statuses: Option[];
    connectionTypes: Option[];
    canSetPaidUntil: boolean;
}>();

// Saving goes to the customer's page, so this page is never reused with new props.
const customer = props.customer;
const title = customer ? `Edit customer: ${customer.name}` : 'Add customer';
const back = customer
    ? CustomerController.show(customer.id)
    : CustomerController.index();
const action = customer
    ? CustomerController.update.form(customer.id)
    : CustomerController.store.form();

const popId = ref(
    customer?.pop_id ?? (props.pops.length === 1 ? props.pops[0].value : ''),
);
const packageId = ref(customer?.package_id ?? '');
const status = ref(customer?.status ?? 'pending');
const connectionType = ref(customer?.connection_type ?? 'pppoe');
// Blank login fields keep what is saved; with nothing saved, one is made up.
const hasLogin = !!customer?.pppoe_username;

const place = ref(
    customer?.latitude != null && customer.longitude != null
        ? { latitude: customer.latitude, longitude: customer.longitude }
        : null,
);

watch(popId, (pop) => router.reload({ only: ['boxes'], data: { pop } }));

const region = computed(
    () => props.pops.find((pop) => pop.value === popId.value)?.region,
);

// Packages offered in the POP's region (none listed = every region), plus the current one.
const packageOptions = computed(() =>
    props.packages.filter(
        (pkg) =>
            pkg.value === customer?.package_id ||
            pkg.regions.length === 0 ||
            (region.value !== undefined && pkg.regions.includes(region.value)),
    ),
);

watch(packageOptions, (options) => {
    if (!options.some((pkg) => pkg.value === packageId.value)) {
        packageId.value = '';
    }
});

const priceOf = (id: string | undefined) =>
    props.packages.find((pkg) => pkg.value === id)?.price;

const cheaper = computed(() => {
    const now = priceOf(customer?.package_id);
    const next = priceOf(packageId.value);

    return now !== undefined && next !== undefined && next < now;
});

/** Three short words fit side by side on a phone. */
const connections = computed(() =>
    props.connectionTypes.map((type) =>
        type.value === 'dhcp' ? { ...type, label: 'DHCP' } : type,
    ),
);

const labelOf = (options: Option[], value: string) =>
    options.find((option) => option.value === value)?.label ?? 'Not chosen';
const portOf = (box?: string, port?: string | number | null) =>
    box ? `${box}, port ${port}` : 'Not on a box';

const savedPort = portOf(
    props.boxes.find((box) => Number(box.value) === customer?.fiber_box_id)
        ?.label,
    customer?.fiber_port,
);
const port = ref(savedPort);

/** The choices that change someone's internet or bill, so a mistake is seen before saving. */
const changes = computed(() =>
    customer
        ? [
              {
                  label: 'Status',
                  from: labelOf(props.statuses, customer.status),
                  to: labelOf(props.statuses, status.value),
              },
              {
                  label: 'Package',
                  from: labelOf(props.packages, customer.package_id),
                  to: labelOf(props.packages, packageId.value),
              },
              {
                  label: 'POP',
                  from: labelOf(props.pops, customer.pop_id),
                  to: labelOf(props.pops, popId.value),
              },
              {
                  label: 'Connection type',
                  from: labelOf(connections.value, customer.connection_type),
                  to: labelOf(connections.value, connectionType.value),
              },
              { label: 'Fiber box', from: savedPort, to: port.value },
          ].filter((change) => change.from !== change.to)
        : [],
);
</script>

<template>
    <FormPage
        :title="title"
        description="Contact details, connection and NID."
        :action="action"
        :can-manage="true"
        wide
    >
        <template v-if="customer" #heading>
            <header class="mb-6 flex items-center gap-3">
                <CustomerAvatar :name="customer.name" class="size-12" />
                <div class="min-w-0">
                    <h1
                        class="text-xl font-semibold tracking-tight wrap-anywhere"
                    >
                        {{ customer.name }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Edit customer {{ customer.code }}
                    </p>
                </div>
            </header>
        </template>
        <template #default="{ errors, processing }">
            <div class="@container">
                <div
                    class="grid items-start gap-6 @min-[56rem]:grid-cols-[minmax(0,1fr)_18rem]"
                >
                    <Card>
                        <CardContent class="grid gap-6">
                            <FormSection
                                id="customer-contact"
                                title="Contact"
                                :icon="UserRound"
                            >
                                <div class="grid gap-4 @lg:grid-cols-2">
                                    <TextField
                                        id="customer-name"
                                        label="Full name"
                                        name="name"
                                        :default-value="customer?.name"
                                        :error="errors.name"
                                        required
                                        maxlength="100"
                                        autocomplete="off"
                                    />
                                    <TextField
                                        id="customer-phone"
                                        label="Mobile number"
                                        name="phone"
                                        type="tel"
                                        inputmode="tel"
                                        :default-value="customer?.phone"
                                        :error="errors.phone"
                                        hint="For SMS and signing in."
                                        required
                                        autocomplete="off"
                                    />
                                </div>
                                <TextField
                                    id="customer-email"
                                    label="Email (optional)"
                                    name="email"
                                    type="email"
                                    :default-value="customer?.email ?? ''"
                                    :error="errors.email"
                                    hint="Check it with them: whoever reads this inbox can open their account."
                                    maxlength="255"
                                    autocomplete="off"
                                />
                                <TextField
                                    id="customer-address"
                                    label="Address"
                                    name="address"
                                    multiline
                                    rows="2"
                                    :default-value="customer?.address"
                                    :error="errors.address"
                                    required
                                    maxlength="255"
                                />
                                <LocationField
                                    id="customer-location"
                                    :latitude="customer?.latitude"
                                    :longitude="customer?.longitude"
                                    :errors="errors"
                                    @place="place = $event"
                                />
                            </FormSection>

                            <FormSection
                                id="customer-internet"
                                title="Internet"
                                :icon="Wifi"
                            >
                                <div class="grid gap-4 @lg:grid-cols-2">
                                    <SelectField
                                        id="customer-pop"
                                        v-model="popId"
                                        label="POP"
                                        name="pop_id"
                                        :options="pops"
                                        :error="errors.pop_id"
                                    />
                                    <SelectField
                                        id="customer-package"
                                        v-model="packageId"
                                        label="Package"
                                        name="package_id"
                                        :options="packageOptions"
                                        :error="errors.package_id"
                                        :placeholder="
                                            popId
                                                ? 'Choose…'
                                                : 'Choose a POP first'
                                        "
                                    />
                                </div>
                                <TextField
                                    v-if="cheaper"
                                    id="customer-reason"
                                    label="Why the cheaper package?"
                                    name="reason"
                                    :error="errors.reason"
                                    hint="Kept in the activity log."
                                    required
                                    maxlength="255"
                                />
                                <DateField
                                    v-if="canSetPaidUntil"
                                    id="customer-paid-until"
                                    label="Paid until (optional)"
                                    name="paid_until"
                                    :error="errors.paid_until"
                                    hint="Only for a customer who already paid elsewhere. Their first bill starts on this day."
                                />
                                <div class="grid gap-2">
                                    <p class="text-sm leading-none font-medium">
                                        Connection type
                                    </p>
                                    <SegmentedChoice
                                        v-model="connectionType"
                                        name="connection_type"
                                        label="Connection type"
                                        :options="connections"
                                        :strong="connectionType"
                                        aria-describedby="customer-connection-hint"
                                    />
                                    <p
                                        id="customer-connection-hint"
                                        class="text-sm text-muted-foreground"
                                    >
                                        The same as on the customer's router.
                                    </p>
                                    <InputError
                                        :message="errors.connection_type"
                                    />
                                </div>
                                <div
                                    v-if="connectionType === 'pppoe'"
                                    class="grid gap-4 @lg:grid-cols-2"
                                >
                                    <TextField
                                        id="customer-username"
                                        label="Username"
                                        name="pppoe_username"
                                        :default-value="
                                            customer?.pppoe_username ??
                                            undefined
                                        "
                                        :error="errors.pppoe_username"
                                        :hint="
                                            hasLogin
                                                ? 'Blank keeps the current one.'
                                                : 'Blank uses the customer ID, e.g. mrp10234.'
                                        "
                                        maxlength="32"
                                        autocomplete="off"
                                        autocapitalize="none"
                                        spellcheck="false"
                                    />
                                    <TextField
                                        id="customer-password"
                                        :label="
                                            hasLogin
                                                ? 'New password'
                                                : 'Password'
                                        "
                                        name="pppoe_password"
                                        type="password"
                                        :error="errors.pppoe_password"
                                        :hint="
                                            hasLogin
                                                ? 'Blank keeps the current one.'
                                                : 'Blank makes one up, shown once after saving.'
                                        "
                                        maxlength="32"
                                        autocomplete="new-password"
                                        autocapitalize="none"
                                        spellcheck="false"
                                    />
                                </div>
                                <TextField
                                    v-else-if="connectionType === 'dhcp'"
                                    id="customer-mac"
                                    label="Router MAC address"
                                    name="mac_address"
                                    :default-value="
                                        customer?.mac_address ?? undefined
                                    "
                                    :error="errors.mac_address"
                                    hint="On the router's label, e.g. 3C:84:6A:12:AB:7F. Any format works."
                                    required
                                    maxlength="17"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                />
                                <p v-else class="text-sm text-muted-foreground">
                                    Give the IP address on the customer's page
                                    after saving.
                                </p>
                            </FormSection>

                            <FormSection
                                id="customer-fiber"
                                title="Fiber connection"
                                :icon="Cable"
                            >
                                <div
                                    class="grid gap-4 @lg:grid-cols-2 @lg:*:first:col-span-2"
                                >
                                    <FiberPortFields
                                        :boxes="boxes"
                                        :near="place"
                                        :saved="customer"
                                        :errors="errors"
                                        @plugged="
                                            (box, number) =>
                                                (port = portOf(box, number))
                                        "
                                    />
                                </div>
                                <p
                                    v-if="!boxes.length"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{
                                        popId
                                            ? 'This POP has no fiber box with a free port.'
                                            : 'Choose a POP first.'
                                    }}
                                </p>
                            </FormSection>

                            <FormSection
                                id="customer-documents"
                                title="NID and photo"
                                :icon="IdCard"
                            >
                                <div class="grid gap-4 @lg:grid-cols-2">
                                    <TextField
                                        id="customer-nid"
                                        label="NID number"
                                        name="nid"
                                        inputmode="numeric"
                                        :error="errors.nid"
                                        :hint="
                                            customer?.nid
                                                ? `Saved: ${customer.nid}. Blank keeps it.`
                                                : '10, 13 or 17 digits.'
                                        "
                                        autocomplete="off"
                                    />
                                </div>
                                <KycImages
                                    :documents="documents"
                                    :errors="errors"
                                />
                            </FormSection>
                        </CardContent>
                    </Card>

                    <!-- Stays in view beside the long form. -->
                    <Card class="@min-[56rem]:sticky @min-[56rem]:top-20">
                        <CardContent class="grid gap-6">
                            <section class="grid gap-2">
                                <h2
                                    id="customer-status"
                                    class="font-display font-semibold"
                                >
                                    Status
                                </h2>
                                <RadioGroupRoot
                                    v-model="status"
                                    name="status"
                                    aria-labelledby="customer-status"
                                    class="-mx-2 grid gap-1"
                                >
                                    <RadioGroupItem
                                        v-for="option in statuses"
                                        :key="option.value"
                                        :value="option.value"
                                        :aria-invalid="
                                            errors.status ? true : undefined
                                        "
                                        class="group flex min-h-9 cursor-pointer items-center gap-3 rounded-md px-2 text-left text-sm transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 data-[state=checked]:bg-muted data-[state=checked]:font-medium max-md:min-h-11"
                                    >
                                        <span
                                            class="flex size-4 shrink-0 items-center justify-center rounded-full border border-input bg-card group-data-[state=checked]:border-primary"
                                            aria-hidden="true"
                                        >
                                            <RadioGroupIndicator
                                                class="size-2 rounded-full bg-primary"
                                            />
                                        </span>
                                        {{ option.label }}
                                    </RadioGroupItem>
                                </RadioGroupRoot>
                                <InputError :message="errors.status" />
                            </section>

                            <section
                                v-if="customer"
                                class="grid gap-3 border-t pt-6 text-sm"
                                aria-labelledby="customer-changes"
                            >
                                <h2
                                    id="customer-changes"
                                    class="font-display text-base font-semibold"
                                >
                                    Your changes
                                </h2>
                                <div aria-live="polite">
                                    <dl
                                        v-if="changes.length"
                                        class="grid gap-3"
                                    >
                                        <div
                                            v-for="change in changes"
                                            :key="change.label"
                                        >
                                            <dt class="text-muted-foreground">
                                                {{ change.label }}
                                            </dt>
                                            <dd class="wrap-anywhere">
                                                {{ change.from }}
                                                <span
                                                    class="inline-block font-medium"
                                                    ><ArrowRight
                                                        class="mr-1 inline size-3.5 text-muted-foreground"
                                                        role="img"
                                                        aria-label="to"
                                                    />{{ change.to }}</span
                                                >
                                            </dd>
                                        </div>
                                    </dl>
                                    <p v-else class="text-muted-foreground">
                                        Status, package and connection are as
                                        before.
                                    </p>
                                </div>
                            </section>

                            <div class="grid gap-2">
                                <Button
                                    type="submit"
                                    class="max-sm:h-11"
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    {{
                                        customer
                                            ? 'Save changes'
                                            : 'Add customer'
                                    }}
                                </Button>
                                <Button
                                    as-child
                                    variant="outline"
                                    class="max-sm:h-11"
                                >
                                    <Link :href="back">Cancel</Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </template>
    </FormPage>
</template>
