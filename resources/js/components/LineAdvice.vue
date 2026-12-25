<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Wrench } from '@lucide/vue';
import FiberLine from '@/components/FiberLine.vue';
import { Button } from '@/components/ui/button';
import type { FiberGuide } from '@/types';

/** Which part of a line to check, and the buttons to do something about it. */
defineProps<{
    guide: FiberGuide[string];
    /** Where a technician is sent from; left out when nobody has to go or this person may not send one. */
    technician?: string;
    details: { label: string; href: string };
}>();
</script>

<template>
    <div class="grid gap-3">
        <FiberLine :parts="guide.parts" />
        <p>{{ guide.advice }}</p>
        <div class="flex flex-wrap gap-2 max-sm:*:h-11 max-sm:*:flex-1">
            <Button v-if="technician" size="sm" as-child>
                <Link :href="technician">
                    <Wrench aria-hidden="true" />
                    Send technician
                </Link>
            </Button>
            <Button variant="outline" size="sm" as-child>
                <Link :href="details.href">{{ details.label }}</Link>
            </Button>
        </div>
    </div>
</template>
