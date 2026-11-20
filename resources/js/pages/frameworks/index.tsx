import { DataIndexPage } from '@/components/data-index-page';
import { SortableTableHead } from '@/components/sortable-table-head';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { IndexStat, Paginated, TableFilters } from '@/types';
import { Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import {
    BookMarked,
    Building2,
    Download,
    Eye,
    Files,
    FolderKanban,
    LoaderCircle,
    MoreHorizontal,
    PenSquare,
    Plus,
    ShieldCheck,
    Trash2,
    UserCheck,
} from 'lucide-react';

interface AssignedTenant {
    id: number;
    name: string;
}

interface AssignedFrameworkSummary {
    id: number;
    name: string;
    version?: string | null;
}

interface Framework {
    id: number;
    name: string;
    version?: string | null;
    status: string;
    sections_count?: number;
    is_assigned?: boolean;
    assigned_tenants?: AssignedTenant[];
}

function StatusPill({ value }: { value: string }) {
    const styles: Record<string, string> = {
        published:
            'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-300',
        draft:
            'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300',
        archived:
            'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300',
    };

    return (
        <Badge
            variant="outline"
            className={`capitalize font-medium ${styles[value.toLowerCase()] ?? 'border-border bg-background text-foreground'}`}
        >
            {value}
        </Badge>
    );
}

export default function FrameworksIndex({
    frameworks,
    filters,
    stats,
    assignedFrameworks = [],
    isSuperAdmin = false,
    canDelete = false,
}: {
    frameworks: Paginated<Framework>;
    filters: TableFilters;
    stats: Record<string, number>;
    assignedFrameworks?: AssignedFrameworkSummary[];
    isSuperAdmin?: boolean;
    canDelete?: boolean;
}) {
    const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
    const [bulkDeleteOpen, setBulkDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const pageIds = useMemo(() => frameworks.data.map((framework) => framework.id), [frameworks.data]);
    const selectedCount = selectedIds.size;
    const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.has(id));
    const somePageSelected = pageIds.some((id) => selectedIds.has(id));

    const toggleRow = (id: number, checked: boolean) => {
        setSelectedIds((current) => {
            const next = new Set(current);

            if (checked) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    };

    const togglePage = (checked: boolean) => {
        setSelectedIds((current) => {
            const next = new Set(current);

            pageIds.forEach((id) => {
                if (checked) {
                    next.add(id);
                } else {
                    next.delete(id);
                }
            });

            return next;
        });
    };

    const clearSelection = () => setSelectedIds(new Set());

    const confirmBulkDelete = () => {
        setDeleting(true);

        router.delete(route('frameworks.bulk-destroy', undefined, false), {
            data: { ids: Array.from(selectedIds) },
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setBulkDeleteOpen(false);
                clearSelection();
            },
        });
    };

    const statItems: IndexStat[] = [
        {
            label: 'Frameworks',
            value: stats.total,
            detail: 'Reusable compliance frameworks.',
            icon: ShieldCheck,
        },
        {
            label: 'Published',
            value: stats.published,
            detail: 'Ready for tenant submissions.',
            icon: BookMarked,
        },
        {
            label: 'Draft',
            value: stats.draft,
            detail: 'Still being designed.',
            icon: PenSquare,
        },
        {
            label: 'Sections',
            value: stats.sections,
            detail: 'Total framework sections defined.',
            icon: Files,
        },
    ];

    return (
        <PlatformLayout>
            <div className="space-y-6">
                <DataIndexPage
                    title="Compliance Frameworks"
                    description="Define sections and scored questions that companies will answer during compliance execution."
                    stats={statItems}
                    actions={[
                        {
                            label: 'Add New Framework',
                            href: route('frameworks.create', undefined, false),
                            icon: ShieldCheck,
                        },
                    ]}
                    filters={filters}
                    filterConfigs={[
                        {
                            key: 'status',
                            label: 'Status',
                            options: [
                                { label: 'Draft', value: 'draft' },
                                { label: 'Published', value: 'published' },
                                { label: 'Archived', value: 'archived' },
                            ],
                        },
                    ]}
                    paginated={frameworks}
                    tableTitle="Framework Library"
                    tableDescription="Use frameworks to structure submissions, scoring, and reporting."
                    exportable
                >
                    <div className="space-y-6">
                        <Card className="overflow-hidden border-0 shadow-none">
                            <CardContent className="bg-gradient-to-r from-[#0F2E52] via-[#123867] to-[#14417A] p-6 text-white">
                                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                                    <div className="max-w-2xl space-y-2">
                                        <Badge className="border-white/20 bg-white/10 text-white hover:bg-white/10">
                                            PrivacyCure Framework Hub
                                        </Badge>
                                        <h2 className="text-2xl font-semibold tracking-tight">
                                            Manage compliance frameworks
                                        </h2>
                                        <p className="text-sm text-white/80">
                                            Organize reusable framework versions and structure sections for submissions.
                                        </p>

                                        {assignedFrameworks.length > 0 && (
                                            <div className="space-y-2 pt-1">
                                                <p className="text-xs font-medium uppercase tracking-wide text-white/70">
                                                    {isSuperAdmin ? 'Assigned to tenants' : 'Assigned to your workspace'}
                                                </p>
                                                <div className="flex flex-wrap gap-2">
                                                    {assignedFrameworks.map((framework) => (
                                                        <Link
                                                            key={framework.id}
                                                            href={route('frameworks.show', framework.id, false)}
                                                        >
                                                            <Badge className="border-white/25 bg-white/15 text-white hover:bg-white/20">
                                                                <UserCheck className="mr-1.5 h-3 w-3" />
                                                                {framework.name}
                                                                {framework.version ? ` v${framework.version}` : ''}
                                                            </Badge>
                                                        </Link>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap gap-3">
                                        <Button
                                            asChild
                                            size="sm"
                                            className="bg-white text-[#0F2E52] hover:bg-white/90"
                                        >
                                            <Link href={route('frameworks.create', undefined, false)}>
                                                <Plus className="mr-2 h-4 w-4" />
                                                Create Framework
                                            </Link>
                                        </Button>

                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="border-white/20 bg-white/10 text-white hover:bg-white/15"
                                        >
                                            {frameworks.total ?? frameworks.data.length} Total Frameworks
                                        </Button>

                                        {assignedFrameworks.length > 0 && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="border-emerald-300/40 bg-emerald-500/15 text-white hover:bg-emerald-500/25"
                                            >
                                                <UserCheck className="mr-2 h-4 w-4" />
                                                {assignedFrameworks.length} Assigned
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-[#14417A]/15 shadow-none">
                            <CardHeader className="border-b border-border/60 bg-gradient-to-r from-[#14417A]/[0.06] to-transparent">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="space-y-1">
                                        <CardTitle className="text-base font-semibold text-[#0F2E52] dark:text-blue-200">
                                            Framework Library
                                        </CardTitle>
                                        <CardDescription>
                                            A brand-led view of reusable compliance frameworks, statuses, and
                                            section coverage.
                                        </CardDescription>
                                    </div>

                                    <Badge
                                        variant="outline"
                                        className="w-fit border-[#14417A]/20 bg-[#14417A]/5 text-[#14417A] dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300"
                                    >
                                        {frameworks.total ?? frameworks.data.length} records
                                    </Badge>
                                </div>
                            </CardHeader>

                            {canDelete && selectedCount > 0 ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 bg-[#14417A]/[0.04] px-6 py-3">
                                    <p className="text-sm font-medium text-[#0F2E52] dark:text-blue-200">
                                        {selectedCount} framework{selectedCount === 1 ? '' : 's'} selected
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button asChild size="sm" variant="outline">
                                            <a href={buildSelectedExportUrl(filters, Array.from(selectedIds))}>
                                                <Download className="mr-2 h-4 w-4" />
                                                Export selected
                                            </a>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            onClick={() => setBulkDeleteOpen(true)}
                                        >
                                            <Trash2 className="mr-2 h-4 w-4" />
                                            Delete selected
                                        </Button>
                                        <Button size="sm" variant="ghost" onClick={clearSelection}>
                                            Clear selection
                                        </Button>
                                    </div>
                                </div>
                            ) : null}

                            <CardContent className="px-0 pb-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="border-border/60">
                                            {canDelete ? (
                                                <TableHead className="w-12 pl-6">
                                                    <Checkbox
                                                        checked={allPageSelected ? true : somePageSelected ? 'indeterminate' : false}
                                                        onCheckedChange={(checked) => togglePage(checked === true)}
                                                        aria-label="Select all frameworks on this page"
                                                    />
                                                </TableHead>
                                            ) : null}
                                            <SortableTableHead label="Name" column="name" filters={filters} />
                                            <SortableTableHead label="Version" column="version" filters={filters} />
                                            <TableHead>Sections</TableHead>
                                            <TableHead>Assignment</TableHead>
                                            <SortableTableHead label="Status" column="status" filters={filters} />
                                            <TableHead className="w-[190px] text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>

                                    <TableBody>
                                        {frameworks.data.map((framework) => (
                                            <TableRow
                                                key={framework.id}
                                                className="border-border/60 transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-900/40"
                                            >
                                                {canDelete ? (
                                                    <TableCell className="w-12 pl-6 py-4">
                                                        <Checkbox
                                                            checked={selectedIds.has(framework.id)}
                                                            onCheckedChange={(checked) => toggleRow(framework.id, checked === true)}
                                                            aria-label={`Select ${framework.name}`}
                                                        />
                                                    </TableCell>
                                                ) : null}
                                                <TableCell className="py-4">
                                                    <div className="flex items-start gap-3">
                                                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#14417A]/10 text-[#14417A] dark:bg-blue-950/40 dark:text-blue-300">
                                                            <ShieldCheck className="h-4 w-4" />
                                                        </div>

                                                        <div className="space-y-0.5">
                                                            <Link
                                                                href={route('frameworks.show', framework.id, false)}
                                                                className="text-sm font-semibold text-[#0F2E52] hover:text-[#14417A] hover:underline dark:text-blue-200 dark:hover:text-blue-300"
                                                            >
                                                                {framework.name}
                                                            </Link>
                                                            <p className="text-xs text-muted-foreground">
                                                                Framework #{framework.id}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <Badge
                                                        variant="outline"
                                                        className="border-[#14417A]/15 bg-[#14417A]/5 text-[#14417A] dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300"
                                                    >
                                                        {framework.version ?? 'N/A'}
                                                    </Badge>
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <div className="flex items-center gap-3">
                                                        <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                                            <FolderKanban className="h-4 w-4" />
                                                        </div>
                                                        <div className="space-y-0.5">
                                                            <span className="text-sm text-[#3A3A3C] dark:text-slate-200">
                                                                {framework.sections_count ?? 0}
                                                            </span>
                                                            <p className="text-xs text-muted-foreground">
                                                                Sections defined
                                                            </p>
                                                        </div>
                                                    </div>
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    {framework.is_assigned ? (
                                                        <div className="flex flex-wrap gap-1.5">
                                                            {isSuperAdmin ? (
                                                                (framework.assigned_tenants ?? []).map((tenant) => (
                                                                    <Badge
                                                                        key={tenant.id}
                                                                        variant="outline"
                                                                        className="border-[#14417A]/15 bg-[#14417A]/5 text-[#14417A] dark:border-blue-900/50 dark:bg-blue-950/30 dark:text-blue-300"
                                                                    >
                                                                        <Building2 className="mr-1 h-3 w-3" />
                                                                        {tenant.name}
                                                                    </Badge>
                                                                ))
                                                            ) : (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-300"
                                                                >
                                                                    <UserCheck className="mr-1 h-3 w-3" />
                                                                    Assigned
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <span className="text-sm text-muted-foreground">—</span>
                                                    )}
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <StatusPill value={framework.status} />
                                                </TableCell>

                                                <TableCell className="py-4">
                                                    <div className="flex items-center justify-end gap-2">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            className="bg-[#14417A] text-white hover:bg-[#0F2E52]"
                                                        >
                                                            <Link href={route('frameworks.show', framework.id, false)}>
                                                                <Eye className="mr-2 h-4 w-4" />
                                                                View
                                                            </Link>
                                                        </Button>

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

                                                            <DropdownMenuContent align="end" className="w-44">
                                                                <DropdownMenuItem asChild>
                                                                    <Link
                                                                        href={route(
                                                                            'frameworks.show',
                                                                            framework.id,
                                                                            false,
                                                                        )}
                                                                    >
                                                                        <Eye className="mr-2 h-4 w-4" />
                                                                        View framework
                                                                    </Link>
                                                                </DropdownMenuItem>

                                                                {canDelete ? (
                                                                    <>
                                                                        <DropdownMenuSeparator />

                                                                        <DropdownMenuItem
                                                                            className="text-destructive focus:text-destructive"
                                                                            onClick={() =>
                                                                                router.delete(
                                                                                    route(
                                                                                        'frameworks.destroy',
                                                                                        framework.id,
                                                                                        false,
                                                                                    ),
                                                                                )
                                                                            }
                                                                        >
                                                                            <Trash2 className="mr-2 h-4 w-4" />
                                                                            Delete
                                                                        </DropdownMenuItem>
                                                                    </>
                                                                ) : null}
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}

                                        {frameworks.data.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={canDelete ? 7 : 6}
                                                    className="py-12 text-center text-sm text-muted-foreground"
                                                >
                                                    No frameworks found for the current filters.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </DataIndexPage>

                <FrameworkBulkDeleteDialog
                    count={selectedCount}
                    open={bulkDeleteOpen}
                    processing={deleting}
                    onOpenChange={setBulkDeleteOpen}
                    onConfirm={confirmBulkDelete}
                />
            </div>
        </PlatformLayout>
    );
}

function FrameworkBulkDeleteDialog({
    count,
    open,
    processing,
    onOpenChange,
    onConfirm,
}: {
    count: number;
    open: boolean;
    processing: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete selected frameworks</DialogTitle>
                    <DialogDescription>
                        This will permanently remove the selected frameworks and their related structure from the library.
                    </DialogDescription>
                </DialogHeader>

                <div className="rounded-xl border border-destructive/20 bg-destructive/5 p-4 text-sm text-muted-foreground">
                    <p className="font-medium text-foreground">
                        {count} framework{count === 1 ? '' : 's'} selected for deletion
                    </p>
                    <p className="mt-1">Assigned submissions may lose their framework reference after deletion.</p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                        Cancel
                    </Button>
                    <Button type="button" variant="destructive" onClick={onConfirm} disabled={processing}>
                        {processing ? (
                            <>
                                <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                Deleting
                            </>
                        ) : (
                            <>
                                <Trash2 className="mr-2 h-4 w-4" />
                                Delete selected
                            </>
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function buildSelectedExportUrl(filters: TableFilters, ids: number[]): string {
    const params = new URLSearchParams();

    Object.entries(filters).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    });

    params.set('export', 'xlsx');
    ids.forEach((id) => params.append('ids[]', String(id)));

    return `${route('frameworks.index', undefined, false)}?${params.toString()}`;
}