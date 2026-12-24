<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import FiberPortFields from '@/components/FiberPortFields.vue';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import KycImages from '@/components/KycImages.vue';
import LocationField from '@/components/LocationField.vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
</script>

<template>
    <FormPage
        :title="title"
        :description="
            customer?.code
                ? `Customer ${customer.code}.`
                : 'Contact details, connection and NID.'
        "
        :action="action"
        :can-manage="true"
        v-slot="{ errors, processing }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Details</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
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
                    hint="Used for SMS and the customer portal sign-in."
                    required
                    autocomplete="off"
                />
                <TextField
                    id="customer-email"
                    label="Email (optional)"
                    name="email"
                    type="email"
                    :default-value="customer?.email ?? ''"
                    :error="errors.email"
                    hint="The customer can also sign in with it. Check it with them: whoever reads this inbox can open their account."
                    maxlength="255"
                    autocomplete="off"
                />
                <div class="sm:col-span-2">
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
                </div>
                <LocationField
                    id="customer-location"
                    :latitude="customer?.latitude"
                    :longitude="customer?.longitude"
                    :errors="errors"
                    @place="place = $event"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Connection</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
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
                    :placeholder="popId ? 'Choose…' : 'Choose a POP first'"
                />
                <SelectField
                    id="customer-status"
                    v-model="status"
                    label="Status"
                    name="status"
                    :options="statuses"
                    :error="errors.status"
                />
                <TextField
                    v-if="canSetPaidUntil"
                    id="customer-paid-until"
                    label="Paid until (optional)"
                    name="paid_until"
                    type="date"
                    :error="errors.paid_until"
                    hint="Only for a customer who already paid elsewhere. Their first bill starts on this day."
                />
                <div v-if="cheaper" class="sm:col-span-2">
                    <TextField
                        id="customer-reason"
                        label="Why the cheaper package?"
                        name="reason"
                        :error="errors.reason"
                        hint="Customers can only upgrade themselves; staff note why they move down. Kept in the activity log."
                        required
                        maxlength="255"
                    />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Fiber connection</CardTitle>
                <CardDescription>
                    Where their cable is plugged in. The live map uses it to say
                    what to check when they are offline.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-3">
                <FiberPortFields
                    :boxes="boxes"
                    :near="place"
                    :saved="customer"
                    :errors="errors"
                />
                <p
                    v-if="!boxes.length"
                    class="text-sm text-muted-foreground sm:col-span-full"
                >
                    {{
                        popId
                            ? 'This POP has no fiber box with a free port.'
                            : 'Choose a POP first.'
                    }}
                </p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Router login</CardTitle>
                <CardDescription>
                    Must match the "Internet connection type" set on the
                    customer's router.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <SelectField
                    id="customer-connection-type"
                    v-model="connectionType"
                    label="Connection type"
                    name="connection_type"
                    :options="connectionTypes"
                    :error="errors.connection_type"
                />
                <div class="hidden sm:block" aria-hidden="true" />
                <template v-if="connectionType === 'pppoe'">
                    <TextField
                        id="customer-username"
                        label="Username"
                        name="pppoe_username"
                        :default-value="customer?.pppoe_username ?? undefined"
                        :error="errors.pppoe_username"
                        :hint="
                            hasLogin
                                ? 'Leave blank to keep the current username.'
                                : 'Leave blank to use the customer ID, e.g. mrp10234.'
                        "
                        maxlength="32"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                    />
                    <TextField
                        id="customer-password"
                        label="Password"
                        name="pppoe_password"
                        type="password"
                        :error="errors.pppoe_password"
                        :hint="
                            hasLogin
                                ? 'Leave blank to keep the current password.'
                                : 'Leave blank to make one up. It is shown once after saving.'
                        "
                        maxlength="32"
                        autocomplete="new-password"
                        autocapitalize="none"
                        spellcheck="false"
                    />
                </template>
                <TextField
                    v-else-if="connectionType === 'dhcp'"
                    id="customer-mac"
                    label="Router MAC address"
                    name="mac_address"
                    :default-value="customer?.mac_address ?? undefined"
                    :error="errors.mac_address"
                    hint="On the router's label or status page, e.g. 3C:84:6A:12:AB:7F. Any format works."
                    required
                    maxlength="17"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                />
                <p v-else class="text-sm text-muted-foreground sm:col-span-2">
                    The customer types a fixed IP address, gateway and DNS into
                    their router. The IP is given on the Static IPs page, which
                    comes with routers.
                </p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>NID and photo</CardTitle>
                <CardDescription>
                    Stored encrypted. Only staff who can see this customer can
                    open them.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-6">
                <div class="sm:max-w-xs">
                    <TextField
                        id="customer-nid"
                        label="NID number"
                        name="nid"
                        inputmode="numeric"
                        :error="errors.nid"
                        :hint="
                            customer?.nid
                                ? `Saved: ${customer.nid}. Leave blank to keep it.`
                                : '10, 13 or 17 digits.'
                        "
                        autocomplete="off"
                    />
                </div>
                <KycImages :documents="documents" :errors="errors" />
            </CardContent>
            <SaveFooter
                :processing="processing"
                :label="customer ? undefined : 'Add customer'"
            />
        </Card>
    </FormPage>
</template>
