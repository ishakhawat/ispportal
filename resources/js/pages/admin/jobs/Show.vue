<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { LocateFixed, Navigation, Phone, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldJobController from '@/actions/App/Http/Controllers/Admin/FieldJobController';
import FiberPortFields from '@/components/FiberPortFields.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import JobPlanFields from '@/components/JobPlanFields.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { directionsUrl } from '@/lib/maps';
import { show as showCustomer } from '@/routes/admin/customers';
import type { FiberBoxOption, FieldJobSummary, Option } from '@/types';

const props = defineProps<{
    job: FieldJobSummary & {
        assigned_to: string;
        due_on: string | null;
        note: string | null;
        result: string | null;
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
    technicians: Option[];
}>();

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
        <Heading
            :level="1"
            :title="`${job.type} #${job.id}`"
            :description="`Planned by ${job.created_by}`"
            class="mb-0"
        >
            <StatusBadge
                :tone="job.late ? 'danger' : job.status.tone"
                :label="job.late ? 'Late' : job.status.label"
            />
        </Heading>

        <div class="grid max-w-5xl items-start gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>
                        <Link
                            :href="showCustomer(customer.id)"
                            class="underline-offset-4 hover:underline"
                            >{{ customer.name }}</Link
                        >
                    </CardTitle>
                    <CardDescription>{{ customer.code }}</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 text-sm">
                    <p class="whitespace-pre-line">{{ customer.address }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" as-child>
                            <a :href="`tel:${customer.phone}`">
                                <Phone aria-hidden="true" />
                                {{ customer.phone }}
                            </a>
                        </Button>
                        <Button variant="outline" as-child>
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
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-muted-foreground">Package</dt>
                            <dd class="font-medium">{{ customer.package }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">POP</dt>
                            <dd class="font-medium">{{ customer.pop }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                {{ customer.connection_type }}
                            </dt>
                            <dd class="font-medium break-all">
                                {{
                                    customer.pppoe_username ??
                                    customer.mac_address ??
                                    'See the customer page'
                                }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Visit</CardTitle>
                    <CardDescription>
                        {{ job.technician ?? 'Not taken yet'
                        }}<template v-if="job.due">, {{ job.due }}</template>
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4 text-sm">
                    <p v-if="job.note" class="whitespace-pre-line">
                        {{ job.note }}
                    </p>
                    <div v-if="job.finished_at">
                        <p class="text-muted-foreground">
                            {{ job.status.label }} {{ job.finished_at }}
                        </p>
                        <p v-if="job.result" class="whitespace-pre-line">
                            {{ job.result }}
                        </p>
                    </div>
                    <Form
                        v-if="canTake"
                        v-bind="FieldJobController.take.form(job.id)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Take this job
                        </Button>
                    </Form>
                    <Form
                        v-if="canFinish"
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
                            :hint="
                                turnsOn
                                    ? 'Finishing turns this customer\'s internet on and starts their billing.'
                                    : undefined
                            "
                            :error="errors.result"
                        />
                        <div class="grid justify-items-start gap-2">
                            <div
                                v-if="place"
                                class="flex items-center gap-2"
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
                                <span class="tabular-nums">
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
                                :disabled="locating"
                                @click="locate"
                            >
                                <Spinner v-if="locating" />
                                <LocateFixed v-else aria-hidden="true" />
                                Save this place on the map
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
                            class="grid gap-4 sm:grid-cols-2"
                        >
                            <FiberPortFields
                                :boxes="boxes"
                                :near="near"
                                :saved="customer"
                                :errors="errors"
                            />
                        </div>
                        <Button
                            type="submit"
                            class="justify-self-start"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Finish job
                        </Button>
                    </Form>
                </CardContent>
            </Card>

            <Card v-if="canPlan" class="lg:col-start-2">
                <CardHeader>
                    <CardTitle>Change the plan</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <Form
                        v-bind="FieldJobController.update.form(job.id)"
                        :options="{ preserveScroll: true }"
                        class="grid gap-4"
                        v-slot="{ errors, processing }"
                    >
                        <JobPlanFields
                            :technicians="technicians"
                            :errors="errors"
                            :technician="job.assigned_to"
                            :due-on="job.due_on"
                            :note="job.note"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Save changes
                        </Button>
                    </Form>
                    <Form
                        v-bind="FieldJobController.cancel.form(job.id)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                        >
                            Cancel this job
                        </Button>
                    </Form>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
