<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
const company = computed(() => page.props.company);
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md"
        :class="
            company.logo_url
                ? 'bg-white p-0.5'
                : 'bg-sidebar-primary text-sidebar-primary-foreground'
        "
    >
        <AppLogoIcon
            :class="
                company.logo_url
                    ? 'size-7'
                    : 'size-5 fill-current text-white dark:text-black'
            "
        />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            company.name
        }}</span>
    </div>
</template>
