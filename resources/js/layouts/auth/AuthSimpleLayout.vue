<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CopyrightLine from '@/components/CopyrightLine.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const company = computed(() => page.props.company);
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center gap-6 bg-background p-6 md:p-10"
    >
        <div class="flex w-full max-w-sm flex-1 flex-col justify-center">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link :href="home()">
                        <img
                            :src="company.logo_url ?? '/logo.svg'"
                            :alt="company.name"
                            class="h-16 max-w-full object-contain"
                        />
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
        <CopyrightLine />
    </div>
</template>
