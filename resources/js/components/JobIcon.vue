<script setup lang="ts">
import { Check, EthernetPort, House, Wrench, X } from '@lucide/vue';
import type { FieldJobSummary } from '@/types';

/** The round picture of a technician job: the kind of visit, or how it ended. */
defineProps<{ job: FieldJobSummary }>();

const kinds = { installation: EthernetPort, repair: Wrench, other: House };
</script>

<template>
    <span
        class="grid shrink-0 place-items-center rounded-full"
        :class="
            job.status.value === 'done'
                ? 'bg-success/10 text-success'
                : 'bg-muted text-muted-foreground'
        "
        aria-hidden="true"
    >
        <Check v-if="job.status.value === 'done'" class="size-1/2" />
        <X v-else-if="job.status.value === 'cancelled'" class="size-1/2" />
        <component :is="kinds[job.kind]" v-else class="size-1/2" />
    </span>
</template>
