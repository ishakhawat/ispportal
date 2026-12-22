<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

/** The company's uploaded logo replaces the default mark everywhere. */
// computed: the layout stays mounted across visits, so read the latest props.
const page = usePage();
const company = computed(() => page.props.company);
</script>

<template>
    <img
        v-if="company.logo_url"
        :src="company.logo_url"
        :alt="company.name"
        :class="className"
        v-bind="$attrs"
        class="object-contain"
    />
    <svg
        v-else
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
    >
        <!-- Down and up: what an internet line does. -->
        <path
            d="M13 7v25M5 24l8 8 8-8M27 33V8M19 16l8-8 8 8"
            fill="none"
            stroke="currentColor"
            stroke-width="4.5"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
