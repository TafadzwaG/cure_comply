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
} from '@/components/register/register-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { FieldGroup } from '@/components/ui/field';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, Download, Inbox, Plus, Siren, UserRoundSearch } from 'lucide-react';
import { dueLabel, dueToneClass, requestStatusLabels } from './types';

interface Row {
    id: number;
    reference: string;
    requester_name: string;
    request_type: string;
    tenant: string | null;
    owner: string | null;
    status: string;
    received_at: string;
    due_at: string;
    overdue: boolean;
}

interface Props {
    requests: Paginated<Row>;
    stats: Record<'total' | 'open' | 'due_soon' | 'overdue' | 'completed', number>;
    filters: Record<string, string | undefined>;
    types: Record<string, string>;
    channels: Record<string, string>;
    responseDays: number;
    canCreate: boolean;
    canExport: boolean;
    isSuperAdmin: boolean;
    tenants: Person[];
}

export default function SubjectRequestIndex({
    requests,
    stats,
    filters,
    types,
    channels,
    responseDays,
    canCreate,
    canExport,
    isSuperAdmin,
    tenants,
}: Props) {
    const pick = (filter: Record<string, string>) => router.get('/subject-requests', filter, { preserveState: true });
    const cards = [
        { key: 'open', label: 'Open requests', detail: 'Received or in progress', icon: Inbox, filter: { status: 'open' } },
        { key: 'due_soon', label: 'Due this week', detail: 'Response due within 7 days', icon: CalendarClock, filter: { status: 'due_soon' } },
        { key: 'overdue', label: 'Overdue', detail: 'Past the response date', icon: Siren, filter: { status: 'overdue' }, tone: 'warning' },
        { key: 'completed', label: 'Completed', detail: 'Answered and closed', icon: CheckCircle2, filter: { status: 'completed' } },
    ] as const;

    return (
        <PlatformLayout>
            <Head title="Data subject requests" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="Data subject requests"
                    description={`Track requests from people exercising their rights over their personal data, from identity check to response. Responses are due ${responseDays} days after receipt unless you record an extension.`}
                    icon={UserRoundSearch}
                    eyebrow="Privacy rights"
                >
                    {canExport && (
                        <Button asChild variant="outline" className="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white">
                            <a href={exportHref('/subject-requests', filters)}>
                                <Download data-icon="inline-start" />
                                Export log
                            </a>
                        </Button>
                    )}
                    {canCreate && <NewRequestDialog isSuperAdmin={isSuperAdmin} tenants={tenants} types={types} channels={channels} />}
                </PageHeader>

                <StatGrid cards={cards} stats={stats} onPick={pick} />

                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>Request log</CardTitle>
                        <CardDescription>
                            {stats.total} requests recorded. Open requests are listed first, soonest deadline at the top.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <RegisterFilters
                            path="/subject-requests"
                            filters={filters}
                            placeholder="Reference, name, email or organisation"
                            isSuperAdmin={isSuperAdmin}
                            tenants={tenants}
                            selects={[
                                {
                                    key: 'status',
                                    label: 'Status',
                                    allLabel: 'All statuses',
                                    options: { open: 'Open', due_soon: 'Due this week', overdue: 'Overdue', ...requestStatusLabels },
                                },
                                { key: 'type', label: 'Request type', allLabel: 'All types', options: types },
                            ]}
                        />

                        {requests.data.length ? (
                            <div className="overflow-x-auto">
                                <Table data-hide-below-lg="2 4" data-hide-below-md="1">
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Requester</TableHead>
                                            <TableHead>Request</TableHead>
                                            <TableHead>Received</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Owner</TableHead>
                                            <TableHead>Due</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {requests.data.map((row) => {
                                            const due = dueLabel(row.due_at, ['received', 'in_progress'].includes(row.status));
                                            return (
                                                <TableRow key={row.id}>
                                                    <TableCell className="min-w-40">
                                                        <Link
                                                            className="font-medium underline-offset-4 hover:underline"
                                                            href={`/subject-requests/${row.id}`}
                                                        >
                                                            {row.requester_name}
                                                        </Link>
                                                        <p className="text-muted-foreground text-xs">
                                                            {row.reference}
                                                            {isSuperAdmin && row.tenant ? ` · ${row.tenant}` : ''}
                                                        </p>
                                                    </TableCell>
                                                    <TableCell>{types[row.request_type] ?? row.request_type}</TableCell>
                                                    <TableCell>{formatDate(row.received_at)}</TableCell>
                                                    <TableCell>
                                                        <Badge variant="secondary">{requestStatusLabels[row.status] ?? row.status}</Badge>
                                                    </TableCell>
                                                    <TableCell>{row.owner ?? <span className="text-muted-foreground">Unassigned</span>}</TableCell>
                                                    <TableCell>
                                                        {formatDate(row.due_at)}
                                                        {due && <span className={`block text-xs ${dueToneClass[due.tone]}`}>{due.text}</span>}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </div>
                        ) : (
                            <EmptyState
                                icon={UserRoundSearch}
                                title={stats.total ? 'No requests match these filters' : 'No requests yet'}
                                description={
                                    stats.total
                                        ? 'Try a different search or clear the filters.'
                                        : 'Log a request as soon as it arrives, whether by email, letter, phone or in person. The response clock starts on the day it is received.'
                                }
                            />
                        )}
                        <RegisterPagination page={requests} />
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}

function NewRequestDialog({
    isSuperAdmin,
    tenants,
    types,
    channels,
}: {
    isSuperAdmin: boolean;
    tenants: Person[];
    types: Record<string, string>;
    channels: Record<string, string>;
}) {
    const today = new Date();
    const localToday = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
    const form = useForm({
        requester_name: '',
        requester_email: '',
        requester_phone: '',
        request_type: '',
        channel: '',
        received_at: localToday,
        details: '',
        tenant_id: '',
    });
    const e = form.errors as Record<string, string | undefined>;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="highlight">
                    <Plus data-icon="inline-start" />
                    Log a request
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Log a data subject request</DialogTitle>
                    <DialogDescription>
                        Record who asked, what they asked for and when it arrived. You will verify their identity next.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(ev) => {
                        ev.preventDefault();
                        form.transform((d) => {
                            const { tenant_id, ...rest } = d;
                            const payload = { ...rest, channel: rest.channel || null };
                            return isSuperAdmin ? { ...payload, tenant_id } : payload;
                        });
                        form.post('/subject-requests');
                    }}
                >
                    <FieldGroup>
                        {isSuperAdmin && (
                            <SelectField
                                id="new-dsr-tenant"
                                label="Organisation"
                                value={form.data.tenant_id}
                                onChange={(v) => form.setData('tenant_id', v)}
                                options={Object.fromEntries(tenants.map((t) => [String(t.id), t.name]))}
                                placeholder="Choose an organisation"
                                error={e.tenant_id}
                            />
                        )}
                        <TextField
                            id="new-dsr-name"
                            label="Requester's name"
                            value={form.data.requester_name}
                            onChange={(v) => form.setData('requester_name', v)}
                            error={e.requester_name}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="new-dsr-email"
                                label="Email (optional)"
                                type="email"
                                value={form.data.requester_email}
                                onChange={(v) => form.setData('requester_email', v)}
                                error={e.requester_email}
                            />
                            <TextField
                                id="new-dsr-phone"
                                label="Phone (optional)"
                                value={form.data.requester_phone}
                                onChange={(v) => form.setData('requester_phone', v)}
                                error={e.requester_phone}
                            />
                        </div>
                        <SelectField
                            id="new-dsr-type"
                            label="What they are asking for"
                            value={form.data.request_type}
                            onChange={(v) => form.setData('request_type', v)}
                            options={types}
                            error={e.request_type}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="new-dsr-received"
                                label="Received on"
                                type="date"
                                value={form.data.received_at}
                                onChange={(v) => form.setData('received_at', v)}
                                error={e.received_at}
                            />
                            <SelectField
                                id="new-dsr-channel"
                                label="Received by"
                                value={form.data.channel}
                                onChange={(v) => form.setData('channel', v)}
                                options={channels}
                                noneLabel="Not recorded"
                                error={e.channel}
                            />
                        </div>
                        <TextAreaField
                            id="new-dsr-details"
                            label="Details (optional)"
                            value={form.data.details}
                            onChange={(v) => form.setData('details', v)}
                            error={e.details}
                        />
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                !form.data.requester_name.trim() ||
                                !form.data.request_type ||
                                !form.data.received_at ||
                                (isSuperAdmin && !form.data.tenant_id)
                            }
                        >
                            Log request
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}
