<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Option } from '@/types';
import { t } from '@/lib/i18n';

defineProps<{
    id: string;
    label: string;
    /** Form field name; when set, a hidden input sends the value with Inertia's <Form>. */
    name?: string;
    options: Option[];
    error?: string;
    placeholder?: string;
}>();

const model = defineModel<string>({ default: '' });
</script>

<template>
    <div class="grid min-w-0 grid-cols-1 content-start gap-2">
        <Label :for="id">{{ label }}</Label>
        <Select v-model="model">
            <SelectTrigger
                :id="id"
                class="w-full"
                :aria-invalid="error ? true : undefined"
            >
                <SelectValue :placeholder="placeholder ?? t('Choose…')" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="option in options"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </SelectItem>
            </SelectContent>
        </Select>
        <input v-if="name" type="hidden" :name="name" :value="model" />
        <InputError :message="error" />
    </div>
</template>
