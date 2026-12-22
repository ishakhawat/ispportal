const oneDecimal = new Intl.NumberFormat('en', { maximumFractionDigits: 1 });

/** 4200000000 bytes as "4.2 GB"; decimal units, like data packages are sold. TB only from 10 TB, so a customer's use reads like their limit. */
export function formatBytes(bytes: number): string {
    if (bytes >= 1e13) {
        return `${oneDecimal.format(bytes / 1e12)} TB`;
    }

    return bytes >= 1e9
        ? `${oneDecimal.format(bytes / 1e9)} GB`
        : `${Math.round(bytes / 1e6)} MB`;
}

/** 14800000 bits per second as "14.8" (Mbps). */
export function formatMbps(bits: number): string {
    return oneDecimal.format(bits / 1e6);
}
