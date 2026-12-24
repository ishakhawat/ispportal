<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** The logo uploaded in Settings replaces the built-in mark everywhere. */
// computed: the layout stays mounted across visits, so read the latest props.
const page = usePage();
const company = computed(() => page.props.company);
</script>

<template>
    <img
        :src="company.logo_url ?? '/logo-mark.svg'"
        :alt="company.name"
        class="object-contain"
    />
</template>
