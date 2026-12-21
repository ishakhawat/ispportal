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
import { login } from '@/routes/portal';

defineOptions({
    layout: {
        title: 'Enter your code',
        description: 'We sent a 6-digit code by SMS.',
    },
});

defineProps<{ ending: string; minutes: number }>();

const code = ref('');
</script>

<template>
    <Head title="Enter your code" />

    <Form
        v-bind="LoginController.verify.form()"
        class="grid gap-6"
        @error="code = ''"
        v-slot="{ errors, processing }"
    >
        <input type="hidden" name="code" :value="code" />
        <p class="text-center text-sm text-muted-foreground">
            If the number ending in <strong>{{ ending }}</strong> is on an
            account, its code is on the way. It works for {{ minutes }} minutes.
        </p>
        <div class="grid justify-center gap-2">
            <Label for="portal-code" class="justify-center">Code</Label>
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
            Sign in
        </Button>
    </Form>

    <p class="text-center text-sm text-muted-foreground">
        No SMS? <TextLink :href="login()">Try again</TextLink> after a minute.
    </p>
</template>
