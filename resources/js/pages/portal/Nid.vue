<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CircleCheck, Hourglass } from '@lucide/vue';
import { ref } from 'vue';
import NidController from '@/actions/App/Http/Controllers/Portal/NidController';
import Heading from '@/components/Heading.vue';
import KycImages from '@/components/KycImages.vue';
import TextField from '@/components/TextField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import type { CustomerKyc } from '@/types';
import { t } from '@/lib/i18n';

defineProps<{
    state: 'missing' | 'waiting' | 'checked';
    hasNumber: boolean;
    documents: CustomerKyc['documents'];
}>();

// A new form after each save: the pictures sent leave the page.
const sent = ref(0);
</script>

<template>
    <Head :title="t('NID')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('NID')"
            :description="
                t(
                    'The law asks us to know who uses each connection. Your pictures are stored encrypted.',
                )
            "
        />

        <Alert v-if="state === 'checked'" class="max-w-3xl">
            <CircleCheck />
            <AlertTitle>{{ t('Your NID is checked') }}</AlertTitle>
            <AlertDescription>
                {{ t('Nothing more to do. Call us if you need to change it.') }}
            </AlertDescription>
        </Alert>

        <template v-else>
            <Alert v-if="state === 'waiting'" class="max-w-3xl">
                <Hourglass />
                <AlertTitle>{{ t('We are checking your NID') }}</AlertTitle>
                <AlertDescription>
                    {{
                        t(
                            'Send it again only if a picture was wrong or unclear.',
                        )
                    }}
                </AlertDescription>
            </Alert>

            <Card class="max-w-3xl">
                <CardContent>
                    <Form
                        :key="sent"
                        v-bind="NidController.store.form()"
                        :options="{ preserveScroll: true }"
                        class="grid gap-6"
                        @success="sent++"
                        v-slot="{ errors, processing }"
                    >
                        <div class="sm:max-w-xs">
                            <TextField
                                id="nid-number"
                                name="nid"
                                inputmode="numeric"
                                autocomplete="off"
                                :label="t('NID number')"
                                :required="!hasNumber"
                                :error="errors.nid"
                                :hint="
                                    hasNumber
                                        ? t(
                                              'We have it. Leave blank to keep it.',
                                          )
                                        : t('10, 13 or 17 digits.')
                                "
                            />
                        </div>
                        <KycImages :documents="documents" :errors="errors" />
                        <Button
                            type="submit"
                            class="min-h-11 w-full sm:w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            {{ t('Send') }}
                        </Button>
                    </Form>
                </CardContent>
            </Card>
        </template>
    </div>
</template>
