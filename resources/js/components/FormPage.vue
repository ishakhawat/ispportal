<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { nextTick } from 'vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';

defineOptions({ inheritAttrs: false });

/**
 * A page that is one form: title, read-only notice and the form. The page puts
 * a SaveFooter in its last card. Staff with view-only access see the values but
 * cannot change them. Other attributes go to Inertia's <Form>. `aside` is a
 * second column beside the form, or under it on small screens. `wide` is for a
 * form that has two columns itself. `heading` replaces the usual title.
 */
defineProps<{
    title: string;
    description: string;
    action: {
        action: string;
        method: 'get' | 'post' | 'put' | 'patch' | 'delete';
    };
    canManage: boolean;
    wide?: boolean;
}>();

/** The save button can be far from the field that needs a change. */
async function showFirstError() {
    await nextTick();
    const field = document.querySelector<HTMLElement>(
        'form [aria-invalid="true"]',
    );
    field?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });
}
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <slot name="heading">
            <Heading :level="1" :title="title" :description="description" />
        </slot>

        <Alert v-if="!canManage" class="mb-6 max-w-3xl">
            <Eye />
            <AlertDescription>
                You can see these settings but not change them.
            </AlertDescription>
        </Alert>

        <div
            :class="
                $slots.aside
                    ? 'grid max-w-6xl items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]'
                    : wide
                      ? 'max-w-6xl'
                      : 'max-w-3xl'
            "
        >
            <Form
                v-bind="{ ...action, ...$attrs }"
                :options="{ preserveScroll: true }"
                @error="showFirstError"
                v-slot="{ errors, processing }"
            >
                <!-- min-w-0: a fieldset is never narrower than its content by default. -->
                <fieldset :disabled="!canManage" class="grid min-w-0 gap-6">
                    <slot :errors="errors" :processing="processing" />
                </fieldset>
            </Form>
            <slot name="aside" />
        </div>
    </div>
</template>
