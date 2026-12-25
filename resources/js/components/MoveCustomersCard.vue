<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Hourglass, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PackageController from '@/actions/App/Http/Controllers/Admin/PackageController';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    DialogBody,
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { MoveCustomers } from '@/types';

/** Moves everyone on a package to another one. Sits inside the package form: the window has its own form, outside it. */
const props = defineProps<{ packageId: number; move: MoveCustomers }>();

const open = ref(false);
const to = ref('');
const chosen = computed(() =>
    props.move.packages.find((option) => option.value === to.value),
);
const staying = computed(() =>
    chosen.value ? props.move.customers - chosen.value.customers : 0,
);

watch(open, () => (to.value = ''));

const people = (count: number) =>
    `${count.toLocaleString()} ${count === 1 ? 'customer' : 'customers'}`;
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>{{ people(move.customers) }}</CardTitle>
            <CardDescription>
                Move them before you archive it.
            </CardDescription>
        </CardHeader>
        <CardContent class="grid gap-4">
            <Alert v-if="move.waiting">
                <Hourglass aria-hidden="true" />
                <AlertDescription>{{ move.waiting }}</AlertDescription>
            </Alert>
            <Button
                type="button"
                variant="outline"
                class="h-auto min-h-9 whitespace-normal max-sm:min-h-11"
                @click="open = true"
            >
                <Users aria-hidden="true" />
                Move to another package
            </Button>
        </CardContent>
    </Card>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Move customers to another package</DialogTitle>
                <DialogDescription v-if="!move.packages.length">
                    No other package is offered where they live.
                </DialogDescription>
                <DialogDescription v-else>
                    Their speed changes within a few minutes and their price on
                    the next bill. Nothing extra is charged for days already
                    billed.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-if="move.packages.length"
                v-bind="PackageController.move.form(packageId)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <SelectField
                        id="move-to"
                        v-model="to"
                        name="package_id"
                        label="Move to"
                        :options="move.packages"
                        :error="errors.package_id"
                    />
                    <TextField
                        id="move-reason"
                        name="reason"
                        label="Reason"
                        hint="Kept in the activity log."
                        required
                        maxlength="255"
                        autocomplete="off"
                        :error="errors.reason"
                    />
                    <div v-if="chosen" class="grid gap-2 text-sm" role="status">
                        <p v-if="staying">
                            {{ people(staying) }} will stay, because this
                            package is not offered in their region.
                        </p>
                        <p v-if="chosen.customers > move.limit">
                            More than {{ move.limit }} at once needs a second
                            person. Nobody is moved until they approve it.
                        </p>
                    </div>
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing || !chosen">
                        <Spinner v-if="processing" />
                        <template v-if="!chosen">Move</template>
                        <template v-else-if="chosen.customers > move.limit"
                            >Ask to move
                            {{ people(chosen.customers) }}</template
                        >
                        <template v-else
                            >Move {{ people(chosen.customers) }}</template
                        >
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
