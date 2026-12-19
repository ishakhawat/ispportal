<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { reactive } from 'vue';
import PaymentMethodController from '@/actions/App/Http/Controllers/Admin/PaymentMethodController';
import Heading from '@/components/Heading.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import type { Option } from '@/types';

type Method = {
    gateway: string;
    label: string;
    description: string;
    online: boolean;
    enabled: boolean;
    mode: string;
    callback_url: string | null;
    fields: {
        key: string;
        label: string;
        multiline: boolean;
        is_set: boolean;
    }[];
};

const props = defineProps<{
    methods: Method[];
    modes: Option[];
    canManage: boolean;
}>();

const blank = (method: Method) =>
    Object.fromEntries(method.fields.map((field) => [field.key, '']));

// Typed secrets live only here and are wiped once saved; saved values never reach the browser.
const forms = reactive(
    Object.fromEntries(
        props.methods.map((method) => [
            method.gateway,
            {
                enabled: method.enabled,
                mode: method.mode,
                credentials: blank(method),
            },
        ]),
    ),
);
</script>

<template>
    <Head title="Payment methods" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading
            :level="1"
            title="Payment methods"
            description="How customers can pay. Credentials are stored encrypted and are never shown again."
        />

        <Alert v-if="!canManage" class="mb-6 max-w-3xl">
            <Eye />
            <AlertDescription>
                You can see these settings but not change them.
            </AlertDescription>
        </Alert>

        <div class="grid max-w-3xl gap-6">
            <Card v-for="method in methods" :key="method.gateway">
                <Form
                    v-bind="PaymentMethodController.update.form(method.gateway)"
                    :options="{ preserveScroll: true }"
                    class="grid gap-6"
                    @success="forms[method.gateway].credentials = blank(method)"
                    v-slot="{ errors, processing }"
                >
                    <CardHeader>
                        <div class="flex flex-wrap items-center gap-2">
                            <CardTitle>{{ method.label }}</CardTitle>
                            <StatusBadge
                                :tone="method.enabled ? 'success' : 'neutral'"
                                :label="method.enabled ? 'On' : 'Off'"
                            />
                            <StatusBadge
                                v-if="method.online"
                                :tone="
                                    method.mode === 'live' ? 'warning' : 'info'
                                "
                                :label="
                                    method.mode === 'live' ? 'Live' : 'Sandbox'
                                "
                            />
                        </div>
                        <CardDescription>{{
                            method.description
                        }}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        <fieldset
                            :disabled="!canManage"
                            class="grid min-w-0 gap-4"
                        >
                            <SwitchField
                                :id="`${method.gateway}-enabled`"
                                v-model="forms[method.gateway].enabled"
                                name="enabled"
                                :label="`Customers can pay with ${method.label}`"
                                :error="errors.enabled"
                            />

                            <template v-if="method.online">
                                <SelectField
                                    :id="`${method.gateway}-mode`"
                                    v-model="forms[method.gateway].mode"
                                    label="Mode"
                                    name="mode"
                                    :options="modes"
                                    :error="errors.mode"
                                />
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div
                                        v-for="field in method.fields"
                                        :key="field.key"
                                        :class="{
                                            'sm:col-span-2': field.multiline,
                                        }"
                                    >
                                        <TextField
                                            :id="`${method.gateway}-${field.key}`"
                                            v-model="
                                                forms[method.gateway]
                                                    .credentials[field.key]
                                            "
                                            :label="field.label"
                                            :name="`credentials[${field.key}]`"
                                            :type="
                                                field.multiline
                                                    ? undefined
                                                    : 'password'
                                            "
                                            :multiline="field.multiline"
                                            rows="3"
                                            autocomplete="off"
                                            spellcheck="false"
                                            :placeholder="
                                                field.is_set ? '••••••••' : ''
                                            "
                                            :hint="
                                                field.is_set
                                                    ? 'Saved. Leave blank to keep it.'
                                                    : 'Not set yet.'
                                            "
                                            :error="
                                                errors[
                                                    `credentials.${field.key}`
                                                ]
                                            "
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-1 text-sm">
                                    <span class="font-medium"
                                        >Callback URL</span
                                    >
                                    <code
                                        class="rounded-md bg-muted px-2 py-1.5 text-xs break-all"
                                        >{{ method.callback_url }}</code
                                    >
                                    <span class="text-muted-foreground">
                                        Give this to {{ method.label }} when
                                        they set up your merchant account.
                                    </span>
                                </div>
                            </template>

                            <div v-if="canManage">
                                <Button type="submit" :disabled="processing">
                                    <Spinner v-if="processing" />
                                    Save {{ method.label }}
                                </Button>
                            </div>
                        </fieldset>
                    </CardContent>
                </Form>
            </Card>
        </div>
    </div>
</template>
