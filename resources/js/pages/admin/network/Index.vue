<script setup lang="ts">
import { Form, Head, usePoll } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, Plus, RefreshCw, Terminal } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import RouterController from '@/actions/App/Http/Controllers/Admin/RouterController';
import Heading from '@/components/Heading.vue';
import ListTable from '@/components/ListTable.vue';
import SelectField from '@/components/SelectField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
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
import type { Option, StatusValue } from '@/types';

type RouterRow = {
    id: number;
    name: string;
    pop: { id: number; name: string };
    host: string;
    port: number;
    api: string;
    username: string;
    verify_tls: boolean;
    dns_servers: string | null;
    status: StatusValue;
    version: string | null;
    model: string | null;
    cpu_load: number | null;
    sessions: number | null;
    checked: string | null;
    setup: string | null;
};

const props = defineProps<{
    routers: RouterRow[];
    pops: Option[];
    apis: (Option & { port: number })[];
    canManage: boolean;
}>();

// The same pace as the router checks.
usePoll(30000, { only: ['routers'] });

const open = ref(false);
const editing = ref<RouterRow | null>(null);
const popId = ref('');
const verifyTls = ref(false);
const api = ref('');
const port = ref('');

const defaultPort = (value: string) =>
    String(props.apis.find((option) => option.value === value)?.port ?? '');

// Moving between v6 and v7 swaps the port too, unless it was set by hand.
watch(api, (value, previous) => {
    if (previous && port.value === defaultPort(previous)) {
        port.value = defaultPort(value);
    }
});

function openDialog(router: RouterRow | null) {
    editing.value = router;
    popId.value = router
        ? String(router.pop.id)
        : props.pops.length === 1
          ? props.pops[0].value
          : '';
    verifyTls.value = router?.verify_tls ?? false;
    api.value = router?.api ?? props.apis[0].value;
    port.value = router ? String(router.port) : defaultPort(api.value);
    open.value = true;
}

const action = computed(() =>
    editing.value
        ? RouterController.update.form(editing.value.id)
        : RouterController.store.form(),
);

const setupFor = ref<RouterRow | null>(null);
const setupOpen = computed({
    get: () => setupFor.value !== null,
    set: (value) => {
        if (!value) {
            setupFor.value = null;
        }
    },
});
const { copy, copied } = useClipboard();
</script>

<template>
    <Head title="Network & bandwidth" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Network & bandwidth"
            description="MikroTik routers at each POP, checked every 30 seconds."
            class="mb-0"
        >
            <Button v-if="canManage" @click="openDialog(null)">
                <Plus aria-hidden="true" />
                Add router
            </Button>
        </Heading>

        <Card class="overflow-hidden py-0">
            <ListTable class="min-w-[56rem]">
                <TableHeader>
                    <TableRow>
                        <TableHead>Router</TableHead>
                        <TableHead>Address</TableHead>
                        <TableHead>RouterOS</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">CPU</TableHead>
                        <TableHead class="text-right">Sessions</TableHead>
                        <TableHead v-if="canManage">
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="router in routers" :key="router.id">
                        <TableCell>
                            <div class="font-medium">
                                {{ router.name }}
                                <span
                                    v-if="router.model"
                                    class="font-normal text-muted-foreground"
                                    >· {{ router.model }}</span
                                >
                            </div>
                            <div class="text-sm text-muted-foreground">
                                {{ router.pop.name }}
                            </div>
                        </TableCell>
                        <TableCell class="font-mono">{{
                            router.host
                        }}</TableCell>
                        <TableCell data-label="RouterOS">{{
                            router.version ?? '—'
                        }}</TableCell>
                        <TableCell data-top>
                            <StatusBadge
                                :tone="router.status.tone"
                                :label="router.status.label"
                            />
                            <div
                                v-if="router.checked"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ router.checked }}
                            </div>
                        </TableCell>
                        <TableCell
                            data-label="CPU"
                            class="text-right tabular-nums"
                            :class="{
                                'font-medium text-warning':
                                    router.status.value === 'high_load',
                            }"
                        >
                            {{
                                router.cpu_load === null
                                    ? '—'
                                    : `${router.cpu_load}%`
                            }}
                        </TableCell>
                        <TableCell
                            data-label="Sessions"
                            class="text-right tabular-nums"
                        >
                            {{ router.sessions?.toLocaleString() ?? '—' }}
                        </TableCell>
                        <TableCell v-if="canManage">
                            <div class="flex justify-end gap-2">
                                <Form
                                    v-bind="
                                        RouterController.check.form(router.id)
                                    "
                                    :options="{ preserveScroll: true }"
                                    v-slot="{ processing }"
                                >
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        :disabled="processing"
                                    >
                                        <Spinner v-if="processing" />
                                        <RefreshCw v-else aria-hidden="true" />
                                        Check
                                        <span class="sr-only">{{
                                            router.name
                                        }}</span>
                                    </Button>
                                </Form>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="setupFor = router"
                                >
                                    <Terminal aria-hidden="true" />
                                    Setup
                                    <span class="sr-only">{{
                                        router.name
                                    }}</span>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openDialog(router)"
                                >
                                    Edit
                                    <span class="sr-only">{{
                                        router.name
                                    }}</span>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty
                        v-if="!routers.length"
                        :colspan="canManage ? 7 : 6"
                    >
                        No routers yet. Add the MikroTik at each POP so
                        customers can get online.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <p class="text-sm text-muted-foreground">
            The portal reaches routers only on the management VPN, through the
            REST API on RouterOS v7 or the API over TLS on v6. After adding a
            router, run its setup commands on it and reload FreeRADIUS so it
            accepts the new router.
        </p>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editing ? `Edit router: ${editing.name}` : 'Add router'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Saving checks the router straight away.
                </DialogDescription>
            </DialogHeader>
            <!-- Keyed so the fields start fresh for each router. -->
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="action"
                class="grid gap-4 sm:grid-cols-2"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <TextField
                    id="router-name"
                    label="Name"
                    name="name"
                    :default-value="editing?.name"
                    :error="errors.name"
                    required
                    maxlength="60"
                    placeholder="NAS-01"
                />
                <SelectField
                    id="router-pop"
                    v-model="popId"
                    label="POP"
                    name="pop_id"
                    :options="pops"
                    :error="errors.pop_id"
                />
                <TextField
                    id="router-host"
                    label="Management address"
                    name="host"
                    :default-value="editing?.host"
                    :error="errors.host"
                    hint="Its address on the management VPN."
                    required
                    inputmode="decimal"
                    autocomplete="off"
                    placeholder="10.0.1.1"
                />
                <SelectField
                    id="router-api"
                    v-model="api"
                    label="RouterOS"
                    name="api"
                    :options="apis"
                    :error="errors.api"
                />
                <TextField
                    id="router-port"
                    v-model="port"
                    label="API port"
                    name="port"
                    type="number"
                    :error="errors.port"
                    required
                    min="1"
                    max="65535"
                />
                <TextField
                    id="router-username"
                    label="API username"
                    name="username"
                    :default-value="editing?.username ?? 'portal'"
                    :error="errors.username"
                    required
                    maxlength="64"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                />
                <TextField
                    id="router-password"
                    label="API password"
                    name="password"
                    type="password"
                    :error="errors.password"
                    :hint="
                        editing
                            ? 'Leave blank to keep the current password.'
                            : undefined
                    "
                    :required="!editing"
                    maxlength="128"
                    autocomplete="new-password"
                />
                <div class="sm:col-span-2">
                    <TextField
                        id="router-dns"
                        label="DNS servers for customers"
                        name="dns_servers"
                        :default-value="
                            editing?.dns_servers?.replace(',', ', ')
                        "
                        :error="errors.dns_servers"
                        hint="Up to two, such as 1.1.1.1, 8.8.8.8. Saving sends them to every PPP profile and DHCP network. Leave blank to keep the router's own setting."
                        inputmode="decimal"
                        autocomplete="off"
                        maxlength="40"
                    />
                </div>
                <div class="sm:col-span-2">
                    <SwitchField
                        id="router-verify-tls"
                        v-model="verifyTls"
                        label="Router has a trusted certificate"
                        name="verify_tls"
                        description="Leave off for the self-signed certificate the setup commands create."
                        :error="errors.verify_tls"
                    />
                </div>
                <DialogFooter class="sm:col-span-2">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ editing ? 'Save and check' : 'Add and check' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="setupOpen">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Set up {{ setupFor?.name }}</DialogTitle>
                <DialogDescription>
                    Paste these into the router's terminal once. They hold its
                    RADIUS secret: do not share them.
                </DialogDescription>
            </DialogHeader>
            <pre
                class="max-h-80 overflow-auto rounded-md bg-muted p-3 font-mono text-xs leading-relaxed"
                >{{ setupFor?.setup }}</pre>
            <DialogFooter>
                <Button variant="outline" @click="copy(setupFor?.setup ?? '')">
                    <Check v-if="copied" aria-hidden="true" />
                    <Copy v-else aria-hidden="true" />
                    {{ copied ? 'Copied' : 'Copy commands' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
