import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import {
    type Paginated,
    type Person,
    RegisterFilters,
    RegisterPagination,
    SelectField,
    StatGrid,
    TextAreaField,
    TextField,
    exportHref,
    formatDate,
    fromLocalInput,
    relativeTime,
    toLocalInput,
} from '@/components/register/register-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { FieldGroup } from '@/components/ui/field';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlarmClock, CheckCircle2, Download, Plus, ShieldAlert, Siren } from 'lucide-react';
import { breachStatusLabels } from './types';

interface Row {
    id: number;
    reference: string;
    title: string;
    tenant: string | null;
    owner: string | null;
    status: string;
    risk_level: string | null;
    discovered_at: string;
    notification_deadline: string;
    notification_outstanding: boolean;
    notification_overdue: boolean;
    regulator_notified_at: string | null;
}

interface Props {
    breaches: Paginated<Row>;
    stats: Record<'total' | 'open' | 'notification_outstanding' | 'notification_overdue' | 'closed', number>;
    filters: Record<string, string | undefined>;
    notificationHours: number;
    canCreate: boolean;
    canExport: boolean;
    isSuperAdmin: boolean;
    tenants: Person[];
}

function NotificationState({
    row,
}: {
    row: Pick<Row, 'notification_outstanding' | 'notification_overdue' | 'notification_deadline' | 'regulator_notified_at'>;
}) {
    if (row.regulator_notified_at) {
        return <span className="text-sm">Notified {formatDate(row.regulator_notified_at)}</span>;
    }
    if (!row.notification_outstanding) {
        return <span className="text-muted-foreground text-sm">Not required</span>;
    }
    return (
        <span className={`text-sm ${row.notification_overdue ? 'font-medium text-red-600' : 'text-amber-700 dark:text-amber-500'}`}>
            {row.notification_overdue ? 'Overdue · due ' : 'Due '}
            {relativeTime(row.notification_deadline)}
        </span>
    );
}

export default function BreachIndex({ breaches, stats, filters, notificationHours, canCreate, canExport, isSuperAdmin, tenants }: Props) {
    const pick = (filter: Record<string, string>) => router.get('/breaches', filter, { preserveState: true });
    const cards = [
        { key: 'open', label: 'Open breaches', detail: 'Not yet closed', icon: ShieldAlert, filter: { status: 'open' } },
        {
            key: 'notification_outstanding',
            label: 'Notification outstanding',
            detail: 'Regulator not told and not ruled out',
            icon: AlarmClock,
            filter: { status: 'notification_outstanding' },
        },
        {
            key: 'notification_overdue',
            label: 'Notification overdue',
            detail: `Past the ${notificationHours}-hour deadline`,
            icon: Siren,
            filter: { status: 'notification_overdue' },
            tone: 'warning',
        },
        { key: 'closed', label: 'Closed', detail: 'Resolved and documented', icon: CheckCircle2, filter: { status: 'closed' } },
    ] as const;

    return (
        <PlatformLayout>
            <Head title="Breach register" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="Breach register"
                    description={`Log every personal data breach, decide whether the Data Protection Authority must be told within ${notificationHours} hours, and keep the record of what was done.`}
                    icon={ShieldAlert}
                    eyebrow="Privacy incidents"
                >
                    {canExport && (
                        <Button asChild variant="outline" className="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white">
                            <a href={exportHref('/breaches', filters)}>
                                <Download data-icon="inline-start" />
                                Export register
                            </a>
                        </Button>
                    )}
                    {canCreate && <NewBreachDialog isSuperAdmin={isSuperAdmin} tenants={tenants} notificationHours={notificationHours} />}
                </PageHeader>

                <StatGrid cards={cards} stats={stats} onPick={pick} />

                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>All breaches</CardTitle>
                        <CardDescription>{stats.total} recorded. Includes breaches that did not need to be reported.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <RegisterFilters
                            path="/breaches"
                            filters={filters}
                            placeholder="Reference, title or organisation"
                            isSuperAdmin={isSuperAdmin}
                            tenants={tenants}
                            selects={[
                                {
                                    key: 'status',
                                    label: 'Status',
                                    allLabel: 'All statuses',
                                    options: {
                                        ...breachStatusLabels,
                                        notification_outstanding: 'Notification outstanding',
                                        notification_overdue: 'Notification overdue',
                                    },
                                },
                            ]}
                        />

                        {breaches.data.length ? (
                            <div className="overflow-x-auto">
                                <Table data-hide-below-lg="2 5" data-hide-below-md="3">
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Breach</TableHead>
                                            <TableHead>Discovered</TableHead>
                                            <TableHead>Owner</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Regulator notification</TableHead>
                                            <TableHead>Risk</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {breaches.data.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="min-w-44">
                                                    <Link className="font-medium underline-offset-4 hover:underline" href={`/breaches/${row.id}`}>
                                                        {row.title}
                                                    </Link>
                                                    <p className="text-muted-foreground text-xs">
                                                        {row.reference}
                                                        {isSuperAdmin && row.tenant ? ` · ${row.tenant}` : ''}
                                                    </p>
                                                </TableCell>
                                                <TableCell>{formatDate(row.discovered_at, true)}</TableCell>
                                                <TableCell>{row.owner ?? <span className="text-muted-foreground">Unassigned</span>}</TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">{breachStatusLabels[row.status] ?? row.status}</Badge>
                                                </TableCell>
                                                <TableCell>
                                                    <NotificationState row={row} />
                                                </TableCell>
                                                <TableCell className="capitalize">
                                                    {row.risk_level ?? <span className="text-muted-foreground">Not assessed</span>}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        ) : (
                            <EmptyState
                                icon={ShieldAlert}
                                title={stats.total ? 'No breaches match these filters' : 'No breaches recorded'}
                                description={
                                    stats.total
                                        ? 'Try a different search or clear the filters.'
                                        : 'Log a breach as soon as you know about it. The notification clock starts when it is discovered.'
                                }
                            />
                        )}
                        <RegisterPagination page={breaches} />
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}

function NewBreachDialog({ isSuperAdmin, tenants, notificationHours }: { isSuperAdmin: boolean; tenants: Person[]; notificationHours: number }) {
    const form = useForm({ title: '', discovered_at: toLocalInput(new Date().toISOString()), description: '', tenant_id: '' });

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="highlight">
                    <Plus data-icon="inline-start" />
                    Log a breach
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Log a breach</DialogTitle>
                    <DialogDescription>
                        Record what you know now and fill in the rest as you investigate. The {notificationHours}-hour notification clock runs from
                        the time it was discovered.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => {
                            const payload = { title: data.title, description: data.description, discovered_at: fromLocalInput(data.discovered_at) };
                            return isSuperAdmin ? { ...payload, tenant_id: data.tenant_id } : payload;
                        });
                        form.post('/breaches');
                    }}
                >
                    <FieldGroup>
                        {isSuperAdmin && (
                            <SelectField
                                id="new-breach-tenant"
                                label="Organisation"
                                value={form.data.tenant_id}
                                onChange={(v) => form.setData('tenant_id', v)}
                                options={Object.fromEntries(tenants.map((t) => [String(t.id), t.name]))}
                                placeholder="Choose an organisation"
                                error={form.errors.tenant_id}
                            />
                        )}
                        <TextField
                            id="new-breach-title"
                            label="What happened"
                            value={form.data.title}
                            onChange={(v) => form.setData('title', v)}
                            placeholder="e.g. Payroll spreadsheet emailed to the wrong client"
                            error={form.errors.title}
                        />
                        <TextField
                            id="new-breach-discovered"
                            label="When it was discovered"
                            type="datetime-local"
                            value={form.data.discovered_at}
                            onChange={(v) => form.setData('discovered_at', v)}
                            error={form.errors.discovered_at}
                        />
                        <TextAreaField
                            id="new-breach-description"
                            label="Initial details (optional)"
                            value={form.data.description}
                            onChange={(v) => form.setData('description', v)}
                            error={form.errors.description}
                        />
                        <Button
                            type="submit"
                            disabled={
                                form.processing || !form.data.title.trim() || !form.data.discovered_at || (isSuperAdmin && !form.data.tenant_id)
                            }
                        >
                            Log breach
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}
