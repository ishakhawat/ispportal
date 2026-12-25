<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    ArrowRight,
    Ban,
    Check,
    CircleCheck,
    CircleQuestionMark,
    MessageSquare,
    RotateCcw,
    Tag,
    TriangleAlert,
    Undo2,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import ApprovalController from '@/actions/App/Http/Controllers/Admin/ApprovalController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ListCard from '@/components/ListCard.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import StatusChips from '@/components/StatusChips.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { approvals } from '@/routes/admin';
import type { Paginated, StatusValue } from '@/types';

type Change = {
    label: string;
    from: string | null;
    to: string;
    note?: string | null;
};

type Approval = {
    id: number;
    kind: string;
    action: string;
    subject: string;
    url: string;
    changes: Change[];
    effect: string;
    asked_by: string;
    asked_at: string;
    status: StatusValue;
    decided_by: string | null;
    decided_at: string | null;
    can_approve: boolean;
    can_withdraw: boolean;
};

const props = defineProps<{
    waiting: Paginated<Approval>;
    /** How many of the waiting ones this person may answer. */
    toAnswer: number;
    answered: Paginated<Approval>;
    status: string;
    refundLimit: string;
    bulkLimit: number;
}>();

/** By App\Enums\ApprovalAction value. */
const icons: Record<string, LucideIcon> = {
    refund: Undo2,
    price_change: Tag,
    bulk_suspend: Ban,
    bulk_restore: RotateCcw,
    bulk_sms: MessageSquare,
    bulk_move: ArrowLeftRight,
};

/** These reach many customers at once and cannot simply be taken back. */
const serious = ['bulk_suspend', 'bulk_sms'];

const rules = computed(() => [
    { icon: Tag, text: 'A new price for a package' },
    { icon: Undo2, text: `A refund above ${props.refundLimit}` },
    {
        icon: Ban,
        text: `Suspending or restoring more than ${props.bulkLimit} customers at once`,
    },
    {
        icon: MessageSquare,
        text: `An SMS to more than ${props.bulkLimit} customers`,
    },
    {
        icon: ArrowLeftRight,
        text: `Moving more than ${props.bulkLimit} customers to another package`,
    },
]);

const description = computed(() => {
    if (props.toAnswer) {
        return `${props.toAnswer} ${props.toAnswer === 1 ? 'request waits' : 'requests wait'} for your answer.`;
    }

    return props.waiting.total
        ? 'Your requests wait for someone else.'
        : 'No request waits for an answer.';
});

const chips = [
    { value: 'all', label: 'All' },
    { value: 'approved', label: 'Approved' },
    { value: 'declined', label: 'Declined' },
    { value: 'withdrawn', label: 'Withdrawn' },
];

const status = computed({
    get: () => props.status,
    set: (value) =>
        router.get(
            approvals.url({
                query: { status: value === 'all' ? undefined : value },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        ),
});

/** "Price: ৳3,000 to ৳2,400. POPs: Mirpur (51)" */
const summary = (changes: Change[]) =>
    changes
        .map(({ label, from, to }) =>
            from ? `${label}: ${from} to ${to}` : `${label}: ${to}`,
        )
        .join('. ');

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
            :description="description"
            class="mb-0"
        >
            <Dialog>
                <DialogTrigger as-child>
                    <Button variant="outline" class="max-md:h-11 max-sm:w-full">
                        <CircleQuestionMark aria-hidden="true" />
                        What needs approval
                    </Button>
                </DialogTrigger>
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>What needs approval</DialogTitle>
                        <DialogDescription>
                            These need a second person to say yes. Nobody can
                            approve their own request.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogBody>
                        <ul class="grid gap-3 text-sm">
                            <li
                                v-for="rule in rules"
                                :key="rule.text"
                                class="flex items-center gap-3"
                            >
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"
                                    aria-hidden="true"
                                >
                                    <component :is="rule.icon" class="size-4" />
                                </span>
                                {{ rule.text }}
                            </li>
                        </ul>
                    </DialogBody>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="outline">Close</Button>
                        </DialogClose>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Heading>

        <ul
            v-if="waiting.data.length"
            class="grid gap-4"
            aria-label="Waiting requests"
        >
            <li v-for="approval in waiting.data" :key="approval.id">
                <Card class="gap-0 overflow-hidden py-0 text-sm">
                    <div
                        class="grid grid-cols-[2.5rem_minmax(0,1fr)] gap-x-3 gap-y-3 p-4 sm:px-6 sm:py-5"
                    >
                        <span
                            class="grid size-10 place-items-center rounded-lg bg-primary/10 text-primary"
                            aria-hidden="true"
                        >
                            <component
                                :is="icons[approval.kind]"
                                class="size-5"
                            />
                        </span>
                        <div class="min-w-0 wrap-anywhere">
                            <p class="text-muted-foreground">
                                {{ approval.action }}
                            </p>
                            <h2 class="text-base font-semibold">
                                <Link
                                    :href="approval.url"
                                    class="underline-offset-4 hover:underline"
                                    >{{ approval.subject }}</Link
                                >
                            </h2>
                        </div>
                        <dl
                            class="grid gap-2 max-sm:col-span-full sm:col-start-2"
                        >
                            <div
                                v-for="change in approval.changes"
                                :key="change.label"
                                class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-baseline gap-x-3"
                            >
                                <dt class="text-muted-foreground">
                                    {{ change.label }}
                                </dt>
                                <dd
                                    class="flex flex-wrap items-baseline gap-x-2 wrap-anywhere tabular-nums"
                                >
                                    <template v-if="change.from">
                                        <span class="text-muted-foreground">{{
                                            change.from
                                        }}</span>
                                        <ArrowRight
                                            class="size-4 self-center text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only">to</span>
                                    </template>
                                    <span
                                        :class="
                                            change.note
                                                ? 'text-lg font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ change.to }}</span
                                    >
                                    <span
                                        v-if="change.note"
                                        class="text-muted-foreground"
                                        >{{ change.note }}</span
                                    >
                                </dd>
                            </div>
                        </dl>
                        <p
                            class="flex gap-2 max-sm:col-span-full sm:col-start-2"
                            :class="{
                                'text-muted-foreground': !serious.includes(
                                    approval.kind,
                                ),
                            }"
                        >
                            <TriangleAlert
                                v-if="serious.includes(approval.kind)"
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            {{ approval.effect }}
                        </p>
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 sm:px-6"
                    >
                        <p
                            v-if="approval.can_withdraw"
                            class="text-muted-foreground"
                        >
                            You asked for this {{ approval.asked_at }}. Someone
                            else must approve it.
                        </p>
                        <p
                            v-else
                            class="flex items-center gap-2 text-muted-foreground"
                        >
                            <Avatar class="size-7" aria-hidden="true">
                                <AvatarFallback class="text-xs font-medium">{{
                                    getInitials(approval.asked_by)
                                }}</AvatarFallback>
                            </Avatar>
                            <span
                                ><span class="sr-only">Asked by </span
                                >{{ approval.asked_by }},
                                {{ approval.asked_at }}</span
                            >
                        </p>
                        <div
                            class="flex gap-2 max-sm:w-full max-sm:*:h-11 max-sm:*:flex-1"
                        >
                            <Button
                                v-if="approval.can_withdraw"
                                variant="outline"
                                @click="
                                    asking = { approval, answer: 'withdraw' }
                                "
                            >
                                Withdraw
                                <span class="sr-only">{{
                                    approval.subject
                                }}</span>
                            </Button>
                            <template v-if="approval.can_approve">
                                <Button
                                    variant="outline"
                                    @click="
                                        asking = { approval, answer: 'decline' }
                                    "
                                >
                                    Decline
                                    <span class="sr-only">{{
                                        approval.subject
                                    }}</span>
                                </Button>
                                <Button
                                    @click="
                                        asking = { approval, answer: 'approve' }
                                    "
                                >
                                    <Check aria-hidden="true" />
                                    Approve
                                    <span class="sr-only">{{
                                        approval.subject
                                    }}</span>
                                </Button>
                            </template>
                        </div>
                    </div>
                </Card>
            </li>
        </ul>
        <Card
            v-else
            class="flex-row items-center gap-3 px-4 text-sm text-muted-foreground sm:px-6"
        >
            <CircleCheck
                class="size-5 shrink-0 text-success"
                aria-hidden="true"
            />
            Nothing to answer. New requests appear here.
        </Card>

        <SimplePagination :page="waiting" />

        <ListCard
            title="Answered"
            :empty="
                !answered.data.length &&
                (status === 'all'
                    ? 'No answered requests yet.'
                    : 'No requests here. Try another button.')
            "
            class="mt-2"
        >
            <template #action>
                <StatusChips
                    v-model="status"
                    label="Show answered requests"
                    :chips="chips"
                />
            </template>
            <li
                v-for="approval in answered.data"
                :key="approval.id"
                class="max-sm:flex-wrap"
            >
                <component
                    :is="icons[approval.kind]"
                    class="size-5 shrink-0 text-muted-foreground max-sm:hidden"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1 wrap-anywhere max-sm:basis-full">
                    <Link
                        :href="approval.url"
                        class="font-medium underline-offset-4 hover:underline"
                        >{{ approval.action }}, {{ approval.subject }}</Link
                    >
                    <p class="text-muted-foreground">
                        {{ summary(approval.changes) }}
                    </p>
                    <p class="text-muted-foreground">
                        Asked by {{ approval.asked_by }}
                    </p>
                </div>
                <div
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 sm:shrink-0 sm:flex-col sm:items-end"
                >
                    <StatusBadge
                        :tone="approval.status.tone"
                        :label="approval.status.label"
                    />
                    <span class="text-muted-foreground"
                        >{{ approval.decided_by }},
                        {{ approval.decided_at }}</span
                    >
                </div>
            </li>
        </ListCard>

        <SimplePagination :page="answered" />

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
                                <dd
                                    class="text-right font-medium wrap-anywhere tabular-nums"
                                >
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
