import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import { Separator } from '@/components/ui/separator';
import { ScoreDonut } from '@/components/score-donut';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useId, type ReactNode } from 'react';

export interface BreakdownItem {
    label: string;
    value: number;
}

export interface ActivityItem {
    id: number;
    title: string;
    description: string;
    meta?: string | null;
    created_at?: string | null;
}

export interface TrendSeriesPoint {
    label: string;
    primary: number;
    secondary?: number;
    tertiary?: number;
}

export function DashboardQuickStat({
    title,
    value,
    hint,
    donutValue,
}: {
    title: string;
    value: string;
    hint: string;
    donutValue?: number;
}) {
    return (
        <div className="rounded-lg border border-border/70 bg-card px-4 py-3 shadow-none">
            <div className="flex items-center justify-between gap-4">
                <div className="min-w-0 flex-1">
                    <p className="text-xs uppercase tracking-[0.2em] text-muted-foreground">{title}</p>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-foreground">{value}</p>
                    <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
                </div>
                {typeof donutValue === 'number' ? <DashboardInlineScore value={donutValue} size="sm" /> : null}
            </div>
        </div>
    );
}

export function DashboardMetricCard({
    label,
    value,
    detail,
    icon,
    donutValue,
}: {
    label: string;
    value: string | number;
    detail: string;
    icon: ReactNode;
    donutValue?: number;
}) {
    return (
        <Card className="border-border/70 bg-card shadow-none">
            <CardHeader className="space-y-4">
                <div className="flex items-center justify-between">
                    <span className="text-sm text-muted-foreground">{label}</span>
                    <div className="rounded-xl bg-primary/10 p-2 text-primary">{icon}</div>
                </div>
                <div className="flex items-center justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <div className="text-3xl font-semibold tracking-tight text-foreground tabular-nums">{value}</div>
                        <p className="mt-1 text-xs leading-5 text-muted-foreground">{detail}</p>
                    </div>
                    {typeof donutValue === 'number' ? <DashboardInlineScore value={donutValue} /> : null}
                </div>
            </CardHeader>
        </Card>
    );
}

export function DashboardBreakdownCard({
    title,
    description,
    items,
    icon,
}: {
    title: string;
    description: string;
    items: BreakdownItem[];
    icon: ReactNode;
}) {
    const total = items.reduce((sum, item) => sum + item.value, 0) || 1;

    return (
        <Card className="border-border/70 bg-card shadow-none">
            <CardHeader>
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <CardTitle className="text-base font-medium">{title}</CardTitle>
                        <CardDescription className="text-muted-foreground">{description}</CardDescription>
                    </div>
                    <div className="rounded-xl bg-primary/10 p-2 text-primary">{icon}</div>
                </div>
            </CardHeader>
            <CardContent className="space-y-4">
                {items.map((item) => (
                    <div key={item.label} className="space-y-2">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-foreground">{item.label}</span>
                            <span className="tabular-nums text-muted-foreground">{item.value}</span>
                        </div>
                        <Progress className="h-2 bg-muted" value={(item.value / total) * 100} />
                    </div>
                ))}
            </CardContent>
        </Card>
    );
}

export function DashboardActionCard({
    title,
    description,
    href,
    icon,
    badge,
}: {
    title: string;
    description: string;
    href: string;
    icon: ReactNode;
    badge?: string;
}) {
    return (
        <Link href={href} className="block">
            <Card className="h-full border-border/70 bg-card shadow-none transition-colors hover:bg-muted/40">
                <CardHeader className="space-y-4">
                    <div className="flex items-center justify-between gap-4">
                        <div className="rounded-xl bg-primary/10 p-2 text-primary">{icon}</div>
                        <div className="flex items-center gap-2">
                            {badge ? <Badge variant="outline">{badge}</Badge> : null}
                            <ArrowRight className="size-4 text-muted-foreground" />
                        </div>
                    </div>
                    <div className="space-y-1">
                        <CardTitle className="text-base font-medium">{title}</CardTitle>
                        <CardDescription className="text-muted-foreground">{description}</CardDescription>
                    </div>
                </CardHeader>
            </Card>
        </Link>
    );
}

export function DashboardActivityFeed({
    title,
    description,
    items,
    emptyMessage,
}: {
    title: string;
    description: string;
    items: ActivityItem[];
    emptyMessage: string;
}) {
    return (
        <Card className="border-border/70 bg-card shadow-none">
            <CardHeader>
                <CardTitle className="text-base font-medium">{title}</CardTitle>
                <CardDescription className="text-muted-foreground">{description}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                {items.length ? (
                    items.map((item, index) => (
                        <div key={item.id}>
                            <div className="flex items-start justify-between gap-4 py-1">
                                <div className="min-w-0 flex-1 space-y-1">
                                    <p className="text-sm font-medium text-foreground">{item.title}</p>
                                    <p className="text-xs leading-5 text-muted-foreground">{item.description}</p>
                                    {item.meta ? <p className="text-[11px] uppercase tracking-[0.18em] text-muted-foreground">{item.meta}</p> : null}
                                </div>
                                {item.created_at ? (
                                    <div className="whitespace-nowrap text-xs text-muted-foreground">{item.created_at}</div>
                                ) : null}
                            </div>
                            {index < items.length - 1 ? <Separator /> : null}
                        </div>
                    ))
                ) : (
                    <div className="rounded-lg border border-dashed border-border/70 bg-muted/30 p-4 text-sm text-muted-foreground">
                        {emptyMessage}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export function DashboardTrendChart({
    title,
    description,
    points,
    legends,
}: {
    title: string;
    description: string;
    points: TrendSeriesPoint[];
    legends: { label: string; tone: string }[];
}) {
    const values = points.flatMap((point) => [point.primary, point.secondary ?? 0, point.tertiary ?? 0]);
    const max = Math.max(...values, 1);

    return (
        <Card className="border-border/70 bg-card shadow-none">
            <CardHeader>
                <CardTitle className="text-base font-medium">{title}</CardTitle>
                <CardDescription className="text-muted-foreground">{description}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
                <div className="grid h-64 grid-cols-6 items-end gap-3 rounded-lg border border-border/70 bg-muted/30 p-4">
                    {points.map((point) => (
                        <div key={point.label} className="flex h-full flex-col justify-end gap-2">
                            <div className="flex h-full items-end justify-center gap-1.5">
                                <TrendBar value={point.primary} max={max} className="bg-primary" />
                                {typeof point.secondary === 'number' ? (
                                    <TrendBar value={point.secondary} max={max} className="bg-primary/70" />
                                ) : null}
                                {typeof point.tertiary === 'number' ? (
                                    <TrendBar value={point.tertiary} max={max} className="bg-primary/40" />
                                ) : null}
                            </div>
                            <div className="text-center text-xs text-muted-foreground">{point.label}</div>
                        </div>
                    ))}
                </div>
                <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                    {legends.map((legend) => (
                        <span key={legend.label} className="inline-flex items-center gap-2">
                            <span className={`size-2 rounded-full ${legend.tone}`} />
                            {legend.label}
                        </span>
                    ))}
                </div>
            </CardContent>
        </Card>
    );
}

export function DashboardRingCard({
    title,
    description,
    value,
    subtitle,
    items,
}: {
    title: string;
    description: string;
    value: number;
    subtitle: string;
    items: BreakdownItem[];
}) {
    return (
        <Card className="border-border/70 bg-card shadow-none">
            <CardHeader>
                <CardTitle className="text-base font-medium">{title}</CardTitle>
                <CardDescription className="text-muted-foreground">{description}</CardDescription>
            </CardHeader>
            <CardContent>
                {items.length ? (
                    <ScoreDonut value={value} subtitle={subtitle} items={items} />
                ) : (
                    <div className="grid gap-6 lg:grid-cols-[180px_1fr] lg:items-center">
                        <ScoreDonut value={value} subtitle={subtitle} />
                        <div className="rounded-lg border border-dashed border-border/70 bg-muted/30 p-4 text-sm text-muted-foreground">
                            No section scoring is available yet.
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export function DashboardInlineScore({ value, size = 'md' }: { value: number; size?: 'sm' | 'md' }) {
    const clamped = Math.max(0, Math.min(100, value));
    const radius = size === 'sm' ? 16 : 18;
    const svgSize = size === 'sm' ? 40 : 44;
    const strokeWidth = 4;
    const circumference = 2 * Math.PI * radius;
    const dashOffset = circumference - (clamped / 100) * circumference;

    return (
        <div className="inline-flex items-center gap-2">
            <div
                className={`relative inline-flex items-center justify-center ${size === 'sm' ? 'h-10 w-10' : 'h-11 w-11'}`}
                aria-hidden="true"
            >
                <svg className="-rotate-90" width={svgSize} height={svgSize} viewBox={`0 0 ${svgSize} ${svgSize}`}>
                    <circle
                        cx={svgSize / 2}
                        cy={svgSize / 2}
                        r={radius}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth={strokeWidth}
                        className="text-border"
                    />
                    <circle
                        cx={svgSize / 2}
                        cy={svgSize / 2}
                        r={radius}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth={strokeWidth}
                        strokeLinecap="round"
                        strokeDasharray={circumference}
                        strokeDashoffset={dashOffset}
                        className="text-primary"
                    />
                </svg>
                <span className={`absolute font-semibold tabular-nums text-foreground ${size === 'sm' ? 'text-[10px]' : 'text-[11px]'}`}>
                    {Math.round(clamped)}
                </span>
            </div>
            <span className="font-medium tabular-nums text-foreground">{Math.round(clamped)}%</span>
        </div>
    );
}

function TrendBar({ value, max, className }: { value: number; max: number; className: string }) {
    const height = Math.max((value / max) * 100, value > 0 ? 8 : 2);

    return <div className={`w-3 rounded-sm ${className}`} style={{ height: `${height}%`, opacity: Math.max(0.32, value / max) }} />;
}

export interface HeroChartSeries {
    key: 'primary' | 'secondary' | 'tertiary';
    label: string;
    /** Tailwind text-color class; the chart resolves stroke and gradient fill from it. */
    tone: string;
}

/**
 * Compact area chart plus per-series totals, sized to sit in the hero card's
 * CardContent so the panel fills the row its taller sibling card creates.
 */
export function DashboardHeroChart({
    points,
    series,
    caption,
    emptyMessage = 'No activity recorded for this period yet.',
}: {
    points: TrendSeriesPoint[];
    series: HeroChartSeries[];
    caption: string;
    emptyMessage?: string;
}) {
    const reactId = useId();
    const gradientId = (key: string) => `hero-chart-${reactId.replace(/:/g, '')}-${key}`;

    const valueAt = (point: TrendSeriesPoint, key: HeroChartSeries['key']) => point[key] ?? 0;

    const allValues = points.flatMap((point) => series.map((item) => valueAt(point, item.key)));
    const max = Math.max(...allValues, 1);
    const hasData = allValues.some((value) => value > 0);

    const xAt = (index: number) => (points.length <= 1 ? 50 : (index / (points.length - 1)) * 100);
    const yAt = (value: number) => 96 - (value / max) * 84;

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs uppercase tracking-[0.18em] text-muted-foreground">{caption}</p>
                <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                    {series.map((item) => (
                        <span key={item.key} className="inline-flex items-center gap-2">
                            <span className={`size-2 rounded-full bg-current ${item.tone}`} />
                            {item.label}
                        </span>
                    ))}
                </div>
            </div>

            <div className="relative h-44 w-full overflow-hidden rounded-lg border border-border/70 bg-muted/30">
                <svg className="h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label={caption}>
                    <defs>
                        {series.map((item) => (
                            <linearGradient key={item.key} id={gradientId(item.key)} className={item.tone} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor="currentColor" stopOpacity="0.3" />
                                <stop offset="100%" stopColor="currentColor" stopOpacity="0.02" />
                            </linearGradient>
                        ))}
                    </defs>

                    {[0, 1, 2, 3].map((line) => (
                        <line
                            key={line}
                            x1="0"
                            x2="100"
                            y1={12 + line * 28}
                            y2={12 + line * 28}
                            stroke="currentColor"
                            strokeWidth="1"
                            strokeDasharray="2 3"
                            vectorEffect="non-scaling-stroke"
                            className="text-border"
                        />
                    ))}

                    {hasData
                        ? series.map((item) => {
                              const coords = points.map(
                                  (point, index) => [xAt(index), yAt(valueAt(point, item.key))] as [number, number],
                              );
                              const line = buildSmoothPath(coords);

                              if (!line) {
                                  return null;
                              }

                              return (
                                  <g key={item.key} className={item.tone}>
                                      <path d={`${line} L 100 100 L 0 100 Z`} fill={`url(#${gradientId(item.key)})`} stroke="none" />
                                      <path
                                          d={line}
                                          fill="none"
                                          stroke="currentColor"
                                          strokeWidth="2"
                                          strokeLinecap="round"
                                          strokeLinejoin="round"
                                          vectorEffect="non-scaling-stroke"
                                      />
                                  </g>
                              );
                          })
                        : null}
                </svg>

                {hasData ? null : (
                    <div className="absolute inset-0 flex items-center justify-center px-6 text-center text-sm text-muted-foreground">
                        {emptyMessage}
                    </div>
                )}
            </div>

            <div className="flex justify-between gap-2 text-xs text-muted-foreground">
                {points.map((point) => (
                    <span key={point.label}>{point.label}</span>
                ))}
            </div>

            <div className="grid gap-3 sm:grid-cols-3">
                {series.map((item) => {
                    const values = points.map((point) => valueAt(point, item.key));
                    const total = values.reduce((sum, value) => sum + value, 0);
                    const latest = values[values.length - 1] ?? 0;
                    const previous = values[values.length - 2] ?? 0;
                    const delta = latest - previous;

                    return (
                        <div key={item.key} className="rounded-lg border border-border/70 bg-muted/30 p-4">
                            <div className="flex items-center gap-2">
                                <span className={`size-2 rounded-full bg-current ${item.tone}`} />
                                <span className="text-xs uppercase tracking-[0.16em] text-muted-foreground">{item.label}</span>
                            </div>
                            <div className="mt-2 flex items-baseline gap-2">
                                <span className="text-xl font-semibold tabular-nums text-foreground">{total}</span>
                                <span className="text-xs tabular-nums text-muted-foreground">
                                    {delta === 0 ? 'no change' : `${delta > 0 ? '+' : ''}${delta} vs prev.`}
                                </span>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

/** Catmull-Rom control points converted to cubic beziers, clamped to the viewBox. */
function buildSmoothPath(coords: [number, number][]) {
    if (coords.length < 2) {
        return '';
    }

    const clampY = (value: number) => Math.max(4, Math.min(100, value));

    let path = `M ${coords[0][0]} ${clampY(coords[0][1])}`;

    for (let index = 0; index < coords.length - 1; index += 1) {
        const previous = coords[index - 1] ?? coords[index];
        const current = coords[index];
        const next = coords[index + 1];
        const following = coords[index + 2] ?? next;

        const c1x = current[0] + (next[0] - previous[0]) / 6;
        const c1y = clampY(current[1] + (next[1] - previous[1]) / 6);
        const c2x = next[0] - (following[0] - current[0]) / 6;
        const c2y = clampY(next[1] - (following[1] - current[1]) / 6);

        path += ` C ${c1x} ${c1y}, ${c2x} ${c2y}, ${next[0]} ${clampY(next[1])}`;
    }

    return path;
}
