<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Ban, Mail, Pencil, ShieldCheck, ShieldX, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListFilters from '@/components/ListFilters.vue';
import ListTable from '@/components/ListTable.vue';
import StaffAccessDialog from '@/components/StaffAccessDialog.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { getInitials } from '@/composables/useInitials';
import type { AssignableRole, RegionOption, StaffRow } from '@/types';

const props = defineProps<{
    staff: StaffRow[];
    canInvite: boolean;
    roles: AssignableRole[];
    regions: RegionOption[];
}>();

const page = usePage();

/** What each person's sign-in needs, most important first. */
const signIns = {
    off: { label: 'Turned off', icon: Ban, tone: 'text-muted-foreground' },
    never: { label: 'Never signed in', icon: Mail, tone: 'text-warning' },
    weak: {
        label: 'Two-factor not set up',
        icon: ShieldX,
        tone: 'text-warning',
    },
    good: { label: 'Two-factor on', icon: ShieldCheck, tone: 'text-success' },
};
const signIn = (person: StaffRow): keyof typeof signIns => {
    if (!person.is_active) {
        return 'off';
    }

    if (!person.last_sign_in) {
        return 'never';
    }

    return person.two_factor ? 'good' : 'weak';
};

const search = ref('');
const status = ref('');
const chips = computed(() => [
    { value: '', label: 'All', count: props.staff.length },
    ...(['weak', 'never', 'off'] as const).map((value) => ({
        value,
        label: signIns[value].label,
        count: props.staff.filter((person) => signIn(person) === value).length,
    })),
]);
const shown = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.staff
        .map((person) => ({ ...person, state: signIn(person) }))
        .filter(
            (person) =>
                (!status.value || person.state === status.value) &&
                [person.name, person.email, person.role?.name ?? '']
                    .join('\n')
                    .toLowerCase()
                    .includes(text),
        );
});

const dialogOpen = ref(false);
const editing = ref<StaffRow | null>(null);
// Remounts the dialog each time so its fields start fresh.
const dialogKey = ref(0);

function openDialog(row: StaffRow | null): void {
    editing.value = row;
    dialogKey.value++;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Staff" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Staff"
            description="People who can sign in to the admin console."
            class="mb-0"
        >
            <Button v-if="canInvite" @click="openDialog(null)">
                <UserPlus aria-hidden="true" />
                Invite staff
            </Button>
        </Heading>

        <ListFilters
            id="staff-search"
            v-model:search="search"
            v-model:status="status"
            placeholder="Name, email or role"
            label="Show staff by sign-in"
            :chips="chips"
        />

        <Card class="overflow-hidden py-0">
            <ListTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Role</TableHead>
                        <TableHead>Last sign-in</TableHead>
                        <TableHead
                            ><span class="sr-only">Actions</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="person in shown" :key="person.id">
                        <TableCell class="whitespace-normal">
                            <div class="flex items-center gap-3">
                                <Avatar class="size-10" aria-hidden="true">
                                    <AvatarFallback
                                        class="text-sm font-medium"
                                        :class="
                                            person.is_active
                                                ? 'bg-primary/10 text-primary'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        {{ getInitials(person.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <div class="min-w-0 wrap-anywhere">
                                    <div class="font-medium">
                                        {{ person.name }}
                                        <span
                                            v-if="
                                                person.id ===
                                                page.props.auth.user.id
                                            "
                                            class="ml-1 rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground"
                                            >You</span
                                        >
                                    </div>
                                    <div class="text-muted-foreground">
                                        {{ person.email }}
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell
                            class="whitespace-normal max-md:w-full max-md:pl-13!"
                        >
                            <div class="font-medium">
                                {{ person.role?.name ?? 'No role' }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ person.works_in }}
                            </div>
                        </TableCell>
                        <TableCell class="max-md:pl-13!">
                            <div
                                v-if="person.last_sign_in"
                                class="text-muted-foreground"
                            >
                                {{ person.last_sign_in }}
                            </div>
                            <div
                                class="flex items-center gap-1.5"
                                :class="signIns[person.state].tone"
                            >
                                <component
                                    :is="signIns[person.state].icon"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ signIns[person.state].label }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                v-if="person.can_edit"
                                variant="ghost"
                                size="icon-sm"
                                class="max-md:size-11"
                                title="Change access"
                                :aria-label="`Change access for ${person.name}`"
                                @click="openDialog(person)"
                            >
                                <Pencil aria-hidden="true" />
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="shown.length === 0" :colspan="4">
                        Nobody matches. Try another name or filter.
                    </TableEmpty>
                </TableBody>
            </ListTable>
        </Card>

        <StaffAccessDialog
            :key="dialogKey"
            v-model:open="dialogOpen"
            :staff="editing"
            :roles="roles"
            :regions="regions"
        />
    </div>
</template>
