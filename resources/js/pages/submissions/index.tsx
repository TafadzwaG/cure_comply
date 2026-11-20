import { DataIndexPage } from '@/components/data-index-page';
import InputError from '@/components/input-error';
import { SortableTableHead } from '@/components/sortable-table-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { IndexStat, Paginated, SharedData, TableFilters } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ClipboardCheck, Eye, FileBadge2, FolderSync, LoaderCircle, MoreHorizontal, Pencil, Plus, RotateCw, ShieldCheck, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Submission {
    id: number;
    title: string;
    status: string;
    reporting_period?: string | null;
    compliance_framework_id?: number | null;
    framework?: { id: number; name: string } | null;
    score?: { overall_score?: number | null } | null;
    tenant?: { id: number; name: string } | null;
    can_update?: boolean;
    can_delete?: boolean;
    can_respond?: boolean;
    can_recalculate?: boolean;
    is_assigned_to_current_user?: boolean;
    completion_percentage?: number;
    answered_questions_count?: number;
    total_questions_count?: number;
}

function StatusPill({ value }: { value: string }) {
    const styles: Record<string, string> = {
        draft: 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300',
        submitted: 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300',
        in_review: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300',
        scored: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-300',
        closed: 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-900/50 dark:bg-violet-950/30 dark:text-violet-300',
    };

    const labels: Record<string, string> = {
        draft: 'Draft',
        submitted: 'Submitted',
        in_review: 'In Review',
        scored: 'Scored',
        closed: 'Closed',
    };

    return (
        <Badge variant="outline" className={`font-medium ${styles[value?.toLowerCase()] ?? 'border-border bg-background text-foreground'}`}>
            {labels[value?.toLowerCase()] ?? value}
        </Badge>
    );
}

function ScoreDonut({ score }: { score?: number | null }) {
    if (score === null || score === undefined) {
        return <span className="text-muted-foreground text-xs whitespace-nowrap">Not scored</span>;
    }

    const value = Math.max(0, Math.min(100, Number(score)));
    const stroke = value >= 80 ? '#059669' : value >= 50 ? '#d97706' : '#e11d48';
    const radius = 16;
    const circumference = 2 * Math.PI * radius;
    const offset = circumference - (value / 100) * circumference;

    return (
        <div className="flex items-center gap-2">
            <svg width="40" height="40" viewBox="0 0 40 40" className="-rotate-90">
                <circle cx="20" cy="20" r={radius} fill="none" stroke="currentColor" strokeWidth="4" className="text-muted" />
                <circle
                    cx="20"
                    cy="20"
                    r={radius}
                    fill="none"
                    stroke={stroke}
                    strokeWidth="4"
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    strokeLinecap="round"
                />
            </svg>
            <span className="text-sm font-semibold text-[#0F2E52] dark:text-blue-200">{value}%</span>
        </div>
    );
}

function submissionActionLabel(submission: Submission, viewLabel = 'View') {
    const isAssignedDraft = submission.status === 'draft' && submission.is_assigned_to_current_user;

    if (!isAssignedDraft) {
        return viewLabel;
    }

    const hasStartedDraft = (submission.answered_questions_count ?? 0) > 0;

    return hasStartedDraft ? 'Continue Assessment' : 'Start Assessment';
}

function SubmissionEditDialog({
    submission,
    frameworks,
    open,
    onOpenChange,
}: {
    submission: Submission | null;
    frameworks: Array<{ id: number; name: string }>;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        title: '',
        reporting_period: '',
        compliance_framework_id: '',
    });

    useEffect(() => {
        if (!submission || !open) {
            return;
        }

        form.setData({
            title: submission.title,
            reporting_period: submission.reporting_period ?? '',
            compliance_framework_id: String(submission.compliance_framework_id ?? submission.framework?.id ?? ''),
        });
        form.clearErrors();
    }, [submission, open]);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (!submission) {
            return;
        }

        form.put(route('submissions.update', submission.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit submission</DialogTitle>
                    <DialogDescription>Update the submission title, reporting period, or linked framework.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="submission-edit-title">Title</Label>
                        <Input
                            id="submission-edit-title"
                            value={form.data.title}
                            onChange={(event) => form.setData('title', event.target.value)}
                            placeholder="e.g. Q1 2026 compliance assessment"
                            required
                        />
                        <InputError message={form.errors.title} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="submission-edit-period">Reporting period</Label>
                        <Input
                            id="submission-edit-period"
                            value={form.data.reporting_period}
                            onChange={(event) => form.setData('reporting_period', event.target.value)}
                            placeholder="e.g. 2026-Q1"
                        />
                        <InputError message={form.errors.reporting_period} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="submission-edit-framework">Framework</Label>
                        <Select value={form.data.compliance_framework_id} onValueChange={(value) => form.setData('compliance_framework_id', value)}>
                            <SelectTrigger id="submission-edit-framework">
                                <SelectValue placeholder="Select framework" />
                            </SelectTrigger>
                            <SelectContent>
                                {frameworks.map((framework) => (
                                    <SelectItem key={framework.id} value={String(framework.id)}>
                                        {framework.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.compliance_framework_id} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" className="bg-[#14417A] text-white hover:bg-[#0F2E52]" disabled={form.processing}>
                            {form.processing ? (
                                <>
                                    <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                    Saving
                                </>
                            ) : (
                                'Save changes'
                            )}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SubmissionDeleteDialog({
    submission,
    open,
    onOpenChange,
}: {
    submission: Submission | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [processing, setProcessing] = useState(false);

    const confirmDelete = () => {
        if (!submission) {
            return;
        }

        setProcessing(true);

        router.delete(route('submissions.destroy', submission.id), {
            preserveScroll: true,
            onFinish: () => {
                setProcessing(false);
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete submission</DialogTitle>
                    <DialogDescription>
                        This will permanently remove the submission record and its related draft data from the register.
                    </DialogDescription>
                </DialogHeader>

                <div className="border-destructive/20 bg-destructive/5 text-muted-foreground rounded-xl border p-4 text-sm">
                    <p className="text-foreground font-medium">{submission?.title}</p>
                    <p className="mt-1">
                        Submission #{submission?.id}
                        {submission?.reporting_period ? ` · ${submission.reporting_period}` : ''}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                        Cancel
                    </Button>
                    <Button type="button" variant="destructive" onClick={confirmDelete} disabled={processing}>
                        {processing ? (
                            <>
                                <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                Deleting
                            </>
                        ) : (
                            <>
                                <Trash2 className="mr-2 h-4 w-4" />
                                Delete submission
                            </>
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function SubmissionsIndex({
    submissions,
    frameworks,
    filters,
    stats,
    isSuperAdmin = false,
    tenants = [],
    canManageSubmissions = false,
}: {
    submissions: Paginated<Submission>;
    frameworks: Array<{ id: number; name: string }>;
    filters: TableFilters;
    stats: Record<string, number>;
    isSuperAdmin?: boolean;
    tenants?: Array<{ id: number; name: string }>;
    canManageSubmissions?: boolean;
}) {
    const canExport = (usePage<SharedData>().props.auth.permissions ?? []).includes('export reports');
    const [editingSubmission, setEditingSubmission] = useState<Submission | null>(null);
    const [deletingSubmission, setDeletingSubmission] = useState<Submission | null>(null);

    const statItems: IndexStat[] = [
        {
            label: 'Submissions',
            value: stats.total,
            detail: 'Compliance execution records.',
            icon: ClipboardCheck,
        },
        {
            label: 'Submitted',
            value: stats.submitted,
            detail: 'Awaiting review and scoring.',
            icon: ShieldCheck,
        },
        {
            label: 'In review',
            value: stats.inReview,
            detail: 'Currently being assessed.',
            icon: FolderSync,
        },
        {
            label: 'Scored',
            value: stats.scored,
            detail: 'Completed calculations available.',
            icon: FileBadge2,
        },
    ];

    return (
        <PlatformLayout>
            <div className="space-y-6">
                <DataIndexPage
                    title="Compliance Submissions"
                    description="Create and manage tenant submissions against the selected framework version."
                    stats={statItems}
                    actions={
                        canManageSubmissions
                            ? [
                                  {
                                      label: 'New Submission',
                                      href: route('submissions.create'),
                                      icon: ClipboardCheck,
                                  },
                              ]
                            : []
                    }
                    filters={filters}
                    filterConfigs={[
                        {
                            key: 'status',
                            label: 'Status',
                            options: [
                                { label: 'Draft', value: 'draft' },
                                { label: 'Submitted', value: 'submitted' },
                                { label: 'In Review', value: 'in_review' },
                                { label: 'Scored', value: 'scored' },
                                { label: 'Closed', value: 'closed' },
                            ],
                        },
                        {
                            key: 'framework_id',
                            label: 'Framework',
                            options: frameworks.map((framework) => ({
                                label: framework.name,
                                value: String(framework.id),
                            })),
                        },
                        ...(isSuperAdmin
                            ? [
                                  {
                                      key: 'tenant_id',
                                      label: 'Tenant',
                                      options: tenants.map((tenant) => ({
                                          label: tenant.name,
                                          value: String(tenant.id),
                                      })),
                                  },
                              ]
                            : []),
                    ]}
                    paginated={submissions}
                    tableTitle="Submission Register"
                    tableDescription="Submissions move from draft to submitted, then into scoring and closure."
                    exportable={canExport}
                >
                    <div className="space-y-6">
                        <Card className="overflow-hidden border-0 shadow-none">
                            <CardContent className="bg-gradient-to-r from-[#0F2E52] via-[#123867] to-[#14417A] p-6 text-white">
                                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                                    <div className="max-w-2xl space-y-2">
                                        <Badge className="border-white/20 bg-white/10 text-white hover:bg-white/10">PrivacyCure Submission Hub</Badge>
                                        <h2 className="text-2xl font-semibold tracking-tight">Manage compliance submissions</h2>
                                        <p className="text-sm text-white/80">
                                            Track framework submissions, review progress, and surface scoring results.
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap gap-3">
                                        {canManageSubmissions && (
                                            <Button asChild size="sm" className="bg-white text-[#0F2E52] hover:bg-white/90">
                                                <Link href={route('submissions.create')}>
                                                    <Plus className="mr-2 h-4 w-4" />
                                                    Create Submission
                                                </Link>
                                            </Button>
                                        )}

                                        <Button variant="outline" size="sm" className="border-white/20 bg-white/10 text-white hover:bg-white/15">
                                            {submissions.total ?? submissions.data.length} Total Submissions
                                        </Button>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-[#14417A]/15 shadow-none">
                            <CardHeader className="border-border/60 border-b bg-gradient-to-r from-[#14417A]/[0.06] to-transparent">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="space-y-1">
                                        <CardTitle className="text-base font-semibold text-[#0F2E52] dark:text-blue-200">
                                            Submission Register
                                        </CardTitle>
                                        <CardDescription>A brand-led view of active submissions, linked frameworks, and score state.</CardDescription>
                                    </div>

                                    <Badge
                                        variant="outline"
                                        className="w-fit border-[#14417A]/20 bg-[#14417A]/5 text-[#14417A] dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300"
                                    >
                                        {submissions.total ?? submissions.data.length} records
                                    </Badge>
                                </div>
                            </CardHeader>

                            <CardContent className="px-0 pb-0">
                                <Table
                                    data-hide-below-xl={isSuperAdmin ? '2' : undefined}
                                    data-hide-below-md={isSuperAdmin ? '3' : '2'}
                                    data-hide-below-sm={isSuperAdmin ? '4' : '3'}
                                >
                                    <TableHeader>
                                        <TableRow className="border-border/60">
                                            <SortableTableHead label="Title" column="title" filters={filters} />
                                            {isSuperAdmin && <TableHead>Tenant</TableHead>}
                                            <TableHead>Framework</TableHead>
                                            <TableHead>Score</TableHead>
                                            <SortableTableHead label="Status" column="status" filters={filters} />
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>

                                    <TableBody>
                                        {submissions.data.map((submission) => (
                                            <TableRow
                                                key={submission.id}
                                                className="border-border/60 transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-900/40"
                                            >
                                                <TableCell className="py-4">
                                                    <div className="flex items-start gap-3">
                                                        <div className="bg-muted text-muted-foreground hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl @min-[48rem]/table-wrap:flex">
                                                            <ClipboardCheck className="h-4 w-4" />
                                                        </div>

                                                        <div className="max-w-[24rem] min-w-[9rem] space-y-0.5 @min-[48rem]/table-wrap:min-w-[11rem]">
                                                            {submission.can_update ? (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setEditingSubmission(submission)}
                                                                    className="text-left text-sm font-semibold text-[#0F2E52] transition-colors hover:text-[#14417A] hover:underline dark:text-blue-200 dark:hover:text-blue-300"
                                                                >
                                                                    {submission.title}
                                                                </button>
                                                            ) : (
                                                                <Link
                                                                    href={route('submissions.show', submission.id)}
                                                                    className="text-sm font-semibold text-[#0F2E52] hover:text-[#14417A] hover:underline dark:text-blue-200 dark:hover:text-blue-300"
                                                                >
                                                                    {submission.title}
                                                                </Link>
                                                            )}
                                                            <p className="text-muted-foreground text-xs">
                                                                Submission #{submission.id}
                                                                {submission.reporting_period ? ` · ${submission.reporting_period}` : ''}
                                                            </p>
                                                            {isSuperAdmin && (
                                                                <p className="text-muted-foreground text-xs @min-[72rem]/table-wrap:hidden">
                                                                    {submission.tenant?.name ?? 'Platform'}
                                                                </p>
                                                            )}
                                                            <p className="text-xs text-[#14417A] @min-[48rem]/table-wrap:hidden dark:text-blue-300">
                                                                {submission.framework?.name ?? 'No framework'}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </TableCell>

                                                {isSuperAdmin && (
                                                    <TableCell className="min-w-[9rem] py-4">
                                                        <span className="text-sm text-[#0F2E52] dark:text-blue-200">
                                                            {submission.tenant?.name ?? 'Platform'}
                                                        </span>
                                                    </TableCell>
                                                )}

                                                <TableCell className="py-4">
                                                    <span className="block max-w-[14rem] min-w-[9rem] rounded-md border border-[#14417A]/15 bg-[#14417A]/5 px-2 py-1 text-xs leading-snug font-medium text-[#14417A] dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300">
                                                        {submission.framework?.name ?? 'No framework'}
                                                    </span>
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <ScoreDonut score={submission.score?.overall_score} />
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <StatusPill value={submission.status} />
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <div className="table-actions flex items-center justify-end gap-2">
                                                        {submission.can_update && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="hidden border-[#14417A]/20 text-[#14417A] hover:bg-[#14417A]/5 hover:text-[#14417A] @min-[72rem]/table-wrap:inline-flex"
                                                                onClick={() => setEditingSubmission(submission)}
                                                            >
                                                                <Pencil className="mr-2 h-4 w-4" />
                                                                Edit
                                                            </Button>
                                                        )}

                                                        <Button asChild size="sm" className="bg-[#14417A] text-white hover:bg-[#0F2E52]">
                                                            <Link href={route('submissions.show', submission.id)}>
                                                                <Eye className="mr-2 h-4 w-4" />
                                                                {submissionActionLabel(submission, 'View Assessment')}
                                                            </Link>
                                                        </Button>

                                                        {submission.can_recalculate && (
                                                            <Button
                                                                size="sm"
                                                                className="hidden bg-emerald-600 text-white hover:bg-emerald-700 @min-[72rem]/table-wrap:inline-flex"
                                                                onClick={() => router.post(route('submissions.recalculate', submission.id))}
                                                            >
                                                                <RotateCw className="mr-2 h-4 w-4" />
                                                                Recalculate
                                                            </Button>
                                                        )}

                                                        {(submission.can_update || submission.can_delete || submission.can_recalculate) && (
                                                            <DropdownMenu>
                                                                <DropdownMenuTrigger asChild>
                                                                    <Button
                                                                        variant="outline"
                                                                        size="icon"
                                                                        className="border-[#14417A]/20 text-[#14417A] hover:bg-[#14417A]/5 hover:text-[#14417A]"
                                                                    >
                                                                        <MoreHorizontal className="h-4 w-4" />
                                                                        <span className="sr-only">Open actions</span>
                                                                    </Button>
                                                                </DropdownMenuTrigger>

                                                                <DropdownMenuContent align="end" className="w-48">
                                                                    {submission.can_update && (
                                                                        <DropdownMenuItem onClick={() => setEditingSubmission(submission)}>
                                                                            <Pencil className="mr-2 h-4 w-4" />
                                                                            Edit submission
                                                                        </DropdownMenuItem>
                                                                    )}

                                                                    <DropdownMenuItem asChild>
                                                                        <Link href={route('submissions.show', submission.id)}>
                                                                            <Eye className="mr-2 h-4 w-4" />
                                                                            {submissionActionLabel(submission, 'View Assessment')}
                                                                        </Link>
                                                                    </DropdownMenuItem>

                                                                    {submission.can_recalculate && (
                                                                        <DropdownMenuItem
                                                                            onClick={() =>
                                                                                router.post(route('submissions.recalculate', submission.id))
                                                                            }
                                                                        >
                                                                            <RotateCw className="mr-2 h-4 w-4" />
                                                                            Recalculate
                                                                        </DropdownMenuItem>
                                                                    )}

                                                                    {submission.can_delete && (
                                                                        <>
                                                                            <DropdownMenuSeparator />
                                                                            <DropdownMenuItem
                                                                                className="text-destructive focus:text-destructive"
                                                                                onClick={() => setDeletingSubmission(submission)}
                                                                            >
                                                                                <Trash2 className="mr-2 h-4 w-4" />
                                                                                Delete submission
                                                                            </DropdownMenuItem>
                                                                        </>
                                                                    )}
                                                                </DropdownMenuContent>
                                                            </DropdownMenu>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}

                                        {submissions.data.length === 0 && (
                                            <TableRow>
                                                <TableCell colSpan={isSuperAdmin ? 6 : 5} className="text-muted-foreground py-12 text-center text-sm">
                                                    No submissions found for the current filters.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </DataIndexPage>

                <SubmissionEditDialog
                    submission={editingSubmission}
                    frameworks={frameworks}
                    open={editingSubmission !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setEditingSubmission(null);
                        }
                    }}
                />

                <SubmissionDeleteDialog
                    submission={deletingSubmission}
                    open={deletingSubmission !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeletingSubmission(null);
                        }
                    }}
                />
            </div>
        </PlatformLayout>
    );
}
