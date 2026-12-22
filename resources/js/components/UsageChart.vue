<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { formatBytes } from '@/lib/format';
import { t } from '@/lib/i18n';

export type UsageBar = { label: string; download: number; upload: number };

/**
 * Download and upload stacked per day, week or month. Pointing at (or tapping)
 * a bar shows its numbers above the chart; the same numbers are in the table.
 */
const props = defineProps<{ bars: UsageBar[]; unit: string }>();

const picked = ref<number | null>(null);
watch(
    () => props.unit,
    () => (picked.value = null),
);

const total = (bar: UsageBar) => bar.download + bar.upload;
const highest = computed(() => Math.max(1, ...props.bars.map(total)));
const shown = computed(() => props.bars[picked.value ?? props.bars.length - 1]);
const height = (bytes: number) => `${(bytes / highest.value) * 100}%`;
</script>

<template>
    <div class="grid gap-4">
        <div
            class="flex flex-wrap items-baseline justify-between gap-2 text-sm"
        >
            <p>
                <span class="font-medium">{{ shown.label }}</span>
                <span class="ml-2 text-lg font-semibold tabular-nums">{{
                    formatBytes(total(shown))
                }}</span>
            </p>
            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                <li class="flex items-center gap-1.5">
                    <span
                        class="size-2.5 rounded-sm bg-chart-1"
                        aria-hidden="true"
                    />
                    {{ t('Download') }}
                    <span class="tabular-nums">{{
                        formatBytes(shown.download)
                    }}</span>
                </li>
                <li class="flex items-center gap-1.5">
                    <span
                        class="size-2.5 rounded-sm bg-chart-2"
                        aria-hidden="true"
                    />
                    {{ t('Upload') }}
                    <span class="tabular-nums">{{
                        formatBytes(shown.upload)
                    }}</span>
                </li>
            </ul>
        </div>

        <div aria-hidden="true" @mouseleave="picked = null">
            <div class="flex h-48 border-b">
                <div
                    v-for="(bar, index) in bars"
                    :key="bar.label"
                    class="flex h-full flex-1 flex-col justify-end gap-0.5 rounded-t px-px sm:px-0.5"
                    :class="{ 'bg-muted': picked === index }"
                    @mouseenter="picked = index"
                    @click="picked = index"
                >
                    <div
                        class="mx-auto w-full max-w-6 rounded-t bg-chart-2"
                        :style="{ height: height(bar.upload) }"
                    />
                    <div
                        class="mx-auto w-full max-w-6 bg-chart-1"
                        :style="{ height: height(bar.download) }"
                    />
                </div>
            </div>
            <div
                class="mt-1 flex justify-between text-xs text-muted-foreground"
            >
                <span>{{ bars[0].label }}</span>
                <span>{{ bars[bars.length - 1].label }}</span>
            </div>
        </div>

        <details class="text-sm">
            <summary
                class="flex min-h-10 w-fit cursor-pointer items-center font-medium underline-offset-4 hover:underline"
            >
                {{ t('Show as a table') }}
            </summary>
            <div class="max-h-72 overflow-auto">
                <table class="w-full text-left tabular-nums">
                    <thead class="text-muted-foreground">
                        <tr class="border-b">
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ unit }}
                            </th>
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ t('Download') }}
                            </th>
                            <th scope="col" class="py-2 font-medium">
                                {{ t('Upload') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="bar in [...bars].reverse()"
                            :key="bar.label"
                            class="border-b last:border-0"
                        >
                            <th scope="row" class="py-2 pr-4 font-normal">
                                {{ bar.label }}
                            </th>
                            <td class="py-2 pr-4">
                                {{ formatBytes(bar.download) }}
                            </td>
                            <td class="py-2">{{ formatBytes(bar.upload) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</template>
