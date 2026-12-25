<script setup lang="ts">
import { Form, Head, router as inertia, usePoll } from '@inertiajs/vue3';
import {
    Download,
    FileSpreadsheet,
    FileUp,
    Router as RouterIcon,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomerImportController from '@/actions/App/Http/Controllers/Admin/CustomerImportController';
import FileDrop from '@/components/FileDrop.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MeterBar from '@/components/MeterBar.vue';
import SelectField from '@/components/SelectField.vue';
import SwitchField from '@/components/SwitchField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Option } from '@/types';

/** This person's latest import. */
type Import = {
    state: 'running' | 'stalled' | 'finished';
    total: number;
    done: number;
    created: number;
    skipped: number;
    failed: number;
    rows: { line: number; name: string; errors: string[] }[];
    /** Lines whose part broke, such as "101–200". */
    lost: string[];
    checked: boolean;
};

const props = defineProps<{
    import: Import | null;
    pops: Option[];
    packages: Option[];
    statuses: Option[];
    routers: Option[];
    router: {
        id: number;
        name: string;
        error: string | null;
        profiles: { name: string; logins: number }[];
        logins: number;
        hidden_passwords?: number;
    } | null;
    maxRows: number;
}>();

const report = computed(() => props.import);
const running = computed(() => report.value?.state === 'running');
const { start, stop } = usePoll(
    2000,
    { only: ['import'] },
    { autoStart: running.value },
);
watch(running, (now) => (now ? start() : stop()));

const file = ref<File | null>(null);
const popId = ref(props.pops.length === 1 ? props.pops[0].value : '');
const packageId = ref('');
const status = ref('active');
const checkCsv = ref(true);

const routerId = ref(props.router ? String(props.router.id) : '');
const reading = ref(false);
const checkRouter = ref(true);
const profilePackages = ref<Record<string, string>>({});

function readRouter() {
    inertia.get(
        CustomerImportController.show.url({
            query: { router: routerId.value },
        }),
        {},
        {
            preserveScroll: true,
            onStart: () => (reading.value = true),
            onFinish: () => (reading.value = false),
        },
    );
}
</script>

<template>
    <Head title="Import customers" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            :level="1"
            title="Import customers"
            description="Bring in the customers you already have. Anyone whose router username or MAC is already here is skipped, so importing the same list twice adds nobody twice."
            class="mb-0"
        />

        <Card v-if="report" class="max-w-5xl">
            <CardHeader>
                <CardTitle aria-live="polite">
                    <template v-if="report.state !== 'finished'">{{
                        report.checked
                            ? 'Checking customers'
                            : 'Adding customers'
                    }}</template>
                    <template v-else>{{
                        report.checked ? 'Check result' : 'Import result'
                    }}</template>
                </CardTitle>
                <CardDescription v-if="report.state !== 'finished'">
                    {{ report.done.toLocaleString() }} of
                    {{ report.total.toLocaleString() }} done.
                    <template v-if="running">
                        You can leave this page, the result will be here.
                    </template>
                </CardDescription>
                <CardDescription v-else>
                    <template v-if="report.checked">
                        Nothing was saved.
                        {{ report.created.toLocaleString() }} can be added,
                        {{ report.skipped.toLocaleString() }} are already here
                        and {{ report.failed.toLocaleString() }} need fixing.
                    </template>
                    <template v-else>
                        {{ report.created.toLocaleString() }} added,
                        {{ report.skipped.toLocaleString() }} already here and
                        skipped, {{ report.failed.toLocaleString() }} not added.
                    </template>
                </CardDescription>
            </CardHeader>
            <CardContent
                v-if="
                    report.state !== 'finished' ||
                    report.lost.length ||
                    report.rows.length
                "
                class="grid gap-3"
            >
                <MeterBar
                    v-if="report.state !== 'finished'"
                    :percent="(report.done / report.total) * 100"
                />
                <Alert v-if="report.state === 'stalled'">
                    <TriangleAlert class="text-warning" aria-hidden="true" />
                    <AlertTitle>The import stopped</AlertTitle>
                    <AlertDescription>
                        Nothing happened for 5 minutes. The background worker on
                        the server is probably not running. When it runs again,
                        the import goes on by itself.
                    </AlertDescription>
                </Alert>
                <Alert v-if="report.lost.length">
                    <TriangleAlert class="text-warning" aria-hidden="true" />
                    <AlertTitle>Some lines were not read</AlertTitle>
                    <AlertDescription>
                        An error stopped lines {{ report.lost.join(', ') }}.
                        Nobody on them was added. Import only those lines again.
                    </AlertDescription>
                </Alert>
                <div
                    v-if="report.rows.length"
                    class="overflow-x-auto rounded-lg border"
                >
                    <Table class="min-w-[36rem]">
                        <TableHeader>
                            <TableRow>
                                <TableHead class="w-20">Line</TableHead>
                                <TableHead class="w-1/4">Name</TableHead>
                                <TableHead>What to fix</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in report.rows"
                                :key="row.line"
                            >
                                <TableCell class="tabular-nums">{{
                                    row.line
                                }}</TableCell>
                                <TableCell class="font-medium">{{
                                    row.name || '—'
                                }}</TableCell>
                                <TableCell>
                                    <ul class="grid gap-1">
                                        <li
                                            v-for="error in row.errors"
                                            :key="error"
                                        >
                                            {{ error }}
                                        </li>
                                    </ul>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <p
                    v-if="report.failed > report.rows.length"
                    class="text-sm text-muted-foreground"
                >
                    Showing the first {{ report.rows.length }} of
                    {{ report.failed.toLocaleString() }}. Fix these and check
                    again to see the rest.
                </p>
            </CardContent>
        </Card>

        <div class="grid max-w-5xl gap-6 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <FileSpreadsheet aria-hidden="true" class="size-5" />
                        From a spreadsheet
                    </CardTitle>
                    <CardDescription>
                        Save it as CSV (UTF-8), up to
                        {{ maxRows.toLocaleString() }} customers. The first row
                        holds the headings: name, phone, email, address,
                        username, password, mac, nid, package, connection_type,
                        status, paid_until (year-month-day, for customers who
                        already paid; only staff who manage billing can set it).
                        Only name, phone and address are needed.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Form
                        v-bind="CustomerImportController.csv.form()"
                        class="grid gap-4"
                        :options="{ preserveScroll: 'errors' }"
                        v-slot="{ errors, processing }"
                    >
                        <Button
                            variant="link"
                            class="h-auto justify-start p-0"
                            as-child
                        >
                            <a :href="CustomerImportController.template.url()">
                                <Download aria-hidden="true" />
                                Download a sample file
                            </a>
                        </Button>
                        <div class="grid gap-2">
                            <Label for="import-file">File</Label>
                            <FileDrop
                                id="import-file"
                                v-model="file"
                                name="file"
                                accept=".csv,text/csv"
                                types="CSV"
                                :max-mb="20"
                                :error="errors.file"
                                required
                                box-class="min-h-32 flex-col gap-1 p-4 text-center text-sm"
                            >
                                <FileUp
                                    aria-hidden="true"
                                    class="size-6 text-primary"
                                />
                                <span
                                    class="max-w-full font-medium break-words"
                                >
                                    {{ file?.name ?? 'Choose a CSV file' }}
                                </span>
                                <span class="text-muted-foreground">
                                    {{
                                        file
                                            ? 'Click or drop to change it'
                                            : 'or drop it here, up to 20 MB'
                                    }}
                                </span>
                            </FileDrop>
                        </div>
                        <SelectField
                            id="import-pop"
                            v-model="popId"
                            label="POP"
                            name="pop_id"
                            :options="pops"
                            :error="errors.pop_id"
                        />
                        <SelectField
                            id="import-package"
                            v-model="packageId"
                            label="Package, when the row has none"
                            name="package_id"
                            :options="packages"
                            :error="errors.package_id"
                        />
                        <SelectField
                            id="import-status"
                            v-model="status"
                            label="Status, when the row has none"
                            name="status"
                            :options="statuses"
                            :error="errors.status"
                        />
                        <SwitchField
                            id="import-check"
                            v-model="checkCsv"
                            label="Check only"
                            name="check_only"
                            description="Report what would happen without adding anyone."
                            :error="errors.check_only"
                        />
                        <InputError :message="errors.import" />
                        <div>
                            <Button
                                type="submit"
                                :disabled="processing || running"
                            >
                                <Spinner v-if="processing || running" />
                                {{ checkCsv ? 'Check file' : 'Import' }}
                            </Button>
                        </div>
                    </Form>
                </CardContent>
            </Card>

            <Card v-if="routers.length">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <RouterIcon aria-hidden="true" class="size-5" />
                        From a MikroTik
                    </CardTitle>
                    <CardDescription>
                        Reads the router's own PPP logins (secrets). Each login
                        keeps its username and password; a phone number and name
                        in its comment are used too. Logins without a phone
                        number are reported, so add one to the comment and
                        import again.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div
                        class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"
                    >
                        <SelectField
                            id="import-router"
                            v-model="routerId"
                            label="Router"
                            :options="routers"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="!routerId || reading"
                            @click="readRouter"
                        >
                            <Spinner v-if="reading" />
                            Read logins
                        </Button>
                    </div>

                    <Alert v-if="router?.error" variant="destructive">
                        <AlertTitle
                            >Could not read {{ router.name }}</AlertTitle
                        >
                        <AlertDescription>{{ router.error }}</AlertDescription>
                    </Alert>

                    <Form
                        v-else-if="router"
                        :key="router.id"
                        v-bind="CustomerImportController.router.form(router.id)"
                        class="grid gap-4"
                        :options="{ preserveScroll: 'errors' }"
                        v-slot="{ errors, processing }"
                    >
                        <p class="text-sm">
                            {{ router.logins.toLocaleString() }} logins on
                            {{ router.name }}. Choose the package for each PPP
                            profile.
                        </p>
                        <Alert v-if="router.hidden_passwords">
                            <AlertTitle>Passwords hidden</AlertTitle>
                            <AlertDescription>
                                The router did not show
                                {{ router.hidden_passwords }} passwords. Those
                                logins are reported, not added: add the
                                sensitive policy to the portal's user group on
                                the router first.
                            </AlertDescription>
                        </Alert>
                        <SelectField
                            v-for="(profile, index) in router.profiles"
                            :id="`import-profile-${index}`"
                            :key="profile.name"
                            v-model="profilePackages[profile.name]"
                            :label="`${profile.name} (${profile.logins} logins)`"
                            :name="`packages[${profile.name}]`"
                            :options="packages"
                            :error="errors[`packages.${profile.name}`]"
                        />
                        <InputError
                            :message="errors.packages ?? errors.import"
                        />
                        <SwitchField
                            id="import-router-check"
                            v-model="checkRouter"
                            label="Check only"
                            name="check_only"
                            description="Report what would happen without adding anyone."
                        />
                        <p class="text-sm text-muted-foreground">
                            The router checks its own logins before RADIUS. Once
                            customers are imported, disable its secrets (<code
                                class="font-mono"
                                >/ppp secret disable [find]</code
                            >) so speed and billing come from the portal.
                        </p>
                        <div>
                            <Button
                                type="submit"
                                :disabled="
                                    processing ||
                                    running ||
                                    !router.profiles.length
                                "
                            >
                                <Spinner v-if="processing || running" />
                                {{ checkRouter ? 'Check logins' : 'Import' }}
                            </Button>
                        </div>
                    </Form>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
