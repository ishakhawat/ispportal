<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import { ref } from 'vue';
import RouterLoginController from '@/actions/App/Http/Controllers/Portal/RouterLoginController';
import CodeStep from '@/components/CodeStep.vue';
import Heading from '@/components/Heading.vue';
import NewPasswordField from '@/components/NewPasswordField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes/portal';
import { t } from '@/lib/i18n';

defineProps<{
    connection: {
        pppoe: boolean;
        type: string;
        username: string | null;
        mac: string | null;
    };
    /** Not for staff visiting the portal. */
    needsCode: boolean;
    ending: string;
    minutes: number;
}>();

const step = ref<'form' | 'code' | 'done'>('form');
const password = ref('');
</script>

<template>
    <Head :title="t('Router login')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Router login')"
            :description="
                t(
                    'The username and password your Wi-Fi router uses to connect to the internet.',
                )
            "
        />

        <Card v-if="!connection.pppoe" class="max-w-xl">
            <CardHeader>
                <CardTitle>{{ connection.type }}</CardTitle>
                <CardDescription>
                    {{ t('Your connection needs no username or password.') }}
                    <template v-if="connection.mac">
                        {{
                            t('We know your router by its MAC address, :mac.', {
                                mac: connection.mac,
                            })
                        }}
                    </template>
                    {{
                        t(
                            'Changing your router? Call us first so it keeps working.',
                        )
                    }}
                </CardDescription>
            </CardHeader>
        </Card>

        <Card v-else-if="step === 'form'" class="max-w-xl">
            <CardContent>
                <Form
                    v-bind="
                        needsCode
                            ? RouterLoginController.code.form()
                            : RouterLoginController.update.form()
                    "
                    class="grid gap-6"
                    @success="step = needsCode ? 'code' : 'done'"
                    v-slot="{ errors, processing }"
                >
                    <div class="grid gap-1 text-sm">
                        <span class="font-medium">{{ t('Username') }}</span>
                        <span class="font-mono text-base break-all">{{
                            connection.username
                        }}</span>
                        <span class="text-muted-foreground">{{
                            t(
                                'Only we can change your username. Call us if you need a new one.',
                            )
                        }}</span>
                    </div>
                    <NewPasswordField
                        id="router-password"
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
                        <p
                            v-if="needsCode"
                            class="text-sm text-muted-foreground"
                        >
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

        <CodeStep
            v-else-if="step === 'code'"
            :action="RouterLoginController.update.form()"
            :values="{ password }"
            :ending="ending"
            :minutes="minutes"
            @saved="
                step = 'done';
                password = '';
            "
            @back="step = 'form'"
        />

        <template v-else>
            <Card class="max-w-xl">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <CircleCheck
                            class="size-5 text-success"
                            aria-hidden="true"
                        />
                        {{ t('Saved') }}
                    </CardTitle>
                    <CardDescription>
                        {{
                            t(
                                'Put the new password in your router now. The old one stops working the next time your router connects.',
                            )
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm"
                    >
                        <dt class="text-muted-foreground">
                            {{ t('Internet / WAN type') }}
                        </dt>
                        <dd class="font-medium">PPPoE</dd>
                        <dt class="text-muted-foreground">
                            {{ t('Username') }}
                        </dt>
                        <dd class="font-mono font-medium break-all">
                            {{ connection.username }}
                        </dd>
                        <dt class="text-muted-foreground">
                            {{ t('Password') }}
                        </dt>
                        <dd class="font-medium">
                            {{ t('The one you just set') }}
                        </dd>
                    </dl>
                    <p class="mt-4 text-sm text-muted-foreground">
                        {{
                            t(
                                'The page of your router is usually 192.168.0.1 or 192.168.1.1. Stuck? Call us and we will help.',
                            )
                        }}
                    </p>
                </CardContent>
            </Card>
            <Button as-child variant="outline" class="min-h-11 w-full sm:w-fit">
                <Link :href="home()">{{ t('Back to my account') }}</Link>
            </Button>
        </template>
    </div>
</template>
