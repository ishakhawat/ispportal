<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import SelectField from '@/components/SelectField.vue';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { Option } from '@/types';

const props = defineProps<{
    settings: {
        country: string;
        currency: string;
        timezone: string;
        locale: string;
    };
    countries: Option[];
    currencies: Option[];
    /** country code => its time zones */
    timezones: Record<string, string[]>;
    locales: Option[];
    canManage: boolean;
}>();

const country = ref(props.settings.country);
const currency = ref(props.settings.currency);
const timezone = ref(props.settings.timezone);
const locale = ref(props.settings.locale);

const timezoneOptions = computed<Option[]>(() =>
    (props.timezones[country.value] ?? []).map((zone) => ({
        value: zone,
        label: zone.replaceAll('_', ' '),
    })),
);

// A new country brings its own time zones; keep the choice only if it still fits.
watch(country, () => {
    if (!timezoneOptions.value.some((o) => o.value === timezone.value)) {
        timezone.value = timezoneOptions.value[0]?.value ?? '';
    }
});
</script>

<template>
    <FormPage
        title="Country & currency"
        description="Used for prices, invoice dates and phone numbers."
        :action="SettingsController.update.form('region')"
        :can-manage="canManage"
        v-slot="{ errors, processing }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Where you operate</CardTitle>
                <CardDescription>
                    Change the currency before the first invoice: existing
                    amounts are not converted.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <SelectField
                    id="region-country"
                    v-model="country"
                    label="Country"
                    name="country"
                    :options="countries"
                    :error="errors.country"
                />
                <SelectField
                    id="region-currency"
                    v-model="currency"
                    label="Currency"
                    name="currency"
                    :options="currencies"
                    :error="errors.currency"
                />
                <SelectField
                    id="region-timezone"
                    v-model="timezone"
                    label="Time zone"
                    name="timezone"
                    :options="timezoneOptions"
                    :error="errors.timezone"
                />
                <SelectField
                    id="region-locale"
                    v-model="locale"
                    label="Customer language"
                    name="locale"
                    :options="locales"
                    :error="errors.locale"
                />
            </CardContent>
            <SaveFooter v-if="canManage" :processing="processing" />
        </Card>
    </FormPage>
</template>
