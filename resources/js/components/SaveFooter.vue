<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { CardFooter } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';

/** The save button of a FormPage, at the foot of its last card. */
defineProps<{
    processing: boolean;
    /** The button text; "Save changes" when not given. */
    label?: string;
}>();
</script>

<template>
    <CardFooter class="gap-2">
        <Button type="submit" :disabled="processing">
            <Spinner v-if="processing" />
            {{ label ?? 'Save changes' }}
        </Button>
        <slot />
    </CardFooter>
</template>
