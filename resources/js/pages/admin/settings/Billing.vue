<script setup lang="ts">
import { ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import SelectField from '@/components/SelectField.vue';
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
    canManage: boolean;
}>();

const cycle = ref(props.settings.cycle);
const prorate = ref(props.settings.prorate_upgrades);
</script>

<template>
    <SettingsForm
        title="Billing rules"
        description="When bills are made, how long customers have to pay, and what happens after."
        :action="SettingsController.update.form('billing')"
        :can-manage="canManage"
        v-slot="{ errors }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Billing date</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <SelectField
                    id="billing-cycle"
                    v-model="cycle"
                    label="Bill customers on"
                    name="cycle"
                    :options="cycles"
                    :error="errors.cycle"
                />
                <TextField
                    v-show="cycle === 'fixed_day'"
                    id="billing-day"
                    label="Day of the month"
                    name="billing_day"
                    type="number"
                    min="1"
                    max="28"
                    :default-value="settings.billing_day ?? 1"
                    hint="1 to 28, so every month has it."
                    :error="errors.billing_day"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Late payment</CardTitle>
                <CardDescription>
                    Customers are reminded before the due date and suspended
                    automatically after the grace period.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <TextField
                    id="billing-reminder"
                    label="Remind before due date (days)"
                    name="reminder_days"
                    type="number"
                    min="0"
                    max="10"
                    :default-value="settings.reminder_days"
                    hint="0 turns the reminder off."
                    :error="errors.reminder_days"
                />
                <TextField
                    id="billing-grace"
                    label="Grace period (days)"
                    name="grace_days"
                    type="number"
                    min="0"
                    max="30"
                    :default-value="settings.grace_days"
                    hint="Days after the due date before suspension."
                    :error="errors.grace_days"
                />
                <TextField
                    id="billing-late-fee"
                    label="Late fee"
                    name="late_fee"
                    inputmode="decimal"
                    :prefix="currencySymbol"
                    :default-value="settings.late_fee"
                    hint="Added to the next bill. 0 for none."
                    :error="errors.late_fee"
                />
                <TextField
                    id="billing-reconnection-fee"
                    label="Reconnection fee"
                    name="reconnection_fee"
                    inputmode="decimal"
                    :prefix="currencySymbol"
                    :default-value="settings.reconnection_fee"
                    hint="Charged when a suspended line is restored."
                    :error="errors.reconnection_fee"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Package changes</CardTitle>
            </CardHeader>
            <CardContent>
                <SwitchField
                    id="billing-prorate"
                    v-model="prorate"
                    name="prorate_upgrades"
                    label="Charge upgrades for the days left"
                    description="When a customer upgrades mid-month they pay only the difference for the remaining days. Otherwise the new price starts next bill."
                    :error="errors.prorate_upgrades"
                />
            </CardContent>
        </Card>
    </SettingsForm>
</template>
