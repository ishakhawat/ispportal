<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import LoginController from '@/actions/App/Http/Controllers/Portal/LoginController';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ask } from '@/routes/portal/login';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: 'Enter your code',
        description: 'It has 6 digits.',
    },
});

/** Where the code went: the whole email, or the last digits of the phone. */
defineProps<{
    email: string | null;
    ending: string | null;
    minutes: number;
}>();

const code = ref('');
</script>

<template>
    <Head :title="t('Enter your code')" />

    <Form
        v-bind="LoginController.verify.form()"
        class="grid gap-6"
        @error="code = ''"
        v-slot="{ errors, processing }"
    >
        <input type="hidden" name="code" :value="code" />
        <p class="text-center text-sm text-muted-foreground">
            {{
                email
                    ? t(
                          'If :email is on an account, its code is on the way. It works for :minutes minutes. Look in your spam folder too.',
                          { email, minutes },
                      )
                    : t(
                          'If the number ending in :ending is on an account, its code is on the way. It works for :minutes minutes.',
                          { ending: ending ?? '', minutes },
                      )
            }}
        </p>
        <div class="grid justify-center gap-2">
            <Label for="portal-code" class="justify-center">{{
                t('Code')
            }}</Label>
            <InputOTP
                id="portal-code"
                v-model="code"
                :maxlength="6"
                inputmode="numeric"
                autocomplete="one-time-code"
                required
                autofocus
                :aria-invalid="errors.code ? true : undefined"
            >
                <InputOTPGroup>
                    <InputOTPSlot
                        v-for="index in 6"
                        :key="index"
                        :index="index - 1"
                        class="size-11"
                    />
                </InputOTPGroup>
            </InputOTP>
            <InputError :message="errors.code" class="text-center" />
        </div>
        <Button
            type="submit"
            class="w-full"
            :disabled="processing || code.length !== 6"
        >
            <Spinner v-if="processing" />
            {{ t('Sign in') }}
        </Button>
    </Form>

    <p class="text-center text-sm text-muted-foreground">
        {{ t('No code after a minute?') }}
        <TextLink :href="ask()">{{ t('Try again') }}</TextLink>
    </p>
</template>
