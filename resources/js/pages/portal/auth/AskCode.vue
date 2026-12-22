<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import LoginController from '@/actions/App/Http/Controllers/Portal/LoginController';
import LoginField from '@/components/LoginField.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes/portal';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: 'Sign in with a code',
        description:
            'Type the mobile number or email on your internet account. We send a code there.',
    },
});
</script>

<template>
    <Head :title="t('Sign in')" />

    <Form
        v-bind="LoginController.send.form()"
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <LoginField :error="errors.login" />
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('Send me a code') }}
        </Button>
    </Form>

    <p class="text-center text-sm text-muted-foreground">
        {{ t('Have a password?') }}
        <TextLink :href="login()">{{ t('Sign in with a password') }}</TextLink>
    </p>
</template>
