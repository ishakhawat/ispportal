<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ApprovalController from '@/actions/App/Http/Controllers/Admin/ApprovalController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ListTable from '@/components/ListTable.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Paginated, StatusValue } from '@/types';

type Approval = {
    id: number;
    action: string;
    subject: string;
    url: string;
    changes: { label: string; from: string | null; to: string }[];
    effect: string;
    asked_by: string;
    asked_at: string;
    status: StatusValue;
    decided_by: string | null;
    can_approve: boolean;
    can_withdraw: boolean;
};

defineProps<{
    approvals: Paginated<Approval>;
    refundLimit: string;
    bulkLimit: number;
}>();

type Answer = 'approve' | 'decline' | 'withdraw';

const words: Record<Answer, { title: string; button: string }> = {
    approve: { title: 'Approve this request?', button: 'Approve' },
    decline: { title: 'Decline this request?', button: 'Decline' },
    withdraw: { title: 'Withdraw your request?', button: 'Withdraw' },
};

const asking = ref<{ approval: Approval; answer: Answer } | null>(null);
const open = computed({
    get: () => asking.value !== null,
    set: (value) => {
        if (!value) {
            asking.value = null;
        }
    },
});
</script>

<template>
    <Head title="Approvals" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Approvals"
            :description="`New package prices, refunds above ${refundLimit} and suspending or moving more than ${bulkLimit} customers at once need a second person to say yes. Nobody can approve their own request.`"
            class="mb-0"
        />

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[52rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Request</TableHead>
                        <TableHead>Change</TableHead>
                        <TableHead>Asked by</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="approval in approvals.data"
                        :key="approval.id"
                    >
                        <TableCell>
                            <Link
                                :href="approval.url"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ approval.subject }}</Link
                            >
                            <div class="text-muted-foreground">
                                {{ approval.action }}
                            </div>
                        </TableCell>
                        <TableCell class="max-md:basis-full">
                            <div
                                v-for="change in approval.changes"
                                :key="change.label"
                                class="flex flex-wrap gap-x-1.5 tabular-nums"
                            >
                                <span class="text-muted-foreground"
                                    >{{ change.label }}:</span
                                >
                                <template v-if="change.from">
                                    <span>{{ change.from }}</span>
                                    <span>to</span>
                                </template>
                                <span class="font-medium">{{ change.to }}</span>
                            </div>
                        </TableCell>
                        <TableCell data-label="Asked by">
                            {{ approval.asked_by }}
                            <div class="text-muted-foreground max-md:inline">
                                {{ approval.asked_at }}
                            </div>
                        </TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="approval.status.tone"
                                :label="approval.status.label"
                            />
                            <div
                                v-if="approval.decided_by"
                                class="mt-1 text-muted-foreground"
                            >
                                {{ approval.decided_by }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <div class="flex justify-end gap-2">
                                <template v-if="approval.can_approve">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        @click="
                                            asking = {
                                                approval,
                                                answer: 'decline',
                                            }
                                        "
                                    >
                                        Decline
                                        <span class="sr-only">{{
                                            approval.subject
                                        }}</span>
                                    </Button>
                                    <Button
                                        size="sm"
                                        @click="
                                            asking = {
                                                approval,
                                                answer: 'approve',
                                            }
                                        "
                                    >
                                        Approve
                                        <span class="sr-only">{{
                                            approval.subject
                                        }}</span>
                                    </Button>
                                </template>
                                <Button
                                    v-if="approval.can_withdraw"
                                    variant="outline"
                                    size="sm"
                                    @click="
                                        asking = {
                                            approval,
                                            answer: 'withdraw',
                                        }
                                    "
                                >
                                    Withdraw
                                    <span class="sr-only">{{
                                        approval.subject
                                    }}</span>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="!approvals.data.length" :colspan="5">
                        No requests yet. They appear here when someone changes a
                        package price, or asks for a large refund or to suspend
                        or move many customers.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <SimplePagination :page="approvals" />

        <Dialog v-model:open="open">
            <DialogContent v-if="asking" class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ words[asking.answer].title }}</DialogTitle>
                    <DialogDescription>
                        {{ asking.approval.action }},
                        {{ asking.approval.subject }}. Asked by
                        {{ asking.approval.asked_by }}.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="
                        asking.answer === 'approve'
                            ? ApprovalController.approve.form(
                                  asking.approval.id,
                              )
                            : ApprovalController.decline.form(
                                  asking.approval.id,
                              )
                    "
                    :options="{ preserveScroll: true }"
                    @success="asking = null"
                    v-slot="{ errors, processing }"
                >
                    <DialogBody>
                        <dl class="grid gap-1 text-sm">
                            <div
                                v-for="change in asking.approval.changes"
                                :key="change.label"
                                class="flex justify-between gap-4"
                            >
                                <dt class="text-muted-foreground">
                                    {{ change.label }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        change.from
                                            ? `${change.from} to ${change.to}`
                                            : change.to
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <p v-if="asking.answer === 'approve'" class="text-sm">
                            {{ asking.approval.effect }}
                        </p>
                        <InputError :message="errors.approval" />
                    </DialogBody>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline"
                                >Cancel</Button
                            >
                        </DialogClose>
                        <Button
                            type="submit"
                            :variant="
                                asking.answer === 'decline'
                                    ? 'destructive'
                                    : 'default'
                            "
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            {{ words[asking.answer].button }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
