<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import LoginController from '@/actions/App/Http/Controllers/Portal/LoginController';
import TextField from '@/components/TextField.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { find } from '@/routes/pay';

defineOptions({
    layout: {
        title: 'Sign in to My account',
        description:
            'Type the mobile number on your internet account. We will text you a code; there is no password.',
    },
});
</script>

<template>
    <Head title="Sign in" />

    <Form
        v-bind="LoginController.send.form()"
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <TextField
            id="portal-phone"
            label="Mobile number"
            name="phone"
            type="tel"
            inputmode="tel"
            placeholder="01711000000"
            autocomplete="tel"
            required
            maxlength="20"
            :error="errors.phone"
            v-focus
        />
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Text me a code
        </Button>
    </Form>

    <p class="text-center text-sm text-muted-foreground">
        Only want to pay a bill?
        <TextLink :href="find()">Quick pay</TextLink>, no sign-in needed.
    </p>
</template>
