<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import LoginController from '@/actions/App/Http/Controllers/Portal/LoginController';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: 'Which connection?',
        description:
            'Your number is on more than one connection. Pick one; you can sign in again for the others.',
    },
});

defineProps<{
    accounts: {
        id: number;
        code: string | null;
        package: string;
        address: string;
    }[];
}>();
</script>

<template>
    <Head :title="t('Choose a connection')" />

    <ul class="grid gap-3">
        <li v-for="account in accounts" :key="account.id">
            <Form
                v-bind="LoginController.choose.form()"
                #default="{ processing }"
            >
                <input type="hidden" name="customer" :value="account.id" />
                <button
                    type="submit"
                    :disabled="processing"
                    class="flex min-h-14 w-full items-center gap-3 rounded-lg border bg-card px-4 py-3 text-left text-sm transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60"
                >
                    <span class="grid flex-1 gap-0.5">
                        <span class="font-medium"
                            >{{ account.code }} · {{ account.package }}</span
                        >
                        <span class="text-muted-foreground">{{
                            account.address
                        }}</span>
                    </span>
                    <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                </button>
            </Form>
        </li>
    </ul>
</template>
