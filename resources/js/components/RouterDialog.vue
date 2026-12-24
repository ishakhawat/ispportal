<script setup lang="ts">
import { Form, useForm, useHttp, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleMinus,
    CircleX,
    ShieldCheck,
    TriangleAlert,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import RouterController from '@/actions/App/Http/Controllers/Admin/RouterController';
import ChoiceCards from '@/components/ChoiceCards.vue';
import CopyBlock from '@/components/CopyBlock.vue';
import NetworkSettingsHint from '@/components/NetworkSettingsHint.vue';
import SelectField from '@/components/SelectField.vue';
import SwitchField from '@/components/SwitchField.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    DialogBody,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { Option, RouterConnection, RouterRow, RouterStep } from '@/types';

/**
 * Add or edit a router, copy the commands that connect it, then check the connection.
 * The commands hold the router's password: they are fetched when shown and live only here.
 */
const props = defineProps<{
    /** Null: a new one. */
    router: RouterRow | null;
    pops: Option[];
    apis: (Option & { port: number })[];
    connections: RouterConnection[];
}>();

const open = defineModel<boolean>('open', { required: true });
const step = defineModel<RouterStep>('step', { required: true });
const emit = defineEmits<{
    saved: [id: number];
    /** Something is missing in Network settings; true when it is for WireGuard. */
    settings: [wireguard: boolean];
}>();

const page = usePage();
const steps: { value: RouterStep; label: string }[] = [
    { value: 'details', label: 'Details' },
    { value: 'commands', label: 'Commands' },
    { value: 'check', label: 'Check' },
];

const defaultPort = (value: string) =>
    String(props.apis.find((option) => option.value === value)?.port ?? '');

const isReady = (value: string) =>
    !props.connections.find((way) => way.value === value)?.missing.length;

const connection = ref(
    props.router?.connection.value ??
        (isReady('wireguard') ? 'wireguard' : 'lan'),
);
const popId = ref(
    props.router
        ? String(props.router.pop.id)
        : props.pops.length === 1
          ? props.pops[0].value
          : '',
);
const api = ref(props.router?.api ?? props.apis[0].value);
const port = ref(
    props.router ? String(props.router.port) : defaultPort(api.value),
);
const verifyTls = ref(props.router?.verify_tls ?? false);
const newCertificate = ref(false);

// Moving between v6 and v7 swaps the port too, unless it was set by hand.
watch(api, (value, previous) => {
    if (port.value === defaultPort(previous)) {
        port.value = defaultPort(value);
    }
});

const missing = computed(
    () =>
        props.connections.find((way) => way.value === connection.value)
            ?.missing ?? [],
);
const needsNewer = computed(
    () => connection.value === 'wireguard' && api.value !== 'rest',
);

function saved() {
    const id = (page.flash as { router_commands?: number }).router_commands;

    if (id === undefined) {
        open.value = false;

        return;
    }

    emit('saved', id);
    step.value = 'commands';
}

type Setup = {
    missing: string[];
    commands: string | null;
    server: string | null;
    needs_code: boolean;
};

const http = useHttp();
const setup = ref<Setup | null>(null);
const setupFailed = ref(false);

async function loadSetup() {
    if (!props.router) {
        return;
    }

    setup.value = null;
    setupFailed.value = false;

    try {
        setup.value = (await http.submit(
            RouterController.setup(props.router.id),
        )) as Setup;
    } catch {
        setupFailed.value = true;
    }
}

const form = useForm({ code: '' });
const serverText = computed(
    () =>
        setup.value?.server?.replace(
            '<code>',
            () => form.code.trim() || '<code>',
        ) ?? '',
);

type Result = { ok: boolean | null; title: string; detail: string };

const results = computed(() => {
    const check = (
        page.flash as { router_check?: { id: number; checks: Result[] } }
    ).router_check;

    return check?.id === props.router?.id ? check?.checks : undefined;
});
const allFine = computed(() => results.value?.every((result) => result.ok));

function check() {
    if (!props.router) {
        return;
    }

    form.submit(RouterController.check(props.router.id), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            step.value = 'check';
        },
        onError: () => (step.value = 'commands'),
    });
}

const looks = (ok: boolean | null) =>
    ok === null
        ? { icon: CircleMinus, class: 'text-muted-foreground' }
        : ok
          ? { icon: CircleCheck, class: 'text-success' }
          : { icon: CircleX, class: 'text-destructive-foreground' };

const title = computed(
    () =>
        ({
            details: props.router ? `Edit ${props.router.name}` : 'Add router',
            commands: `Connect ${props.router?.name}`,
            check: `Check ${props.router?.name}`,
        })[step.value],
);

watch(step, async (value) => {
    await nextTick();
    document.getElementById('router-dialog-title')?.focus();

    if (value === 'commands') {
        await loadSetup();
    }
});

// Network settings were saved over this popup: the commands may be ready now.
watch(
    () => props.connections,
    () => {
        if (step.value === 'commands' && setup.value?.missing.length) {
            void loadSetup();
        }
    },
);

// Nothing secret stays in the page once the popup is closed.
watch(open, () => (setup.value = null));

onMounted(() => {
    if (step.value === 'commands') {
        void loadSetup();
    } else if (step.value === 'check') {
        check();
    }
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle
                    id="router-dialog-title"
                    tabindex="-1"
                    class="outline-none"
                    >{{ title }}</DialogTitle
                >
                <DialogDescription class="sr-only">
                    Save the details, run the commands on the router, then check
                    the connection.
                </DialogDescription>
                <ol
                    class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground"
                >
                    <li
                        v-for="(item, index) in steps"
                        :key="item.value"
                        :aria-current="item.value === step ? 'step' : undefined"
                        class="aria-[current=step]:font-medium aria-[current=step]:text-foreground"
                    >
                        {{ index + 1 }}. {{ item.label }}
                    </li>
                </ol>
            </DialogHeader>

            <Form
                v-if="step === 'details'"
                v-bind="
                    router
                        ? RouterController.update.form(router.id)
                        : RouterController.store.form()
                "
                :options="{ preserveScroll: true }"
                @success="saved"
                v-slot="{ errors, processing }"
            >
                <DialogBody class="sm:grid-cols-2">
                    <fieldset class="grid min-w-0 gap-2 sm:col-span-full">
                        <legend class="mb-2 text-sm font-medium">
                            How do the portal and this router reach each other?
                        </legend>
                        <ChoiceCards
                            v-model="connection"
                            name="connection"
                            :options="connections"
                            :error="errors.connection"
                        />
                    </fieldset>

                    <div
                        class="flex items-start gap-2 text-sm sm:col-span-full"
                        role="status"
                    >
                        <template v-if="missing.length">
                            <TriangleAlert
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            <NetworkSettingsHint
                                :missing="missing"
                                @open="
                                    emit('settings', connection === 'wireguard')
                                "
                            />
                        </template>
                        <template v-else-if="needsNewer">
                            <TriangleAlert
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            WireGuard needs RouterOS 7. Update the router, or
                            choose another way.
                        </template>
                        <template v-else-if="connection === 'public'">
                            <TriangleAlert
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            Less safe than a VPN: customer logins travel over
                            the internet without full encryption. The router
                            lets in only your server.
                        </template>
                        <template v-else>
                            <ShieldCheck
                                class="mt-0.5 size-4 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            {{
                                connection === 'wireguard'
                                    ? 'The router calls your server through an encrypted tunnel, so it needs no public IP and no open port.'
                                    : 'No VPN is needed. The router lets in only your server.'
                            }}
                        </template>
                    </div>

                    <TextField
                        id="router-name"
                        label="Name"
                        name="name"
                        :default-value="router?.name"
                        :error="errors.name"
                        required
                        maxlength="60"
                        placeholder="MRP-BRAS-1"
                    />
                    <SelectField
                        id="router-pop"
                        v-model="popId"
                        label="POP"
                        name="pop_id"
                        :options="pops"
                        :error="errors.pop_id"
                    />
                    <SelectField
                        id="router-api"
                        v-model="api"
                        label="RouterOS"
                        name="api"
                        :options="apis"
                        :error="errors.api"
                    />
                    <div
                        v-if="connection === 'wireguard'"
                        class="grid content-start gap-2 text-sm"
                    >
                        <span class="font-medium">VPN address</span>
                        <span
                            v-if="router?.connection.value === 'wireguard'"
                            class="font-mono"
                            >{{ router.host }}</span
                        >
                        <span v-else class="text-muted-foreground"
                            >The portal picks the next free one.</span
                        >
                    </div>
                    <TextField
                        v-else
                        id="router-host"
                        :key="connection"
                        :label="
                            connection === 'public'
                                ? 'Router public IP'
                                : 'Router private IP'
                        "
                        name="host"
                        :default-value="
                            router?.connection.value === connection
                                ? router.host
                                : undefined
                        "
                        :error="errors.host"
                        :hint="
                            connection === 'public'
                                ? 'It must never change.'
                                : 'The address your server uses to reach it.'
                        "
                        required
                        inputmode="decimal"
                        autocomplete="off"
                        :placeholder="
                            connection === 'public' ? undefined : '10.0.1.1'
                        "
                    />

                    <details
                        class="min-w-0 sm:col-span-full"
                        :open="
                            Boolean(
                                errors.port ||
                                errors.username ||
                                errors.password ||
                                errors.dns_servers ||
                                errors.verify_tls,
                            ) || undefined
                        "
                    >
                        <summary
                            class="cursor-pointer rounded-sm py-2 text-sm font-medium outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            More settings
                        </summary>
                        <div class="grid gap-4 pt-2 sm:grid-cols-2">
                            <TextField
                                id="router-username"
                                label="API username"
                                name="username"
                                :default-value="router?.username ?? 'portal'"
                                :error="errors.username"
                                hint="A user only for the portal. The commands create it."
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
                                    router
                                        ? 'Leave blank to keep the current password.'
                                        : 'Leave blank and the portal makes a strong one.'
                                "
                                maxlength="128"
                                autocomplete="new-password"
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
                                id="router-dns"
                                label="DNS servers for customers"
                                name="dns_servers"
                                :default-value="
                                    router?.dns_servers?.replace(',', ', ')
                                "
                                :error="errors.dns_servers"
                                hint="Up to two, such as 1.1.1.1, 8.8.8.8. They go to every PPP profile and DHCP network. Leave blank to keep the router's own setting."
                                inputmode="decimal"
                                autocomplete="off"
                                maxlength="40"
                            />
                            <div class="grid gap-4 sm:col-span-full">
                                <SwitchField
                                    id="router-verify-tls"
                                    v-model="verifyTls"
                                    label="Router has a trusted certificate"
                                    name="verify_tls"
                                    description="Leave off for the certificate the commands create: the portal then accepts only that one."
                                    :error="errors.verify_tls"
                                />
                                <SwitchField
                                    v-if="router && !verifyTls"
                                    id="router-new-certificate"
                                    v-model="newCertificate"
                                    label="The router has a new certificate"
                                    name="new_certificate"
                                    description="Turn on only if someone made a new one on the router, or the router was replaced."
                                    :error="errors.new_certificate"
                                />
                            </div>
                        </div>
                    </details>
                </DialogBody>
                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="
                            processing ||
                            needsNewer ||
                            (missing.length > 0 && connection !== 'lan')
                        "
                    >
                        <Spinner v-if="processing" />
                        {{ router ? 'Save changes' : 'Save and show commands' }}
                    </Button>
                </DialogFooter>
            </Form>

            <template v-else-if="step === 'commands'">
                <DialogBody>
                    <p v-if="setupFailed" role="alert" class="text-sm">
                        The commands could not be loaded.
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="ml-2"
                            @click="loadSetup"
                            >Try again</Button
                        >
                    </p>
                    <p
                        v-else-if="!setup"
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                        role="status"
                    >
                        <Spinner /> Loading the commands…
                    </p>
                    <p
                        v-else-if="!setup.commands"
                        class="flex items-start gap-2 text-sm"
                    >
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0 text-warning"
                            aria-hidden="true"
                        />
                        <NetworkSettingsHint
                            :missing="setup.missing"
                            @open="emit('settings', connection === 'wireguard')"
                        />
                    </p>
                    <ol
                        v-else
                        class="grid min-w-0 list-inside list-decimal gap-5 text-sm marker:font-medium"
                    >
                        <li class="min-w-0">
                            <span class="font-medium"
                                >Paste this into the router's terminal</span
                            >
                            <p class="mt-1 mb-2 text-muted-foreground">
                                In WinBox, open New Terminal, turn on Safe Mode
                                (Ctrl+X) and paste. When it is done, press
                                Ctrl+X again to keep the changes: closing the
                                window first undoes them. The router's password
                                is inside, so share it with nobody. You can run
                                it again.
                            </p>
                            <CopyBlock
                                label="Router commands"
                                :text="setup.commands"
                            />
                        </li>
                        <li
                            v-if="router?.connection.value !== 'lan'"
                            class="min-w-0"
                        >
                            <span class="font-medium">{{
                                setup.needs_code
                                    ? 'Copy the code the router prints last'
                                    : 'If the router printed a new code, copy it here'
                            }}</span>
                            <div class="mt-2">
                                <TextField
                                    id="router-code"
                                    v-model="form.code"
                                    class="font-mono"
                                    label="Code from the router"
                                    :error="form.errors.code"
                                    hint="With it the portal recognises your router and no other."
                                    autocomplete="off"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    maxlength="100"
                                />
                            </div>
                        </li>
                        <li v-if="serverText" class="min-w-0">
                            <span class="font-medium">{{
                                router?.connection.value === 'wireguard'
                                    ? 'Add this to WireGuard on your server'
                                    : 'Let this router in on your server'
                            }}</span>
                            <p class="mt-1 mb-2 text-muted-foreground">
                                <template
                                    v-if="
                                        router?.connection.value === 'wireguard'
                                    "
                                >
                                    Put it at the end of
                                    <code>/etc/wireguard/wg0.conf</code>, then
                                    run
                                    <code
                                        >sudo systemctl reload
                                        wg-quick@wg0</code
                                    >.
                                </template>
                                <template v-else>
                                    Run it where FreeRADIUS runs. It opens the
                                    RADIUS ports for this router only.
                                </template>
                            </p>
                            <CopyBlock
                                :label="
                                    router?.connection.value === 'wireguard'
                                        ? 'WireGuard block'
                                        : 'Server command'
                                "
                                :text="serverText"
                            />
                        </li>
                        <li class="min-w-0">
                            <span class="font-medium">Restart FreeRADIUS</span>
                            <p class="mt-1 mb-2 text-muted-foreground">
                                It reads the list of routers only when it
                                starts.
                            </p>
                            <CopyBlock
                                label="Server command"
                                text="sudo systemctl restart freeradius"
                            />
                        </li>
                    </ol>
                </DialogBody>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="step = 'details'"
                        >Back</Button
                    >
                    <Button
                        type="button"
                        :disabled="
                            form.processing ||
                            !setup?.commands ||
                            (setup.needs_code && !form.code.trim())
                        "
                        @click="check"
                    >
                        <Spinner v-if="form.processing" />
                        Check connection
                    </Button>
                </DialogFooter>
            </template>

            <template v-else>
                <DialogBody>
                    <p
                        v-if="form.processing"
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                        role="status"
                    >
                        <Spinner /> Asking the router. This can take a few
                        seconds…
                    </p>
                    <p v-else-if="!results" role="alert" class="text-sm">
                        The check did not finish. Try again.
                    </p>
                    <template v-else>
                        <p class="text-sm" role="status">
                            {{
                                allFine
                                    ? 'Everything works.'
                                    : 'Something needs you. Fix the first problem, then check again.'
                            }}
                        </p>
                        <ul class="grid min-w-0 gap-4 text-sm">
                            <li
                                v-for="result in results"
                                :key="result.title"
                                class="flex items-start gap-3"
                            >
                                <component
                                    :is="looks(result.ok).icon"
                                    class="size-5 shrink-0"
                                    :class="looks(result.ok).class"
                                    aria-hidden="true"
                                />
                                <span class="grid min-w-0 gap-0.5">
                                    <span class="font-medium"
                                        >{{ result.title
                                        }}<span
                                            v-if="result.ok === null"
                                            class="font-normal text-muted-foreground"
                                            >: not tried</span
                                        ></span
                                    >
                                    <span
                                        class="wrap-anywhere text-muted-foreground"
                                        >{{ result.detail }}</span
                                    >
                                </span>
                            </li>
                        </ul>
                    </template>
                </DialogBody>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="step = 'commands'"
                        >Setup commands</Button
                    >
                    <Button
                        type="button"
                        :variant="allFine ? 'outline' : 'default'"
                        :disabled="form.processing"
                        @click="check"
                        >Check again</Button
                    >
                    <Button v-if="allFine" type="button" @click="open = false"
                        >Done</Button
                    >
                </DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
