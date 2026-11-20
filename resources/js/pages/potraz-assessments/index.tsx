import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ClipboardCheck, FilePenLine, Gauge, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { formatPercent, scoreTone } from './types';

interface Row {
    id: number;
    reference: string;
    controller_name: string;
    tenant: string | null;
    assessment_date: string | null;
    assessment_type: string | null;
    status: 'draft' | 'completed';
    overall_score: number | null;
    legend: string | null;
    updated_at: string;
}

interface Props {
    assessments: {
        data: Row[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    stats: { total: number; draft: number; completed: number; average: number | null };
    filters: { search?: string; status?: string };
    canCreate: boolean;
    isSuperAdmin: boolean;
    tenants: { id: number; name: string }[];
}

const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' }) : '—';

export default function PotrazAssessmentIndex({ assessments, stats, filters, canCreate, isSuperAdmin, tenants }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const apply = (overrides: Record<string, string | undefined> = {}) => {
        const next = { ...filters, search, ...overrides };
        router.get('/potraz-assessments', Object.fromEntries(Object.entries(next).filter(([, v]) => v && v !== 'all')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const cards = [
        { label: 'Assessments', value: String(stats.total), detail: 'All POTRAZ checklists', icon: ClipboardCheck },
        { label: 'In progress', value: String(stats.draft), detail: 'Drafts still being completed', icon: FilePenLine },
        { label: 'Completed', value: String(stats.completed), detail: 'Signed off and ready to share', icon: ClipboardCheck },
        { label: 'Average score', value: formatPercent(stats.average), detail: 'Across completed assessments', icon: Gauge },
    ];

    return (
        <PlatformLayout>
            <Head title="POTRAZ Assessments" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="POTRAZ Assessments"
                    description="Complete the Data Protection Compliance Assessment Checklist (Annexure A of the POTRAZ guidelines on the CDPA) and download it in the official layout."
                    icon={ClipboardCheck}
                    eyebrow="Regulatory checklist"
                >
                    {canCreate && <NewAssessment isSuperAdmin={isSuperAdmin} tenants={tenants} />}
                </PageHeader>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => (
                        <Card key={card.label} className="shadow-none">
                            <CardHeader className="gap-1">
                                <div className="flex items-center justify-between gap-2">
                                    <CardDescription>{card.label}</CardDescription>
                                    <card.icon className="text-muted-foreground size-4" />
                                </div>
                                <CardTitle className="text-2xl tabular-nums">{card.value}</CardTitle>
                                <p className="text-muted-foreground text-xs">{card.detail}</p>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>Assessment register</CardTitle>
                        <CardDescription>Scores use Yes = 2, Partial = 1, No = 0, with N/A excluded.</CardDescription>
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
                                    <FieldLabel htmlFor="potraz-search">Search</FieldLabel>
                                    <Input
                                        id="potraz-search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Data controller or reference"
                                    />
                                </Field>
                                <Field className="w-full sm:w-48">
                                    <FieldLabel htmlFor="potraz-status">Status</FieldLabel>
                                    <Select value={filters.status ?? 'all'} onValueChange={(v) => apply({ status: v })}>
                                        <SelectTrigger id="potraz-status">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                <SelectItem value="all">All statuses</SelectItem>
                                                <SelectItem value="draft">Draft</SelectItem>
                                                <SelectItem value="completed">Completed</SelectItem>
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Button type="submit" variant="outline">
                                    <Search data-icon="inline-start" />
                                    Search
                                </Button>
                            </FieldGroup>
                        </form>

                        {assessments.data.length ? (
                            <Table data-hide-below-lg="4" data-hide-below-md="3">
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Data controller</TableHead>
                                        <TableHead>Score</TableHead>
                                        <TableHead>Assessed</TableHead>
                                        <TableHead>Updated</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {assessments.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="min-w-44">
                                                <Link
                                                    className="font-medium underline-offset-4 hover:underline"
                                                    href={`/potraz-assessments/${row.id}`}
                                                >
                                                    {row.controller_name}
                                                </Link>
                                                <p className="text-muted-foreground text-xs">
                                                    {row.reference}
                                                    {isSuperAdmin && row.tenant ? ` · ${row.tenant}` : ''}
                                                    {row.assessment_type ? ` · ${row.assessment_type}` : ''}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                <span className={`font-semibold tabular-nums ${scoreTone(row.overall_score)}`}>
                                                    {formatPercent(row.overall_score)}
                                                </span>
                                                {row.legend && <p className="text-muted-foreground max-w-56 text-xs">{row.legend}</p>}
                                            </TableCell>
                                            <TableCell>{formatDate(row.assessment_date)}</TableCell>
                                            <TableCell className="text-muted-foreground">{formatDate(row.updated_at)}</TableCell>
                                            <TableCell>
                                                <Badge variant={row.status === 'completed' ? 'default' : 'secondary'}>
                                                    {row.status === 'completed' ? 'Completed' : 'Draft'}
                                                </Badge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        ) : (
                            <EmptyState
                                icon={ClipboardCheck}
                                title={stats.total ? 'No assessments match these filters' : 'No POTRAZ assessments yet'}
                                description={
                                    stats.total
                                        ? 'Try a different search or clear the filters.'
                                        : 'Start an assessment to work through the Annexure A checklist and produce the completed document.'
                                }
                            />
                        )}

                        {assessments.last_page > 1 && (
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-muted-foreground text-sm">
                                    Page {assessments.current_page} of {assessments.last_page}
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        disabled={!assessments.prev_page_url}
                                        onClick={() => assessments.prev_page_url && router.get(assessments.prev_page_url)}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        variant="outline"
                                        disabled={!assessments.next_page_url}
                                        onClick={() => assessments.next_page_url && router.get(assessments.next_page_url)}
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

function NewAssessment({ isSuperAdmin, tenants }: { isSuperAdmin: boolean; tenants: { id: number; name: string }[] }) {
    const form = useForm({ tenant_id: '' });

    if (!isSuperAdmin) {
        return (
            <Button variant="highlight" disabled={form.processing} onClick={() => form.post('/potraz-assessments')}>
                <Plus data-icon="inline-start" />
                New assessment
            </Button>
        );
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="highlight">
                    <Plus data-icon="inline-start" />
                    New assessment
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Start a POTRAZ assessment</DialogTitle>
                    <DialogDescription>Choose the organisation being assessed. Its name and sector are prefilled.</DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/potraz-assessments');
                    }}
                >
                    <FieldGroup>
                        <Field data-invalid={!!form.errors.tenant_id}>
                            <FieldLabel htmlFor="potraz-tenant">Organisation</FieldLabel>
                            <Select value={form.data.tenant_id} onValueChange={(v) => form.setData('tenant_id', v)}>
                                <SelectTrigger id="potraz-tenant" aria-invalid={!!form.errors.tenant_id}>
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
                        <Button type="submit" disabled={form.processing || !form.data.tenant_id}>
                            Start assessment
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}
