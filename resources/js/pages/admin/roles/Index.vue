<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Lock, Plus, Users } from '@lucide/vue';
import { ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { create, edit } from '@/routes/admin/roles';

type RoleCard = {
    id: number;
    name: string;
    description: string | null;
    scope: string;
    is_owner: boolean;
    users_count: number;
    manage_count: number;
    view_count: number;
    can_edit: boolean;
    can_delete: boolean;
};

defineProps<{
    roles: RoleCard[];
    areaCount: number;
    canCreate: boolean;
}>();

const deleting = ref<RoleCard | null>(null);
</script>

<template>
    <Head title="Roles & access" />

    <div class="flex flex-1 flex-col p-4 md:p-6">
        <Heading
            :level="1"
            title="Roles & access"
            description="A role decides what its staff can see and change, and in which regions."
        >
            <Button v-if="canCreate" as-child>
                <Link :href="create()">
                    <Plus aria-hidden="true" />
                    New role
                </Link>
            </Button>
        </Heading>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Card v-for="role in roles" :key="role.id" class="gap-4">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        {{ role.name }}
                        <StatusBadge
                            v-if="role.is_owner"
                            tone="info"
                            label="Full access"
                        />
                    </CardTitle>
                    <CardDescription v-if="role.description">
                        {{ role.description }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-1 text-sm">
                    <p>{{ role.scope }}</p>
                    <p v-if="!role.is_owner" class="text-muted-foreground">
                        Manage {{ role.manage_count }} · View
                        {{ role.view_count }} of {{ areaCount }} areas
                    </p>
                    <p class="flex items-center gap-1.5 text-muted-foreground">
                        <Users class="size-4" aria-hidden="true" />
                        {{ role.users_count }}
                        {{ role.users_count === 1 ? 'person' : 'people' }}
                    </p>
                </CardContent>
                <CardFooter class="mt-auto gap-2">
                    <p
                        v-if="role.is_owner"
                        class="flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        <Lock class="size-4" aria-hidden="true" />
                        Cannot be changed
                    </p>
                    <Button
                        v-if="role.can_edit"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <Link :href="edit(role.id)">
                            Edit <span class="sr-only">{{ role.name }}</span>
                        </Link>
                    </Button>
                    <Button
                        v-if="role.can_delete"
                        variant="ghost"
                        size="sm"
                        class="text-destructive-foreground"
                        @click="deleting = role"
                    >
                        Delete <span class="sr-only">{{ role.name }}</span>
                    </Button>
                </CardFooter>
            </Card>
        </div>

        <Dialog
            :open="deleting !== null"
            @update:open="(value) => !value && (deleting = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete “{{ deleting?.name }}”?</DialogTitle>
                    <DialogDescription>
                        Nobody has this role, so no one loses access. This
                        cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-if="deleting"
                    v-bind="RoleController.destroy.form(deleting.id)"
                    @success="deleting = null"
                    v-slot="{ processing }"
                >
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="deleting = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Delete role
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
