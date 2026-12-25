<script setup lang="ts">
import {
    ChevronDown,
    CircleArrowUp,
    EyeOff,
    Gauge,
    Hourglass,
    MapPin,
    Moon,
    Upload,
    Zap,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, reactive } from 'vue';
import PackageController from '@/actions/App/Http/Controllers/Admin/PackageController';
import ExtraRow from '@/components/ExtraRow.vue';
import FigureField from '@/components/FigureField.vue';
import FormPage from '@/components/FormPage.vue';
import InputError from '@/components/InputError.vue';
import MoveCustomersCard from '@/components/MoveCustomersCard.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import TimeField from '@/components/TimeField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney } from '@/lib/format';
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

/** The form as the server has it now; blanks and usual choices for a new package. */
function saved() {
    const p = props.package;
    const amount = (value?: string | null) => value?.replace(/\.00$/, '') ?? '';

    return {
        type: p?.type ?? 'home',
        status: p?.status ?? 'active',
        download: (p?.download_mbps ?? '') as string | number,
        upload: (p?.upload_mbps ?? '') as string | number,
        price: amount(p?.price) as string | number,
        resellerPrice: amount(p?.reseller_price) as string | number,
        burst: Boolean(p?.burst_mbps),
        burstMbps: (p?.burst_mbps ?? '') as string | number,
        burstSeconds: (p?.burst_seconds ?? 30) as string | number,
        nightBoost: p?.night_boost ?? false,
        nightStart: p?.night_start ?? '00:00',
        nightEnd: p?.night_end ?? '08:00',
        nightSpeed: p?.night_speed ?? '2',
        nightDays: p?.night_days ?? 'every',
        limit: Boolean(p?.fair_use_gb),
        limitGb: (p?.fair_use_gb ?? '') as string | number,
        afterLimit: p?.after_limit ?? 'half',
        selfUpgrade: p?.self_upgrade ?? true,
        regions: [...(p?.regions ?? [])],
    };
}

const form = reactive(saved());

function toggleRegion(id: string, on: boolean) {
    form.regions = on
        ? [...form.regions, id]
        : form.regions.filter((region) => region !== id);
}

const labelOf = (options: Option[], value: string) =>
    options.find((option) => option.value === value)?.label ?? '';

const regionNames = computed(() =>
    form.regions.length
        ? props.regions
              .filter((region) => form.regions.includes(region.value))
              .map((region) => region.label)
              .join(', ')
        : 'All regions',
);

/** "22:00" as "10 PM", "22:30" as "10:30 PM", never broken over two lines. */
function clock(time: string): string {
    const [hour, minute] = time.split(':');

    return `${Number(hour) % 12 || 12}${minute === '00' ? '' : `:${minute}`}\u00a0${Number(hour) < 12 ? 'AM' : 'PM'}`;
}

/** Something the server would refuse, said before saving. */
const problem = computed(() => {
    if (Number(form.resellerPrice) > Number(form.price)) {
        return 'The reseller price cannot be above the customer price.';
    }

    if (
        form.burst &&
        Number(form.burstMbps || Infinity) <= Number(form.download)
    ) {
        return 'Burst must be faster than the download speed.';
    }

    if (
        form.nightBoost &&
        (!form.nightStart ||
            !form.nightEnd ||
            form.nightStart === form.nightEnd)
    ) {
        return 'Night boost needs a different start and end time.';
    }

    return null;
});

const monthlyPrice = computed(() =>
    form.price === '' || Number.isNaN(Number(form.price))
        ? '–'
        : formatMoney(
              Math.round(Number(form.price) * 100),
              props.currencySymbol,
          ),
);

/** The package in short lines as it is typed, so a mistake is seen before saving. */
const facts = computed(() => {
    const lines: { icon: LucideIcon; text: string }[] = [];

    if (form.upload && Number(form.upload) !== Number(form.download)) {
        lines.push({ icon: Upload, text: `Upload ${form.upload} Mbps` });
    }

    if (form.burst && form.burstMbps) {
        lines.push({
            icon: Zap,
            text: `Burst ${form.burstMbps} Mbps for ${form.burstSeconds} s`,
        });
    }

    if (form.nightBoost && form.nightStart && form.nightEnd) {
        const speed = form.download
            ? `${Number(form.download) * Number(form.nightSpeed)} Mbps`
            : `${form.nightSpeed} × speed`;
        const days =
            form.nightDays === 'every'
                ? ''
                : `, ${labelOf(props.nights, form.nightDays)}`;
        lines.push({
            icon: Moon,
            text: `${speed} at night, ${clock(form.nightStart)} to ${clock(form.nightEnd)}${days}`,
        });
    }

    lines.push(
        {
            icon: Gauge,
            text:
                form.limit && form.limitGb
                    ? `${form.limitGb} GB, then ${labelOf(props.afterLimits, form.afterLimit).toLowerCase()}`
                    : 'Unlimited data',
        },
        { icon: MapPin, text: regionNames.value },
    );

    if (form.status !== 'active') {
        lines.push({
            icon: EyeOff,
            text:
                form.status === 'hidden'
                    ? 'Hidden, only staff can give it'
                    : 'Archived, nobody new can get it',
        });
    }

    return lines;
});

const rateLines = computed(() =>
    [
        { label: 'Normal', value: pkg.value?.rate_limits.normal },
        { label: 'During night boost', value: pkg.value?.rate_limits.boosted },
        {
            label: 'Over the data limit',
            value: pkg.value?.rate_limits.over_fair_use,
        },
    ].filter((line) => line.value),
);
</script>

<template>
    <FormPage
        :title="title"
        description="A new speed reaches customers who are online within a few minutes."
        :action="action"
        :can-manage="canManage"
        wide
        @success="Object.assign(form, saved())"
        v-slot="{ errors, processing }"
    >
        <div class="@container">
            <div
                class="grid items-start gap-6 @min-[52rem]:grid-cols-[minmax(0,1fr)_18rem]"
            >
                <Card>
                    <CardContent class="@container grid gap-6">
                        <div class="grid gap-4 @lg:grid-cols-2">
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
                                v-model="form.type"
                                label="Type"
                                name="type"
                                :options="types"
                                :error="errors.type"
                            />
                            <div class="@lg:col-span-2">
                                <SegmentedChoice
                                    v-model="form.status"
                                    name="status"
                                    label="Status"
                                    :options="statuses"
                                    strong="active"
                                />
                                <InputError :message="errors.status" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 @xl:grid-cols-4">
                            <FigureField
                                id="package-download"
                                v-model="form.download"
                                label="Download"
                                name="download_mbps"
                                type="number"
                                min="1"
                                required
                                suffix="Mbps"
                                :error="errors.download_mbps"
                            />
                            <FigureField
                                id="package-upload"
                                v-model="form.upload"
                                label="Upload"
                                name="upload_mbps"
                                type="number"
                                min="1"
                                required
                                suffix="Mbps"
                                :error="errors.upload_mbps"
                            />
                            <FigureField
                                id="package-price"
                                v-model="form.price"
                                label="Price a month"
                                name="price"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                                :prefix="currencySymbol"
                                :error="errors.price"
                            />
                            <FigureField
                                id="package-reseller-price"
                                v-model="form.resellerPrice"
                                label="Reseller pays"
                                name="reseller_price"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="—"
                                :prefix="currencySymbol"
                                :error="errors.reseller_price"
                            />
                        </div>

                        <Alert v-if="waitingPrice">
                            <Hourglass aria-hidden="true" />
                            <AlertTitle
                                >A new price waits for approval</AlertTitle
                            >
                            <AlertDescription>
                                {{ waitingPrice.by }} asked for
                                {{ waitingPrice.new }}. Until a second person
                                says yes, the price stays
                                {{ waitingPrice.now }}.
                            </AlertDescription>
                        </Alert>

                        <section
                            class="grid gap-3 border-t pt-6"
                            aria-labelledby="package-extras"
                        >
                            <h2
                                id="package-extras"
                                class="font-display font-semibold"
                            >
                                Extras
                            </h2>
                            <div class="divide-y rounded-lg border">
                                <ExtraRow
                                    id="package-burst"
                                    v-model="form.burst"
                                    :icon="Zap"
                                    label="Burst"
                                    description="Short speed-up for opening pages."
                                >
                                    <TextField
                                        id="package-burst-mbps"
                                        v-model="form.burstMbps"
                                        label="Up to, Mbps"
                                        name="burst_mbps"
                                        type="number"
                                        min="1"
                                        required
                                        :error="errors.burst_mbps"
                                    />
                                    <TextField
                                        id="package-burst-seconds"
                                        v-model="form.burstSeconds"
                                        label="For, seconds"
                                        name="burst_seconds"
                                        type="number"
                                        min="1"
                                        max="300"
                                        required
                                        :error="errors.burst_seconds"
                                    />
                                </ExtraRow>

                                <ExtraRow
                                    id="package-night-boost"
                                    v-model="form.nightBoost"
                                    name="night_boost"
                                    :icon="Moon"
                                    label="Night boost"
                                    description="Faster in quiet hours. Only staff see this."
                                    :error="errors.night_boost"
                                >
                                    <TimeField
                                        id="package-night-start"
                                        v-model="form.nightStart"
                                        label="From"
                                        name="night_start"
                                        :error="errors.night_start"
                                    />
                                    <TimeField
                                        id="package-night-end"
                                        v-model="form.nightEnd"
                                        label="Until"
                                        name="night_end"
                                        :error="errors.night_end"
                                    />
                                    <SelectField
                                        id="package-night-speed"
                                        v-model="form.nightSpeed"
                                        label="Speed"
                                        name="night_speed"
                                        :options="speeds"
                                        :error="errors.night_speed"
                                    />
                                    <SelectField
                                        id="package-night-days"
                                        v-model="form.nightDays"
                                        label="Nights"
                                        name="night_days"
                                        :options="nights"
                                        :error="errors.night_days"
                                    />
                                </ExtraRow>

                                <ExtraRow
                                    id="package-limit"
                                    v-model="form.limit"
                                    :icon="Gauge"
                                    label="Data limit"
                                    description="Off means unlimited data."
                                >
                                    <TextField
                                        id="package-fair-use"
                                        v-model="form.limitGb"
                                        label="GB a month"
                                        name="fair_use_gb"
                                        type="number"
                                        min="1"
                                        required
                                        :error="errors.fair_use_gb"
                                    />
                                    <SelectField
                                        id="package-after-limit"
                                        class="@xl:col-span-2"
                                        v-model="form.afterLimit"
                                        label="After that"
                                        name="after_limit"
                                        :options="afterLimits"
                                        :error="errors.after_limit"
                                    />
                                </ExtraRow>

                                <ExtraRow
                                    id="package-self-upgrade"
                                    v-model="form.selfUpgrade"
                                    name="self_upgrade"
                                    :icon="CircleArrowUp"
                                    label="Self upgrade"
                                    description="Customers can move up to it themselves. Moving down is done by staff."
                                    :error="errors.self_upgrade"
                                />
                            </div>
                        </section>

                        <div
                            class="grid gap-3 border-t pt-6 @lg:grid-cols-2 @lg:items-center"
                        >
                            <div>
                                <h2
                                    id="package-regions"
                                    class="font-display font-semibold"
                                >
                                    Regions
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    Where new customers can get it.
                                </p>
                            </div>
                            <div class="min-w-0">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            id="package-regions-button"
                                            type="button"
                                            variant="outline"
                                            class="h-auto min-h-9 w-full justify-between bg-transparent text-left font-normal whitespace-normal max-sm:min-h-11 dark:bg-input/30"
                                            aria-labelledby="package-regions package-regions-button"
                                        >
                                            <span
                                                class="min-w-0 wrap-anywhere"
                                                >{{ regionNames }}</span
                                            >
                                            <ChevronDown aria-hidden="true" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <!-- @select.prevent keeps the menu open, to tick more than one. -->
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-(--reka-dropdown-menu-trigger-width)"
                                    >
                                        <DropdownMenuCheckboxItem
                                            :model-value="!form.regions.length"
                                            class="max-sm:min-h-11"
                                            @update:model-value="
                                                form.regions = []
                                            "
                                            @select.prevent
                                            >All
                                            regions</DropdownMenuCheckboxItem
                                        >
                                        <DropdownMenuSeparator />
                                        <DropdownMenuCheckboxItem
                                            v-for="region in regions"
                                            :key="region.value"
                                            :model-value="
                                                form.regions.includes(
                                                    region.value,
                                                )
                                            "
                                            class="max-sm:min-h-11"
                                            @update:model-value="
                                                toggleRegion(
                                                    region.value,
                                                    $event === true,
                                                )
                                            "
                                            @select.prevent
                                            >{{
                                                region.label
                                            }}</DropdownMenuCheckboxItem
                                        >
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <input
                                    v-for="id in form.regions"
                                    :key="id"
                                    type="hidden"
                                    name="regions[]"
                                    :value="id"
                                />
                                <InputError :message="errors.regions" />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Stays in view beside the long form. -->
                <div
                    class="grid min-w-0 gap-6 @min-[52rem]:sticky @min-[52rem]:top-20"
                >
                    <Card>
                        <CardHeader>
                            <CardTitle>Summary</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-5">
                            <div class="flex items-center gap-4">
                                <p
                                    class="min-w-19 rounded-lg bg-primary/10 px-3 py-2 text-center leading-tight text-primary"
                                >
                                    <span
                                        class="block font-display text-2xl font-semibold tabular-nums"
                                        >{{ form.download || '–' }}</span
                                    >
                                    <span class="text-xs">Mbps</span>
                                </p>
                                <p class="min-w-0 leading-tight">
                                    <span
                                        class="block font-display text-2xl font-semibold wrap-anywhere tabular-nums"
                                        >{{ monthlyPrice }}</span
                                    >
                                    <span class="text-sm text-muted-foreground"
                                        >a month</span
                                    >
                                </p>
                            </div>
                            <ul class="grid gap-2.5 text-sm">
                                <li
                                    v-for="fact in facts"
                                    :key="fact.text"
                                    class="flex gap-2.5"
                                >
                                    <component
                                        :is="fact.icon"
                                        class="mt-0.5 size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <span class="min-w-0 wrap-anywhere">{{
                                        fact.text
                                    }}</span>
                                </li>
                            </ul>
                            <details
                                v-if="rateLines.length"
                                class="group text-sm"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-md text-muted-foreground outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-details-marker]:hidden"
                                >
                                    What the routers get
                                    <ChevronDown
                                        class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <p class="mt-2 text-muted-foreground">
                                    The saved Mikrotik-Rate-Limit value RADIUS
                                    sends. Upload comes first: that is how
                                    MikroTik reads it.
                                </p>
                                <dl class="mt-4 grid gap-3">
                                    <div
                                        v-for="line in rateLines"
                                        :key="line.label"
                                        class="grid gap-1"
                                    >
                                        <dt class="font-medium">
                                            {{ line.label }}
                                        </dt>
                                        <dd>
                                            <code
                                                class="block rounded-md bg-muted px-3 py-2 break-all"
                                                >{{ line.value }}</code
                                            >
                                        </dd>
                                    </div>
                                </dl>
                            </details>
                            <div v-if="canManage">
                                <div aria-live="polite">
                                    <p
                                        v-if="problem"
                                        class="mb-3 text-sm text-destructive-foreground"
                                    >
                                        {{ problem }}
                                    </p>
                                </div>
                                <Button
                                    type="submit"
                                    class="w-full max-sm:h-11"
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    {{
                                        pkg ? 'Save changes' : 'Create package'
                                    }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                    <MoveCustomersCard
                        v-if="pkg && move"
                        :package-id="pkg.id"
                        :move="move"
                    />
                </div>
            </div>
        </div>
    </FormPage>
</template>
