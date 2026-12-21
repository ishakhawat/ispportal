<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import { ref } from 'vue';
import RouterLoginController from '@/actions/App/Http/Controllers/Portal/RouterLoginController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes/portal';

const props = defineProps<{
    connection: {
        pppoe: boolean;
        type: string;
        username: string | null;
        mac: string | null;
    };
    ending: string;
    minutes: number;
}>();

// The password stays in this page until the code is confirmed; the server keeps nothing before that.
const step = ref<'form' | 'code' | 'done'>('form');
const username = ref(props.connection.username ?? '');
const password = ref('');
const code = ref('');

function codeFailed(errors: Record<string, string>) {
    code.value = '';

    if (errors.username || errors.password) {
        step.value = 'form';
    }
}
</script>

<template>
    <Head title="Router login" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Router login"
            description="The username and password your Wi-Fi router uses to connect to the internet."
        />

        <Card v-if="!connection.pppoe" class="max-w-xl">
            <CardHeader>
                <CardTitle>{{ connection.type }}</CardTitle>
                <CardDescription>
                    Your connection needs no username or password.
                    <template v-if="connection.mac">
                        We know your router by its MAC address,
                        <span class="font-mono">{{ connection.mac }}</span>.
                    </template>
                    Changing your router? Call us first so it keeps working.
                </CardDescription>
            </CardHeader>
        </Card>

        <Card v-else-if="step === 'form'" class="max-w-xl">
            <CardContent>
                <Form
                    v-bind="RouterLoginController.code.form()"
                    class="grid gap-6"
                    @success="step = 'code'"
                    v-slot="{ errors, processing }"
                >
                    <TextField
                        id="router-username"
                        v-model="username"
                        label="Username"
                        name="username"
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck="false"
                        required
                        maxlength="32"
                        hint="3–32 small letters, digits, dots, dashes or underscores."
                        :error="errors.username"
                    />
                    <div class="grid gap-2">
                        <Label for="router-password">New password</Label>
                        <PasswordInput
                            id="router-password"
                            v-model="password"
                            name="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            maxlength="32"
                            aria-describedby="router-password-hint"
                        />
                        <p
                            id="router-password-hint"
                            class="text-sm text-muted-foreground"
                        >
                            At least 8 characters, with a letter and a number.
                        </p>
                        <InputError :message="errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Button
                            type="submit"
                            class="min-h-11 w-full sm:w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Save
                        </Button>
                        <p class="text-sm text-muted-foreground">
                            We text a code to the number ending in
                            {{ ending }} to check it is you.
                        </p>
                    </div>
                </Form>
            </CardContent>
        </Card>

        <Card v-else-if="step === 'code'" class="max-w-xl">
            <CardHeader>
                <CardTitle>Enter the code</CardTitle>
                <CardDescription>
                    We sent a 6-digit code to the number ending in
                    {{ ending }}. It works for {{ minutes }} minutes.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="RouterLoginController.update.form()"
                    class="grid gap-6"
                    @success="
                        step = 'done';
                        password = '';
                    "
                    @error="codeFailed"
                    v-slot="{ errors, processing }"
                >
                    <input type="hidden" name="username" :value="username" />
                    <input type="hidden" name="password" :value="password" />
                    <input type="hidden" name="code" :value="code" />
                    <div class="grid gap-2">
                        <Label for="router-code">Code</Label>
                        <InputOTP
                            id="router-code"
                            v-model="code"
                            :maxlength="6"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            autofocus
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
                        <InputError :message="errors.code" />
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            class="min-h-11"
                            :disabled="processing || code.length !== 6"
                        >
                            <Spinner v-if="processing" />
                            Confirm
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="min-h-11"
                            @click="step = 'form'"
                        >
                            Change what I typed
                        </Button>
                    </div>
                </Form>
            </CardContent>
        </Card>

        <template v-else>
            <Card class="max-w-xl">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <CircleCheck
                            class="size-5 text-success"
                            aria-hidden="true"
                        />
                        Saved
                    </CardTitle>
                    <CardDescription>
                        Your old login no longer works. Put the new one in your
                        router and it connects within seconds.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm"
                    >
                        <dt class="text-muted-foreground">
                            Internet / WAN type
                        </dt>
                        <dd class="font-medium">PPPoE</dd>
                        <dt class="text-muted-foreground">Username</dt>
                        <dd class="font-mono font-medium break-all">
                            {{ username }}
                        </dd>
                        <dt class="text-muted-foreground">Password</dt>
                        <dd class="font-medium">The one you just set</dd>
                    </dl>
                    <p class="mt-4 text-sm text-muted-foreground">
                        The router's page is usually 192.168.0.1 or 192.168.1.1.
                        Stuck? Call us and we will help.
                    </p>
                </CardContent>
            </Card>
            <Button as-child variant="outline" class="min-h-11 w-full sm:w-fit">
                <Link :href="home()">Back to my account</Link>
            </Button>
        </template>
    </div>
</template>
