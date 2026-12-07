import { PageHeader } from '@/components/page-header';
import {
    ActivityCard,
    type Attachment,
    AttachmentsCard,
    type Person,
    type RegisterEvent,
    SelectField,
    TextAreaField,
    TextField,
    formatDate,
} from '@/components/register/register-parts';
import { TransitionButton } from '@/components/register/transition-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldGroup, FieldLegend, FieldSet } from '@/components/ui/field';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, CalendarClock, CheckCircle2, RotateCcw, Trash2, Undo2, UserCheck, UserRoundSearch } from 'lucide-react';
import { dueLabel, requestStatusLabels } from './types';

interface SubjectRequest {
    id: number;
    reference: string;
    status: string;
    owner_id: number | null;
    request_type: string;
    channel: string | null;
    requester_name: string;
    requester_email: string | null;
    requester_phone: string | null;
    on_behalf_of_someone: boolean;
    details: string | null;
    identity_method: string | null;
    outcome: string | null;
    refusal_reason: string | null;
    version: number;
    tenant: Person | null;
    owner: Person | null;
    received_at: string;
    due_at: string;
    identity_verified_at: string | null;
    responded_at: string | null;
    overdue: boolean;
    editable: boolean;
}

interface Props {
    request: SubjectRequest;
    options: { types: Record<string, string>; channels: Record<string, string> };
    attachments: Attachment[];
    events: RegisterEvent[];
    owners: Person[];
    abilities: { manage: boolean; delete: boolean };
}

export default function SubjectRequestShow({ request: r, options, attachments, events, owners, abilities }: Props) {
    const { errors: pageErrors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const canEdit = abilities.manage && r.editable;
    const url = `/subject-requests/${r.id}`;
    const form = useForm({
        owner_id: r.owner_id ? String(r.owner_id) : '',
        requester_name: r.requester_name,
        requester_email: r.requester_email ?? '',
        requester_phone: r.requester_phone ?? '',
        on_behalf_of_someone: r.on_behalf_of_someone,
        request_type: r.request_type,
        channel: r.channel ?? '',
        details: r.details ?? '',
        due_at: r.due_at,
        due_change_reason: '',
    });
    const e = form.errors as Record<string, string | undefined>;
    const save = () => {
        form.transform((d) => ({ ...d, version: r.version, owner_id: d.owner_id ? Number(d.owner_id) : null, channel: d.channel || null }));
        form.patch(url, { preserveScroll: true, onSuccess: () => form.setData('due_change_reason', '') });
    };
    const open = ['received', 'in_progress'].includes(r.status);
    const due = dueLabel(r.due_at, open);
    const statusErrors = ['status', 'version', 'identity_method'].map((key) => pageErrors?.[key]).filter(Boolean);

    return (
        <PlatformLayout>
            <Head title={`${r.reference} · Subject request`} />
            <div className="flex flex-col gap-6">
                <Link href="/subject-requests" className="text-muted-foreground inline-flex w-fit items-center gap-1 text-sm hover:underline">
                    <ArrowLeft className="size-4" /> Data subject requests
                </Link>
                <PageHeader
                    title={`${options.types[r.request_type] ?? r.request_type}: ${r.requester_name}`}
                    description={`${r.reference}${r.tenant ? ` · ${r.tenant.name}` : ''} · Received ${formatDate(r.received_at)}`}
                    icon={UserRoundSearch}
                    eyebrow="Subject request"
                >
                    <Badge className="border-white/30 bg-white/15 text-white">{requestStatusLabels[r.status]}</Badge>
                </PageHeader>

                {open && due && (
                    <Alert
                        variant={due.tone === 'overdue' ? 'destructive' : 'default'}
                        className={due.tone === 'soon' ? 'border-amber-300 dark:border-amber-800' : ''}
                    >
                        <CalendarClock />
                        <AlertTitle>
                            {due.text} · {formatDate(r.due_at)}
                        </AlertTitle>
                        <AlertDescription>
                            {r.identity_verified_at
                                ? `Identity verified ${formatDate(r.identity_verified_at)} (${r.identity_method}). Prepare the response and complete the request.`
                                : "Verify the requester's identity before you release or change any of their data."}
                        </AlertDescription>
                    </Alert>
                )}
                {!open && (
                    <Alert>
                        {r.status === 'completed' ? <CheckCircle2 /> : <Ban />}
                        <AlertTitle>
                            {requestStatusLabels[r.status]}
                            {r.responded_at ? ` ${formatDate(r.responded_at)}` : ''}
                        </AlertTitle>
                        <AlertDescription className="whitespace-pre-wrap">{r.status === 'refused' ? r.refusal_reason : r.outcome}</AlertDescription>
                    </Alert>
                )}

                {statusErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>That action could not be completed</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc pl-4">
                                {statusErrors.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-3">
                    <Card className="shadow-none xl:col-span-2">
                        <CardHeader>
                            <CardTitle>Request details</CardTitle>
                            <CardDescription>
                                {canEdit ? 'Keep these up to date while the request is open.' : 'This request is closed. Reopen it to make changes.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={(ev) => {
                                    ev.preventDefault();
                                    save();
                                }}
                            >
                                <FieldGroup>
                                    <FieldSet>
                                        <FieldLegend>Requester</FieldLegend>
                                        <FieldGroup>
                                            <TextField
                                                id="r-name"
                                                label="Name"
                                                value={form.data.requester_name}
                                                onChange={(v) => form.setData('requester_name', v)}
                                                error={e.requester_name}
                                                disabled={!canEdit}
                                            />
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <TextField
                                                    id="r-email"
                                                    label="Email"
                                                    type="email"
                                                    value={form.data.requester_email}
                                                    onChange={(v) => form.setData('requester_email', v)}
                                                    error={e.requester_email}
                                                    disabled={!canEdit}
                                                />
                                                <TextField
                                                    id="r-phone"
                                                    label="Phone"
                                                    value={form.data.requester_phone}
                                                    onChange={(v) => form.setData('requester_phone', v)}
                                                    error={e.requester_phone}
                                                    disabled={!canEdit}
                                                />
                                            </div>
                                            <label htmlFor="r-behalf" className="flex items-start gap-2 text-sm">
                                                <Checkbox
                                                    id="r-behalf"
                                                    checked={form.data.on_behalf_of_someone}
                                                    disabled={!canEdit}
                                                    onCheckedChange={(on) => form.setData('on_behalf_of_someone', on === true)}
                                                    className="mt-0.5"
                                                />
                                                <span>
                                                    Made on behalf of someone else (for example a parent, guardian or lawyer). Check their authority
                                                    as well as their identity.
                                                </span>
                                            </label>
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Request</FieldLegend>
                                        <FieldGroup>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <SelectField
                                                    id="r-type"
                                                    label="What they are asking for"
                                                    value={form.data.request_type}
                                                    onChange={(v) => form.setData('request_type', v)}
                                                    options={options.types}
                                                    error={e.request_type}
                                                    disabled={!canEdit}
                                                />
                                                <SelectField
                                                    id="r-channel"
                                                    label="Received by"
                                                    value={form.data.channel}
                                                    onChange={(v) => form.setData('channel', v)}
                                                    options={options.channels}
                                                    noneLabel="Not recorded"
                                                    error={e.channel}
                                                    disabled={!canEdit}
                                                />
                                            </div>
                                            <TextAreaField
                                                id="r-details"
                                                label="Details"
                                                rows={4}
                                                value={form.data.details}
                                                onChange={(v) => form.setData('details', v)}
                                                error={e.details}
                                                disabled={!canEdit}
                                                description="What exactly they asked for, in their words where possible."
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Deadline</FieldLegend>
                                        <FieldGroup>
                                            <TextField
                                                id="r-due"
                                                label="Response due"
                                                type="date"
                                                value={form.data.due_at}
                                                onChange={(v) => form.setData('due_at', v)}
                                                error={e.due_at}
                                                disabled={!canEdit}
                                                className="sm:max-w-xs"
                                            />
                                            {form.data.due_at !== r.due_at && (
                                                <TextAreaField
                                                    id="r-due-reason"
                                                    label="Why the due date changed"
                                                    value={form.data.due_change_reason}
                                                    onChange={(v) => form.setData('due_change_reason', v)}
                                                    error={e.due_change_reason}
                                                    disabled={!canEdit}
                                                    description="For example an extension agreed with the requester. This is kept in the activity history."
                                                />
                                            )}
                                        </FieldGroup>
                                    </FieldSet>

                                    {e.version && <p className="text-destructive text-sm">{e.version}</p>}
                                    {e.status && <p className="text-destructive text-sm">{e.status}</p>}
                                    {canEdit && (
                                        <Button type="submit" className="self-start" disabled={!form.isDirty || form.processing}>
                                            {form.processing ? 'Saving…' : 'Save changes'}
                                        </Button>
                                    )}
                                </FieldGroup>
                            </form>
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-6">
                        <Card className="shadow-none">
                            <CardHeader>
                                <CardTitle>Next step</CardTitle>
                                <CardDescription>
                                    {r.status === 'received' && 'Confirm who the requester is before doing anything else.'}
                                    {r.status === 'in_progress' && 'Gather what was asked for, respond, then complete the request.'}
                                    {!open && 'This request is closed.'}
                                </CardDescription>
                            </CardHeader>
                            {abilities.manage && (
                                <CardContent className="flex flex-col items-start gap-2">
                                    {form.isDirty && <p className="text-muted-foreground text-sm">Save your changes before moving the request on.</p>}
                                    {!form.isDirty && open && !r.identity_verified_at && (
                                        <TransitionButton
                                            url={url}
                                            version={r.version}
                                            action="verify_identity"
                                            label="Record identity check"
                                            variant="default"
                                            icon={<UserCheck data-icon="inline-start" />}
                                            notesKey="identity_method"
                                            notesLabel="How was their identity confirmed?"
                                            description="For example: national ID checked in person, or matched against the email address on file."
                                        />
                                    )}
                                    {!form.isDirty && open && r.identity_verified_at && (
                                        <TransitionButton
                                            url={url}
                                            version={r.version}
                                            action="complete"
                                            label="Complete request"
                                            variant="default"
                                            icon={<CheckCircle2 data-icon="inline-start" />}
                                            notesLabel="Outcome"
                                            description="Say what was provided, corrected or deleted, and how the requester was told."
                                        />
                                    )}
                                    {!form.isDirty && open && (
                                        <>
                                            <TransitionButton
                                                url={url}
                                                version={r.version}
                                                action="refuse"
                                                label="Refuse request"
                                                icon={<Ban data-icon="inline-start" />}
                                                notesLabel="Reason for refusing"
                                                description="Record the legal ground for refusing. Tell the requester the reason and that they can complain to the Data Protection Authority."
                                            />
                                            <TransitionButton
                                                url={url}
                                                version={r.version}
                                                action="withdraw"
                                                label="Mark as withdrawn"
                                                icon={<Undo2 data-icon="inline-start" />}
                                                notesLabel="How was it withdrawn?"
                                            />
                                        </>
                                    )}
                                    {!open && (
                                        <TransitionButton
                                            url={url}
                                            version={r.version}
                                            action="reopen"
                                            label="Reopen"
                                            icon={<RotateCcw data-icon="inline-start" />}
                                            notesLabel="Why is it being reopened?"
                                        />
                                    )}
                                </CardContent>
                            )}
                            {abilities.delete && (
                                <CardFooter>
                                    <Button
                                        variant="ghost"
                                        className="text-destructive"
                                        onClick={() =>
                                            window.confirm('Delete this request? Use this only for entries logged by mistake.') && router.delete(url)
                                        }
                                    >
                                        <Trash2 data-icon="inline-start" />
                                        Delete record
                                    </Button>
                                </CardFooter>
                            )}
                        </Card>

                        <Card className="shadow-none">
                            <CardHeader>
                                <CardTitle>Owner</CardTitle>
                                <CardDescription>Receives due-date reminders. Company admins are reminded when nobody is assigned.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <SelectField
                                    id="r-owner"
                                    label="Request owner"
                                    value={form.data.owner_id}
                                    onChange={(v) => form.setData('owner_id', v)}
                                    options={Object.fromEntries(owners.map((o) => [String(o.id), o.name]))}
                                    noneLabel="Not assigned"
                                    error={e.owner_id}
                                    disabled={!canEdit}
                                />
                                {canEdit && form.isDirty && (
                                    <Button variant="outline" className="mt-3" onClick={save} disabled={form.processing}>
                                        Save changes
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        <AttachmentsCard
                            baseUrl={url}
                            version={r.version}
                            attachments={attachments}
                            canUpload={canEdit && !form.isDirty}
                            description="The original request, proof of identity checks, and a copy of your response."
                        />
                        <ActivityCard events={events} />
                    </div>
                </div>
            </div>
        </PlatformLayout>
    );
}
