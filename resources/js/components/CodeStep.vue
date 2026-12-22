<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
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
import { t } from '@/lib/i18n';
import type { RouteFormDefinition } from '@/wayfinder';

/**
 * Second step of a change a customer confirms with an SMS code. The values stay
 * in the page until then and are sent with the code; the server keeps nothing before that.
 */
const props = defineProps<{
    action: RouteFormDefinition<'post'>;
    values: Record<string, string>;
    /** Last digits of the phone the code went to. */
    ending: string;
    minutes: number;
}>();

const emit = defineEmits<{ saved: []; back: [] }>();

const code = ref('');

function failed(errors: Record<string, string>) {
    code.value = '';

    // The problem is in what was typed before, so show that form again.
    if (Object.keys(props.values).some((name) => errors[name])) {
        emit('back');
    }
}
</script>

<template>
    <Card class="max-w-xl">
        <CardHeader>
            <CardTitle>{{ t('Enter the code') }}</CardTitle>
            <CardDescription>
                {{
                    t(
                        'We sent a 6-digit code to the number ending in :ending. It works for :minutes minutes.',
                        { ending, minutes },
                    )
                }}
            </CardDescription>
        </CardHeader>
        <CardContent>
            <Form
                v-bind="action"
                class="grid gap-6"
                @success="emit('saved')"
                @error="failed"
                v-slot="{ errors, processing }"
            >
                <input
                    v-for="(value, name) in values"
                    :key="name"
                    type="hidden"
                    :name="name"
                    :value="value"
                />
                <input type="hidden" name="code" :value="code" />
                <div class="grid gap-2">
                    <Label for="confirm-code">{{ t('Code') }}</Label>
                    <InputOTP
                        id="confirm-code"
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
                        {{ t('Confirm') }}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11"
                        @click="emit('back')"
                    >
                        {{ t('Change what I typed') }}
                    </Button>
                </div>
            </Form>
        </CardContent>
    </Card>
</template>
