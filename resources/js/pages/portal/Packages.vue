<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import PackageController from '@/actions/App/Http/Controllers/Portal/PackageController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import StatusBadge from '@/components/StatusBadge.vue';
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
import { t } from '@/lib/i18n';

type PackageCard = {
    id: number;
    name: string;
    download: string;
    upload: string;
    price: string;
    fair_use_gb: number | null;
};
type Upgrade = PackageCard & {
    /** Added to the next bill for the days already paid or billed. */
    extra: string | null;
};

defineProps<{
    current: PackageCard;
    active: boolean;
    upgrades: Upgrade[];
}>();

const chosen = ref<Upgrade | null>(null);
const open = ref(false);

function choose(upgrade: Upgrade) {
    chosen.value = upgrade;
    open.value = true;
}
</script>

<template>
    <Head :title="t('Packages')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Packages')"
            :description="
                t(
                    'Move to a faster package any time. For a smaller one, call us.',
                )
            "
        />

        <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <li v-for="item in [current, ...upgrades]" :key="item.id">
                <Card
                    class="h-full"
                    :class="{ 'border-primary': item.id === current.id }"
                >
                    <CardHeader>
                        <CardTitle
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            {{ item.name }}
                            <StatusBadge
                                v-if="item.id === current.id"
                                tone="info"
                                :label="t('Your package')"
                            />
                        </CardTitle>
                        <CardDescription>
                            {{
                                t(':download download · :upload upload', {
                                    download: item.download,
                                    upload: item.upload,
                                })
                            }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="mt-auto grid gap-4">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span class="text-2xl font-semibold tabular-nums">{{
                                item.price
                            }}</span>
                            <span class="text-sm text-muted-foreground">
                                {{ t('a month') }}</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{
                                item.fair_use_gb
                                    ? t(':gb GB fair use a month', {
                                          gb: item.fair_use_gb,
                                      })
                                    : t('No data limit')
                            }}
                        </p>
                        <Button
                            v-if="item.id !== current.id"
                            class="min-h-11 w-full"
                            :disabled="!active"
                            @click="choose(item as Upgrade)"
                        >
                            {{ t('Upgrade') }}
                            <span class="sr-only">{{ item.name }}</span>
                        </Button>
                    </CardContent>
                </Card>
            </li>
        </ul>

        <p v-if="!active" class="text-sm text-muted-foreground">
            {{ t('You can upgrade once your connection is active.') }}
        </p>
        <p v-else-if="!upgrades.length" class="text-sm text-muted-foreground">
            {{
                t(
                    'You already have the fastest package you can choose here. Call us for something bigger.',
                )
            }}
        </p>
    </div>

    <Dialog v-model:open="open">
        <DialogContent v-if="chosen" class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{
                    t('Upgrade to :package?', { package: chosen.name })
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            'Your speed becomes :download download and :upload upload within a minute, for :price a month.',
                            {
                                download: chosen.download,
                                upload: chosen.upload,
                                price: chosen.price,
                            },
                        )
                    }}
                    <template v-if="chosen.extra">
                        {{
                            t(
                                ':amount is added to your next bill for the days left in the time already billed.',
                                { amount: chosen.extra },
                            )
                        }}
                    </template>
                    {{
                        t(
                            'Only our staff can move you back to a smaller package.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>
            <Form
                v-bind="PackageController.upgrade.form(chosen.id)"
                :options="{ preserveScroll: true }"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogBody v-if="errors.package">
                    <InputError :message="errors.package" />
                </DialogBody>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">{{
                            t('Cancel')
                        }}</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ t('Upgrade') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
