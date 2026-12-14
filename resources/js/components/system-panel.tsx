import { SectionTitle } from '@/components/ui';
import { cn } from '@/lib/utils';
import type { MemoryPressure, SystemStats, Usage } from '@/types/launcher';

/**
 * Bytes as GB or TB, one decimal below 100. Memory uses 1024 and disks 1000
 * per step, the same units Activity Monitor and Finder show.
 */
export function formatBytes(bytes: number, base: 1000 | 1024): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = bytes;
    let unit = 0;

    while (value >= base && unit < units.length - 1) {
        value /= base;
        unit++;
    }

    const round = (number: number) =>
        number < 100 ? Math.round(number * 10) / 10 : Math.round(number);

    // 999.7 GB would round to "1000 GB": show "1 TB" instead.
    if (round(value) >= base && unit < units.length - 1) {
        value /= base;
        unit++;
    }

    return `${round(value)} ${units[unit]}`;
}

export function SystemPanel({ stats }: { stats: SystemStats | null }) {
    return (
        <section className="flex flex-col gap-2">
            <SectionTitle>System</SectionTitle>
            <div className="flex flex-col gap-3 rounded-lg border border-line bg-panel px-3 py-2.5">
                <UsageBar
                    label="RAM"
                    usage={stats?.memory}
                    loading={stats === null}
                    base={1024}
                />
                <MemoryDetails stats={stats} />
                <UsageBar
                    label="Storage"
                    usage={stats?.storage}
                    loading={stats === null}
                    base={1000}
                />
            </div>
        </section>
    );
}

function UsageBar({
    label,
    usage,
    loading,
    base,
}: {
    label: string;
    usage: Usage | null | undefined;
    loading: boolean;
    base: 1000 | 1024;
}) {
    if (loading || !usage) {
        return (
            <div>
                <div className="flex items-baseline justify-between gap-2">
                    <span className="font-medium">{label}</span>
                    <span className="text-[11px] text-muted">
                        {loading ? 'Checking…' : 'Could not read'}
                    </span>
                </div>
                <div className="mt-1.5 h-1.5 rounded-full bg-raised" />
            </div>
        );
    }

    const percent = usage.total > 0 ? (usage.used / usage.total) * 100 : 0;
    const used = formatBytes(usage.used, base);
    const total = formatBytes(usage.total, base);
    const free = formatBytes(usage.free, base);

    return (
        <div>
            <div className="flex items-baseline justify-between gap-2">
                <span className="font-medium">{label}</span>
                <span className="text-[11px] text-muted tabular-nums">
                    {used} / {total}
                </span>
            </div>
            <div
                role="meter"
                aria-label={`${label} used`}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={Math.round(percent)}
                aria-valuetext={`${used} of ${total} used, ${free} left`}
                className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-raised"
            >
                <div
                    className={cn(
                        'h-full rounded-full transition-[width] duration-500',
                        percent >= 90
                            ? 'bg-red-500'
                            : percent >= 80
                              ? 'bg-amber-500'
                              : 'bg-accent',
                    )}
                    style={{ width: `${Math.min(100, percent)}%` }}
                />
            </div>
            <div className="mt-1 text-[11px] text-muted tabular-nums">
                {free} left
            </div>
        </div>
    );
}

const pressureLabel: Record<MemoryPressure, string> = {
    normal: 'Normal',
    warning: 'High',
    critical: 'Critical',
};

const pressureDot: Record<MemoryPressure, string> = {
    normal: 'bg-green-500',
    warning: 'bg-amber-500',
    critical: 'bg-red-500',
};

/**
 * Swap and memory pressure under the RAM bar. Pressure, not "RAM used", says
 * whether the Mac is short of memory: macOS fills spare RAM with cache.
 */
function MemoryDetails({ stats }: { stats: SystemStats | null }) {
    const loading = stats === null;
    const swap = stats?.swap;
    const pressure = stats?.pressure;

    return (
        <div className="-mt-1.5 flex flex-col gap-0.5 text-[11px]">
            <div className="flex items-baseline justify-between gap-2">
                <span className="text-muted">Swap</span>
                <span className="text-muted tabular-nums">
                    {loading
                        ? 'Checking…'
                        : !swap
                          ? 'Could not read'
                          : swap.used === 0
                            ? 'None used'
                            : `${formatBytes(swap.used, 1024)} used`}
                </span>
            </div>
            <div className="flex items-baseline justify-between gap-2">
                <span className="text-muted">Memory pressure</span>
                {loading || !pressure ? (
                    <span className="text-muted">
                        {loading ? 'Checking…' : 'Could not read'}
                    </span>
                ) : (
                    <span className="inline-flex items-center gap-1.5">
                        <span
                            className={cn(
                                'size-1.5 rounded-full',
                                pressureDot[pressure],
                            )}
                        />
                        {pressureLabel[pressure]}
                    </span>
                )}
            </div>
        </div>
    );
}
