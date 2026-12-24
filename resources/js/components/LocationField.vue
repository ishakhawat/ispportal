<script setup lang="ts">
import { ref, watch } from 'vue';
import TextField from '@/components/TextField.vue';

/** A place for the live map. Google Maps copies both numbers at once, so pasting them in either box fills both. */
const props = defineProps<{
    id: string;
    latitude?: number | null;
    longitude?: number | null;
    errors: Record<string, string | undefined>;
}>();

/** The place as it is typed, or null while it is not complete. */
const emit = defineEmits<{
    place: [place: { latitude: number; longitude: number } | null];
}>();

const latitude = ref(String(props.latitude ?? ''));
const longitude = ref(String(props.longitude ?? ''));

watch([latitude, longitude], (typed) => {
    const [lat, lng] = typed.map((text) => parseFloat(text));
    emit(
        'place',
        Number.isNaN(lat) || Number.isNaN(lng)
            ? null
            : { latitude: lat, longitude: lng },
    );
});

function paste(event: ClipboardEvent) {
    const pair = event.clipboardData
        ?.getData('text')
        .match(/^\D*?(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\D*$/);

    if (pair) {
        event.preventDefault();
        [, latitude.value, longitude.value] = pair;
    }
}
</script>

<template>
    <fieldset
        class="grid gap-4 sm:col-span-full sm:grid-cols-2 sm:gap-y-2"
        :aria-describedby="`${id}-hint`"
        @paste="paste"
    >
        <legend class="sr-only">Location</legend>
        <TextField
            :id="`${id}-latitude`"
            v-model="latitude"
            label="Latitude (optional)"
            name="latitude"
            :error="errors.latitude"
            inputmode="decimal"
            autocomplete="off"
            placeholder="23.8042"
        />
        <TextField
            :id="`${id}-longitude`"
            v-model="longitude"
            label="Longitude (optional)"
            name="longitude"
            :error="errors.longitude"
            inputmode="decimal"
            autocomplete="off"
            placeholder="90.3667"
        />
        <p
            :id="`${id}-hint`"
            class="col-span-full text-sm text-muted-foreground"
        >
            For the live map. In Google Maps, right-click the place (on a phone,
            press and hold it) and copy its two numbers. Paste them in either
            box to fill both.
        </p>
    </fieldset>
</template>
