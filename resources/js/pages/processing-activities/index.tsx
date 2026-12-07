import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import {
    type Paginated,
    type Person,
    RegisterFilters,
    RegisterPagination,
    SelectField,
    StatGrid,
    TextField,
    exportHref,
    formatDate,
} from '@/components/register/register-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { FieldGroup } from '@/components/ui/field';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { CalendarClock, Download, Loader2, Globe2, HeartPulse, ListChecks, Plus, Waypoints } from 'lucide-react';
import { activityStatusLabels } from './types';

interface Row {
    id: number;
    reference: string;
    name: string;
    tenant: string | null;
    department: string | null;
    owner: string | null;
    status: string;
    lawful_bases: string[];
    cross_border_transfer: boolean;
    has_special: boolean;
    retention_period: string | null;
    next_review_at: string | null;
    review_overdue: boolean;
}

interface Props {
    activities: Paginated<Row>;
    stats: Record<'total' | 'active' | 'draft' | 'cross_border' | 'special' | 'review_due', number>;
    filters: Record<string, string | undefined>;
    lawfulBases: Record<string, string>;
    canCreate: boolean;
    canExport: boolean;
    isSuperAdmin: boolean;
    tenants: Person[];
    exportTenants: Person[];
}

export default function ProcessingIndex({ activities, stats, filters, lawfulBases, canCreate, canExport, isSuperAdmin, tenants, exportTenants }: Props) {
    const { flash } = usePage<SharedData>().props;
    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    }, [flash?.success, flash?.error]);
    const [view, setView] = useState('list');
    const groups = Object.entries(
        activities.data.reduce<Record<string, Row[]>>((acc, row) => {
            (acc[row.tenant ?? 'No organisation'] ??= []).push(row);
            return acc;
        }, {}),
    ).sort(([a], [b]) => a.localeCompare(b));
    const pick = (filter: Record<string, string>) => router.get('/processing-activities', filter, { preserveState: true });
    const cards = [
        { key: 'active', label: 'On the register', detail: 'Active processing activities', icon: ListChecks, filter: { status: 'active' } },
        { key: 'draft', label: 'Drafts', detail: 'Still being written up', icon: Waypoints, filter: { status: 'draft' } },
        { key: 'cross_border', label: 'Sent outside Zimbabwe', detail: 'Cross-border transfers', icon: Globe2, filter: { flag: 'cross_border' } },
        { key: 'special', label: 'Sensitive data', detail: 'Includes special categories', icon: HeartPulse, filter: { flag: 'special' } },
        {
            key: 'review_due',
            label: 'Review due',
            detail: 'Due within 30 days or overdue',
            icon: CalendarClock,
            filter: { status: 'review_due' },
            tone: 'warning',
        },
    ] as const;

    return (
        <PlatformLayout>
            <Head title="Processing register" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="Record of processing activities"
                    description="List each way your organisation uses personal data: why, on what lawful basis, who it is shared with, whether it leaves Zimbabwe, and how long it is kept."
                    icon={Waypoints}
                    eyebrow="Processing register"
                >
                    {canExport &&
                        (isSuperAdmin ? (
                            <ExportDialog filters={filters} tenants={exportTenants} />
                        ) : (
                            <ExportButton filters={filters} />
                        ))}
                    {canCreate && <NewActivityDialog isSuperAdmin={isSuperAdmin} tenants={tenants} />}
                </PageHeader>

                <StatGrid cards={cards} stats={stats} onPick={pick} />

                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>Processing activities</CardTitle>
                        <CardDescription>{stats.total} recorded, sorted by name.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <RegisterFilters
                            path="/processing-activities"
                            filters={filters}
                            placeholder="Name, reference, system or organisation"
                            isSuperAdmin={isSuperAdmin}
                            tenants={tenants}
                            selects={[
                                {
                                    key: 'status',
                                    label: 'Status',
                                    allLabel: 'All statuses',
                                    options: { ...activityStatusLabels, review_due: 'Review due' },
                                },
                                {
                                    key: 'flag',
                                    label: 'Show only',
                                    allLabel: 'Everything',
                                    options: { cross_border: 'Sent outside Zimbabwe', special: 'Sensitive data' },
                                },
                            ]}
                        />

                        {activities.data.length ? (
                            <Tabs value={view} onValueChange={setView}>
                                <TabsList>
                                    <TabsTrigger value="list">All activities</TabsTrigger>
                                    <TabsTrigger value="grouped">Grouped by organisation</TabsTrigger>
                                </TabsList>
                                <TabsContent value="list" className="mt-4">
                                    <ActivityTable rows={activities.data} lawfulBases={lawfulBases} showTenant={isSuperAdmin} />
                                </TabsContent>
                                <TabsContent value="grouped" className="mt-4 flex flex-col gap-6">
                                    {groups.map(([name, rows]) => (
                                        <section key={name} className="flex flex-col gap-2">
                                            <h3 className="flex items-center gap-2 text-sm font-semibold">
                                                {name}
                                                <Badge variant="outline">{rows.length}</Badge>
                                            </h3>
                                            <ActivityTable rows={rows} lawfulBases={lawfulBases} showTenant={false} />
                                        </section>
                                    ))}
                                </TabsContent>
                            </Tabs>
                        ) : (
                            <EmptyState
                                icon={Waypoints}
                                title={stats.total ? 'No activities match these filters' : 'No processing activities yet'}
                                description={
                                    stats.total
                                        ? 'Try a different search or clear the filters.'
                                        : 'Start with the obvious ones: payroll, recruitment, customer records, CCTV and your website.'
                                }
                            />
                        )}
                        <RegisterPagination page={activities} />
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}

function ActivityTable({ rows, lawfulBases, showTenant }: { rows: Row[]; lawfulBases: Record<string, string>; showTenant: boolean }) {
    return (
        <div className="overflow-x-auto">
            <Table data-hide-below-lg="1 4" data-hide-below-md="2">
                <TableHeader>
                    <TableRow>
                        <TableHead>Activity</TableHead>
                        <TableHead>Department</TableHead>
                        <TableHead>Lawful basis</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Retention</TableHead>
                        <TableHead>Next review</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.id}>
                            <TableCell className="min-w-44">
                                <Link className="font-medium underline-offset-4 hover:underline" href={`/processing-activities/${row.id}`}>
                                    {row.name}
                                </Link>
                                <p className="text-muted-foreground text-xs">
                                    {row.reference}
                                    {showTenant && row.tenant ? ` · ${row.tenant}` : ''}
                                    {row.cross_border_transfer ? ' · Cross-border' : ''}
                                    {row.has_special ? ' · Sensitive data' : ''}
                                </p>
                            </TableCell>
                            <TableCell>{row.department ?? <span className="text-muted-foreground">—</span>}</TableCell>
                            <TableCell className="max-w-48">
                                {row.lawful_bases.length ? (
                                    <ul className="flex flex-col gap-0.5">
                                        {row.lawful_bases.map((key) => (
                                            <li key={key}>{lawfulBases[key] ?? key}</li>
                                        ))}
                                    </ul>
                                ) : (
                                    <span className="text-muted-foreground">Not set</span>
                                )}
                            </TableCell>
                            <TableCell>
                                <Badge variant="secondary">{activityStatusLabels[row.status] ?? row.status}</Badge>
                            </TableCell>
                            <TableCell>{row.retention_period ?? <span className="text-muted-foreground">Not set</span>}</TableCell>
                            <TableCell className={row.review_overdue ? 'font-medium text-red-600' : ''}>
                                {formatDate(row.next_review_at)}
                                {row.review_overdue && <span className="block text-xs">Overdue</span>}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

const headerButton = 'border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white';

/** Downloads the register straight away and tracks progress so the button can show a spinner. */
function useRegisterDownload(filters: Record<string, string | undefined>) {
    const [busy, setBusy] = useState(false);

    const download = async (extra: Record<string, string> = {}) => {
        setBusy(true);
        try {
            const response = await fetch(exportHref('/processing-activities', { ...filters, ...extra }), { credentials: 'same-origin' });
            const type = response.headers.get('content-type') ?? '';
            if (!response.ok || !type.includes('spreadsheetml')) throw new Error();
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = filenameFrom(response) ?? 'record-of-processing-activities.xlsx';
            link.click();
            URL.revokeObjectURL(url);
            toast.success('Register exported.');
            return true;
        } catch {
            toast.error('The export could not be created. Please try again.');
            return false;
        } finally {
            setBusy(false);
        }
    };

    return { busy, download };
}

function ExportButton({ filters }: { filters: Record<string, string | undefined> }) {
    const { busy, download } = useRegisterDownload(filters);
    return (
        <Button variant="outline" className={headerButton} disabled={busy} onClick={() => download()}>
            {busy ? <Loader2 className="animate-spin" data-icon="inline-start" /> : <Download data-icon="inline-start" />}
            {busy ? 'Exporting…' : 'Export register'}
        </Button>
    );
}

function ExportDialog({ filters, tenants }: { filters: Record<string, string | undefined>; tenants: Person[] }) {
    const [tenant, setTenant] = useState(filters.tenant_id ?? '');
    const [open, setOpen] = useState(false);
    const { busy, download } = useRegisterDownload(filters);

    return (
        <Dialog open={open} onOpenChange={(next) => !busy && setOpen(next)}>
            <DialogTrigger asChild>
                <Button variant="outline" className={headerButton}>
                    <Download data-icon="inline-start" />
                    Export register
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Export the register</DialogTitle>
                    <DialogDescription>
                        The export is one organisation's Record of Processing Activities. Choose which organisation to export.
                    </DialogDescription>
                </DialogHeader>
                <FieldGroup>
                    <SelectField
                        id="export-pa-tenant"
                        label="Organisation"
                        value={tenant}
                        onChange={setTenant}
                        options={Object.fromEntries(tenants.map((t) => [String(t.id), t.name]))}
                        placeholder={tenants.length ? 'Choose an organisation' : 'No organisation has processing activities yet'}
                    />
                    <Button
                        disabled={!tenant || busy}
                        onClick={async () => {
                            if (await download({ tenant_id: tenant })) setOpen(false);
                        }}
                    >
                        {busy && <Loader2 className="animate-spin" data-icon="inline-start" />}
                        {busy ? 'Exporting…' : 'Export to Excel'}
                    </Button>
                </FieldGroup>
            </DialogContent>
        </Dialog>
    );
}

function NewActivityDialog({ isSuperAdmin, tenants }: { isSuperAdmin: boolean; tenants: Person[] }) {
    const form = useForm({ name: '', tenant_id: '' });

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="highlight">
                    <Plus data-icon="inline-start" />
                    Add activity
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add a processing activity</DialogTitle>
                    <DialogDescription>
                        Name it the way your staff would. It starts as a draft until the required details are filled in.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => (isSuperAdmin ? d : { name: d.name }));
                        form.post('/processing-activities');
                    }}
                >
                    <FieldGroup>
                        {isSuperAdmin && (
                            <SelectField
                                id="new-pa-tenant"
                                label="Organisation"
                                value={form.data.tenant_id}
                                onChange={(v) => form.setData('tenant_id', v)}
                                options={Object.fromEntries(tenants.map((t) => [String(t.id), t.name]))}
                                placeholder="Choose an organisation"
                                error={form.errors.tenant_id}
                            />
                        )}
                        <TextField
                            id="new-pa-name"
                            label="Activity name"
                            value={form.data.name}
                            onChange={(v) => form.setData('name', v)}
                            placeholder="e.g. Payroll processing"
                            error={form.errors.name}
                        />
                        <Button type="submit" disabled={form.processing || !form.data.name.trim() || (isSuperAdmin && !form.data.tenant_id)}>
                            Add as draft
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Reads the file name the server chose (it includes the company and date). */
const filenameFrom = (response: Response) => /filename="?([^";]+)"?/i.exec(response.headers.get('content-disposition') ?? '')?.[1];
