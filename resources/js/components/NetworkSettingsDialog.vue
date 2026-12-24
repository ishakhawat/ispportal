<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import {
    ChevronDown,
    CircleCheck,
    CircleDashed,
    Eye,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import CopyBlock from '@/components/CopyBlock.vue';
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
import type { NetworkSettings, RouterConnection } from '@/types';

/** This server's addresses, which the setup commands of every router use. */
const props = defineProps<{
    settings: NetworkSettings;
    connections: RouterConnection[];
    canManage: boolean;
    /** Opened to set up WireGuard, so its part starts open. */
    wireguard: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const address = ref(props.settings.wireguard_address ?? '');
const port = ref(String(props.settings.wireguard_port));
const radiusElsewhere = ref(props.settings.radius_address !== null);
const wireguardOpen = ref(
    props.wireguard ||
        (!!address.value && !props.settings.wireguard_public_key),
);

/** Routers may already trust the addresses saved before. */
const wasSet =
    props.settings.portal_address !== null ||
    props.settings.public_address !== null;
const radiusMoved = computed(
    () => radiusElsewhere.value !== (props.settings.radius_address !== null),
);

/** Safe to run again: an existing wg0.conf, with its private key and routers, stays. */
const serverCommands = computed(() => {
    // One chain, so nothing pasted lands in the password question of sudo.
    // Only digits, dots and a slash may reach a command that runs as root.
    const network = /^[\d.]+\/\d+$/.test(address.value.trim())
        ? address.value.trim()
        : '10.99.0.1/24';
    const listen = /^\d+$/.test(port.value) ? port.value : '51820';

    return [
        'sudo apt install -y wireguard',
        `sudo sh -c '[ -e /etc/wireguard/wg0.conf ] || (umask 077; printf "[Interface]\\nAddress = ${network}\\nListenPort = ${listen}\\nPrivateKey = %s\\n" "$(wg genkey)" > /etc/wireguard/wg0.conf)'`,
        'sudo systemctl enable --now wg-quick@wg0',
        `sudo ufw allow ${listen}/udp`,
        'sudo ufw allow in on wg0 to any port 1812,1813 proto udp',
        'sudo wg show wg0 public-key',
    ].join(' && \\\n');
});

/** An error must not stay hidden in the closed part. */
function showErrors(errors: Record<string, string>) {
    if (Object.keys(errors).some((field) => field.startsWith('wireguard_'))) {
        wireguardOpen.value = true;
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Network settings</DialogTitle>
                <DialogDescription>
                    The addresses of this server. Routers use them to know whom
                    to trust.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="SettingsController.update.form('network')"
                :options="{ preserveScroll: true }"
                @success="open = false"
                @error="showErrors"
                v-slot="{ errors, processing, isDirty }"
            >
                <DialogBody class="gap-6">
                    <p v-if="!canManage" class="flex items-start gap-2 text-sm">
                        <Eye
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        You can see these settings but not change them.
                    </p>

                    <section class="grid gap-2">
                        <h3 class="text-sm font-medium">
                            Ways to connect a router
                        </h3>
                        <ul
                            class="grid divide-y rounded-lg border bg-muted/50 text-sm sm:grid-cols-3 sm:divide-x sm:divide-y-0"
                        >
                            <li
                                v-for="way in connections"
                                :key="way.value"
                                class="flex min-w-0 items-start gap-2 p-3"
                            >
                                <component
                                    :is="
                                        way.missing.length
                                            ? CircleDashed
                                            : CircleCheck
                                    "
                                    class="mt-0.5 size-4 shrink-0"
                                    :class="
                                        way.missing.length
                                            ? 'text-muted-foreground'
                                            : 'text-success'
                                    "
                                    aria-hidden="true"
                                />
                                <span
                                    class="grid min-w-0 flex-1 gap-x-3 gap-y-0.5 max-sm:grid-cols-[auto_minmax(0,1fr)] max-sm:*:last:text-right"
                                >
                                    <span class="font-medium">{{
                                        way.label
                                    }}</span>
                                    <span
                                        :class="
                                            way.missing.length
                                                ? 'text-muted-foreground'
                                                : 'text-success'
                                        "
                                        >{{
                                            way.missing.length
                                                ? `Needs ${way.missing.join(', ')}`
                                                : 'Ready'
                                        }}</span
                                    >
                                </span>
                            </li>
                        </ul>
                    </section>

                    <!-- min-w-0: a fieldset is never narrower than its content by default. -->
                    <fieldset
                        :disabled="!canManage"
                        class="grid min-w-0 gap-6 sm:grid-cols-2 sm:gap-x-4"
                    >
                        <TextField
                            id="network-portal"
                            label="Portal private IP"
                            name="portal_address"
                            placeholder="10.0.0.5"
                            inputmode="decimal"
                            autocomplete="off"
                            :default-value="settings.portal_address ?? ''"
                            hint="For routers on the same network. Run hostname -I on the server to see it."
                            :error="errors.portal_address"
                        />
                        <TextField
                            id="network-public"
                            label="Public IP"
                            name="public_address"
                            inputmode="decimal"
                            autocomplete="off"
                            :default-value="settings.public_address ?? ''"
                            hint="For routers in other places. The server's fixed address on the internet."
                            :error="errors.public_address"
                        />

                        <div class="grid gap-4 sm:col-span-full">
                            <SwitchField
                                id="network-radius-elsewhere"
                                v-model="radiusElsewhere"
                                label="FreeRADIUS runs on another server"
                                name="radius_elsewhere"
                                description="Leave off when it runs on this server too."
                            />
                            <TextField
                                v-if="radiusElsewhere"
                                id="network-radius"
                                label="FreeRADIUS private IP"
                                name="radius_address"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                                :default-value="settings.radius_address ?? ''"
                                hint="Only routers on the same network can use another server."
                                :error="errors.radius_address"
                            />
                            <input
                                v-else
                                type="hidden"
                                name="radius_address"
                                value=""
                            />
                        </div>

                        <details
                            class="group min-w-0 rounded-lg border sm:col-span-full"
                            :open="wireguardOpen"
                            @toggle="
                                wireguardOpen = (
                                    $event.target as HTMLDetailsElement
                                ).open
                            "
                        >
                            <summary
                                class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-lg p-4 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-details-marker]:hidden"
                            >
                                <span class="grid gap-1">
                                    <span class="font-medium"
                                        >WireGuard VPN</span
                                    >
                                    <span class="text-muted-foreground"
                                        >The safest way for routers in other
                                        places. Set it up once.</span
                                    >
                                </span>
                                <ChevronDown
                                    class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                                    aria-hidden="true"
                                />
                            </summary>
                            <ol
                                class="grid min-w-0 list-inside list-decimal gap-6 border-t p-4 text-sm marker:font-medium"
                            >
                                <li class="min-w-0">
                                    <span class="font-medium"
                                        >Choose the VPN network</span
                                    >
                                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                                        <TextField
                                            id="network-wireguard"
                                            v-model="address"
                                            label="WireGuard address"
                                            name="wireguard_address"
                                            placeholder="10.99.0.1/24"
                                            autocomplete="off"
                                            hint="A private network you use nowhere else. /24 holds 253 routers."
                                            :error="errors.wireguard_address"
                                        />
                                        <TextField
                                            id="network-wireguard-port"
                                            v-model="port"
                                            label="WireGuard port"
                                            name="wireguard_port"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            hint="51820 unless you changed it."
                                            :error="errors.wireguard_port"
                                        />
                                    </div>
                                </li>
                                <li class="min-w-0">
                                    <span class="font-medium"
                                        >Run this once on the server
                                        (Ubuntu)</span
                                    >
                                    <p class="mt-1 mb-3 text-muted-foreground">
                                        The last line prints the public key. The
                                        private key stays on the server.
                                    </p>
                                    <CopyBlock
                                        label="Server commands"
                                        :text="serverCommands"
                                    />
                                </li>
                                <li class="min-w-0">
                                    <span class="font-medium"
                                        >Paste the key it printed</span
                                    >
                                    <div class="mt-3">
                                        <TextField
                                            id="network-wireguard-key"
                                            label="WireGuard public key"
                                            name="wireguard_public_key"
                                            class="font-mono"
                                            autocomplete="off"
                                            autocapitalize="none"
                                            spellcheck="false"
                                            :default-value="
                                                settings.wireguard_public_key ??
                                                ''
                                            "
                                            hint="Never paste the private key here."
                                            :error="errors.wireguard_public_key"
                                        />
                                    </div>
                                </li>
                            </ol>
                        </details>
                    </fieldset>
                </DialogBody>
                <DialogFooter v-if="canManage" class="sm:items-center">
                    <!-- Here, not in the part that scrolls, so it is always seen. -->
                    <p
                        v-if="wasSet && (isDirty || radiusMoved)"
                        class="flex items-start gap-2 text-sm max-sm:order-1 sm:mr-auto"
                        role="status"
                    >
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0 text-warning"
                            aria-hidden="true"
                        />
                        <span
                            >After changing an address, run the commands in
                            Setup again on every connected router. Until then it
                            trusts only the old one.</span
                        >
                    </p>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Save changes
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
