import { formatBytes } from '@/lib/format';
import { t } from '@/lib/i18n';

export type UsageBar = { label: string; download: number; upload: number };

/** Download and upload for LineGraph. `total` names the sum shown until a point is picked. */
export function usageGraph(
    bars: UsageBar[],
    total: string,
    name = (label: string) => label,
) {
    const sum = (key: 'download' | 'upload') =>
        formatBytes(bars.reduce((bytes, bar) => bytes + bar[key], 0));

    return {
        series: [{ label: t('Download'), main: true }, { label: t('Upload') }],
        points: bars.map((bar) => ({
            name: name(bar.label),
            values: [bar.download, bar.upload],
            texts: [formatBytes(bar.download), formatBytes(bar.upload)],
        })),
        ticks: bars.map((bar) => bar.label),
        summary: { name: total, texts: [sum('download'), sum('upload')] },
        format: formatBytes,
        // A scale up to 5 MB, the smallest that formatBytes can tell apart.
        atLeast: 5e6,
    };
}
