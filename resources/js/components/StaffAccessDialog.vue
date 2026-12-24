<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaffController from '@/actions/App/Http/Controllers/Admin/StaffController';
import RoleSummary from '@/components/RoleSummary.vue';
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
import type { AssignableRole, RegionOption, StaffRow } from '@/types';

/** Invites a new staff member, or changes an existing one's access when `staff` is set. */
const props = defineProps<{
    staff: StaffRow | null;
    roles: AssignableRole[];
    regions: RegionOption[];
}>();

const open = defineModel<boolean>('open', { required: true });

const roleId = ref(props.staff?.role ? String(props.staff.role.id) : '');
// A regional manager can only pick their own region, so pre-select it.
const regionId = ref(
    props.staff?.region
        ? String(props.staff.region.id)
        : props.regions.length === 1
          ? String(props.regions[0].id)
          : '',
);
const active = ref(props.staff?.is_active ?? true);

const role = computed(() =>
    props.roles.find((r) => String(r.id) === roleId.value),
);
const roleOptions = computed(() =>
    props.roles.map((r) => ({ value: String(r.id), label: r.name })),
);
const regionOptions = computed(() =>
    props.regions.map((r) => ({ value: String(r.id), label: r.name })),
);
const action = computed(() =>
    props.staff
        ? StaffController.update.form(props.staff.id)
        : StaffController.store.form(),
);

const inviting = ref(false);

function inviteAgain(staff: StaffRow): void {
    router.post(
        StaffController.invite(staff.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (inviting.value = true),
            onFinish: () => (inviting.value = false),
            onSuccess: () => (open.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{ staff?.name ?? 'Invite staff' }}
                </DialogTitle>
                <DialogDescription class="wrap-anywhere">
                    {{
                        staff
                            ? staff.email
                            : 'They get an email to choose a password, then turn on two-factor sign-in.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="action"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody>
                    <template v-if="!staff">
                        <TextField
                            id="staff-name"
                            label="Full name"
                            name="name"
                            required
                            autocomplete="off"
                            :error="errors.name"
                        />
                        <TextField
                            id="staff-email"
                            label="Email address"
                            name="email"
                            type="email"
                            required
                            autocomplete="off"
                            :error="errors.email"
                        />
                    </template>

                    <SelectField
                        id="staff-role"
                        v-model="roleId"
                        label="Role"
                        name="role_id"
                        :options="roleOptions"
                        :error="errors.role_id"
                    />

                    <RoleSummary
                        v-if="role"
                        :role="role"
                        class="rounded-md bg-muted p-3"
                        aria-live="polite"
                    />

                    <SelectField
                        v-if="role?.needsRegion"
                        id="staff-region"
                        v-model="regionId"
                        label="Region"
                        name="region_id"
                        :options="regionOptions"
                        :error="errors.region_id"
                    />
                    <input v-else type="hidden" name="region_id" value="" />

                    <template v-if="staff">
                        <SwitchField
                            id="staff-active"
                            v-model="active"
                            name="is_active"
                            label="Can sign in"
                            :description="
                                active
                                    ? 'Turn this off when they leave the company.'
                                    : 'They are signed out at once and cannot sign in until you turn it on again.'
                            "
                            :error="errors.is_active"
                        />
                        <div
                            v-if="staff.is_active && !staff.last_sign_in"
                            class="flex flex-wrap items-center justify-between gap-3 border-t pt-4 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >They have never signed in.</span
                            >
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="inviting"
                                @click="inviteAgain(staff)"
                            >
                                <Spinner v-if="inviting" />
                                Send invitation again
                            </Button>
                        </div>
                    </template>
                </DialogBody>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Cancel
                    </Button>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ staff ? 'Save access' : 'Send invitation' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
