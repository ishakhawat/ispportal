<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import StaffAccessDialog from '@/components/StaffAccessDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { AssignableRole, RegionOption, StaffRow } from '@/types';

defineProps<{
    staff: StaffRow[];
    canInvite: boolean;
    roles: AssignableRole[];
    regions: RegionOption[];
}>();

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

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading
            :level="1"
            title="Staff"
            description="People who can sign in to the admin console."
        >
            <Button v-if="canInvite" @click="openDialog(null)">
                <UserPlus aria-hidden="true" />
                Invite staff
            </Button>
        </Heading>

        <Card class="overflow-hidden py-0">
            <Table
                class="min-w-[44rem] [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Role</TableHead>
                        <TableHead>Region</TableHead>
                        <TableHead>Two-factor</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead
                            ><span class="sr-only">Actions</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="person in staff" :key="person.id">
                        <TableCell>
                            <div class="font-medium">{{ person.name }}</div>
                            <div class="text-muted-foreground">
                                {{ person.email }}
                            </div>
                        </TableCell>
                        <TableCell>{{
                            person.role?.name ?? 'No role'
                        }}</TableCell>
                        <TableCell>{{
                            person.region?.name ?? 'All regions'
                        }}</TableCell>
                        <TableCell>
                            <StatusBadge
                                :tone="
                                    person.two_factor ? 'success' : 'warning'
                                "
                                :label="person.two_factor ? 'On' : 'Not set up'"
                            />
                        </TableCell>
                        <TableCell>
                            <StatusBadge
                                :tone="person.is_active ? 'success' : 'neutral'"
                                :label="
                                    person.is_active ? 'Active' : 'Turned off'
                                "
                            />
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                v-if="person.can_edit"
                                variant="outline"
                                size="sm"
                                @click="openDialog(person)"
                            >
                                Change access
                                <span class="sr-only"
                                    >for {{ person.name }}</span
                                >
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="staff.length === 0" :colspan="6">
                        No staff yet.
                    </TableEmpty>
                </TableBody>
            </Table>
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
