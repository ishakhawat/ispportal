<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { useDocumentVisibility, useTimeoutFn } from '@vueuse/core';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import LineGraph from '@/components/LineGraph.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatBytes, formatMbps } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { UsageBar } from '@/lib/usageGraph';
import { usageGraph } from '@/lib/usageGraph';
import type { FairUse } from '@/types';

type Period = 'daily' | 'weekly' | 'monthly';

const props = defineProps<{
    periods: Record<Period, UsageBar[]>;
    usedThisMonth: number;
    fairUse: FairUse | null;
    live?: {
        state: 'online' | 'offline' | 'unknown';
        upload?: number;
        download?: number;
    };
}>();

const tabs: {
    value: Period;
    label: string;
    total: string;
    name?: (label: string) => string;
}[] = [
    { value: 'daily', label: t('Daily'), total: t('Last 30 days') },
    {
        value: 'weekly',
        label: t('Weekly'),
        total: t('Last 12 weeks'),
        name: (date) => t('Week from :date', { date }),
    },
    { value: 'monthly', label: t('Monthly'), total: t('Last 12 months') },
];
const tab = ref(tabs[0]);
const graph = computed(() =>
    usageGraph(props.periods[tab.value.value], tab.value.total, tab.value.name),
);

const fairUsePercent = computed(() =>
    props.fairUse
        ? Math.min(
              100,
              Math.round(
                  (props.usedThisMonth / (props.fairUse.gb * 1e9)) * 100,
              ),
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
    <Head :title="t('Usage')" />

    <div class="flex flex-1 flex-col gap-4 p-4 md:p-6">
        <Heading
            class="mb-0"
            :level="1"
            :title="t('Usage')"
            :description="t('Your speed right now and the data you have used.')"
        />

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Speed right now') }}</CardTitle>
                    <CardDescription>
                        <template v-if="!live">{{ t('Checking…') }}</template>
                        <template v-else-if="live.state === 'online'">
                            {{
                                t(
                                    'What your connection is using at this moment, not its top speed.',
                                )
                            }}
                        </template>
                        <template v-else-if="live.state === 'offline'">
                            {{ t('Your router is not connected.') }}
                        </template>
                        <template v-else>
                            {{
                                t(
                                    'Live speed is not available right now. Your internet is not affected.',
                                )
                            }}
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
                                {{ t('Download') }}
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
                                {{ t('Upload') }}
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
                    <CardTitle>{{ t('Data this month') }}</CardTitle>
                    <CardDescription>
                        {{ t('Updated every few minutes.') }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-3">
                    <p class="flex flex-wrap items-baseline gap-x-2">
                        <span class="text-3xl font-semibold tabular-nums">{{
                            formatBytes(usedThisMonth)
                        }}</span>
                        <span v-if="fairUse" class="text-muted-foreground">
                            {{
                                t('of :gb GB fair use', { gb: fairUse.gb })
                            }}</span
                        >
                    </p>
                    <div
                        v-if="fairUsePercent !== null"
                        role="progressbar"
                        :aria-label="t('Fair use this month')"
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
                    <p v-if="fairUse?.speed" class="text-sm">
                        {{
                            fairUse.over
                                ? t(
                                      'You used up your fair use for this month. Your speed is :speed until :date.',
                                      {
                                          speed: fairUse.speed,
                                          date: fairUse.resets,
                                      },
                                  )
                                : t(
                                      'After :gb GB your speed is :speed until :date.',
                                      {
                                          gb: fairUse.gb,
                                          speed: fairUse.speed,
                                          date: fairUse.resets,
                                      },
                                  )
                        }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader
                class="flex flex-row flex-wrap items-center justify-between gap-3"
            >
                <CardTitle>{{ t('Data used') }}</CardTitle>
                <div
                    role="group"
                    :aria-label="t('Show usage')"
                    class="flex gap-1"
                >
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
                <LineGraph v-bind="graph" :label="t('Data used')" />
            </CardContent>
        </Card>
    </div>
</template>
