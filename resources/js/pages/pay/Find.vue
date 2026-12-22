<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import QuickPayController from '@/actions/App/Http/Controllers/Pay/QuickPayController';
import TextField from '@/components/TextField.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes/portal';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: 'Quick pay',
        description:
            'Pay your internet bill without signing in. Your customer ID is on every bill and SMS from us.',
    },
});

const page = usePage();
const status = computed(
    () => (page.flash as { pay_status?: string }).pay_status,
);
</script>

<template>
    <Head :title="t('Quick pay')" />

    <Alert v-if="status">
        <AlertDescription>{{ status }}</AlertDescription>
    </Alert>

    <Form
        v-bind="QuickPayController.lookup.form()"
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <TextField
            id="pay-code"
            :label="t('Customer ID')"
            name="code"
            placeholder="MRP-10234"
            autocomplete="off"
            autocapitalize="characters"
            required
            maxlength="30"
            :error="errors.code"
        />
        <TextField
            id="pay-phone"
            :label="t('Mobile number on your account')"
            name="phone"
            type="tel"
            inputmode="tel"
            placeholder="01711000000"
            autocomplete="tel"
            required
            maxlength="20"
            :error="errors.phone"
        />
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('Find my bill') }}
        </Button>
    </Form>

    <p class="text-center text-sm text-muted-foreground">
        {{ t('Want to see all your bills?') }}
        <TextLink :href="login()">{{ t('Sign in to My account') }}</TextLink>
    </p>
</template>
