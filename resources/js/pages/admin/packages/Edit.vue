<script setup lang="ts">
import { Hourglass } from '@lucide/vue';
import { computed, ref } from 'vue';
import PackageController from '@/actions/App/Http/Controllers/Admin/PackageController';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import InputError from '@/components/InputError.vue';
import MoveCustomersCard from '@/components/MoveCustomersCard.vue';
import SelectField from '@/components/SelectField.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { MoveCustomers, Option } from '@/types';

/** Creates a package, or edits one when `package` is given. */
const props = defineProps<{
    package: {
        id: number;
        name: string;
        type: string;
        status: string;
        download_mbps: number;
        upload_mbps: number;
        burst_mbps: number | null;
        burst_seconds: number | null;
        night_boost: boolean;
        night_start: string | null;
        night_end: string | null;
        night_speed: string | null;
        night_days: string | null;
        price: string;
        reseller_price: string | null;
        fair_use_gb: number | null;
        after_limit: string | null;
        self_upgrade: boolean;
        regions: string[];
        rate_limits: Partial<
            Record<'normal' | 'boosted' | 'over_fair_use', string>
        >;
    } | null;
    types: Option[];
    statuses: Option[];
    speeds: Option[];
    nights: Option[];
    afterLimits: Option[];
    regions: Option[];
    currencySymbol: string;
    canManage: boolean;
    /** A new price a second person has not approved yet. */
    waitingPrice: { now: string; new: string; by: string } | null;
    /** Null when there is no one to move, or this role may not. */
    move: MoveCustomers | null;
}>();

// Computed, not read once: after "create", Inertia reuses this page for the
// edit screen with new props, and a stale value would create a duplicate.
const pkg = computed(() => props.package);
const title = computed(() =>
    pkg.value ? `Edit package: ${pkg.value.name}` : 'New package',
);
const action = computed(() =>
    pkg.value
        ? PackageController.update.form(pkg.value.id)
        : PackageController.store.form(),
);

// Field state starts from the saved package; after a save it already matches.
const saved = props.package;
const type = ref(saved?.type ?? 'home');
const status = ref(saved?.status ?? 'active');
const download = ref<string | number>(saved?.download_mbps ?? '');
const burst = ref<string | number>(saved?.burst_mbps ?? '');
const nightBoost = ref(saved?.night_boost ?? false);
const nightStart = ref<string | number>(saved?.night_start ?? '00:00');
const nightEnd = ref<string | number>(saved?.night_end ?? '08:00');
const nightSpeed = ref(saved?.night_speed ?? '2');
const nightDays = ref(saved?.night_days ?? 'every');
const fairUse = ref<string | number>(saved?.fair_use_gb ?? '');
const afterLimit = ref(saved?.after_limit ?? 'half');
const selfUpgrade = ref(saved?.self_upgrade ?? true);
const chosenRegions = ref<string[]>(saved?.regions ?? []);

function toggleRegion(id: string, on: boolean | 'indeterminate') {
    chosenRegions.value = on
        ? [...chosenRegions.value, id]
        : chosenRegions.value.filter((r) => r !== id);
}

/** Plain-language check of the boost window, so a typo is caught before saving. */
const nightSummary = computed(() => {
    const start = String(nightStart.value);
    const end = String(nightEnd.value);

    if (!start || !end || start === end) {
        return 'Choose different start and end times.';
    }

    const days =
        nightDays.value === 'every' ? 'Every night' : 'Thu & Fri nights';
    const midnight = end < start ? ' (runs past midnight)' : '';
    const boosted = Number(download.value) * Number(nightSpeed.value);
    const speed = boosted ? `, ${boosted} Mbps download` : '';

    return `${days} from ${start} to ${end}${midnight}, at ${nightSpeed.value} × normal speed${speed}.`;
});

const rateLines = computed(() =>
    [
        { label: 'Normal', value: pkg.value?.rate_limits.normal },
        { label: 'During night boost', value: pkg.value?.rate_limits.boosted },
        {
            label: 'Over the fair-use limit',
            value: pkg.value?.rate_limits.over_fair_use,
        },
    ].filter((line) => line.value),
);
</script>

<template>
    <FormPage
        :title="title"
        description="Speeds, price and rules. Changes reach customers when they reconnect."
        :action="action"
        :can-manage="canManage"
        v-slot="{ errors, processing }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Details</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-3">
                <TextField
                    id="package-name"
                    label="Name"
                    name="name"
                    :default-value="pkg?.name"
                    required
                    maxlength="60"
                    :error="errors.name"
                />
                <SelectField
                    id="package-type"
                    v-model="type"
                    label="Type"
                    name="type"
                    :options="types"
                    :error="errors.type"
                />
                <SelectField
                    id="package-status"
                    v-model="status"
                    label="Status"
                    name="status"
                    :options="statuses"
                    :error="errors.status"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Speed</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="package-download"
                        v-model="download"
                        label="Download"
                        name="download_mbps"
                        type="number"
                        min="1"
                        required
                        suffix="Mbps"
                        :error="errors.download_mbps"
                    />
                    <TextField
                        id="package-upload"
                        label="Upload"
                        name="upload_mbps"
                        type="number"
                        min="1"
                        required
                        suffix="Mbps"
                        :default-value="pkg?.upload_mbps"
                        :error="errors.upload_mbps"
                    />
                    <TextField
                        id="package-burst"
                        v-model="burst"
                        label="Burst download to"
                        name="burst_mbps"
                        type="number"
                        min="1"
                        placeholder="Off"
                        suffix="Mbps"
                        hint="A short speed-up for page loads. Leave blank for none."
                        :error="errors.burst_mbps"
                    />
                    <TextField
                        v-show="burst !== ''"
                        id="package-burst-seconds"
                        label="Burst lasts"
                        name="burst_seconds"
                        type="number"
                        min="1"
                        max="300"
                        suffix="sec"
                        :default-value="pkg?.burst_seconds ?? 30"
                        :error="errors.burst_seconds"
                    />
                </div>

                <SwitchField
                    id="package-night-boost"
                    v-model="nightBoost"
                    name="night_boost"
                    label="Night boost"
                    description="Faster speed during quiet hours. For staff only: customers never see it."
                    :error="errors.night_boost"
                />
                <!-- v-show, not v-if: the times are kept while the boost is off. -->
                <div v-show="nightBoost" class="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="package-night-start"
                        v-model="nightStart"
                        label="Starts at"
                        name="night_start"
                        type="time"
                        :error="errors.night_start"
                    />
                    <TextField
                        id="package-night-end"
                        v-model="nightEnd"
                        label="Ends at"
                        name="night_end"
                        type="time"
                        :error="errors.night_end"
                    />
                    <SelectField
                        id="package-night-speed"
                        v-model="nightSpeed"
                        label="Speed during boost"
                        name="night_speed"
                        :options="speeds"
                        :error="errors.night_speed"
                    />
                    <SelectField
                        id="package-night-days"
                        v-model="nightDays"
                        label="Nights"
                        name="night_days"
                        :options="nights"
                        :error="errors.night_days"
                    />
                    <p
                        class="text-sm text-muted-foreground sm:col-span-2"
                        aria-live="polite"
                    >
                        {{ nightSummary }}
                    </p>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Price & rules</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-6">
                <Alert v-if="waitingPrice">
                    <Hourglass aria-hidden="true" />
                    <AlertTitle>A new price waits for approval</AlertTitle>
                    <AlertDescription>
                        {{ waitingPrice.by }} asked for {{ waitingPrice.new }}.
                        Until a second person says yes, the price stays
                        {{ waitingPrice.now }}.
                    </AlertDescription>
                </Alert>
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="package-price"
                        label="Price per month"
                        name="price"
                        inputmode="decimal"
                        required
                        :prefix="currencySymbol"
                        :default-value="pkg?.price"
                        :error="errors.price"
                    />
                    <TextField
                        id="package-reseller-price"
                        label="Reseller price"
                        name="reseller_price"
                        inputmode="decimal"
                        :prefix="currencySymbol"
                        :default-value="pkg?.reseller_price ?? ''"
                        hint="What resellers pay you. Leave blank if not sold by resellers."
                        :error="errors.reseller_price"
                    />
                    <TextField
                        id="package-fair-use"
                        v-model="fairUse"
                        label="Fair-use limit"
                        name="fair_use_gb"
                        type="number"
                        min="1"
                        placeholder="Unlimited"
                        suffix="GB"
                        hint="Data per month. Leave blank for unlimited."
                        :error="errors.fair_use_gb"
                    />
                    <SelectField
                        v-show="fairUse !== ''"
                        id="package-after-limit"
                        v-model="afterLimit"
                        label="After the limit"
                        name="after_limit"
                        :options="afterLimits"
                        :error="errors.after_limit"
                    />
                </div>

                <SwitchField
                    id="package-self-upgrade"
                    v-model="selfUpgrade"
                    name="self_upgrade"
                    label="Customers can switch to this package themselves"
                    description="Only upgrades: moving to a cheaper package is done by staff."
                    :error="errors.self_upgrade"
                />

                <fieldset class="grid gap-3">
                    <legend class="mb-1 text-sm font-medium">Offered in</legend>
                    <p class="text-sm text-muted-foreground">
                        Tick none to offer it in every region.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-4">
                        <div
                            v-for="region in regions"
                            :key="region.value"
                            class="flex items-center gap-2"
                        >
                            <Checkbox
                                :id="`package-region-${region.value}`"
                                :model-value="
                                    chosenRegions.includes(region.value)
                                "
                                @update:model-value="
                                    toggleRegion(region.value, $event)
                                "
                            />
                            <Label
                                :for="`package-region-${region.value}`"
                                class="font-normal"
                                >{{ region.label }}</Label
                            >
                        </div>
                    </div>
                    <input
                        v-for="id in chosenRegions"
                        :key="id"
                        type="hidden"
                        name="regions[]"
                        :value="id"
                    />
                    <InputError :message="errors.regions" />
                </fieldset>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>What the routers get</CardTitle>
                <CardDescription>
                    The Mikrotik-Rate-Limit value RADIUS sends. Upload comes
                    first: that is how MikroTik reads it.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <dl v-if="rateLines.length" class="grid gap-3">
                    <div
                        v-for="line in rateLines"
                        :key="line.label"
                        class="grid gap-1"
                    >
                        <dt class="text-sm font-medium">{{ line.label }}</dt>
                        <dd>
                            <code
                                class="block rounded-md bg-muted px-3 py-2 text-sm break-all"
                                >{{ line.value }}</code
                            >
                        </dd>
                    </div>
                </dl>
                <p v-else class="text-sm text-muted-foreground">
                    Shown here after you save.
                </p>
            </CardContent>
            <SaveFooter
                v-if="canManage"
                :processing="processing"
                :label="pkg ? undefined : 'Create package'"
            />
        </Card>

        <MoveCustomersCard
            v-if="pkg && move"
            :package-id="pkg.id"
            :move="move"
        />
    </FormPage>
</template>
