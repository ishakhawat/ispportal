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

/** 1640000000 bits per second as "1.6 Gbps"; 460000000 as "460 Mbps". */
export function formatSpeed(bits: number): string {
    return bits >= 1e9
        ? `${oneDecimal.format(bits / 1e9)} Gbps`
        : `${formatMbps(bits)} Mbps`;
}

/** 14800000 bits per second as "14.8" (Mbps). */
export function formatMbps(bits: number): string {
    return oneDecimal.format(bits / 1e6);
}

/** 709950 paisa as "৳7,099.50", and 700000 as "৳7,000". */
export function formatMoney(minor: number, symbol: string): string {
    const digits = minor % 100 ? 2 : 0;
    const amount = (Math.abs(minor) / 100).toLocaleString('en-US', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });

    return `${minor < 0 ? '−' : ''}${symbol}${amount}`;
}

/** "2026-12-28" as "Mon, 28 Dec 2026". */
export function formatDay(day: string): string {
    // toDateString() is always "Mon Dec 28 2026", in every browser.
    const [weekday, month, date, year] = new Date(`${day}T00:00`)
        .toDateString()
        .split(' ');

    return `${weekday}, ${Number(date)} ${month} ${year}`;
}
