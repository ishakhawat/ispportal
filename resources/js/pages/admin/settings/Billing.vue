<script setup lang="ts">
import { ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import BillTimeline from '@/components/BillTimeline.vue';
import ChoiceCards from '@/components/ChoiceCards.vue';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import StepperField from '@/components/StepperField.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Card, CardContent } from '@/components/ui/card';
import type { Option } from '@/types';

const props = defineProps<{
    settings: {
        cycle: string;
        billing_day: number | null;
        grace_days: number;
        reminder_days: number;
        late_fee: string;
        reconnection_fee: string;
        prorate_upgrades: boolean;
    };
    cycles: Option[];
    currencySymbol: string;
    billDaysBefore: number;
    canManage: boolean;
}>();

const cycle = ref(props.settings.cycle);
const billingDay = ref<number | undefined>(props.settings.billing_day ?? 1);
const reminderDays = ref<number | undefined>(props.settings.reminder_days);
const graceDays = ref<number | undefined>(props.settings.grace_days);
const lateFee = ref(props.settings.late_fee);
const reconnectionFee = ref(props.settings.reconnection_fee);
const prorate = ref(props.settings.prorate_upgrades);

const examples: Record<string, string> = {
    fixed_day: 'You choose the day. The first bill covers only the days left.',
    anniversary: 'Connected on the 12th, pays on the 12th.',
};
const choices = props.cycles.map((option) => ({
    ...option,
    hint: examples[option.value],
}));
</script>

<template>
    <FormPage
        title="Billing rules"
        description="When bills are made, how long customers have to pay, and what happens after."
        :action="SettingsController.update.form('billing')"
        :can-manage="canManage"
    >
        <template #default="{ errors, processing }">
            <Card>
                <CardContent class="grid gap-6">
                    <fieldset class="grid min-w-0 gap-3">
                        <legend class="mb-3 font-display font-semibold">
                            Billing date
                        </legend>
                        <ChoiceCards
                            v-model="cycle"
                            name="cycle"
                            :options="choices"
                            :error="errors.cycle"
                        />
                        <StepperField
                            v-show="cycle === 'fixed_day'"
                            id="billing-day"
                            v-model="billingDay"
                            label="Day of the month"
                            name="billing_day"
                            :min="1"
                            :max="28"
                            hint="1 to 28, so every month has it."
                            :error="errors.billing_day"
                            class="sm:w-1/2 sm:pr-1.5"
                        />
                    </fieldset>

                    <fieldset
                        class="grid min-w-0 gap-4 border-t pt-6 sm:grid-cols-2"
                    >
                        <legend class="sr-only">Late payment</legend>
                        <h2
                            class="font-display font-semibold sm:col-span-2"
                            aria-hidden="true"
                        >
                            Late payment
                        </h2>
                        <StepperField
                            id="billing-reminder"
                            v-model="reminderDays"
                            label="Remind before due date"
                            name="reminder_days"
                            unit="day"
                            :min="0"
                            :max="billDaysBefore - 1"
                            hint="0 turns the reminder off."
                            :error="errors.reminder_days"
                        />
                        <StepperField
                            id="billing-grace"
                            v-model="graceDays"
                            label="Grace after due date"
                            name="grace_days"
                            unit="day"
                            :min="0"
                            :max="30"
                            hint="Then the internet is suspended."
                            :error="errors.grace_days"
                        />
                        <TextField
                            id="billing-late-fee"
                            v-model="lateFee"
                            label="Late fee"
                            name="late_fee"
                            inputmode="decimal"
                            :prefix="currencySymbol"
                            hint="Added to the next bill. 0 for none."
                            :error="errors.late_fee"
                        />
                        <TextField
                            id="billing-reconnection-fee"
                            v-model="reconnectionFee"
                            label="Reconnection fee"
                            name="reconnection_fee"
                            inputmode="decimal"
                            :prefix="currencySymbol"
                            hint="When a suspended line is back. 0 for none."
                            :error="errors.reconnection_fee"
                        />
                    </fieldset>

                    <div class="grid gap-4 border-t pt-6">
                        <h2 class="font-display font-semibold">
                            Package changes
                        </h2>
                        <SwitchField
                            id="billing-prorate"
                            v-model="prorate"
                            name="prorate_upgrades"
                            label="Charge upgrades for the days left"
                            description="When a customer upgrades mid-month they pay only the difference for the remaining days. Otherwise the new price starts next bill."
                            :error="errors.prorate_upgrades"
                        />
                    </div>
                </CardContent>
                <SaveFooter v-if="canManage" :processing="processing" />
            </Card>
        </template>

        <template #aside>
            <BillTimeline
                :due-day="cycle === 'fixed_day' ? (billingDay ?? 1) : 12"
                :reminder-days="reminderDays ?? 0"
                :grace-days="graceDays ?? 0"
                :late-fee="lateFee"
                :reconnection-fee="reconnectionFee"
                :currency-symbol="currencySymbol"
                :bill-days-before="billDaysBefore"
            />
        </template>
    </FormPage>
</template>
