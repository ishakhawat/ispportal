<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Check, Copy } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { ref, watch } from 'vue';
import PaymentMethodController from '@/actions/App/Http/Controllers/Admin/PaymentMethodController';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    DialogBody,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { Option, PaymentMethod } from '@/types';

/**
 * Mode and keys of an online payment method. Typed keys live only in the open
 * popup, and saved ones never reach the browser.
 */
const props = defineProps<{
    method: PaymentMethod;
    modes: Option[];
    canManage: boolean;
    /** Opened by switching the method on, so saving also does that. */
    turnOn: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });
const mode = ref(props.method.mode);
const { copy, copied } = useClipboard();

watch(open, () => (mode.value = props.method.mode));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ method.label }} settings</DialogTitle>
                <DialogDescription>
                    {{
                        turnOn
                            ? 'Add the keys to switch it on.'
                            : 'Keys are stored encrypted and never shown again.'
                    }}
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="PaymentMethodController.update.form(method.gateway)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <fieldset :disabled="!canManage" class="grid min-w-0 gap-4">
                        <input
                            type="hidden"
                            name="enabled"
                            :value="turnOn || method.enabled ? 1 : 0"
                        />
                        <SelectField
                            :id="`${method.gateway}-mode`"
                            v-model="mode"
                            label="Mode"
                            name="mode"
                            :options="modes"
                            :error="errors.mode"
                        />
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div
                                v-for="field in method.fields"
                                :key="field.key"
                                :class="{ 'sm:col-span-2': field.multiline }"
                            >
                                <TextField
                                    :id="`${method.gateway}-${field.key}`"
                                    :label="field.label"
                                    :name="`credentials[${field.key}]`"
                                    :type="
                                        field.multiline ? undefined : 'password'
                                    "
                                    :multiline="field.multiline"
                                    rows="3"
                                    autocomplete="off"
                                    spellcheck="false"
                                    :placeholder="
                                        field.is_set ? '••••••••' : ''
                                    "
                                    :hint="
                                        field.is_set
                                            ? 'Saved. Leave blank to keep it.'
                                            : 'Not set yet.'
                                    "
                                    :error="errors[`credentials.${field.key}`]"
                                />
                            </div>
                        </div>
                    </fieldset>

                    <div class="grid gap-1 text-sm">
                        <span class="font-medium">Callback URL</span>
                        <div
                            class="flex items-center gap-2 rounded-md bg-muted py-1 pr-1 pl-3"
                        >
                            <code class="min-w-0 flex-1 text-xs break-all">{{
                                method.callback_url
                            }}</code>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-11 sm:size-8"
                                aria-label="Copy callback URL"
                                title="Copy"
                                @click="copy(method.callback_url ?? '')"
                            >
                                <Check v-if="copied" aria-hidden="true" />
                                <Copy v-else aria-hidden="true" />
                            </Button>
                        </div>
                        <span class="text-muted-foreground" aria-live="polite">
                            {{
                                copied
                                    ? 'Copied.'
                                    : `Give this to ${method.label} when they set up your merchant account.`
                            }}
                        </span>
                    </div>
                </DialogBody>
                <DialogFooter v-if="canManage">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ turnOn ? 'Save and switch on' : 'Save changes' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
