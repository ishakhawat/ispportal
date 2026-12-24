<script setup lang="ts">
import { computed, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import BillDocument from '@/components/BillDocument.vue';
import ChoiceCards from '@/components/ChoiceCards.vue';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Card, CardContent } from '@/components/ui/card';
import type { BillDocument as Bill } from '@/types';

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
    /** A bill for PRICE, without VAT. */
    example: Bill;
    canManage: boolean;
}>();

/** In paisa, as SettingsController makes the example. */
const PRICE = 100000;

const vatEnabled = ref(props.settings.vat_enabled);
const rate = ref(props.settings.vat_rate);
const inclusive = ref(props.settings.prices_include_vat ? '1' : '0');
const registration = ref(props.settings.vat_registration_no ?? '');
const prefix = ref(props.settings.invoice_prefix);
const footer = ref(props.settings.invoice_footer ?? '');

const money = (minor: number) =>
    props.currencySymbol +
    (minor / 100).toLocaleString('en', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

// The same rounding as BillingCalendar::vat(); a rate that would be refused counts as none.
const basisPoints = computed(() => {
    const typed = rate.value.trim();
    const points = /^\d+(\.\d{1,2})?$/.test(typed)
        ? Math.round(Number(typed) * 100)
        : 0;

    return points <= 10000 ? points : 0;
});
const vatInside = computed(() =>
    Math.round((PRICE * basisPoints.value) / (10000 + basisPoints.value)),
);
const vatOnTop = computed(() =>
    Math.round((PRICE * basisPoints.value) / 10000),
);

const choices = computed(() => [
    {
        value: '1',
        label: 'Already in the package price',
        hint: `For a ${money(PRICE)} package the customer pays ${money(PRICE)}. ${money(vatInside.value)} of it is VAT.`,
    },
    {
        value: '0',
        label: 'Added on top',
        hint: `For a ${money(PRICE)} package the customer pays ${money(PRICE + vatOnTop.value)}. ${money(vatOnTop.value)} of it is VAT.`,
    },
]);

const bill = computed<Bill>(() => {
    const included = inclusive.value === '1';
    const vat = !vatEnabled.value
        ? 0
        : included
          ? vatInside.value
          : vatOnTop.value;

    return {
        ...props.example,
        // Only the prefix is a setting; the rest is how bills are numbered.
        number:
            (prefix.value.trim() || 'INV').toUpperCase() +
            props.example.number?.slice(props.settings.invoice_prefix.length),
        vat: vat ? money(vat) : null,
        vat_included: included,
        total: money(included ? PRICE : PRICE + vat),
        company: {
            ...props.example.company,
            vat_number: vat ? registration.value.trim() : null,
            footer: footer.value.trim(),
        },
    };
});
</script>

<template>
    <FormPage
        title="Tax & invoices"
        description="VAT and what appears on every bill."
        :action="SettingsController.update.form('tax')"
        :can-manage="canManage"
    >
        <template #default="{ errors, processing }">
            <Card>
                <CardContent class="grid gap-6">
                    <h2 class="font-display font-semibold">VAT</h2>
                    <SwitchField
                        id="tax-enabled"
                        v-model="vatEnabled"
                        name="vat_enabled"
                        label="Charge VAT"
                        description="Shown on its own line on every new bill."
                        :error="errors.vat_enabled"
                    />
                    <!-- v-show, not v-if: hidden fields still keep their saved values. An error is never hidden. -->
                    <div
                        v-show="
                            vatEnabled ||
                            errors.vat_rate ||
                            errors.vat_registration_no
                        "
                        class="grid gap-6"
                    >
                        <div class="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="tax-rate"
                                v-model="rate"
                                label="VAT rate"
                                name="vat_rate"
                                inputmode="decimal"
                                suffix="%"
                                :error="errors.vat_rate"
                            />
                            <TextField
                                id="tax-registration"
                                v-model="registration"
                                label="VAT registration (BIN)"
                                name="vat_registration_no"
                                maxlength="30"
                                placeholder="Optional"
                                :error="errors.vat_registration_no"
                            />
                        </div>
                        <fieldset class="min-w-0">
                            <legend class="mb-2 text-sm font-medium">
                                How VAT is charged
                            </legend>
                            <ChoiceCards
                                v-model="inclusive"
                                name="prices_include_vat"
                                :options="choices"
                                :error="errors.prices_include_vat"
                            />
                        </fieldset>
                    </div>

                    <div class="grid gap-4 border-t pt-6">
                        <h2 class="font-display font-semibold">Invoices</h2>
                        <TextField
                            id="tax-prefix"
                            v-model="prefix"
                            label="Start of the bill number"
                            name="invoice_prefix"
                            maxlength="10"
                            autocapitalize="characters"
                            class="uppercase"
                            hint="The rest is the year, the month and the bill's own number."
                            :error="errors.invoice_prefix"
                        />
                        <TextField
                            id="tax-footer"
                            v-model="footer"
                            label="Note at the bottom"
                            name="invoice_footer"
                            multiline
                            rows="3"
                            maxlength="500"
                            :hint="`Payment steps or a thank-you note. ${footer.length} of 500 characters.`"
                            :error="errors.invoice_footer"
                        />
                    </div>
                </CardContent>
                <SaveFooter v-if="canManage" :processing="processing" />
            </Card>
        </template>

        <template #aside>
            <section class="grid min-w-0 gap-3" aria-labelledby="tax-example">
                <div>
                    <h2 id="tax-example" class="font-display font-semibold">
                        Example bill
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Changes as you edit. Amounts on old bills stay the same.
                    </p>
                </div>
                <BillDocument :bill="bill" />
            </section>
        </template>
    </FormPage>
</template>
