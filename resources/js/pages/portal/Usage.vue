<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { useDocumentVisibility, useTimeoutFn } from '@vueuse/core';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import type { UsageBar } from '@/components/UsageChart.vue';
import UsageChart from '@/components/UsageChart.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatBytes, formatMbps } from '@/lib/format';

type Period = 'daily' | 'weekly' | 'monthly';

const props = defineProps<{
    periods: Record<Period, UsageBar[]>;
    usedThisMonth: number;
    fairUseGb: number | null;
    live?: {
        state: 'online' | 'offline' | 'unknown';
        upload?: number;
        download?: number;
    };
}>();

const tabs: { value: Period; label: string; unit: string }[] = [
    { value: 'daily', label: 'Daily', unit: 'Day' },
    { value: 'weekly', label: 'Weekly', unit: 'Week from' },
    { value: 'monthly', label: 'Monthly', unit: 'Month' },
];
const tab = ref(tabs[0]);

const fairUsePercent = computed(() =>
    props.fairUseGb
        ? Math.min(
              100,
              Math.round((props.usedThisMonth / (props.fairUseGb * 1e9)) * 100),
          )
        : null,
);

// Each read waits for the one before it, and none run while the tab is hidden.
const visibility = useDocumentVisibility();
let open = true;
const { start, stop } = useTimeoutFn(readSpeed, 2000, { immediate: false });

function readSpeed() {
    if (!open || visibility.value === 'hidden') {
        return;
    }

    router.reload({
        only: ['live'],
        showProgress: false,
        onFinish: () => {
            if (open) {
                start();
            }
        },
    });
}

onMounted(readSpeed);
onUnmounted(() => {
    open = false;
    stop();
});
watch(visibility, (now) => {
    if (now === 'visible') {
        start();
    }
});
</script>

<template>
    <Head title="Usage" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            :level="1"
            title="Usage"
            description="Your speed right now and the data you have used."
        />

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Speed right now</CardTitle>
                    <CardDescription>
                        <template v-if="!live">Checking…</template>
                        <template v-else-if="live.state === 'online'">
                            What your connection is using at this moment, not
                            its top speed.
                        </template>
                        <template v-else-if="live.state === 'offline'">
                            Your router is not connected.
                        </template>
                        <template v-else>
                            Live speed is not available right now. Your internet
                            is not affected.
                        </template>
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl class="flex flex-wrap gap-x-10 gap-y-4">
                        <div>
                            <dt
                                class="flex items-center gap-1 text-sm text-muted-foreground"
                            >
                                <ArrowDown class="size-4" aria-hidden="true" />
                                Download
                            </dt>
                            <dd class="text-3xl font-semibold tabular-nums">
                                {{
                                    live?.state === 'online'
                                        ? formatMbps(live.download ?? 0)
                                        : '—'
                                }}
                                <span
                                    class="text-base font-normal text-muted-foreground"
                                    >Mbps</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt
                                class="flex items-center gap-1 text-sm text-muted-foreground"
                            >
                                <ArrowUp class="size-4" aria-hidden="true" />
                                Upload
                            </dt>
                            <dd class="text-3xl font-semibold tabular-nums">
                                {{
                                    live?.state === 'online'
                                        ? formatMbps(live.upload ?? 0)
                                        : '—'
                                }}
                                <span
                                    class="text-base font-normal text-muted-foreground"
                                    >Mbps</span
                                >
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Data this month</CardTitle>
                    <CardDescription>
                        Updated every few minutes.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-3">
                    <p>
                        <span class="text-3xl font-semibold tabular-nums">{{
                            formatBytes(usedThisMonth)
                        }}</span>
                        <span v-if="fairUseGb" class="text-muted-foreground">
                            of {{ fairUseGb }} GB fair use</span
                        >
                    </p>
                    <div
                        v-if="fairUsePercent !== null"
                        role="progressbar"
                        aria-label="Fair use this month"
                        :aria-valuenow="fairUsePercent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        class="h-2.5 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full bg-primary"
                            :style="{ width: `${fairUsePercent}%` }"
                        />
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader
                class="flex flex-row flex-wrap items-center justify-between gap-3"
            >
                <CardTitle>Data used</CardTitle>
                <div role="group" aria-label="Show usage" class="flex gap-1">
                    <Button
                        v-for="option in tabs"
                        :key="option.value"
                        size="sm"
                        class="min-h-10 md:min-h-8"
                        :variant="
                            tab.value === option.value ? 'secondary' : 'ghost'
                        "
                        :aria-pressed="tab.value === option.value"
                        @click="tab = option"
                    >
                        {{ option.label }}
                    </Button>
                </div>
            </CardHeader>
            <CardContent>
                <UsageChart :bars="periods[tab.value]" :unit="tab.unit" />
            </CardContent>
        </Card>
    </div>
</template>
