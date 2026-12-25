<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import SelectField from '@/components/SelectField.vue';
import TextField from '@/components/TextField.vue';
import { metresBetween } from '@/lib/maps';
import type { FiberBoxOption } from '@/types';

/** Which port of which fiber box a customer's cable is in. The nearest box comes first when their place is known. */
const props = defineProps<{
    /** Boxes of the customer's POP with a free port. */
    boxes: FiberBoxOption[];
    near: { latitude: number; longitude: number } | null;
    saved?: {
        fiber_box_id: number | null;
        fiber_port: number | null;
        drop_length: number | null;
    } | null;
    errors: Record<string, string | undefined>;
}>();

/** Another box or port is chosen: the box's code, nothing when they are not on a box. */
const emit = defineEmits<{
    plugged: [box: string | undefined, port: string];
}>();

// A select box cannot hold an empty value.
const NONE = 'none';
const box = ref(String(props.saved?.fiber_box_id ?? NONE));
const port = ref(String(props.saved?.fiber_port ?? ''));

const metres = (option: FiberBoxOption) =>
    props.near && option.latitude !== null && option.longitude !== null
        ? metresBetween(props.near, {
              latitude: option.latitude,
              longitude: option.longitude,
          })
        : Infinity;

/** Their own port is in the list to keep, but it is not free. */
const freeIn = (option: FiberBoxOption) =>
    option.free.filter(
        (number) =>
            Number(option.value) !== props.saved?.fiber_box_id ||
            number !== props.saved.fiber_port,
    ).length;

const boxOptions = computed(() => [
    { value: NONE, label: 'Not on a box' },
    ...props.boxes
        .map((option) => ({ option, away: metres(option) }))
        // Infinity - Infinity is NaN: those keep the order of their codes.
        .sort((a, b) => a.away - b.away || 0)
        .map(({ option, away }) => ({
            value: option.value,
            label:
                `${option.label}, ${freeIn(option)} free` +
                (away === Infinity ? '' : `, ${Math.round(away)} m away`),
        })),
]);

const free = computed(
    () => props.boxes.find((option) => option.value === box.value)?.free ?? [],
);

// Another POP has other boxes.
watch(
    () => props.boxes,
    (boxes) => {
        if (!boxes.some((option) => option.value === box.value)) {
            box.value = NONE;
        }
    },
);

watch(free, (ports) => {
    if (!ports.includes(Number(port.value))) {
        port.value = String(ports[0] ?? '');
    }
});

watch([box, port], () =>
    emit(
        'plugged',
        props.boxes.find((option) => option.value === box.value)?.label,
        port.value,
    ),
);
</script>

<template>
    <SelectField
        id="fiber-box"
        v-model="box"
        label="Fiber box (optional)"
        :options="boxOptions"
        :error="errors.fiber_box_id"
    />
    <input type="hidden" name="fiber_box_id" :value="box === NONE ? '' : box" />
    <template v-if="box !== NONE">
        <SelectField
            id="fiber-port"
            v-model="port"
            name="fiber_port"
            label="Port"
            :options="
                free.map((number) => ({
                    value: String(number),
                    label: `Port ${number}`,
                }))
            "
            :error="errors.fiber_port"
        />
        <TextField
            id="drop-length"
            name="drop_length"
            label="Cable to the home (optional)"
            :default-value="saved?.drop_length ?? ''"
            :error="errors.drop_length"
            suffix="m"
            inputmode="numeric"
            autocomplete="off"
            placeholder="45"
        />
    </template>
</template>
