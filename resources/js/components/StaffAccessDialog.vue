<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaffController from '@/actions/App/Http/Controllers/Admin/StaffController';
import InputError from '@/components/InputError.vue';
import SelectField from '@/components/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

const needsRegion = computed(
    () => props.roles.find((r) => String(r.id) === roleId.value)?.needsRegion,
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
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        staff ? `Change access: ${staff.name}` : 'Invite staff'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        staff
                            ? 'Their role decides what they can see and do.'
                            : 'They get an email to choose a password, then turn on two-factor sign-in.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="action"
                class="grid gap-4"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <template v-if="!staff">
                    <div class="grid gap-2">
                        <Label for="staff-name">Full name</Label>
                        <Input
                            id="staff-name"
                            name="name"
                            required
                            autocomplete="off"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="staff-email">Email address</Label>
                        <Input
                            id="staff-email"
                            name="email"
                            type="email"
                            required
                            autocomplete="off"
                        />
                        <InputError :message="errors.email" />
                    </div>
                </template>

                <SelectField
                    id="staff-role"
                    v-model="roleId"
                    label="Role"
                    name="role_id"
                    :options="roleOptions"
                    :error="errors.role_id"
                />

                <SelectField
                    v-if="needsRegion"
                    id="staff-region"
                    v-model="regionId"
                    label="Region"
                    name="region_id"
                    :options="regionOptions"
                    :error="errors.region_id"
                />
                <input v-else type="hidden" name="region_id" value="" />

                <template v-if="staff">
                    <div class="flex items-center gap-3">
                        <Checkbox id="staff-active" v-model="active" />
                        <Label for="staff-active">Can sign in</Label>
                    </div>
                    <input
                        type="hidden"
                        name="is_active"
                        :value="active ? 1 : 0"
                    />
                    <p v-if="!active" class="text-sm text-muted-foreground">
                        They are signed out at once and cannot sign in again
                        until turned back on.
                    </p>
                </template>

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
