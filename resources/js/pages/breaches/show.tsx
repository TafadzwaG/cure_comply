import { PageHeader } from '@/components/page-header';
import {
    ActivityCard,
    type Attachment,
    AttachmentsCard,
    CheckboxList,
    DecisionField,
    type Person,
    type RegisterEvent,
    SelectField,
    TextAreaField,
    TextField,
    formatDate,
    fromLocalInput,
    relativeTime,
    toLocalInput,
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
import { AlarmClock, ArrowLeft, CheckCircle2, RotateCcw, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import { breachStatusLabels } from './types';

interface Breach {
    id: number;
    reference: string;
    title: string;
    status: string;
    owner_id: number | null;
    description: string | null;
    cause: string | null;
    breach_types: string[] | null;
    data_categories: string[] | null;
    special_categories: boolean;
    individuals_affected: number | null;
    risk_level: string | null;
    containment_actions: string | null;
    regulator_notification_required: boolean | null;
    notification_decision_reason: string | null;
    regulator_reference: string | null;
    subjects_notification_required: boolean | null;
    closure_notes: string | null;
    version: number;
    tenant: Person | null;
    owner: Person | null;
    discovered_at: string;
    occurred_at: string | null;
    regulator_notified_at: string | null;
    subjects_notified_at: string | null;
    contained_at: string | null;
    closed_at: string | null;
    notification_deadline: string;
    notification_outstanding: boolean;
    notification_overdue: boolean;
    editable: boolean;
}

interface Props {
    breach: Breach;
    options: { causes: Record<string, string>; types: Record<string, string>; risk_levels: Record<string, string>; data_categories: string[] };
    notificationHours: number;
    attachments: Attachment[];
    events: RegisterEvent[];
    owners: Person[];
    abilities: { manage: boolean; delete: boolean };
}

export default function BreachShow({ breach, options, notificationHours, attachments, events, owners, abilities }: Props) {
    const { errors: pageErrors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const canEdit = abilities.manage && breach.editable;
    const url = `/breaches/${breach.id}`;
    const form = useForm({
        title: breach.title,
        owner_id: breach.owner_id ? String(breach.owner_id) : '',
        discovered_at: toLocalInput(breach.discovered_at),
        occurred_at: toLocalInput(breach.occurred_at),
        description: breach.description ?? '',
        cause: breach.cause ?? '',
        breach_types: breach.breach_types ?? [],
        data_categories: breach.data_categories ?? [],
        special_categories: breach.special_categories,
        individuals_affected: breach.individuals_affected === null ? '' : String(breach.individuals_affected),
        risk_level: breach.risk_level ?? '',
        containment_actions: breach.containment_actions ?? '',
        regulator_notification_required: breach.regulator_notification_required,
        notification_decision_reason: breach.notification_decision_reason ?? '',
        regulator_notified_at: toLocalInput(breach.regulator_notified_at),
        regulator_reference: breach.regulator_reference ?? '',
        subjects_notification_required: breach.subjects_notification_required,
        subjects_notified_at: toLocalInput(breach.subjects_notified_at),
    });
    const e = form.errors as Record<string, string | undefined>;
    const save = () => {
        form.transform((d) => ({
            ...d,
            version: breach.version,
            owner_id: d.owner_id ? Number(d.owner_id) : null,
            discovered_at: fromLocalInput(d.discovered_at),
            occurred_at: fromLocalInput(d.occurred_at),
            regulator_notified_at: fromLocalInput(d.regulator_notified_at),
            subjects_notified_at: fromLocalInput(d.subjects_notified_at),
            individuals_affected: d.individuals_affected === '' ? null : Number(d.individuals_affected),
            cause: d.cause || null,
            risk_level: d.risk_level || null,
        }));
        form.patch(url, { preserveScroll: true });
    };
    const statusErrors = [
        'status',
        'version',
        'regulator_notification_required',
        'regulator_notified_at',
        'subjects_notification_required',
        'subjects_notified_at',
    ]
        .map((key) => pageErrors?.[key])
        .filter(Boolean);

    return (
        <PlatformLayout>
            <Head title={`${breach.reference} · Breach`} />
            <div className="flex flex-col gap-6">
                <Link href="/breaches" className="text-muted-foreground inline-flex w-fit items-center gap-1 text-sm hover:underline">
                    <ArrowLeft className="size-4" /> Breach register
                </Link>
                <PageHeader
                    title={breach.title}
                    description={`${breach.reference}${breach.tenant ? ` · ${breach.tenant.name}` : ''} · Discovered ${formatDate(breach.discovered_at, true)}`}
                    icon={ShieldAlert}
                    eyebrow="Breach"
                >
                    <Badge className="border-white/30 bg-white/15 text-white">{breachStatusLabels[breach.status]}</Badge>
                </PageHeader>

                <DeadlineBanner breach={breach} hours={notificationHours} />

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
                            <CardTitle>Breach details</CardTitle>
                            <CardDescription>
                                {canEdit ? 'Update the record as the investigation progresses.' : 'This breach is closed. Reopen it to make changes.'}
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
                                        <FieldLegend>What happened</FieldLegend>
                                        <FieldGroup>
                                            <TextField
                                                id="b-title"
                                                label="Title"
                                                value={form.data.title}
                                                onChange={(v) => form.setData('title', v)}
                                                error={e.title}
                                                disabled={!canEdit}
                                            />
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <TextField
                                                    id="b-discovered"
                                                    label="Discovered"
                                                    type="datetime-local"
                                                    value={form.data.discovered_at}
                                                    onChange={(v) => form.setData('discovered_at', v)}
                                                    error={e.discovered_at}
                                                    disabled={!canEdit}
                                                    description="Starts the notification clock."
                                                />
                                                <TextField
                                                    id="b-occurred"
                                                    label="Occurred (if known)"
                                                    type="datetime-local"
                                                    value={form.data.occurred_at}
                                                    onChange={(v) => form.setData('occurred_at', v)}
                                                    error={e.occurred_at}
                                                    disabled={!canEdit}
                                                />
                                            </div>
                                            <SelectField
                                                id="b-cause"
                                                label="Cause"
                                                value={form.data.cause}
                                                onChange={(v) => form.setData('cause', v)}
                                                options={options.causes}
                                                noneLabel="Not known yet"
                                                error={e.cause}
                                                disabled={!canEdit}
                                            />
                                            <TextAreaField
                                                id="b-description"
                                                label="Description"
                                                rows={4}
                                                value={form.data.description}
                                                onChange={(v) => form.setData('description', v)}
                                                error={e.description}
                                                disabled={!canEdit}
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Who and what is affected</FieldLegend>
                                        <FieldGroup>
                                            <CheckboxList
                                                id="b-types"
                                                label="Type of breach"
                                                options={options.types}
                                                value={form.data.breach_types}
                                                onChange={(v) => form.setData('breach_types', v)}
                                                error={e.breach_types}
                                                disabled={!canEdit}
                                            />
                                            <CheckboxList
                                                id="b-data"
                                                label="Personal data involved"
                                                options={options.data_categories}
                                                value={form.data.data_categories}
                                                onChange={(v) => form.setData('data_categories', v)}
                                                error={e.data_categories}
                                                disabled={!canEdit}
                                            />
                                            <label htmlFor="b-special" className="flex items-start gap-2 text-sm">
                                                <Checkbox
                                                    id="b-special"
                                                    checked={form.data.special_categories}
                                                    disabled={!canEdit}
                                                    onCheckedChange={(on) => form.setData('special_categories', on === true)}
                                                    className="mt-0.5"
                                                />
                                                <span>Includes sensitive data (health, biometric, children's data and similar)</span>
                                            </label>
                                            <TextField
                                                id="b-affected"
                                                label="Number of people affected"
                                                type="number"
                                                value={form.data.individuals_affected}
                                                onChange={(v) => form.setData('individuals_affected', v)}
                                                error={e.individuals_affected}
                                                disabled={!canEdit}
                                                description="Your best estimate. Leave blank if unknown."
                                                className="sm:max-w-xs"
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Assessment and containment</FieldLegend>
                                        <FieldGroup>
                                            <SelectField
                                                id="b-risk"
                                                label="Risk to the people affected"
                                                value={form.data.risk_level}
                                                onChange={(v) => form.setData('risk_level', v)}
                                                options={options.risk_levels}
                                                noneLabel="Not assessed yet"
                                                error={e.risk_level}
                                                disabled={!canEdit}
                                                className="sm:max-w-xs"
                                            />
                                            <TextAreaField
                                                id="b-containment"
                                                label="Containment and recovery actions"
                                                rows={4}
                                                value={form.data.containment_actions}
                                                onChange={(v) => form.setData('containment_actions', v)}
                                                error={e.containment_actions}
                                                disabled={!canEdit}
                                                description="What was done to stop the breach and limit the harm, and when."
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Notifications</FieldLegend>
                                        <FieldGroup>
                                            <DecisionField
                                                id="b-reg-required"
                                                label="Must the Data Protection Authority be notified?"
                                                value={form.data.regulator_notification_required}
                                                onChange={(v) => form.setData('regulator_notification_required', v)}
                                                error={e.regulator_notification_required}
                                                disabled={!canEdit}
                                            />
                                            {form.data.regulator_notification_required === false && (
                                                <TextAreaField
                                                    id="b-reg-reason"
                                                    label="Why notification is not required"
                                                    value={form.data.notification_decision_reason}
                                                    onChange={(v) => form.setData('notification_decision_reason', v)}
                                                    error={e.notification_decision_reason}
                                                    disabled={!canEdit}
                                                />
                                            )}
                                            {form.data.regulator_notification_required !== false && (
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <TextField
                                                        id="b-reg-at"
                                                        label="Regulator notified on"
                                                        type="datetime-local"
                                                        value={form.data.regulator_notified_at}
                                                        onChange={(v) => form.setData('regulator_notified_at', v)}
                                                        error={e.regulator_notified_at}
                                                        disabled={!canEdit}
                                                    />
                                                    <TextField
                                                        id="b-reg-ref"
                                                        label="Regulator reference"
                                                        value={form.data.regulator_reference}
                                                        onChange={(v) => form.setData('regulator_reference', v)}
                                                        error={e.regulator_reference}
                                                        disabled={!canEdit}
                                                    />
                                                </div>
                                            )}
                                            <DecisionField
                                                id="b-subj-required"
                                                label="Must the people affected be told?"
                                                value={form.data.subjects_notification_required}
                                                onChange={(v) => form.setData('subjects_notification_required', v)}
                                                error={e.subjects_notification_required}
                                                disabled={!canEdit}
                                            />
                                            {form.data.subjects_notification_required && (
                                                <TextField
                                                    id="b-subj-at"
                                                    label="People told on"
                                                    type="datetime-local"
                                                    value={form.data.subjects_notified_at}
                                                    onChange={(v) => form.setData('subjects_notified_at', v)}
                                                    error={e.subjects_notified_at}
                                                    disabled={!canEdit}
                                                    className="sm:max-w-xs"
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
                                <CardTitle>Status</CardTitle>
                                <CardDescription>
                                    {breach.status === 'closed'
                                        ? `Closed ${formatDate(breach.closed_at, true)}.`
                                        : breach.contained_at
                                          ? `Contained ${formatDate(breach.contained_at, true)}.`
                                          : 'Still open. Mark it contained once the breach has been stopped.'}
                                </CardDescription>
                            </CardHeader>
                            {abilities.manage && (
                                <CardContent className="flex flex-col items-start gap-2">
                                    {form.isDirty && <p className="text-muted-foreground text-sm">Save your changes before changing the status.</p>}
                                    {!form.isDirty && breach.status === 'open' && (
                                        <TransitionButton
                                            url={url}
                                            version={breach.version}
                                            action="contain"
                                            label="Mark as contained"
                                            icon={<ShieldCheck data-icon="inline-start" />}
                                        />
                                    )}
                                    {!form.isDirty && breach.status !== 'closed' && (
                                        <TransitionButton
                                            url={url}
                                            version={breach.version}
                                            action="close"
                                            label="Close breach"
                                            variant="default"
                                            icon={<CheckCircle2 data-icon="inline-start" />}
                                            title="Close this breach"
                                            description="Closing needs both notification decisions recorded. Summarise what was done and anything you will change to prevent a repeat."
                                            notesLabel="Closure notes"
                                        />
                                    )}
                                    {breach.status === 'closed' && (
                                        <>
                                            {breach.closure_notes && <p className="text-sm whitespace-pre-wrap">{breach.closure_notes}</p>}
                                            <TransitionButton
                                                url={url}
                                                version={breach.version}
                                                action="reopen"
                                                label="Reopen"
                                                icon={<RotateCcw data-icon="inline-start" />}
                                                notesLabel="Why is it being reopened?"
                                            />
                                        </>
                                    )}
                                </CardContent>
                            )}
                            {abilities.delete && (
                                <CardFooter>
                                    <Button
                                        variant="ghost"
                                        className="text-destructive"
                                        onClick={() =>
                                            window.confirm('Delete this breach record? Use this only for entries logged by mistake.') &&
                                            router.delete(url)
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
                                <CardDescription>Receives deadline reminders. Company admins are reminded when nobody is assigned.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <SelectField
                                    id="b-owner"
                                    label="Breach owner"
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
                            version={breach.version}
                            attachments={attachments}
                            canUpload={canEdit && !form.isDirty}
                            description="Screenshots, logs, the notification sent to the regulator, letters to affected people."
                        />
                        <ActivityCard events={events} />
                    </div>
                </div>
            </div>
        </PlatformLayout>
    );
}

function DeadlineBanner({ breach, hours }: { breach: Breach; hours: number }) {
    if (breach.regulator_notified_at) {
        return (
            <Alert>
                <CheckCircle2 />
                <AlertTitle>Regulator notified {formatDate(breach.regulator_notified_at, true)}</AlertTitle>
                <AlertDescription>
                    {breach.regulator_reference ? `Reference ${breach.regulator_reference}.` : 'Add the regulator reference when you receive it.'}
                </AlertDescription>
            </Alert>
        );
    }
    if (!breach.notification_outstanding) {
        return breach.regulator_notification_required === false ? (
            <Alert>
                <ShieldCheck />
                <AlertTitle>Regulator notification not required</AlertTitle>
                <AlertDescription className="whitespace-pre-wrap">{breach.notification_decision_reason}</AlertDescription>
            </Alert>
        ) : null;
    }

    return (
        <Alert
            variant={breach.notification_overdue ? 'destructive' : 'default'}
            className={breach.notification_overdue ? '' : 'border-amber-300 dark:border-amber-800'}
        >
            <AlarmClock />
            <AlertTitle>
                {breach.notification_overdue ? 'Notification deadline passed ' : 'Notify the Data Protection Authority '}
                {relativeTime(breach.notification_deadline)}
            </AlertTitle>
            <AlertDescription>
                The deadline is {formatDate(breach.notification_deadline, true)}, {hours} hours after discovery. Record the notification below, or
                decide that it is not required and say why.
            </AlertDescription>
        </Alert>
    );
}
