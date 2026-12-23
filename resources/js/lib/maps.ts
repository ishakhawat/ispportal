import type { MapPoint } from '@/types';

type Place = Omit<MapPoint, 'key'>;

/** Google Maps directions to a place, or to the address when the place is not saved. */
export function directionsUrl(to: {
    latitude: number | null;
    longitude: number | null;
    address: string;
}): string {
    return (
        'https://www.google.com/maps/dir/?api=1&destination=' +
        encodeURIComponent(
            to.latitude !== null && to.longitude !== null
                ? `${to.latitude},${to.longitude}`
                : to.address,
        )
    );
}

/** Straight-line metres; flat-earth is exact enough across one POP. */
export function metresBetween(a: Place, b: Place): number {
    const degree = 111_320;

    return Math.hypot(
        (a.latitude - b.latitude) * degree,
        (a.longitude - b.longitude) *
            degree *
            Math.cos((a.latitude * Math.PI) / 180),
    );
}
