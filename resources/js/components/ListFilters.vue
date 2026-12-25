<script setup lang="ts">
import SearchField from '@/components/SearchField.vue';
import StatusChips from '@/components/StatusChips.vue';

/** The search box and status buttons above a list. The slot takes one more filter beside the search. */
defineProps<{
    id: string;
    placeholder: string;
    /** What the status buttons are for, read aloud by screen readers. */
    label: string;
    chips: InstanceType<typeof StatusChips>['$props']['chips'];
}>();

const search = defineModel<string>('search', { required: true });
const status = defineModel<string>('status', { required: true });
</script>

<template>
    <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_16rem]">
        <SearchField :id="id" v-model="search" :placeholder="placeholder" />
        <slot />
    </div>

    <StatusChips v-model="status" :label="label" :chips="chips" />
</template>
