<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import InputError from '@/components/InputError.vue';
import SettingsForm from '@/components/SettingsForm.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';

const props = defineProps<{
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

const fileInput = ref<HTMLInputElement>();
const chosen = ref<string | null>(null);
const removed = ref(false);
const preview = computed(() =>
    removed.value ? null : (chosen.value ?? props.settings.logo_url),
);

function forget() {
    if (chosen.value) {
        URL.revokeObjectURL(chosen.value);
    }

    chosen.value = null;
}

function choose(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    forget();
    chosen.value = file ? URL.createObjectURL(file) : null;
    removed.value = false;
}

function remove() {
    if (fileInput.value) {
        fileInput.value.value = '';
    }

    forget();
    removed.value = true;
}

function saved() {
    forget();
    removed.value = false;
}

onBeforeUnmount(forget);
</script>

<template>
    <SettingsForm
        title="Company"
        description="Shown on invoices, receipts, the customer portal and SMS."
        :action="SettingsController.update.form('company')"
        :can-manage="canManage"
        :reset-on-success="['logo']"
        @success="saved"
        v-slot="{ errors }"
    >
        <Card>
            <CardHeader>
                <CardTitle>Logo</CardTitle>
                <CardDescription>
                    PNG, JPEG or WebP, up to 2 MB. A square image works best.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-wrap items-center gap-4">
                <div
                    class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-white"
                >
                    <img
                        v-if="preview"
                        :src="preview"
                        alt="Company logo preview"
                        class="size-full object-contain p-1"
                    />
                    <span v-else class="text-xs text-neutral-600">No logo</span>
                </div>
                <div class="grid min-w-0 gap-2">
                    <Label for="company-logo">Choose a file</Label>
                    <input
                        id="company-logo"
                        ref="fileInput"
                        type="file"
                        name="logo"
                        accept="image/png,image/jpeg,image/webp"
                        class="max-w-full text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-background file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-foreground"
                        @change="choose"
                    />
                    <Button
                        v-if="preview"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="w-fit"
                        @click="remove"
                    >
                        Remove logo
                    </Button>
                    <input
                        type="hidden"
                        name="remove_logo"
                        :value="removed ? 1 : 0"
                    />
                    <InputError :message="errors.logo" />
                </div>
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
    </SettingsForm>
</template>
