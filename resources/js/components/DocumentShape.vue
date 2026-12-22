<script setup lang="ts">
/** A faint drawing of the document to add; the kind is a KycDocument value. */
defineProps<{ kind: string }>();
</script>

<template>
    <svg
        v-if="kind === 'photo'"
        viewBox="0 0 105 140"
        class="size-full fill-input"
        aria-hidden="true"
    >
        <circle cx="52.5" cy="42" r="20" />
        <path d="M16 112a36.5 40 0 0 1 73 0z" />
    </svg>
    <svg
        v-else
        viewBox="0 0 222 140"
        class="size-full fill-input"
        aria-hidden="true"
    >
        <template v-if="kind === 'nid_front'">
            <rect x="16" y="16" width="50" height="62" rx="4" />
            <rect x="80" y="18" width="126" height="8" rx="4" />
            <rect x="80" y="38" width="92" height="8" rx="4" />
            <rect x="80" y="58" width="112" height="8" rx="4" />
        </template>
        <template v-else>
            <rect x="16" y="16" width="190" height="8" rx="4" />
            <rect x="16" y="34" width="118" height="8" rx="4" />
            <rect x="16" y="56" width="190" height="28" rx="4" />
        </template>
    </svg>
</template>
