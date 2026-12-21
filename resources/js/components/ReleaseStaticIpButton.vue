<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import StaticIpController from '@/actions/App/Http/Controllers/Admin/StaticIpController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/** Release a static IP, after saying what it does. Used on the Static IPs page and the customer page. */
defineProps<{
    staticIp: { id: number; ip: string };
    customer: string;
    restDays: number;
}>();

const open = ref(false);
</script>

<template>
    <Button variant="outline" size="sm" @click="open = true">
        Release
        <span class="sr-only">{{ staticIp.ip }} from {{ customer }}</span>
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Release {{ staticIp.ip }}?</DialogTitle>
                <DialogDescription>
                    {{ customer }} loses this address. If they are online, their
                    router reconnects once and gets a normal address. The IP
                    rests for {{ restDays }} days before anyone else can get it.
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="StaticIpController.release.form(staticIp.id)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ processing }"
            >
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Release
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
