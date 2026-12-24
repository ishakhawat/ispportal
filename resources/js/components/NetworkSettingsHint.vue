<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** What Network settings still needs before a router's commands can be made. */
defineProps<{ missing: string[] }>();
defineEmits<{ open: [] }>();

const page = usePage();
const canManage = computed(() => page.props.auth.access.settings === 'manage');
</script>

<template>
    <span class="min-w-0">
        The commands need this server's {{ missing.join(', ') }}.
        <button
            v-if="canManage"
            type="button"
            class="cursor-pointer rounded-sm font-medium text-primary underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            @click="$emit('open')"
        >
            Open Network settings
        </button>
        <template v-else
            >Ask someone who manages settings to fill it in.</template
        >
    </span>
</template>
