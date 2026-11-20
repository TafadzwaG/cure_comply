import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CheckCircle2, ClipboardList, Download, Plus, ScanSearch, Search } from 'lucide-react';
import { useState } from 'react';
import { RiskBadge } from './risk-badge';
import { type RiskLevel, riskLabels, statusLabels } from './types';

interface Row {
    id: number;
    reference: string;
    title: string;
    tenant: string | null;
    owner: string | null;
    status: string;
    inherent_risk_level: RiskLevel | null;
    residual_risk_level: RiskLevel | null;
    regulator_consultation: boolean;
    next_review_at: string | null;
    review_overdue: boolean;
    updated_at: string;
}

interface Props {
    dpias: {
        data: Row[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    stats: Record<'total' | 'in_progress' | 'in_review' | 'approved' | 'high_risk' | 'review_due', number>;
    filters: { search?: string; status?: string; risk?: string; tenant_id?: string };
    canCreate: boolean;
    canExport: boolean;
    isSuperAdmin: boolean;
    tenants: { id: number; name: string }[];
}

const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' }) : '—';

export default function DpiaIndex({ dpias, stats, filters, canCreate, canExport, isSuperAdmin, tenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const query = (overrides: Record<string, string | undefined>) => {
        const next = { ...filters, search, ...overrides };
        return Object.fromEntries(Object.entries(next).filter(([, v]) => v && v !== 'all')) as Record<string, string>;
    };
    const apply = (overrides: Record<string, string | undefined> = {}) =>
        router.get('/dpias', query(overrides), { preserveState: true, preserveScroll: true });

    const statCards = [
        { key: 'in_progress', label: 'In progress', detail: 'Screening, draft or returned', icon: ClipboardList, status: undefined },
        { key: 'in_review', label: 'Awaiting review', detail: 'Waiting for DPO sign-off', icon: ScanSearch, status: 'in_review' },
        { key: 'approved', label: 'Approved', detail: 'Signed off and in force', icon: CheckCircle2, status: 'approved' },
        { key: 'high_risk', label: 'High residual risk', detail: 'High or critical after mitigation', icon: AlertTriangle, status: undefined },
        { key: 'review_due', label: 'Review due', detail: 'Due within 30 days or overdue', icon: CalendarClock, status: 'review_due' },
    ] as const;

    return (
        <PlatformLayout>
            <Head title="DPIAs" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="Data Protection Impact Assessments"
                    description="Screen new processing, assess and mitigate privacy risks, and keep an approved record for each high-risk activity."
                    icon={ScanSearch}
                    eyebrow="Privacy risk"
                >
                    {canExport && (
                        <Button asChild variant="outline" className="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white">
                            <a href={`/dpias?${new URLSearchParams({ ...query({}), export: 'xlsx' }).toString()}`}>
                                <Download data-icon="inline-start" />
                                Export register
                            </a>
                        </Button>
                    )}
                    {canCreate && <NewDpiaDialog isSuperAdmin={isSuperAdmin} tenants={tenants} />}
                </PageHeader>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    {statCards.map((card) => (
                        <Card key={card.key} className="shadow-none">
                            <CardHeader className="gap-1">
                                <div className="flex items-center justify-between gap-2">
                                    <CardDescription>{card.label}</CardDescription>
                                    <card.icon className="text-muted-foreground size-4" />
                                </div>
                                <CardTitle className="text-2xl tabular-nums">
                                    {card.status ? (
                                        <button type="button" className="hover:underline" onClick={() => apply({ status: card.status })}>
                                            {stats[card.key] ?? 0}
                                        </button>
                                    ) : (
                                        (stats[card.key] ?? 0)
                                    )}
                                </CardTitle>
                                <p className="text-muted-foreground text-xs">{card.detail}</p>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>DPIA register</CardTitle>
                        <CardDescription>{stats.total} assessments recorded. Risk levels show the highest risk after mitigation.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                apply();
                            }}
                        >
                            <FieldGroup className="flex-row flex-wrap items-end gap-3">
                                <Field className="min-w-[14rem] flex-1">
                                    <FieldLabel htmlFor="dpia-search">Search</FieldLabel>
                                    <Input
                                        id="dpia-search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Reference, title or organisation"
                                    />
                                </Field>
                                <Field className="w-full sm:w-52">
                                    <FieldLabel htmlFor="dpia-status">Status</FieldLabel>
                                    <Select value={filters.status ?? 'all'} onValueChange={(v) => apply({ status: v })}>
                                        <SelectTrigger id="dpia-status">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                <SelectItem value="all">All statuses</SelectItem>
                                                {Object.entries(statusLabels).map(([value, label]) => (
                                                    <SelectItem key={value} value={value}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                                <SelectItem value="review_due">Review due</SelectItem>
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field className="w-full sm:w-44">
                                    <FieldLabel htmlFor="dpia-risk">Residual risk</FieldLabel>
                                    <Select value={filters.risk ?? 'all'} onValueChange={(v) => apply({ risk: v })}>
                                        <SelectTrigger id="dpia-risk">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                <SelectItem value="all">Any risk</SelectItem>
                                                {Object.entries(riskLabels).map(([value, label]) => (
                                                    <SelectItem key={value} value={value}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                </Field>
                                {isSuperAdmin && (
                                    <Field className="w-full sm:w-56">
                                        <FieldLabel htmlFor="dpia-tenant">Organisation</FieldLabel>
                                        <Select
                                            value={filters.tenant_id ? String(filters.tenant_id) : 'all'}
                                            onValueChange={(v) => apply({ tenant_id: v })}
                                        >
                                            <SelectTrigger id="dpia-tenant">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectGroup>
                                                    <SelectItem value="all">All organisations</SelectItem>
                                                    {tenants.map((t) => (
                                                        <SelectItem key={t.id} value={String(t.id)}>
                                                            {t.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectGroup>
                                            </SelectContent>
                                        </Select>
                                    </Field>
                                )}
                                <Button type="submit" variant="outline">
                                    <Search data-icon="inline-start" />
                                    Search
                                </Button>
                            </FieldGroup>
                        </form>

                        {dpias.data.length ? (
                            <div className="overflow-x-auto">
                                <Table data-hide-below-lg="6" data-hide-below-md="2 5">
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Assessment</TableHead>
                                            <TableHead>Owner</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Residual risk</TableHead>
                                            <TableHead>Next review</TableHead>
                                            <TableHead>Updated</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {dpias.data.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="min-w-40">
                                                    <Link className="font-medium underline-offset-4 hover:underline" href={`/dpias/${row.id}`}>
                                                        {row.title}
                                                    </Link>
                                                    <p className="text-muted-foreground text-xs">
                                                        {row.reference}
                                                        {isSuperAdmin && row.tenant ? ` · ${row.tenant}` : ''}
                                                    </p>
                                                </TableCell>
                                                <TableCell>{row.owner ?? <span className="text-muted-foreground">Unassigned</span>}</TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">{statusLabels[row.status] ?? row.status}</Badge>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        {row.status === 'not_required' ? (
                                                            <span className="text-muted-foreground text-sm">—</span>
                                                        ) : (
                                                            <RiskBadge level={row.residual_risk_level} />
                                                        )}
                                                        {row.regulator_consultation && (
                                                            <AlertTriangle
                                                                className="size-4 text-amber-600"
                                                                aria-label="Regulator consultation flagged"
                                                            />
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className={row.review_overdue ? 'font-medium text-red-600' : ''}>
                                                    {formatDate(row.next_review_at)}
                                                    {row.review_overdue && <span className="block text-xs">Overdue</span>}
                                                </TableCell>
                                                <TableCell className="text-muted-foreground">{formatDate(row.updated_at)}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        ) : (
                            <EmptyState
                                icon={ScanSearch}
                                title={stats.total ? 'No DPIAs match these filters' : 'No DPIAs yet'}
                                description={
                                    stats.total
                                        ? 'Try a different search or clear the filters.'
                                        : 'Start a DPIA whenever a new system, vendor or use of personal data is planned.'
                                }
                            />
                        )}

                        {dpias.last_page > 1 && (
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-muted-foreground text-sm">
                                    Page {dpias.current_page} of {dpias.last_page} · {dpias.total} results
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        disabled={!dpias.prev_page_url}
                                        onClick={() => dpias.prev_page_url && router.get(dpias.prev_page_url)}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        variant="outline"
                                        disabled={!dpias.next_page_url}
                                        onClick={() => dpias.next_page_url && router.get(dpias.next_page_url)}
                                    >
                                        Next
                                    </Button>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}

function NewDpiaDialog({ isSuperAdmin, tenants }: { isSuperAdmin: boolean; tenants: { id: number; name: string }[] }) {
    const form = useForm({ title: '', tenant_id: '' });

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="highlight">
                    <Plus data-icon="inline-start" />
                    New DPIA
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Start a DPIA</DialogTitle>
                    <DialogDescription>
                        Name the system or processing activity. You'll answer screening questions first to confirm a full DPIA is needed.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => (isSuperAdmin ? data : { title: data.title }));
                        form.post('/dpias');
                    }}
                >
                    <FieldGroup>
                        {isSuperAdmin && (
                            <Field data-invalid={!!form.errors.tenant_id}>
                                <FieldLabel htmlFor="new-dpia-tenant">Organisation</FieldLabel>
                                <Select value={form.data.tenant_id} onValueChange={(v) => form.setData('tenant_id', v)}>
                                    <SelectTrigger id="new-dpia-tenant" aria-invalid={!!form.errors.tenant_id}>
                                        <SelectValue placeholder="Choose an organisation" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectGroup>
                                            {tenants.map((t) => (
                                                <SelectItem key={t.id} value={String(t.id)}>
                                                    {t.name}
                                                </SelectItem>
                                            ))}
                                        </SelectGroup>
                                    </SelectContent>
                                </Select>
                                <FieldError>{form.errors.tenant_id}</FieldError>
                            </Field>
                        )}
                        <Field data-invalid={!!form.errors.title}>
                            <FieldLabel htmlFor="new-dpia-title">System or processing activity</FieldLabel>
                            <Input
                                id="new-dpia-title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                placeholder="e.g. Biometric time and attendance system"
                                maxLength={255}
                                aria-invalid={!!form.errors.title}
                            />
                            <FieldDescription>A clear name helps reviewers and auditors find it later.</FieldDescription>
                            <FieldError>{form.errors.title}</FieldError>
                        </Field>
                        <Button type="submit" disabled={form.processing || !form.data.title.trim() || (isSuperAdmin && !form.data.tenant_id)}>
                            Create and start screening
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}
