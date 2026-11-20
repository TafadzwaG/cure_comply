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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileCheck2, Plus } from 'lucide-react';
import { useState } from 'react';
import { statusLabels } from './types';

interface Props {
    applications: {
        data: { id: number; entity_name: string; tenant: string; application_type: string; status: string; updated_at: string }[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    counts: Record<string, number>;
    filters: { search?: string; status?: string };
    canCreate: boolean;
    tenants: { id: number; name: string }[];
    isSuperAdmin: boolean;
}

export default function Dp1Index({ applications, counts, filters, canCreate, tenants, isSuperAdmin }: Props) {
    const form = useForm({ application_type: 'new', tenant_id: '' });
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const filter = (nextStatus = status) =>
        router.get('/dp1', { search, ...(nextStatus !== 'all' ? { status: nextStatus } : {}) }, { preserveState: true });
    return (
        <PlatformLayout>
            <Head title="DP1 Applications" />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title="DP1 Applications"
                    description="Prepare, review and export your data controller licence application."
                    icon={FileCheck2}
                >
                    {canCreate && (
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="highlight">
                                    <Plus data-icon="inline-start" />
                                    New application
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Start a DP1 application</DialogTitle>
                                    <DialogDescription>
                                        Organisation details will be prefilled. You can save and complete the remaining sections later.
                                    </DialogDescription>
                                </DialogHeader>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        form.transform((data) =>
                                            isSuperAdmin ? data : { application_type: data.application_type, tenant_id: undefined },
                                        );
                                        form.post('/dp1');
                                    }}
                                >
                                    <FieldGroup>
                                        {isSuperAdmin && (
                                            <Field data-invalid={!!form.errors.tenant_id}>
                                                <FieldLabel htmlFor="tenant">Organisation</FieldLabel>
                                                <Select value={form.data.tenant_id} onValueChange={(v) => form.setData('tenant_id', v)}>
                                                    <SelectTrigger id="tenant" aria-invalid={!!form.errors.tenant_id}>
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
                                        <Field>
                                            <FieldLabel>Application type</FieldLabel>
                                            <ToggleGroup
                                                type="single"
                                                variant="outline"
                                                value={form.data.application_type}
                                                onValueChange={(v) => v && form.setData('application_type', v)}
                                                aria-label="Application type"
                                            >
                                                <ToggleGroupItem value="new">New application</ToggleGroupItem>
                                                <ToggleGroupItem value="renewal">Renewal</ToggleGroupItem>
                                            </ToggleGroup>
                                        </Field>
                                        <Button type="submit" disabled={form.processing || (isSuperAdmin && !form.data.tenant_id)}>
                                            Create draft
                                        </Button>
                                    </FieldGroup>
                                </form>
                            </DialogContent>
                        </Dialog>
                    )}
                </PageHeader>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {['draft', 'awaiting_review', 'ready', 'submitted'].map((s) => (
                        <Card key={s}>
                            <CardHeader>
                                <CardDescription>{statusLabels[s]}</CardDescription>
                                <CardTitle>{counts[s] ?? 0}</CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle>Application register</CardTitle>
                        <CardDescription>
                            Internal approval prepares an application for signing. Record external submission after you have sent the signed
                            application.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                filter();
                            }}
                        >
                            <FieldGroup className="flex-col sm:flex-row">
                                <Field>
                                    <FieldLabel htmlFor="search">Organisation search</FieldLabel>
                                    <Input
                                        id="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Search organisations"
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel htmlFor="status">Status</FieldLabel>
                                    <Select
                                        value={status}
                                        onValueChange={(v) => {
                                            setStatus(v);
                                            filter(v);
                                        }}
                                    >
                                        <SelectTrigger id="status">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectGroup>
                                                <SelectItem value="all">All statuses</SelectItem>
                                                {Object.entries(statusLabels).map(([v, label]) => (
                                                    <SelectItem value={v} key={v}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                            </SelectGroup>
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Button className="self-end" type="submit" variant="outline">
                                    Apply filters
                                </Button>
                            </FieldGroup>
                        </form>
                        {applications.data.length ? (
                            <Table data-hide-below-md="2 4">
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Organisation</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Last updated</TableHead>
                                        <TableHead>
                                            <span className="sr-only">Open</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {applications.data.map((a) => (
                                        <TableRow key={a.id}>
                                            <TableCell>
                                                <Link className="font-medium underline underline-offset-4" href={`/dp1/${a.id}`}>
                                                    {a.entity_name}
                                                </Link>
                                                <p className="text-muted-foreground text-xs">
                                                    DP1 #{a.id} · {a.tenant}
                                                </p>
                                            </TableCell>
                                            <TableCell>{a.application_type === 'new' ? 'New application' : 'Renewal'}</TableCell>
                                            <TableCell>
                                                <Badge variant="secondary">{statusLabels[a.status]}</Badge>
                                            </TableCell>
                                            <TableCell>{new Date(a.updated_at).toLocaleDateString()}</TableCell>
                                            <TableCell>
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/dp1/${a.id}`}>Open</Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        ) : (
                            <EmptyState
                                icon={FileCheck2}
                                title="No applications found"
                                description="Start a new application or adjust your filters."
                            />
                        )}
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-muted-foreground text-sm">
                                {applications.total} applications · Page {applications.current_page} of {applications.last_page}
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    disabled={!applications.prev_page_url}
                                    onClick={() => applications.prev_page_url && router.get(applications.prev_page_url)}
                                >
                                    Previous
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={!applications.next_page_url}
                                    onClick={() => applications.next_page_url && router.get(applications.next_page_url)}
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </PlatformLayout>
    );
}
