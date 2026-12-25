<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    Ban,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    LocateFixed,
    MapPin,
    MessageSquareText,
    Navigation,
    Phone,
    Wifi,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import FiberPortFields from '@/components/FiberPortFields.vue';
import InputError from '@/components/InputError.vue';
import JobIcon from '@/components/JobIcon.vue';
import JobPlanDialog from '@/components/JobPlanDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { directionsUrl } from '@/lib/maps';
import { jobs as index } from '@/routes/admin';
import { show as showCustomer } from '@/routes/admin/customers';
import type { FiberBoxOption, FieldJobDetails, Technician } from '@/types';

const props = defineProps<{
    job: FieldJobDetails & {
        assigned_to: string;
        finished_at: string | null;
        created_by: string;
    };
    customer: {
        id: number;
        code: string | null;
        name: string;
        phone: string;
        address: string;
        latitude: number | null;
        longitude: number | null;
        pppoe_username: string | null;
        mac_address: string | null;
        package: string;
        pop: string;
        connection_type: string;
        fiber_box_id: number | null;
        fiber_port: number | null;
        drop_length: number | null;
    };
    /** At the customer's POP, with a free port. */
    boxes: FiberBoxOption[];
    /** Finishing this job makes the waiting customer active. */
    turnsOn: boolean;
    canFinish: boolean;
    canTake: boolean;
    canPlan: boolean;
    technicians: Technician[];
}>();

const planning = ref(false);
const cancelling = ref(false);
const isOpen = computed(() => props.job.status.value === 'open');
const badge = computed(() => {
    const { late, days_late, status } = props.job;

    return late
        ? {
              tone: 'danger' as const,
              label: `${days_late} ${days_late === 1 ? 'day' : 'days'} late`,
          }
        : status;
});
const when = computed(() => {
    const { day, due } = props.job;

    // Today and Tomorrow come with a date; other headings do not.
    return day.date ? `${day.title}, ${due}` : (due ?? 'Any day');
});

const place = ref<{ latitude: number; longitude: number } | null>(null);
/** Where the technician stands now, or the saved home. */
const near = computed(() => {
    const { latitude, longitude } = props.customer;

    return (
        place.value ??
        (latitude !== null && longitude !== null
            ? { latitude, longitude }
            : null)
    );
});
const locating = ref(false);
const locationProblem = ref<string>();

function locate() {
    locationProblem.value = undefined;

    if (!('geolocation' in navigator)) {
        locationProblem.value = 'This browser cannot tell where you are.';

        return;
    }

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            place.value = {
                latitude: Number(coords.latitude.toFixed(6)),
                longitude: Number(coords.longitude.toFixed(6)),
            };
            locating.value = false;
        },
        (error) => {
            locationProblem.value =
                error.code === error.PERMISSION_DENIED
                    ? 'Allow location for this site in your browser, then try again.'
                    : 'Your location was not found. Go outside and try again, or finish without it.';
            locating.value = false;
        },
        { enableHighAccuracy: true, timeout: 15000 },
    );
}
</script>

<template>
    <Head :title="`${job.type} #${job.id}`" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Link
            :href="index()"
            class="flex items-center gap-1 self-start text-sm text-muted-foreground underline-offset-4 hover:underline"
        >
            <ChevronLeft class="size-4" aria-hidden="true" />
            Technician jobs
        </Link>

        <header
            class="flex max-w-5xl flex-wrap items-center justify-between gap-4"
        >
            <div class="flex min-w-0 items-center gap-3">
                <JobIcon :job="job" class="size-11 border" />
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1
                            class="text-xl font-semibold tracking-tight wrap-anywhere"
                        >
                            {{ customer.name }}
                        </h1>
                        <StatusBadge :tone="badge.tone" :label="badge.label" />
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ job.type }} #{{ job.id }}, planned by
                        {{ job.created_by }}
                    </p>
                </div>
            </div>
            <div v-if="canPlan" class="flex flex-wrap gap-2">
                <Button variant="outline" @click="planning = true">
                    <CalendarDays aria-hidden="true" />
                    Change plan
                </Button>
                <Button
                    variant="outline"
                    class="text-destructive-foreground"
                    @click="cancelling = true"
                >
                    <Ban aria-hidden="true" />
                    Cancel job
                </Button>
            </div>
        </header>

        <div
            class="grid max-w-5xl items-start gap-4 lg:grid-cols-2 lg:grid-rows-[auto_1fr]"
        >
            <Card>
                <CardHeader>
                    <CardTitle>{{ isOpen ? 'Visit' : badge.label }}</CardTitle>
                    <p
                        v-if="job.finished_at"
                        class="text-sm text-muted-foreground"
                    >
                        {{ job.finished_at }}
                    </p>
                </CardHeader>
                <CardContent class="grid gap-4 text-sm">
                    <p
                        v-if="job.result"
                        class="text-base wrap-anywhere whitespace-pre-line"
                    >
                        {{ job.result }}
                    </p>
                    <dl class="grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-muted-foreground">
                                {{ isOpen ? 'When' : 'Planned for' }}
                            </dt>
                            <dd
                                class="font-medium"
                                :class="{
                                    'text-destructive-foreground': job.late,
                                }"
                            >
                                {{ when }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-muted-foreground">Technician</dt>
                            <dd
                                class="font-medium wrap-anywhere"
                                :class="{
                                    'text-warning': isOpen && !job.technician,
                                }"
                            >
                                {{
                                    job.technician ??
                                    (isOpen ? 'Nobody yet' : 'No technician')
                                }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="job.note"
                        class="flex gap-2 rounded-lg bg-warning/10 p-3"
                    >
                        <MessageSquareText
                            class="mt-0.5 size-4 shrink-0 text-warning"
                            aria-hidden="true"
                        />
                        <p class="min-w-0 wrap-anywhere whitespace-pre-line">
                            <span class="sr-only">Note:</span>
                            {{ job.note }}
                        </p>
                    </div>
                    <Form
                        v-if="canTake"
                        v-bind="FieldJobController.take.form(job.id)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            class="w-full max-md:h-11"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Take this job
                        </Button>
                    </Form>
                </CardContent>
            </Card>

            <!-- In the first column, so on phones it comes before the form. -->
            <Card :class="{ 'lg:col-start-1': isOpen }">
                <CardHeader>
                    <CardTitle>Customer</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4 text-sm">
                    <div>
                        <p class="wrap-anywhere whitespace-pre-line">
                            {{ customer.address }}
                        </p>
                        <p class="text-muted-foreground tabular-nums">
                            {{ customer.phone }}
                        </p>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <Button variant="outline" class="max-md:h-11" as-child>
                            <a :href="`tel:${customer.phone}`">
                                <Phone aria-hidden="true" />
                                Call
                            </a>
                        </Button>
                        <Button variant="outline" class="max-md:h-11" as-child>
                            <a
                                :href="directionsUrl(customer)"
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Navigation aria-hidden="true" />
                                Directions
                                <span class="sr-only">(new tab)</span>
                            </a>
                        </Button>
                    </div>
                    <dl class="grid gap-2">
                        <div
                            v-for="[label, value] in [
                                ['Customer ID', customer.code ?? 'None yet'],
                                ['Package', customer.package],
                                ['POP', customer.pop],
                                [
                                    customer.connection_type,
                                    customer.pppoe_username ??
                                        customer.mac_address ??
                                        'See the customer page',
                                ],
                            ]"
                            :key="label"
                            class="flex justify-between gap-4"
                        >
                            <dt class="text-muted-foreground">{{ label }}</dt>
                            <dd class="text-right font-medium wrap-anywhere">
                                {{ value }}
                            </dd>
                        </div>
                    </dl>
                    <Link
                        :href="showCustomer(customer.id)"
                        class="flex items-center gap-1 self-start justify-self-start font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Open customer page
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                </CardContent>
            </Card>

            <Card
                v-if="canFinish"
                class="lg:col-start-2 lg:row-span-2 lg:row-start-1"
            >
                <CardHeader>
                    <CardTitle>Finish this job</CardTitle>
                </CardHeader>
                <CardContent class="text-sm">
                    <Form
                        v-bind="FieldJobController.finish.form(job.id)"
                        :options="{ preserveScroll: true }"
                        class="grid gap-4"
                        v-slot="{ errors, processing }"
                    >
                        <TextField
                            id="job-result"
                            name="result"
                            label="What did you do?"
                            multiline
                            required
                            maxlength="500"
                            :error="errors.result"
                        />
                        <div class="grid gap-2">
                            <p id="job-place" class="font-medium">
                                Place on the map (optional)
                            </p>
                            <div
                                v-if="place"
                                class="flex items-center gap-2 rounded-md border px-3 py-1"
                                role="status"
                            >
                                <input
                                    type="hidden"
                                    name="latitude"
                                    :value="place.latitude"
                                />
                                <input
                                    type="hidden"
                                    name="longitude"
                                    :value="place.longitude"
                                />
                                <MapPin
                                    class="size-4 shrink-0 text-success"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 flex-1 tabular-nums">
                                    {{ place.latitude }}, {{ place.longitude }}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove location"
                                    @click="place = null"
                                >
                                    <X aria-hidden="true" />
                                </Button>
                            </div>
                            <Button
                                v-else
                                type="button"
                                variant="outline"
                                class="max-md:h-11"
                                aria-describedby="job-place"
                                :disabled="locating"
                                @click="locate"
                            >
                                <Spinner v-if="locating" />
                                <LocateFixed v-else aria-hidden="true" />
                                Save where I am now
                            </Button>
                            <p class="text-muted-foreground">
                                Only press it at the customer's home.
                            </p>
                            <InputError
                                :message="
                                    locationProblem ??
                                    errors.latitude ??
                                    errors.longitude
                                "
                            />
                        </div>
                        <div
                            v-if="boxes.length"
                            class="grid gap-4 sm:grid-cols-2 sm:*:first:col-span-2"
                        >
                            <FiberPortFields
                                :boxes="boxes"
                                :near="near"
                                :saved="customer"
                                :errors="errors"
                            />
                        </div>
                        <p v-if="turnsOn" class="flex gap-2 border-t pt-4">
                            <Wifi
                                class="mt-0.5 size-4 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            This turns the customer's internet on and starts
                            their billing.
                        </p>
                        <!-- One main button: take the job first when nobody has it. -->
                        <Button
                            type="submit"
                            :variant="canTake ? 'outline' : 'default'"
                            class="max-md:h-11"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            {{
                                turnsOn
                                    ? 'Finish and turn on internet'
                                    : 'Finish job'
                            }}
                        </Button>
                    </Form>
                </CardContent>
            </Card>
        </div>
    </div>

    <JobPlanDialog
        v-if="canPlan"
        v-model:open="planning"
        title="Change plan"
        :job="job"
        :customer="customer"
        :technicians="technicians"
        :technician="job.assigned_to"
    />

    <Dialog v-if="canPlan" v-model:open="cancelling">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Cancel this job?</DialogTitle>
                <DialogDescription>
                    Nobody will visit {{ customer.name }}. This cannot be
                    undone, but you can send a technician again from the
                    customer's page.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="FieldJobController.cancel.form(job.id)"
                v-slot="{ processing }"
            >
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline"
                            >Keep the job</Button
                        >
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Cancel job
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
