<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Lock, MapPin, Plus, Trash2, Users } from '@lucide/vue';
import { ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import Heading from '@/components/Heading.vue';
import RoleSummary from '@/components/RoleSummary.vue';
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
    manages: string[];
    views: string[];
    can_edit: boolean;
    can_delete: boolean;
};

defineProps<{
    roles: RoleCard[];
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
            <Card
                v-for="role in roles"
                :key="role.id"
                class="relative gap-4 transition-colors has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                :class="{ 'hover:border-primary': role.can_edit }"
            >
                <CardHeader>
                    <CardTitle class="flex items-center justify-between gap-3">
                        <!-- The link covers the card, so all of it can be clicked. -->
                        <Link
                            v-if="role.can_edit"
                            :href="edit(role.id)"
                            class="min-w-0 wrap-anywhere outline-none after:absolute after:inset-0 after:rounded-xl"
                        >
                            {{ role.name }}
                        </Link>
                        <span v-else class="min-w-0 wrap-anywhere">{{
                            role.name
                        }}</span>
                        <span
                            class="flex shrink-0 items-center gap-1.5 font-sans text-sm font-normal text-muted-foreground"
                        >
                            <Users class="size-4" aria-hidden="true" />
                            {{ role.users_count }}
                            <span class="sr-only">{{
                                role.users_count === 1 ? 'person' : 'people'
                            }}</span>
                        </span>
                    </CardTitle>
                    <CardDescription v-if="role.description">
                        {{ role.description }}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <RoleSummary :role="role" />
                </CardContent>
                <CardFooter
                    class="mt-auto min-h-8 justify-between gap-2 text-sm text-muted-foreground"
                >
                    <span class="flex items-center gap-1.5">
                        <MapPin class="size-4" aria-hidden="true" />
                        {{ role.scope }}
                    </span>
                    <span
                        v-if="role.is_owner"
                        class="flex items-center gap-1.5"
                    >
                        <Lock class="size-4" aria-hidden="true" />
                        Locked
                    </span>
                    <!-- z-10: above the link that covers the card. -->
                    <Button
                        v-if="role.can_delete"
                        variant="ghost"
                        size="icon-sm"
                        class="relative z-10 text-destructive-foreground max-md:size-11"
                        title="Delete"
                        :aria-label="`Delete ${role.name}`"
                        @click="deleting = role"
                    >
                        <Trash2 aria-hidden="true" />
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
