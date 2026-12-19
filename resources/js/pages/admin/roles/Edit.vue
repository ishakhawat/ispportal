<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SelectField from '@/components/SelectField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/roles';
import type { AccessLevel, Option } from '@/types';

/** Creates a role, or edits one when `role` is given. */
const props = defineProps<{
    role: {
        id: number;
        name: string;
        description: string | null;
        scope: string;
        permissions: Record<string, AccessLevel>;
    } | null;
    areas: Option[];
    levels: Option[];
    scopes: Option[];
}>();

const title = props.role ? `Edit role: ${props.role.name}` : 'New role';
const scope = ref(props.role?.scope ?? 'region');
const permissions = reactive<Record<string, string>>(
    Object.fromEntries(
        props.areas.map((area) => [
            area.value,
            props.role?.permissions[area.value] ?? 'none',
        ]),
    ),
);
const action = props.role
    ? RoleController.update.form(props.role.id)
    : RoleController.store.form();
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading :level="1" :title="title" />

        <Form
            v-bind="action"
            class="grid max-w-3xl gap-6"
            v-slot="{ errors, processing }"
        >
            <Card>
                <CardHeader>
                    <CardTitle>Details</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="role-name">Name</Label>
                        <Input
                            id="role-name"
                            name="name"
                            :default-value="role?.name"
                            required
                            maxlength="60"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="role-description">Description</Label>
                        <Input
                            id="role-description"
                            name="description"
                            :default-value="role?.description ?? ''"
                            maxlength="255"
                        />
                        <InputError :message="errors.description" />
                    </div>
                    <SelectField
                        id="role-scope"
                        v-model="scope"
                        label="Which records"
                        name="scope"
                        :options="scopes"
                        :error="errors.scope"
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Access</CardTitle>
                    <CardDescription>
                        View lets them look. Manage lets them change. You can
                        only give access your own role has.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <InputError :message="errors.permissions" />
                    <SelectField
                        v-for="area in areas"
                        :id="`area-${area.value}`"
                        :key="area.value"
                        v-model="permissions[area.value]"
                        :label="area.label"
                        :name="`permissions[${area.value}]`"
                        :options="levels"
                        :error="errors[`permissions.${area.value}`]"
                        class="items-center sm:grid-cols-[1fr_12rem]"
                    />
                </CardContent>
            </Card>

            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    {{ role ? 'Save role' : 'Create role' }}
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
