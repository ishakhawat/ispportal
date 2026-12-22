<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Phone, Send } from '@lucide/vue';
import { ref } from 'vue';
import SupportController from '@/actions/App/Http/Controllers/Portal/SupportController';
import Heading from '@/components/Heading.vue';
import SelectField from '@/components/SelectField.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { show } from '@/routes/portal/support';
import type { Option, Paginated, StatusValue } from '@/types';

defineProps<{
    tickets: Paginated<{
        id: number;
        category: string;
        status: StatusValue;
        updated: string;
    }>;
    categories: Option[];
    hotline: string | null;
}>();

const category = ref('');
</script>

<template>
    <Head :title="t('Support')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Support')"
            :description="
                t('Tell us what is wrong. We text you when we answer.')
            "
        />

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>{{ t('New request') }}</CardTitle>
                    <CardDescription v-if="hotline">
                        {{ t('In a hurry? Call') }}
                        <a
                            :href="`tel:${hotline}`"
                            class="inline-flex items-center gap-1 font-medium text-foreground underline underline-offset-4"
                            ><Phone class="size-3.5" aria-hidden="true" />{{
                                hotline
                            }}</a
                        >
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Form
                        v-bind="SupportController.store.form()"
                        class="grid gap-6"
                        v-slot="{ errors, processing }"
                    >
                        <SelectField
                            id="ticket-category"
                            v-model="category"
                            :label="t('What is it about?')"
                            name="category"
                            :options="categories"
                            :error="errors.category"
                        />
                        <TextField
                            id="ticket-body"
                            :label="t('Your message')"
                            name="body"
                            multiline
                            rows="5"
                            required
                            maxlength="2000"
                            :hint="
                                category === 'static_ip'
                                    ? t(
                                          'A static IP is an internet address that never changes, for cameras or servers. It has a monthly price; we tell you before adding it.',
                                      )
                                    : undefined
                            "
                            :error="errors.body"
                        />
                        <Button
                            type="submit"
                            class="min-h-11 w-full sm:w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            <Send v-else aria-hidden="true" />
                            {{ t('Send') }}
                        </Button>
                    </Form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Your requests') }}</CardTitle>
                </CardHeader>
                <CardContent class="px-0">
                    <ul v-if="tickets.data.length" class="divide-y">
                        <li v-for="ticket in tickets.data" :key="ticket.id">
                            <Link
                                :href="show(ticket.id)"
                                class="flex min-h-14 flex-wrap items-center justify-between gap-2 px-6 py-3 text-sm hover:bg-accent"
                            >
                                <span class="grid gap-0.5">
                                    <span class="font-medium">{{
                                        ticket.category
                                    }}</span>
                                    <span class="text-xs text-muted-foreground"
                                        >#{{ ticket.id }} ·
                                        {{ ticket.updated }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :tone="ticket.status.tone"
                                    :label="ticket.status.label"
                                />
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="px-6 text-sm text-muted-foreground">
                        {{ t('You have not asked for anything yet.') }}
                    </p>
                </CardContent>
            </Card>
        </div>
        <SimplePagination :page="tickets" />
    </div>
</template>
