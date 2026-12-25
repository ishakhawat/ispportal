<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

/** An on/off setting. With a name it always sends 1 or 0, so "off" is saved too. */
const props = defineProps<{
    id: string;
    label: string;
    /** Left out for a switch that only shows or hides other fields. */
    name?: string;
    description?: string;
    error?: string;
}>();

const model = defineModel<boolean>({ default: false });
const descriptionId = `${props.id}-description`;
</script>

<template>
    <div class="flex items-start justify-between gap-4">
        <div class="grid gap-1">
            <Label :for="id">{{ label }}</Label>
            <p
                v-if="description"
                :id="descriptionId"
                class="text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
            <InputError :message="error" />
        </div>
        <Switch
            :id="id"
            v-model="model"
            :aria-describedby="description ? descriptionId : undefined"
        />
        <input v-if="name" type="hidden" :name="name" :value="model ? 1 : 0" />
    </div>
</template>
