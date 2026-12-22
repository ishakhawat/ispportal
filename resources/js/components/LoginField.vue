<script setup lang="ts">
import TextField from '@/components/TextField.vue';
import { t } from '@/lib/i18n';

/** Who is signing in to the customer portal: a mobile number or an email. */
defineProps<{ error?: string }>();
</script>

<template>
    <TextField
        id="portal-login"
        :label="t('Mobile number or email')"
        name="login"
        type="text"
        inputmode="email"
        autocapitalize="none"
        spellcheck="false"
        placeholder="01711000000"
        autocomplete="username"
        required
        maxlength="255"
        :error="error"
        v-focus
    />
</template>
