<script setup lang="ts">
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import FormPage from '@/components/FormPage.vue';
import ImageField from '@/components/ImageField.vue';
import TextField from '@/components/TextField.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

defineProps<{
    settings: {
        name: string;
        legal_name: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        website: string | null;
        licence_no: string | null;
        logo_url: string | null;
    };
    canManage: boolean;
}>();
</script>

<template>
    <FormPage
        title="Company"
        description="Shown on invoices, receipts, the customer portal and SMS."
        :action="SettingsController.update.form('company')"
        :can-manage="canManage"
        :reset-on-success="['logo']"
        v-slot="{ errors }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Logo</CardTitle>
                <CardDescription id="company-logo-hint">
                    PNG, JPEG or WebP, up to 2 MB. A square image works best.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <ImageField
                    id="company-logo"
                    label="Company logo"
                    name="logo"
                    :url="settings.logo_url"
                    :max-mb="2"
                    add-label="Add logo"
                    :error="errors.logo"
                    describedby="company-logo-hint"
                    class="w-40"
                    box-class="aspect-square"
                    removable
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Details</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <TextField
                    id="company-name"
                    label="Company name"
                    name="name"
                    :default-value="settings.name"
                    required
                    maxlength="120"
                    :error="errors.name"
                />
                <TextField
                    id="company-legal-name"
                    label="Registered name"
                    name="legal_name"
                    :default-value="settings.legal_name ?? ''"
                    maxlength="160"
                    hint="As on the trade licence, if different."
                    :error="errors.legal_name"
                />
                <TextField
                    id="company-phone"
                    label="Phone"
                    name="phone"
                    type="tel"
                    autocomplete="tel"
                    :default-value="settings.phone ?? ''"
                    maxlength="20"
                    :error="errors.phone"
                />
                <TextField
                    id="company-email"
                    label="Email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    :default-value="settings.email ?? ''"
                    maxlength="255"
                    :error="errors.email"
                />
                <TextField
                    id="company-website"
                    label="Website"
                    name="website"
                    type="url"
                    placeholder="https://"
                    :default-value="settings.website ?? ''"
                    maxlength="255"
                    :error="errors.website"
                />
                <TextField
                    id="company-licence"
                    label="ISP licence number"
                    name="licence_no"
                    :default-value="settings.licence_no ?? ''"
                    maxlength="60"
                    hint="BTRC licence, printed on invoices."
                    :error="errors.licence_no"
                />
                <div class="sm:col-span-2">
                    <TextField
                        id="company-address"
                        label="Address"
                        name="address"
                        multiline
                        rows="3"
                        :default-value="settings.address ?? ''"
                        maxlength="255"
                        :error="errors.address"
                    />
                </div>
            </CardContent>
        </Card>
    </FormPage>
</template>
