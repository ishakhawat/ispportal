<script setup lang="ts">
import { reactive, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import SelectField from '@/components/SelectField.vue';
import FormPage from '@/components/FormPage.vue';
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

type SmsTemplate = { enabled: boolean; template: string };

const props = defineProps<{
    settings: {
        provider: string;
        has_api_key: boolean;
        sender_id: string | null;
        events: Record<string, SmsTemplate>;
    };
    providers: Option[];
    events: (Option & { required: boolean })[];
    canManage: boolean;
}>();

const provider = ref(props.settings.provider);
const apiKey = ref('');
const messages = reactive<Record<string, SmsTemplate>>(
    // A plain copy: structuredClone cannot copy Vue's reactive props.
    Object.fromEntries(
        Object.entries(props.settings.events).map(([key, value]) => [
            key,
            { ...value },
        ]),
    ),
);

/** One SMS holds 160 plain characters, or 70 once any Bangla or symbol is used. */
function length(text: string): string {
    const unicode = [...text].some((c) => c.charCodeAt(0) > 127);
    const [single, part] = unicode ? [70, 67] : [160, 153];
    const parts = text.length <= single ? 1 : Math.ceil(text.length / part);

    return `${text.length} characters, ${parts} SMS${unicode ? ' (Unicode)' : ''}`;
}
</script>

<template>
    <FormPage
        title="SMS & notifications"
        description="The SMS gateway and the messages customers receive."
        :action="SettingsController.update.form('sms')"
        :can-manage="canManage"
        @success="apiKey = ''"
        v-slot="{ errors }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Gateway</CardTitle>
                <CardDescription>
                    In test mode messages are written to the app log instead of
                    being sent.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <div class="min-w-0 sm:col-span-2">
                    <SelectField
                        id="sms-provider"
                        v-model="provider"
                        label="Provider"
                        name="provider"
                        :options="providers"
                        :error="errors.provider"
                    />
                </div>
                <TextField
                    id="sms-api-key"
                    v-model="apiKey"
                    label="API key"
                    name="api_key"
                    type="password"
                    autocomplete="new-password"
                    :placeholder="settings.has_api_key ? '••••••••' : ''"
                    :hint="
                        settings.has_api_key
                            ? 'Saved. Leave blank to keep it.'
                            : 'Not set yet.'
                    "
                    maxlength="255"
                    :error="errors.api_key"
                />
                <TextField
                    id="sms-sender"
                    label="Sender ID"
                    name="sender_id"
                    :default-value="settings.sender_id ?? ''"
                    maxlength="20"
                    hint="Masking name or number approved by your provider."
                    :error="errors.sender_id"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Messages</CardTitle>
                <CardDescription>
                    You can use {name}, {amount}, {due_date}, {package},
                    {customer_id}, {code}, {ticket}, {limit}, {speed} and
                    {reset} where the message below already has them. Lengths
                    are before these are filled in.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-6">
                <div
                    v-for="event in events"
                    :key="event.value"
                    class="grid gap-3 border-b pb-6 last:border-0 last:pb-0"
                >
                    <template v-if="event.required">
                        <p class="text-sm font-medium">{{ event.label }}</p>
                        <p class="-mt-2 text-sm text-muted-foreground">
                            Always sent: customers need it to sign in.
                        </p>
                        <input
                            type="hidden"
                            :name="`events[${event.value}][enabled]`"
                            value="1"
                        />
                    </template>
                    <SwitchField
                        v-else
                        :id="`sms-${event.value}-enabled`"
                        v-model="messages[event.value].enabled"
                        :name="`events[${event.value}][enabled]`"
                        :label="event.label"
                        :error="errors[`events.${event.value}.enabled`]"
                    />
                    <TextField
                        :id="`sms-${event.value}-template`"
                        v-model="messages[event.value].template"
                        :label="`${event.label} message`"
                        :name="`events[${event.value}][template]`"
                        multiline
                        rows="2"
                        maxlength="480"
                        required
                        :hint="length(messages[event.value].template)"
                        :error="errors[`events.${event.value}.template`]"
                    />
                </div>
            </CardContent>
        </Card>
    </FormPage>
</template>
