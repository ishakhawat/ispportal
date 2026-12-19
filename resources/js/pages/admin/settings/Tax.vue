<script setup lang="ts">
import { ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import SettingsForm from '@/components/SettingsForm.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

const props = defineProps<{
    settings: {
        vat_enabled: boolean;
        vat_rate: string;
        prices_include_vat: boolean;
        vat_registration_no: string | null;
        invoice_prefix: string;
        invoice_footer: string | null;
    };
    currencySymbol: string;
    canManage: boolean;
}>();

const vatEnabled = ref(props.settings.vat_enabled);
const inclusive = ref(props.settings.prices_include_vat);
const prefix = ref(props.settings.invoice_prefix);
</script>

<template>
    <SettingsForm
        title="Tax & invoices"
        description="VAT and what appears on every invoice."
        :action="SettingsController.update.form('tax')"
        :can-manage="canManage"
        v-slot="{ errors }"
    >
        <Card>
            <CardHeader>
                <CardTitle>VAT</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-6">
                <SwitchField
                    id="tax-enabled"
                    v-model="vatEnabled"
                    name="vat_enabled"
                    label="Charge VAT"
                    description="Shown as its own line on invoices."
                    :error="errors.vat_enabled"
                />
                <!-- v-show, not v-if: hidden fields still keep their saved values. -->
                <div v-show="vatEnabled" class="grid gap-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="tax-rate"
                            label="VAT rate"
                            name="vat_rate"
                            inputmode="decimal"
                            suffix="%"
                            :default-value="settings.vat_rate"
                            :error="errors.vat_rate"
                        />
                        <TextField
                            id="tax-registration"
                            label="VAT registration (BIN)"
                            name="vat_registration_no"
                            :default-value="settings.vat_registration_no ?? ''"
                            maxlength="30"
                            :error="errors.vat_registration_no"
                        />
                    </div>
                    <SwitchField
                        id="tax-inclusive"
                        v-model="inclusive"
                        name="prices_include_vat"
                        label="Package prices include VAT"
                        :description="
                            inclusive
                                ? `A ${currencySymbol}1,000 package is billed ${currencySymbol}1,000, with the VAT inside it.`
                                : `VAT is added on top of the package price.`
                        "
                        :error="errors.prices_include_vat"
                    />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Invoices</CardTitle>
                <CardDescription>
                    Numbers run in order and are never reused.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4">
                <TextField
                    id="tax-prefix"
                    v-model="prefix"
                    label="Invoice number prefix"
                    name="invoice_prefix"
                    maxlength="10"
                    autocapitalize="characters"
                    class="uppercase"
                    :hint="`Invoices will be numbered ${(prefix || 'INV').toUpperCase()}-${new Date().getFullYear()}-00001.`"
                    :error="errors.invoice_prefix"
                />
                <TextField
                    id="tax-footer"
                    label="Invoice footer"
                    name="invoice_footer"
                    multiline
                    rows="3"
                    maxlength="500"
                    :default-value="settings.invoice_footer ?? ''"
                    hint="Payment instructions or a thank-you note."
                    :error="errors.invoice_footer"
                />
            </CardContent>
        </Card>
    </SettingsForm>
</template>
