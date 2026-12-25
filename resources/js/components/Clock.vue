<script setup lang="ts">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

/** A round clock: choose the hour, then the minute. The value is "22:30", or '' for no time. */
const model = defineModel<string>({ required: true });
defineEmits<{ done: [] }>();

const part = ref<'hour' | 'minute'>('hour');
const time = computed(() => {
    const [hour, minute] = (model.value || '00:00').split(':').map(Number);

    return { hour, minute };
});
const twoDigits = (value: number) => String(value).padStart(2, '0');

function set(hour: number, minute: number) {
    model.value = `${twoDigits(hour)}:${twoDigits(minute)}`;
}

/** The place on the dial: 0 at the top to 11. Between two numbers for a typed minute like 22. */
const place = computed(() =>
    part.value === 'hour' ? time.value.hour % 12 : time.value.minute / 5,
);

const numbers = computed(() =>
    Array.from({ length: 12 }, (_, index) => {
        const angle = (index * Math.PI) / 6;

        return {
            index,
            text: part.value === 'hour' ? index || 12 : twoDigits(index * 5),
            left: `${50 + 39.4 * Math.sin(angle)}%`,
            top: `${50 - 39.4 * Math.cos(angle)}%`,
        };
    }),
);

function choose(index: number) {
    if (part.value === 'minute') {
        return set(time.value.hour, index * 5);
    }

    set(index + (time.value.hour < 12 ? 0 : 12), time.value.minute);
    part.value = 'minute';
}

const ring =
    'cursor-pointer outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <div class="p-3.5">
        <div class="mb-3.5 flex items-center justify-center gap-0.5">
            <template v-for="name in ['hour', 'minute'] as const" :key="name">
                <span
                    v-if="name === 'minute'"
                    class="text-2xl text-muted-foreground"
                    aria-hidden="true"
                    >:</span
                >
                <button
                    type="button"
                    class="h-11 rounded-md px-2 text-3xl font-medium text-muted-foreground tabular-nums aria-pressed:bg-primary/10 aria-pressed:text-primary"
                    :class="ring"
                    :aria-label="`Choose the ${name}, now ${name === 'hour' ? time.hour % 12 || 12 : twoDigits(time.minute)}`"
                    :aria-pressed="part === name"
                    @click="part = name"
                >
                    {{
                        name === 'hour'
                            ? time.hour % 12 || 12
                            : twoDigits(time.minute)
                    }}
                </button>
            </template>
            <div class="ml-2.5 grid gap-1">
                <button
                    v-for="(half, index) in ['AM', 'PM']"
                    :key="half"
                    type="button"
                    class="h-9 w-12 rounded-md text-xs hover:bg-accent aria-pressed:bg-primary aria-pressed:font-medium aria-pressed:text-primary-foreground sm:h-6"
                    :class="ring"
                    :aria-pressed="time.hour >= 12 === Boolean(index)"
                    @click="set((time.hour % 12) + index * 12, time.minute)"
                >
                    {{ half }}
                </button>
            </div>
        </div>

        <p class="sr-only" aria-live="polite">Choose the {{ part }}</p>
        <div
            role="group"
            :aria-label="part === 'hour' ? 'Hour' : 'Minute'"
            class="relative mx-auto size-64 rounded-full bg-muted sm:size-52"
        >
            <span
                class="absolute bottom-1/2 left-1/2 h-[39.4%] w-0.5 origin-bottom -translate-x-1/2 bg-primary"
                :style="{ rotate: `${place * 30}deg` }"
                aria-hidden="true"
            >
                <span
                    class="absolute top-0 left-1/2 size-2 -translate-1/2 rounded-full bg-primary"
                />
            </span>
            <span
                class="absolute top-1/2 left-1/2 size-2 -translate-1/2 rounded-full bg-primary"
                aria-hidden="true"
            />
            <button
                v-for="number in numbers"
                :key="number.index"
                type="button"
                class="absolute size-11 -translate-1/2 rounded-full text-sm tabular-nums hover:bg-primary/10 aria-pressed:bg-primary aria-pressed:font-medium aria-pressed:text-primary-foreground sm:size-9"
                :class="ring"
                :style="{ left: number.left, top: number.top }"
                :aria-pressed="place === number.index"
                :data-focused="place === number.index ? '' : undefined"
                @click="choose(number.index)"
            >
                {{ number.text }}
            </button>
        </div>

        <div class="mt-3 flex justify-end border-t pt-2">
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="text-primary max-sm:h-11"
                @click="$emit('done')"
            >
                Done
            </Button>
        </div>
    </div>
</template>
