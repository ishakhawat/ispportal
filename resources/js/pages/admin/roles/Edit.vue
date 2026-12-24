<script setup lang="ts">
import {
    Activity,
    ChartColumn,
    CreditCard,
    Lock,
    Package,
    Server,
    Settings,
    Share2,
    Undo2,
    Unplug,
    UserCog,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import ChoiceCards from '@/components/ChoiceCards.vue';
import FormPage from '@/components/FormPage.vue';
import InputError from '@/components/InputError.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import SegmentedChoice from '@/components/SegmentedChoice.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index } from '@/routes/admin/roles';
import type { AccessLevel, Option } from '@/types';

type Area = Option & {
    /** The area that must at least be seen for this one to work. */
    needs: string | null;
    /** Only a role for all regions can manage it. */
    company_wide: boolean;
    /** `disabled` when the editor's own role does not have it. */
    levels: (Option & { description: string; disabled: boolean })[];
};

/** Creates a role, or edits one when `role` is given. */
const props = defineProps<{
    role: {
        id: number;
        name: string;
        description: string | null;
        scope: string;
        permissions: Record<string, AccessLevel>;
    } | null;
    groups: { label: string; areas: Area[] }[];
    scopes: (Option & { hint: string })[];
}>();

const icons: Record<string, LucideIcon> = {
    customers: Users,
    suspend: Unplug,
    packages: Package,
    network: Server,
    upstream: Share2,
    billing: CreditCard,
    refunds: Undo2,
    reports: ChartColumn,
    settings: Settings,
    staff: UserCog,
    activity: Activity,
};

const areas = props.groups.flatMap((group) => group.areas);
const scope = ref(props.role?.scope ?? 'region');
const permissions = reactive<Record<string, string>>(
    Object.fromEntries(
        areas.map(({ value }) => [
            value,
            props.role?.permissions[value] ?? 'none',
        ]),
    ),
);

const count = (level: AccessLevel) =>
    Object.values(permissions).filter((value) => value === level).length;
const summary = computed(
    () =>
        `Manage ${count('manage')} and view ${count('view')} of ${areas.length} areas`,
);
const hasLocked = areas.some((area) =>
    area.levels.some((level) => level.disabled),
);
/** Why this choice cannot be saved, as SaveRoleRequest checks it. */
const problem = (area: Area) => {
    const level = permissions[area.value];

    if (area.needs && level !== 'none' && permissions[area.needs] === 'none') {
        const needed = areas.find(({ value }) => value === area.needs);

        return `Give at least View on ${needed?.label} too.`;
    }

    return area.company_wide && level === 'manage' && scope.value !== 'all'
        ? 'Only a role for all regions can manage this.'
        : undefined;
};
const allows = (area: Area) =>
    area.levels.find((level) => level.value === permissions[area.value])
        ?.description;
</script>

<template>
    <FormPage
        :title="role ? `Edit role: ${role.name}` : 'New role'"
        description="What staff with this role can see and change."
        :action="
            role
                ? RoleController.update.form(role.id)
                : RoleController.store.form()
        "
        can-manage
        wide
        v-slot="{ errors, processing }"
    >
        <div
            class="grid min-w-0 items-start gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]"
        >
            <div class="grid min-w-0 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4">
                        <TextField
                            id="role-name"
                            label="Name"
                            name="name"
                            :default-value="role?.name"
                            required
                            maxlength="60"
                            :error="errors.name"
                        />
                        <TextField
                            id="role-description"
                            label="Description"
                            name="description"
                            :default-value="role?.description ?? ''"
                            placeholder="Optional"
                            multiline
                            rows="2"
                            maxlength="255"
                            :error="errors.description"
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardContent>
                        <fieldset class="min-w-0">
                            <legend class="mb-3 font-display font-semibold">
                                Which records
                            </legend>
                            <ChoiceCards
                                v-model="scope"
                                name="scope"
                                :options="scopes"
                                :error="errors.scope"
                            />
                        </fieldset>
                    </CardContent>
                </Card>
            </div>

            <Card class="min-w-0">
                <CardHeader>
                    <CardTitle>Access</CardTitle>
                    <CardDescription aria-live="polite">
                        {{ summary }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-6">
                    <p
                        v-if="hasLocked"
                        class="flex gap-2 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground"
                    >
                        <Lock
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Crossed-out choices are more than your own role has, so
                        you cannot give them.
                    </p>
                    <InputError :message="errors.permissions" />

                    <section
                        v-for="group in groups"
                        :key="group.label"
                        :aria-label="group.label"
                    >
                        <h2 class="text-sm text-muted-foreground">
                            {{ group.label }}
                        </h2>
                        <ul class="divide-y">
                            <li
                                v-for="area in group.areas"
                                :key="area.value"
                                class="flex flex-wrap items-center gap-x-4 gap-y-3 py-3"
                            >
                                <component
                                    :is="icons[area.value]"
                                    class="size-5 shrink-0"
                                    :class="
                                        permissions[area.value] === 'none'
                                            ? 'text-muted-foreground'
                                            : 'text-primary'
                                    "
                                    aria-hidden="true"
                                />
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="font-medium">{{ area.label }}</p>
                                    <p class="text-muted-foreground">
                                        {{ allows(area) }}
                                    </p>
                                    <InputError :message="problem(area)" />
                                </div>
                                <SegmentedChoice
                                    v-model="permissions[area.value]"
                                    :name="`permissions[${area.value}]`"
                                    :label="area.label"
                                    :options="area.levels"
                                    strong="manage"
                                    class="max-md:w-full"
                                />
                            </li>
                        </ul>
                    </section>
                </CardContent>
                <SaveFooter
                    :processing="processing"
                    :label="role ? undefined : 'Create role'"
                >
                    <Button variant="ghost" as-child>
                        <Link :href="index()">Cancel</Link>
                    </Button>
                </SaveFooter>
            </Card>
        </div>
    </FormPage>
</template>
