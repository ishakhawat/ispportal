<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef, watch } from 'vue';

/** One number and one text per series: the numbers draw the lines, the texts are read. Null where a line has already ended. */
export type GraphPoint = {
    name: string;
    values: (number | null)[];
    texts: string[];
};

/**
 * Lines over time. The main series is solid, the other one dotted. Pointing, tapping
 * or the arrow keys pick a point and show its texts above; until then they are the
 * summary's.
 */
const props = withDefaults(
    defineProps<{
        series: { label: string; main?: boolean }[];
        points: GraphPoint[];
        /** Under the graph. More of them than points leaves room for days still to come. */
        ticks: string[];
        summary: Omit<GraphPoint, 'values'>;
        /** A number of the scale on the left as text. */
        format: (value: number) => string;
        /** What the graph shows, for screen readers. */
        label: string;
        /** The scale reaches at least this far, also when everything is zero. */
        atLeast?: number;
    }>(),
    { atLeast: 5 },
);

const HEIGHT = 288;
const TOP = 10;
const BOTTOM = 26;

const plot = useTemplateRef<HTMLElement>('plot');
// Zero on the server and until measured, so nothing is drawn at a wrong size.
const { width } = useElementSize(plot);

const picked = ref<number | null>(null);
watch(
    () => props.points,
    () => (picked.value = null),
);
const last = computed(() => props.points.length - 1);
const shown = computed(() =>
    picked.value === null ? props.summary : props.points[picked.value],
);

/** Round steps (1, 2, 2.5 or 5 and zeros) with about five lines. */
const scale = computed(() => {
    const highest = Math.max(
        props.atLeast,
        ...props.points.flatMap((p) => p.values.map((value) => value ?? 0)),
    );
    const rough = highest / 5;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step =
        ([1, 2, 2.5, 5].find((size) => size * power >= rough) ?? 10) * power;
    const lines = Array.from(
        { length: Math.ceil(highest / step) + 1 },
        (_, index) => index * step,
    );

    return lines.map((value) => ({
        value,
        text: props.format(value),
    }));
});
const top = computed(() => scale.value[scale.value.length - 1]);
const left = computed(() => top.value.text.length * 7 + 14);
/** About the width of the widest label; half of it hangs over the right edge. */
const labelWidth = computed(
    () => Math.max(...props.ticks.map((text) => text.length)) * 7,
);
const right = computed(() => width.value - labelWidth.value / 2);

const x = (index: number) =>
    left.value +
    (index / Math.max(1, props.ticks.length - 1)) * (right.value - left.value);
const y = (value: number) =>
    TOP + (1 - value / top.value.value) * (HEIGHT - TOP - BOTTOM);
/** The points of one line, up to where it ends. */
const drawn = (series: number) =>
    props.points
        .map(({ values }) => values[series])
        .filter((value) => value !== null);
const line = (series: number) =>
    drawn(series)
        .map((value, index) => `${index ? 'L' : 'M'}${x(index)} ${y(value)}`)
        .join('');

/** Every label when they fit, else every second, third and so on. */
const labels = computed(() => {
    const every = Math.ceil((labelWidth.value + 12) / (x(1) - x(0)));

    return props.ticks
        .map((text, index) => ({ index, text }))
        .filter(({ index }) => index % every === 0);
});

const reading = computed(
    () =>
        `${shown.value.name}: ${props.series.map((one, index) => `${one.label} ${shown.value.texts[index]}`).join(', ')}`,
);

const pick = (index: number) => {
    picked.value = Math.min(last.value, Math.max(0, index));
};
const point = (event: PointerEvent) => {
    const start = plot.value!.getBoundingClientRect().left + left.value;
    const share = (event.clientX - start) / (right.value - left.value);
    pick(Math.round(share * (props.ticks.length - 1)));
};
/** A finger that lifts keeps its point; a mouse that leaves does not. */
const leave = (event: PointerEvent) => {
    if (event.pointerType === 'mouse') {
        picked.value = null;
    }
};
const move = (by: number) =>
    pick(picked.value === null ? last.value : picked.value + by);
</script>

<template>
    <div class="grid min-w-0 gap-4">
        <div class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
            <p class="min-w-34 font-medium">{{ shown.name }}</p>
            <ul class="flex flex-wrap gap-x-5 gap-y-1 text-muted-foreground">
                <li
                    v-for="(one, index) in series"
                    :key="one.label"
                    class="flex items-center gap-1.5"
                >
                    <svg
                        class="h-2 w-6"
                        :class="one.main ? 'stroke-chart-1' : 'stroke-chart-2'"
                        aria-hidden="true"
                    >
                        <path
                            d="M2 4H22"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            :stroke-dasharray="one.main ? undefined : '1 5'"
                        />
                    </svg>
                    {{ one.label }}
                    <span class="font-medium text-foreground tabular-nums">{{
                        shown.texts[index]
                    }}</span>
                </li>
            </ul>
        </div>

        <div
            ref="plot"
            class="h-72 min-w-0 touch-pan-y overflow-hidden rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            tabindex="0"
            role="slider"
            :aria-label="label"
            aria-valuemin="1"
            :aria-valuemax="points.length"
            :aria-valuenow="(picked ?? last) + 1"
            :aria-valuetext="reading"
            @pointermove="point"
            @pointerdown="point"
            @pointerleave="leave"
            @blur="picked = null"
            @keydown.left.prevent="move(-1)"
            @keydown.down.prevent="move(-1)"
            @keydown.right.prevent="move(1)"
            @keydown.up.prevent="move(1)"
            @keydown.home.prevent="pick(0)"
            @keydown.end.prevent="pick(last)"
        >
            <svg
                v-if="width"
                :width="width"
                :height="HEIGHT"
                class="block fill-muted-foreground text-xs tabular-nums"
                aria-hidden="true"
            >
                <g v-for="row in scale" :key="row.value">
                    <path
                        :d="`M${left} ${y(row.value)}H${right}`"
                        class="stroke-muted-foreground/35"
                        :stroke-dasharray="row.value ? '2 4' : undefined"
                    />
                    <text :x="left - 8" :y="y(row.value) + 4" text-anchor="end">
                        {{ row.text }}
                    </text>
                </g>
                <g v-for="tick in labels" :key="tick.index">
                    <path
                        :d="`M${x(tick.index)} ${TOP}V${HEIGHT - BOTTOM}`"
                        class="stroke-muted-foreground/35"
                        stroke-dasharray="2 4"
                    />
                    <text
                        :x="x(tick.index)"
                        :y="HEIGHT - 6"
                        text-anchor="middle"
                    >
                        {{ tick.text }}
                    </text>
                </g>

                <path
                    v-if="picked !== null"
                    :d="`M${x(picked)} ${TOP}V${HEIGHT - BOTTOM}`"
                    class="stroke-muted-foreground"
                />
                <g
                    v-for="(one, index) in series"
                    :key="one.label"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                >
                    <path
                        v-if="one.main"
                        :d="`${line(index)}L${x(drawn(index).length - 1)} ${y(0)}L${x(0)} ${y(0)}Z`"
                        class="fill-chart-1/10"
                    />
                    <path
                        :d="line(index)"
                        fill="none"
                        stroke-width="2.5"
                        :class="one.main ? 'stroke-chart-1' : 'stroke-chart-2'"
                        :stroke-dasharray="one.main ? undefined : '1 5'"
                    />
                    <circle
                        v-if="
                            picked !== null &&
                            points[picked].values[index] !== null
                        "
                        :cx="x(picked)"
                        :cy="y(points[picked].values[index]!)"
                        r="5"
                        class="stroke-card"
                        :class="one.main ? 'fill-chart-1' : 'fill-chart-2'"
                        stroke-width="2"
                    />
                </g>
            </svg>
        </div>
    </div>
</template>
