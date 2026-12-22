<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

/** A customer's new password. The server's rules: UpdateRouterLoginRequest::PASSWORD_RULES. */
defineProps<{ id: string; error?: string }>();

const password = defineModel<string>({ required: true });
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">{{ t('New password') }}</Label>
        <PasswordInput
            :id="id"
            v-model="password"
            name="password"
            autocomplete="new-password"
            required
            minlength="8"
            maxlength="32"
            :aria-describedby="`${id}-hint`"
            :aria-invalid="error ? true : undefined"
        />
        <p :id="`${id}-hint`" class="text-sm text-muted-foreground">
            {{ t('At least 8 characters, with a letter and a number.') }}
        </p>
        <InputError :message="error" />
    </div>
</template>
