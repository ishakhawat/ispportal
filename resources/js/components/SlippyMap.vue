<script setup lang="ts" generic="T extends MapPoint">
import { Minus, Plus } from '@lucide/vue';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import type { MapLine, MapPoint } from '@/types';

/** A map to drag and zoom, with the slot standing on each point. Pictures come from `url` ({z}/{x}/{y}). */
const props = defineProps<{
    label: string;
    url: string;
    credit: string;
    points: T[];
    /** Drawn under the points. */
    lines?: MapLine[];
    /** The map moves to show these; again whenever `fitKey` changes. */
    fit: MapPoint[];
    fitKey: string;
    /** Pixels at the bottom that something covers, kept free when the map moves. */
    covered?: number;
}>();

const TILE = 256;
const [MIN_ZOOM, MAX_ZOOM] = [5, 18];
// All of Bangladesh.
const center = ref({ latitude: 23.8, longitude: 90.35 });
const zoom = ref(7);

const surface = useTemplateRef<HTMLElement>('surface');
const { width, height } = useElementSize(surface);

/** Pixels from the top left of the whole world at a zoom level (Web Mercator). */
function project(point: Omit<MapPoint, 'key'>, level = zoom.value) {
    const world = TILE * 2 ** level;
    const angle = (point.latitude * Math.PI) / 180;

    return {
        x: ((point.longitude + 180) / 360) * world,
        y: ((1 - Math.asinh(Math.tan(angle)) / Math.PI) / 2) * world,
    };
}

function unproject(x: number, y: number, level = zoom.value) {
    const world = TILE * 2 ** level;

    return {
        latitude:
            (Math.atan(Math.sinh(Math.PI * (1 - (2 * y) / world))) * 180) /
            Math.PI,
        longitude: (x / world) * 360 - 180,
    };
}

const corner = computed(() => {
    const middle = project(center.value);

    return {
        x: middle.x - width.value / 2,
        y: middle.y - height.value / 2,
    };
});

const tiles = computed(() => {
    const count = 2 ** zoom.value;
    const list = [];

    for (
        let x = Math.floor(corner.value.x / TILE);
        x * TILE < corner.value.x + width.value;
        x++
    ) {
        for (
            let y = Math.floor(corner.value.y / TILE);
            y * TILE < corner.value.y + height.value;
            y++
        ) {
            if (x >= 0 && y >= 0 && x < count && y < count) {
                list.push({
                    key: `${zoom.value}/${x}/${y}`,
                    src: props.url
                        .replace('{z}', String(zoom.value))
                        .replace('{x}', String(x))
                        .replace('{y}', String(y)),
                    left: x * TILE - corner.value.x,
                    top: y * TILE - corner.value.y,
                });
            }
        }
    }

    return list;
});

/** Nothing until the size is known: the server cannot place points. */
const sized = computed(() => width.value > 0);

/** Only the points on screen are drawn. */
const visible = computed(() =>
    (sized.value ? props.points : [])
        .map((point) => {
            const { x, y } = project(point);

            return { point, left: x - corner.value.x, top: y - corner.value.y };
        })
        .filter(
            ({ left, top }) =>
                left > -80 &&
                top > -30 &&
                left < width.value + 80 &&
                top < height.value + 60,
        ),
);

/** Softly bent, so lines that share an end stay apart. */
const paths = computed(() =>
    (sized.value ? (props.lines ?? []) : []).map((line) => {
        const [a, b] = [project(line.from), project(line.to)].map((place) => ({
            x: place.x - corner.value.x,
            y: place.y - corner.value.y,
        }));
        const bend = 0.12;

        return {
            ...line,
            d: `M${a.x} ${a.y}Q${(a.x + b.x) / 2 - (b.y - a.y) * bend} ${(a.y + b.y) / 2 + (b.x - a.x) * bend} ${b.x} ${b.y}`,
        };
    }),
);

/** Zooms in or out by one step, keeping what is under (x, y) in place. */
function zoomBy(step: number, x = width.value / 2, y = height.value / 2) {
    const next = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, zoom.value + step));

    if (next === zoom.value) {
        return;
    }

    const under = project(
        unproject(corner.value.x + x, corner.value.y + y),
        next,
    );
    center.value = unproject(
        under.x - x + width.value / 2,
        under.y - y + height.value / 2,
        next,
    );
    zoom.value = next;
}

let scrolled = 0;
function wheel(event: WheelEvent) {
    scrolled += event.deltaY;

    if (Math.abs(scrolled) >= 60) {
        const box = surface.value!.getBoundingClientRect();
        zoomBy(
            scrolled > 0 ? -1 : 1,
            event.clientX - box.left,
            event.clientY - box.top,
        );
        scrolled = 0;
    }
}

// Dragging with one finger or the mouse, zooming with two fingers.
const fingers = new Map<number, { x: number; y: number }>();
let spread = 0;
let dragged = false;

const distance = () => {
    const [a, b] = [...fingers.values()];

    return Math.hypot(a.x - b.x, a.y - b.y);
};

function down(event: PointerEvent) {
    fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    dragged = false;

    if (fingers.size === 2) {
        spread = distance();
    }
}

function move(event: PointerEvent) {
    const last = fingers.get(event.pointerId);

    if (!last) {
        return;
    }

    const [dx, dy] = [event.clientX - last.x, event.clientY - last.y];

    // A small shake is still a press on a point.
    if (!dragged && fingers.size === 1 && Math.hypot(dx, dy) < 5) {
        return;
    }

    if (!dragged) {
        dragged = true;
        surface.value!.setPointerCapture(event.pointerId);
    }

    fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });

    if (fingers.size === 2) {
        const ratio = distance() / spread;

        if (ratio > 1.6 || ratio < 0.625) {
            zoomBy(ratio > 1 ? 1 : -1);
            spread = distance();
        }

        return;
    }

    const middle = project(center.value);
    center.value = unproject(middle.x - dx, middle.y - dy);
}

function up(event: PointerEvent) {
    fingers.delete(event.pointerId);
}

/** The end of a drag is not a press on the point under it. */
function click(event: MouseEvent) {
    if (dragged) {
        event.preventDefault();
        event.stopPropagation();
        dragged = false;
    }
}

function key(event: KeyboardEvent) {
    const step = {
        ArrowLeft: [-1, 0],
        ArrowRight: [1, 0],
        ArrowUp: [0, -1],
        ArrowDown: [0, 1],
    }[event.key];

    if (step) {
        event.preventDefault();
        const middle = project(center.value);
        center.value = unproject(
            middle.x + step[0] * 80,
            middle.y + step[1] * 80,
        );
    } else if (event.key === '+' || event.key === '=') {
        zoomBy(1);
    } else if (event.key === '-') {
        zoomBy(-1);
    }
}

watch(
    [() => props.fitKey, sized],
    () => {
        if (!props.fit.length || !width.value) {
            return;
        }

        let level = 17;
        let box = { left: 0, right: 0, top: 0, bottom: 0 };

        for (; level >= MIN_ZOOM; level--) {
            const places = props.fit.map((point) => project(point, level));
            const xs = places.map((place) => place.x);
            const ys = places.map((place) => place.y);
            box = {
                left: Math.min(...xs),
                right: Math.max(...xs),
                top: Math.min(...ys),
                bottom: Math.max(...ys),
            };

            if (
                box.right - box.left < width.value - 140 &&
                box.bottom - box.top < height.value - 140 - (props.covered ?? 0)
            ) {
                break;
            }
        }

        level = Math.max(level, MIN_ZOOM);
        zoom.value = level;
        center.value = unproject(
            (box.left + box.right) / 2,
            (box.top + box.bottom + (props.covered ?? 0)) / 2,
            level,
        );
    },
    { immediate: true },
);
</script>

<template>
    <!-- Clip, not hidden: focus on a pin at the edge must not scroll the map away. -->
    <div class="relative isolate overflow-clip bg-muted">
        <div
            ref="surface"
            role="group"
            tabindex="0"
            :aria-label="`${label}. Arrow keys move it, plus and minus zoom.`"
            class="absolute inset-0 cursor-grab touch-none outline-none select-none focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset active:cursor-grabbing"
            @wheel.prevent="wheel"
            @pointerdown="down"
            @pointermove="move"
            @pointerup="up"
            @pointercancel="up"
            @click.capture="click"
            @dragstart.prevent
            @keydown.self="key"
        >
            <img
                v-for="tile in tiles"
                :key="tile.key"
                :src="tile.src"
                alt=""
                draggable="false"
                referrerpolicy="strict-origin-when-cross-origin"
                class="pointer-events-none absolute size-64 max-w-none opacity-65 saturate-50 dark:opacity-45 dark:hue-rotate-180 dark:invert"
                :style="{ left: `${tile.left}px`, top: `${tile.top}px` }"
            />
            <svg
                class="pointer-events-none absolute inset-0 size-full fill-none stroke-3"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <path
                    v-for="line in paths"
                    :key="line.key"
                    :d="line.d"
                    :class="
                        line.broken ? 'stroke-destructive' : 'stroke-primary/70'
                    "
                    :stroke-dasharray="line.broken ? '1 8' : undefined"
                />
            </svg>
            <div
                v-for="{ point, left, top } in visible"
                :key="point.key"
                class="absolute -translate-x-1/2 -translate-y-full hover:z-10 has-aria-pressed:z-20"
                :style="{ left: `${left}px`, top: `${top}px` }"
            >
                <slot :point="point" />
            </div>
        </div>

        <div class="absolute top-3 right-3 grid gap-1">
            <Button
                variant="outline"
                size="icon"
                class="bg-card dark:bg-card"
                aria-label="Zoom in"
                @click="zoomBy(1)"
            >
                <Plus aria-hidden="true" />
            </Button>
            <Button
                variant="outline"
                size="icon"
                class="bg-card dark:bg-card"
                aria-label="Zoom out"
                @click="zoomBy(-1)"
            >
                <Minus aria-hidden="true" />
            </Button>
        </div>
        <p
            class="absolute right-0 bottom-0 bg-card/90 px-2 py-0.5 text-xs text-muted-foreground"
        >
            {{ credit }}
        </p>
    </div>
</template>
