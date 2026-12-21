<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

defineOptions({ inheritAttrs: false });

/**
 * A page that is one form: title, read-only notice, the form and a save
 * button. Staff with view-only access see the values but cannot change them.
 * Other attributes go to Inertia's <Form>.
 */
defineProps<{
    title: string;
    description: string;
    action: {
        action: string;
        method: 'get' | 'post' | 'put' | 'patch' | 'delete';
    };
    canManage: boolean;
    /** The button text; "Save changes" when not given. */
    submitLabel?: string;
}>();
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading :level="1" :title="title" :description="description" />

        <Alert v-if="!canManage" class="mb-6 max-w-3xl">
            <Eye />
            <AlertDescription>
                You can see these settings but not change them.
            </AlertDescription>
        </Alert>

        <Form
            v-bind="{ ...action, ...$attrs }"
            :options="{ preserveScroll: true }"
            class="max-w-3xl"
            v-slot="{ errors, processing }"
        >
            <!-- min-w-0: a fieldset is never narrower than its content by default. -->
            <fieldset :disabled="!canManage" class="grid min-w-0 gap-6">
                <slot :errors="errors" />
            </fieldset>

            <Button
                v-if="canManage"
                type="submit"
                class="mt-6"
                :disabled="processing"
            >
                <Spinner v-if="processing" />
                {{ submitLabel ?? 'Save changes' }}
            </Button>
        </Form>
    </div>
</template>
