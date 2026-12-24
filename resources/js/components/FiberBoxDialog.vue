<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FiberBoxController from '@/actions/App/Http/Controllers/Admin/FiberBoxController';
import LocationField from '@/components/LocationField.vue';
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
import type { Option } from '@/types';

/** Add a fiber box, or edit the one given. */
const props = defineProps<{
    box?: {
        id: number;
        code: string;
        pop_id: string;
        ports: number;
        place: string | null;
        latitude: number | null;
        longitude: number | null;
    };
    pops: Option[];
    sizes: number[];
}>();

const open = defineModel<boolean>('open', { required: true });
const pop = ref('');
const ports = ref('');
const action = computed(() =>
    props.box
        ? FiberBoxController.update.form(props.box.id)
        : FiberBoxController.store.form(),
);

watch(open, () => {
    pop.value =
        props.box?.pop_id ??
        (props.pops.length === 1 ? props.pops[0].value : '');
    ports.value = String(props.box?.ports ?? props.sizes[0]);
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{
                    box ? `Edit box ${box.code}` : 'Add fiber box'
                }}</DialogTitle>
                <DialogDescription>
                    Each port takes the cable of one home.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="action"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <SelectField
                        id="box-pop"
                        v-model="pop"
                        label="Zone (POP)"
                        name="pop_id"
                        :options="pops"
                        :error="errors.pop_id"
                    />
                    <div class="grid grid-cols-2 gap-4">
                        <TextField
                            id="box-code"
                            label="Code"
                            name="code"
                            :default-value="box?.code"
                            :error="errors.code"
                            required
                            maxlength="20"
                            autocomplete="off"
                            autocapitalize="characters"
                            placeholder="MRP-B4"
                        />
                        <SelectField
                            id="box-ports"
                            v-model="ports"
                            label="Ports"
                            name="ports"
                            :options="
                                sizes.map((size) => ({
                                    value: String(size),
                                    label: String(size),
                                }))
                            "
                            :error="errors.ports"
                        />
                    </div>
                    <TextField
                        id="box-place"
                        label="Where it is (optional)"
                        name="place"
                        :default-value="box?.place ?? ''"
                        :error="errors.place"
                        maxlength="120"
                        autocomplete="off"
                        placeholder="Pole beside the mosque, Road 7"
                    />
                    <LocationField
                        id="box-location"
                        :latitude="box?.latitude"
                        :longitude="box?.longitude"
                        :errors="errors"
                    />
                </DialogBody>
                <DialogFooter>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ box ? 'Save changes' : 'Add box' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
