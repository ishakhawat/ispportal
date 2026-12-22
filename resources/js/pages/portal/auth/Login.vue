<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CreditCard, KeyRound } from '@lucide/vue';
import { ref } from 'vue';
import LoginController from '@/actions/App/Http/Controllers/Portal/LoginController';
import InputError from '@/components/InputError.vue';
import LoginField from '@/components/LoginField.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { find } from '@/routes/pay';
import { ask } from '@/routes/portal/login';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: 'Sign in to My account',
        description:
            'Use the password you set in My account, not the one in your router.',
    },
});

const password = ref('');
</script>

<template>
    <Head :title="t('Sign in')" />

    <Form
        v-bind="LoginController.attempt.form()"
        class="grid gap-6"
        @error="password = ''"
        v-slot="{ errors, processing }"
    >
        <LoginField :error="errors.login" />
        <div class="grid gap-2">
            <Label for="portal-password">{{ t('Password') }}</Label>
            <PasswordInput
                id="portal-password"
                v-model="password"
                name="password"
                autocomplete="current-password"
                required
                maxlength="255"
                :aria-invalid="errors.password ? true : undefined"
            />
            <InputError :message="errors.password" />
        </div>
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('Sign in') }}
        </Button>
    </Form>

    <div class="grid gap-3 border-t pt-6">
        <p class="text-center text-sm text-muted-foreground">
            {{ t('First time here, or forgot your password?') }}
        </p>
        <Button as-child variant="outline" class="w-full">
            <Link :href="ask()">
                <KeyRound aria-hidden="true" />
                {{ t('Sign in with a code') }}
            </Link>
        </Button>
    </div>

    <div class="grid gap-3">
        <p class="text-center text-sm text-muted-foreground">
            {{ t('Only want to pay a bill?') }}
        </p>
        <Button as-child variant="outline" class="w-full">
            <Link :href="find()">
                <CreditCard aria-hidden="true" />
                {{ t('Quick pay') }}
            </Link>
        </Button>
    </div>
</template>
