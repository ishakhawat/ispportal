<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Eye, ImageUp, Pencil, Trash2 } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import CompanyLogoController from '@/actions/App/Http/Controllers/Admin/CompanyLogoController';
import FileDrop from '@/components/FileDrop.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    DialogBody,
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/** The company logo, saved as soon as it is chosen. */
const props = defineProps<{
    url: string | null;
    canManage: boolean;
}>();

const form = useForm<{ logo: File | null }>({ logo: null });
const popup = ref<'view' | 'remove' | null>(null);

watch(
    () => form.logo,
    (logo) => {
        if (logo) {
            form.submit(CompanyLogoController.update(), {
                preserveScroll: true,
                onFinish: async () => {
                    // Empty again, so the same file can be chosen after an error.
                    form.logo = null;
                    await nextTick();
                    focusBox();
                },
            });
        }
    },
);

/** The input is off while saving, which drops the keyboard's place. */
function focusBox() {
    document.getElementById('company-logo')?.focus();
}

/** After a removal there is no Remove button to go back to. */
function afterRemove(event: Event) {
    if (!props.url) {
        event.preventDefault();
        focusBox();
    }
}

function remove() {
    form.submit(CompanyLogoController.destroy(), {
        preserveScroll: true,
        onSuccess: () => (popup.value = null),
    });
}
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>
                <label for="company-logo">Company logo</label>
            </CardTitle>
            <CardDescription id="company-logo-hint">
                PNG, JPEG or WebP, up to 2 MB. A square image works best. It is
                saved as soon as you choose it.
            </CardDescription>
        </CardHeader>
        <CardContent class="relative">
            <fieldset :disabled="!canManage || form.processing" class="min-w-0">
                <!-- A new box for a new picture, so an old message goes away. -->
                <FileDrop
                    :key="url ?? ''"
                    id="company-logo"
                    v-model="form.logo"
                    name="logo"
                    accept="image/png,image/jpeg,image/webp"
                    types="PNG, JPEG or WebP"
                    :max-mb="2"
                    :error="form.errors.logo"
                    describedby="company-logo-hint"
                    :box-class="`h-52 rounded-xl has-disabled:opacity-100 ${url ? 'border border-solid bg-white' : ''}`"
                >
                    <template #default="{ over }">
                        <!-- Room at the sides, so a wide logo is never under the buttons. -->
                        <img
                            v-if="url"
                            :src="url"
                            alt=""
                            class="absolute inset-0 size-full object-contain px-15 py-6"
                        />
                        <div
                            v-else
                            class="grid justify-items-center gap-3 px-4 text-center text-sm font-medium"
                        >
                            <span
                                class="grid size-12 place-items-center rounded-full bg-primary/10 text-primary"
                            >
                                <ImageUp aria-hidden="true" class="size-6" />
                            </span>
                            <span>
                                Drop your logo here or
                                <span class="text-primary">choose a file</span>
                            </span>
                        </div>
                        <div
                            v-if="over || form.processing"
                            class="absolute inset-0 flex items-center justify-center gap-2 bg-background/90 text-sm font-medium"
                        >
                            <Spinner v-if="form.processing" />
                            {{ form.processing ? 'Saving…' : 'Drop here' }}
                        </div>
                    </template>
                </FileDrop>
            </fieldset>

            <!-- Beside the file box, not in it: staff who only view can still open the picture. -->
            <div
                v-if="url && !form.processing"
                class="absolute top-2 right-8 grid gap-1.5"
            >
                <!-- For mouse and touch; the keyboard has the file input itself. -->
                <Button
                    v-if="canManage"
                    variant="secondary"
                    size="icon"
                    class="size-11 border sm:size-9"
                    as-child
                >
                    <label
                        for="company-logo"
                        title="Change logo"
                        class="cursor-pointer"
                    >
                        <Pencil aria-hidden="true" />
                    </label>
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    size="icon"
                    class="size-11 border sm:size-9"
                    title="View logo"
                    aria-label="View logo"
                    @click="popup = 'view'"
                >
                    <Eye aria-hidden="true" />
                </Button>
                <Button
                    v-if="canManage"
                    type="button"
                    variant="secondary"
                    size="icon"
                    class="size-11 border text-destructive sm:size-9"
                    title="Remove logo"
                    aria-label="Remove logo"
                    @click="popup = 'remove'"
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </div>
        </CardContent>
    </Card>

    <Dialog
        :open="popup === 'view'"
        @update:open="(open) => !open && (popup = null)"
    >
        <DialogContent class="sm:max-w-xl" :aria-describedby="undefined">
            <DialogHeader>
                <DialogTitle>Company logo</DialogTitle>
            </DialogHeader>
            <DialogBody>
                <img
                    :src="url ?? undefined"
                    alt="Company logo"
                    class="max-h-[70vh] w-full rounded-lg border bg-white object-contain p-6"
                />
            </DialogBody>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="popup === 'remove'"
        @update:open="(open) => !open && (popup = null)"
    >
        <DialogContent class="sm:max-w-md" @close-auto-focus="afterRemove">
            <DialogHeader>
                <DialogTitle>Remove the logo?</DialogTitle>
                <DialogDescription>
                    The picture is deleted now, and the standard Sabiha IT logo
                    is shown instead.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancel</Button>
                </DialogClose>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="form.processing"
                    @click="remove"
                >
                    <Spinner v-if="form.processing" />
                    Remove
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
