<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import JobIcon from '@/components/JobIcon.vue';
import JobPlanFields from '@/components/JobPlanFields.vue';
import ListCard from '@/components/ListCard.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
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

// "Send technician" on the box page: everyone on the box is offline.
const note =
    new URLSearchParams(usePage().url.split('?')[1]).get('technician') ===
        'box' && props.fiberBox
        ? `Everyone on box ${props.fiberBox} is offline. Check the box and its cable first.`
        : undefined;
const open = defineModel<boolean>('open', { required: true });
const type = ref(props.jobs.type);
watch(open, () => (type.value = props.jobs.type));
</script>

<template>
    <ListCard
        v-bind="$attrs"
        title="Technician visits"
        :empty="!jobs.latest.length && 'No visits yet.'"
    >
        <template v-if="jobs.canPlan" #action>
            <Button variant="link" class="px-0 max-md:h-11" @click="open = true"
                >Send technician</Button
            >
        </template>
        <li v-for="job in jobs.latest" :key="job.id">
            <JobIcon :job="job" class="size-9" />
            <div class="min-w-0 flex-1 wrap-anywhere">
                <Link
                    :href="show(job.id)"
                    class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline"
                    >{{ job.type }} #{{ job.id }}</Link
                >
                <p class="text-muted-foreground">
                    {{ job.technician ?? 'Not taken yet'
                    }}<template v-if="job.due">, {{ job.due }}</template>
                </p>
            </div>
            <StatusBadge
                :tone="job.late ? 'danger' : job.status.tone"
                :label="job.late ? 'Late' : job.status.label"
            />
        </li>
    </ListCard>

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
