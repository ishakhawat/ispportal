<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Navigation, Phone, TriangleAlert, UserRound } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import Heading from '@/components/Heading.vue';
import JobIcon from '@/components/JobIcon.vue';
import JobPlanDialog from '@/components/JobPlanDialog.vue';
import ListFilters from '@/components/ListFilters.vue';
import SimplePagination from '@/components/SimplePagination.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { directionsUrl } from '@/lib/maps';
import { jobs as index } from '@/routes/admin';
import { show } from '@/routes/admin/jobs';
import type { FieldJobDetails, Paginated, Technician } from '@/types';

type Job = FieldJobDetails & {
    finished: string | null;
    mine: boolean;
    canPlan: boolean;
    customer: {
        name: string;
        phone: string;
        address: string;
        latitude: number | null;
        longitude: number | null;
    };
};

const props = defineProps<{
    jobs: Paginated<Job>;
    counts: { open: number; late: number; free: number };
    filters: { search: string; status: string };
    /** Only sent when the "Give to" window asks for one job. */
    technicians?: Technician[];
}>();

const chips = computed(() => [
    { value: 'open', label: 'To do', count: props.counts.open },
    { value: 'late', label: 'Late', count: props.counts.late },
    { value: 'free', label: 'No technician', count: props.counts.free },
    { value: 'done', label: 'Done' },
    { value: 'cancelled', label: 'Cancelled' },
]);

const description = computed(() => {
    const { open, free } = props.counts;

    if (!open) {
        return 'New connections, repairs and other visits.';
    }

    return free
        ? `${open} to do. ${free} ${free === 1 ? 'has' : 'have'} no technician yet.`
        : `${open} to do.`;
});

const empty = computed(() => {
    if (props.filters.search) {
        return 'No jobs match. Try a shorter search or another button.';
    }

    return props.filters.status === 'open'
        ? 'Nothing to do. To add a job, open a customer and press "Send a technician".'
        : 'No jobs here.';
});

const search = ref(props.filters.search);
const status = ref(props.filters.status);

function reload() {
    router.get(
        index.url({
            query: {
                search: search.value.trim() || undefined,
                status: status.value === 'open' ? undefined : status.value,
            },
        }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(search, reload, { debounce: 300 });
watch(status, reload);

/** The jobs come sorted by day. */
const days = computed(() => {
    const days: (Job['day'] & { jobs: Job[] })[] = [];

    for (const job of props.jobs.data) {
        if (days.at(-1)?.title !== job.day.title) {
            days.push({ ...job.day, jobs: [] });
        }

        days.at(-1)?.jobs.push(job);
    }

    return days;
});

/** A day can go on to the next page, so its jobs are only counted when there is one page. */
const amount = (jobs: Job[]) =>
    props.jobs.last_page === 1
        ? `${jobs.length} ${jobs.length === 1 ? 'job' : 'jobs'}`
        : null;

const loading = ref<number | null>(null);
const giving = ref<{ job: Job; technicians: Technician[] } | null>(null);
const open = ref(false);

function give(job: Job) {
    router.reload({
        only: ['technicians'],
        data: { job: job.id },
        preserveUrl: true,
        onStart: () => (loading.value = job.id),
        onSuccess: () => {
            // Kept here, because the page loses them when a form error comes back.
            giving.value = { job, technicians: props.technicians ?? [] };
            open.value = true;
        },
        onFinish: () => (loading.value = null),
    });
}
</script>

<template>
    <Head title="Technician jobs" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Technician jobs"
            :description="description"
            class="mb-0"
        />

        <ListFilters
            id="job-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Customer name, mobile or ID"
            label="Show jobs"
            :chips="chips"
        />

        <section
            v-for="(day, i) in days"
            :key="day.title"
            class="grid gap-3"
            :aria-labelledby="`day-${i}`"
        >
            <h2
                :id="`day-${i}`"
                class="flex flex-wrap items-center gap-x-2 text-lg font-semibold"
                :class="{ 'text-destructive-foreground': day.jobs[0].late }"
            >
                <TriangleAlert
                    v-if="day.jobs[0].late"
                    class="size-5"
                    aria-hidden="true"
                />
                {{ day.title }}
                <span
                    class="font-sans text-sm font-normal tracking-normal text-muted-foreground"
                    >{{
                        [day.date, amount(day.jobs)].filter(Boolean).join(', ')
                    }}</span
                >
            </h2>
            <Card class="overflow-hidden py-0">
                <ul class="divide-y">
                    <li
                        v-for="job in day.jobs"
                        :key="job.id"
                        class="relative grid grid-cols-[2.25rem_minmax(0,1fr)] items-center gap-x-3 gap-y-3 p-4 text-sm transition-colors focus-within:bg-muted/50 hover:bg-muted/50 md:grid-cols-[2.25rem_minmax(0,1fr)_12rem_13rem]"
                    >
                        <JobIcon :job="job" class="size-9 self-start" />
                        <div class="min-w-0 wrap-anywhere">
                            <h3 class="text-base font-medium">
                                <Link
                                    :href="show(job.id)"
                                    class="outline-none after:absolute after:inset-0 focus-visible:underline"
                                    >{{ job.customer.name }}</Link
                                >
                            </h3>
                            <p class="text-muted-foreground">
                                {{ job.type }}, {{ job.customer.address }}
                            </p>
                            <p v-if="job.result ?? job.note" class="mt-1">
                                {{ job.result ?? job.note }}
                            </p>
                        </div>
                        <div
                            class="col-start-2 flex min-w-0 items-center gap-2 md:col-start-auto"
                        >
                            <Avatar
                                v-if="job.technician"
                                class="size-8"
                                aria-hidden="true"
                            >
                                <AvatarFallback
                                    class="bg-primary/10 text-xs font-medium text-primary"
                                    >{{
                                        getInitials(job.technician)
                                    }}</AvatarFallback
                                >
                            </Avatar>
                            <UserRound
                                v-else
                                class="mx-1.5 size-5 shrink-0"
                                :class="
                                    job.status.value === 'open'
                                        ? 'text-warning'
                                        : 'text-muted-foreground'
                                "
                                aria-hidden="true"
                            />
                            <div class="min-w-0 wrap-anywhere">
                                <span class="sr-only">Technician:</span>
                                <span
                                    :class="{
                                        'text-warning':
                                            !job.technician &&
                                            job.status.value === 'open',
                                    }"
                                    >{{
                                        job.mine
                                            ? 'You'
                                            : (job.technician ??
                                              (job.status.value === 'open'
                                                  ? 'Nobody yet'
                                                  : 'No technician'))
                                    }}</span
                                >
                                <p
                                    v-if="job.late"
                                    class="text-destructive-foreground"
                                >
                                    {{ job.days_late }}
                                    {{ job.days_late === 1 ? 'day' : 'days' }}
                                    late
                                </p>
                                <p
                                    v-else-if="job.finished"
                                    class="text-muted-foreground"
                                >
                                    {{ job.finished }}
                                </p>
                            </div>
                        </div>
                        <!-- On phones the whole row opens the job, and the buttons are as big as a thumb. -->
                        <div
                            v-if="job.status.value === 'open' && job.mine"
                            class="relative z-1 col-span-full grid grid-cols-2 gap-2 md:col-span-1 md:flex md:justify-end"
                        >
                            <Button
                                variant="outline"
                                class="max-md:h-11 md:h-8"
                                as-child
                            >
                                <a :href="`tel:${job.customer.phone}`">
                                    <Phone aria-hidden="true" />
                                    Call
                                    <span class="sr-only">{{
                                        job.customer.name
                                    }}</span>
                                </a>
                            </Button>
                            <Button
                                variant="outline"
                                class="max-md:h-11 md:h-8"
                                as-child
                            >
                                <a
                                    :href="directionsUrl(job.customer)"
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Navigation aria-hidden="true" />
                                    Directions
                                    <span class="sr-only"
                                        >to {{ job.customer.name }} (new
                                        tab)</span
                                    >
                                </a>
                            </Button>
                        </div>
                        <div
                            v-else-if="
                                job.status.value === 'open' && !job.technician
                            "
                            class="relative z-1 col-span-full flex md:col-span-1 md:justify-end"
                        >
                            <Button
                                v-if="job.canPlan"
                                class="max-md:h-11 max-md:w-full md:h-8"
                                :disabled="loading !== null"
                                @click="give(job)"
                            >
                                <Spinner v-if="loading === job.id" />
                                Give to
                                <span class="sr-only"
                                    >a technician: {{ job.customer.name }}</span
                                >
                            </Button>
                            <Form
                                v-else
                                v-bind="FieldJobController.take.form(job.id)"
                                class="max-md:w-full"
                                v-slot="{ processing }"
                            >
                                <Button
                                    type="submit"
                                    class="max-md:h-11 max-md:w-full md:h-8"
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    Take this job
                                    <span class="sr-only">{{
                                        job.customer.name
                                    }}</span>
                                </Button>
                            </Form>
                        </div>
                        <div
                            v-else
                            class="relative z-1 flex justify-end max-md:hidden"
                        >
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="show(job.id)">
                                    Open
                                    <span class="sr-only"
                                        >job of {{ job.customer.name }}</span
                                    >
                                </Link>
                            </Button>
                        </div>
                    </li>
                </ul>
            </Card>
        </section>

        <Card
            v-if="!days.length"
            class="p-8 text-center text-sm text-muted-foreground"
        >
            {{ empty }}
        </Card>

        <SimplePagination :page="jobs" />
    </div>

    <JobPlanDialog
        v-if="giving"
        v-model:open="open"
        title="Give this job to"
        :job="giving.job"
        :customer="giving.job.customer"
        :technicians="giving.technicians"
    />
</template>
