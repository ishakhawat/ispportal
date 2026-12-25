<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import JobPlanFields from '@/components/JobPlanFields.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogBody,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { FieldJobDetails, Technician } from '@/types';

/** Who goes, when, and the note. Used by the jobs list ("Give to") and the job page ("Change plan"). */
defineProps<{
    title: string;
    job: FieldJobDetails;
    customer: { name: string; address: string };
    technicians: Technician[];
    /** The one who has it now. */
    technician?: string;
}>();

const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>
                    {{ job.type }} at {{ customer.name }},
                    {{ customer.address }}
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="FieldJobController.update.form(job.id)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <JobPlanFields
                        :technicians="technicians"
                        :technician="technician"
                        :due-on="job.due_on"
                        :note="job.note"
                        :errors="errors"
                    />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Save
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
