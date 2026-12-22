<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import PasswordController from '@/actions/App/Http/Controllers/Portal/PasswordController';
import CodeStep from '@/components/CodeStep.vue';
import Heading from '@/components/Heading.vue';
import NewPasswordField from '@/components/NewPasswordField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';

defineProps<{ hasPassword: boolean; ending: string; minutes: number }>();

const codeSent = ref(false);
const password = ref('');

function saved() {
    codeSent.value = false;
    password.value = '';
}
</script>

<template>
    <Head :title="t('Account password')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Account password')"
            :description="
                hasPassword
                    ? t(
                          'You sign in with your mobile number or email and this password. Changing it signs out your other devices.',
                      )
                    : t(
                          'Set a password to sign in without waiting for a code. You can still ask for a code any time.',
                      )
            "
        />

        <CodeStep
            v-if="codeSent"
            :action="PasswordController.update.form()"
            :values="{ password }"
            :ending="ending"
            :minutes="minutes"
            @saved="saved"
            @back="codeSent = false"
        />

        <Card v-else class="max-w-xl">
            <CardContent>
                <Form
                    v-bind="PasswordController.code.form()"
                    class="grid gap-6"
                    @success="codeSent = true"
                    v-slot="{ errors, processing }"
                >
                    <NewPasswordField
                        id="account-password"
                        v-model="password"
                        :error="errors.password"
                    />
                    <div class="grid gap-2">
                        <Button
                            type="submit"
                            class="min-h-11 w-full sm:w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            {{ t('Save') }}
                        </Button>
                        <p class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'We text a code to the number ending in :ending to check it is you.',
                                    { ending },
                                )
                            }}
                        </p>
                    </div>
                </Form>
            </CardContent>
        </Card>

        <p class="max-w-xl text-sm text-muted-foreground">
            {{
                t(
                    'This is only for My account. The username and password in your router stay the same.',
                )
            }}
        </p>
    </div>
</template>
