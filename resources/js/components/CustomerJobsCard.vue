<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { Wrench } from '@lucide/vue';
import { ref, watch } from 'vue';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import JobPlanFields from '@/components/JobPlanFields.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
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
import { show } from '@/routes/admin/jobs';
import type { CustomerJobs } from '@/types';

defineOptions({ inheritAttrs: false });

/** The latest technician visits to one customer, and a window to send someone. */
const props = defineProps<{
    customerId: number;
    jobs: CustomerJobs;
    /** The code of their fiber box. */
    fiberBox?: string;
}>();

// "Send technician" on the live map and the box page opens the window at once: ?technician=1,
// or =box when everyone on the box is offline.
const asked = new URLSearchParams(usePage().url.split('?')[1]).get(
    'technician',
);
const note =
    asked === 'box' && props.fiberBox
        ? `Everyone on box ${props.fiberBox} is offline. Check the box and its cable first.`
        : undefined;
const open = ref(asked !== null && props.jobs.canPlan);
const type = ref(props.jobs.type);
watch(open, () => (type.value = props.jobs.type));
</script>

<template>
    <Card v-bind="$attrs">
        <CardHeader>
            <CardTitle>Technician jobs</CardTitle>
            <CardAction v-if="jobs.canPlan">
                <Button variant="outline" size="sm" @click="open = true">
                    <Wrench aria-hidden="true" />
                    Send a technician
                </Button>
            </CardAction>
        </CardHeader>
        <CardContent class="px-0">
            <ul v-if="jobs.latest.length" class="divide-y">
                <li
                    v-for="job in jobs.latest"
                    :key="job.id"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-6 py-3 text-sm"
                >
                    <Link
                        :href="show(job.id)"
                        class="font-medium underline-offset-4 hover:underline"
                        >{{ job.type }} #{{ job.id }}</Link
                    >
                    <span class="text-muted-foreground">
                        {{ job.technician ?? 'Not taken yet'
                        }}<template v-if="job.due">, {{ job.due }}</template>
                    </span>
                    <StatusBadge
                        :tone="job.late ? 'danger' : job.status.tone"
                        :label="job.late ? 'Late' : job.status.label"
                    />
                </li>
            </ul>
            <p v-else class="px-6 text-sm text-muted-foreground">
                No visits yet.
            </p>
        </CardContent>
    </Card>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Send a technician</DialogTitle>
                <DialogDescription>
                    They see the address, mobile number and your note.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="FieldJobController.store.form(customerId)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <SelectField
                        id="job-type"
                        v-model="type"
                        name="type"
                        label="Kind of visit"
                        :options="jobs.types"
                        :error="errors.type"
                    />
                    <JobPlanFields
                        :technicians="jobs.technicians"
                        :note="note"
                        :errors="errors"
                    />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Send
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
