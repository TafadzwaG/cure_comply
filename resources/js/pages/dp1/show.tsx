import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel, FieldLegend, FieldSet } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Progress } from '@/components/ui/progress';
import { Separator } from '@/components/ui/separator';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, Download, FileCheck2, Plus, Save, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { type SharedData } from '@/types';
import { Dp1Field } from './form-field';
import { type Application, type Attachment, type Dp1Event, type Row, type Section, type Value, statusLabels, visible } from './types';

interface Props {
    application: Application;
    sections: Section[];
    attachments: Attachment[];
    events: Dp1Event[];
    missing: Record<string, string[]>;
    canManage: boolean;
    canReview: boolean;
    sourceUrl: string;
}

export default function Dp1Show(props: Props) {
    const [step, setStep] = useState('0');
    const [showMissing, setShowMissing] = useState(false);
    return (
        <PlatformLayout>
            <Head title={`DP1 #${props.application.id}`} />
            <Editor key={props.application.version} {...props} step={step} setStep={setStep} showMissing={showMissing} setShowMissing={setShowMissing} />
        </PlatformLayout>
    );
}

function Editor({
    application,
    sections,
    attachments,
    events,
    missing,
    canManage,
    canReview,
    sourceUrl,
    step,
    setStep,
    showMissing,
    setShowMissing,
}: Props & { step: string; setStep: (v: string) => void; showMissing: boolean; setShowMissing: (v: boolean) => void }) {
    const form = useForm({ data: application.data, version: application.version });
    const page = usePage<SharedData>();
    const errors = page.props.errors as Record<string, string>;
    const draftKey = `dp1-draft:${page.props.auth.user?.id}:${application.id}:${application.version}`;
    const draftInitialized = useRef(false);
    const draftProtected = useRef(false);
    const [restoredDraft, setRestoredDraft] = useState(false);
    const editable = canManage && ['draft', 'changes_requested'].includes(application.status);
    const [busy, setBusy] = useState(false);
    const [notes, setNotes] = useState('');
    const [submittedAt, setSubmittedAt] = useState('');
    const [channel, setChannel] = useState('');
    const [reference, setReference] = useState('');
    const disabled = !editable || form.processing || busy;
    const a = form.data.data;
    useEffect(() => {
        if (!editable) return;
        if (!draftInitialized.current) {
            draftInitialized.current = true;
            try {
                const cached = sessionStorage.getItem(draftKey);
                if (cached) {
                    const draft = JSON.parse(cached);
                    if (draft.data && typeof draft.data === 'object' && !Array.isArray(draft.data)) {
                        form.setData('data', draft.data);
                        if (sections[Number(draft.step)]) setStep(String(draft.step));
                        if (typeof draft.notes === 'string') setNotes(draft.notes);
                        if (typeof draft.submittedAt === 'string') setSubmittedAt(draft.submittedAt);
                        if (typeof draft.channel === 'string') setChannel(draft.channel);
                        if (typeof draft.reference === 'string') setReference(draft.reference);
                        setRestoredDraft(JSON.stringify(draft.data) !== JSON.stringify(application.data));
                        draftProtected.current = true;
                    }
                }
            } catch {
                draftProtected.current = false;
            }
            return;
        }
        try {
            sessionStorage.setItem(draftKey, JSON.stringify({ data: a, step, notes, submittedAt, channel, reference }));
            draftProtected.current = true;
        } catch {
            draftProtected.current = false;
        }
    }, [a, step, notes, submittedAt, channel, reference, editable, draftKey, sections, setStep]);
    const sectionMissing = (s: Section, index: number) =>
        Object.keys(missing).filter(
            (path) =>
                s.fields.some((f) => path === `data.${f.key}`) ||
                (s.repeat && path.startsWith(`data.${s.repeat.key}`)) ||
                (index === 6 && path === 'incorporation_file'),
        );
    const completeSections = sections.filter((s, i) => sectionMissing(s, i).length === 0).length;
    const setAnswer = (key: string, value: Value | Row[]) => {
        const next = { ...a, [key]: value };
        // Remove answers that no longer apply, so neither exports nor later reviews retain contradictory declarations.
        sections.forEach((s) => {
            s.fields.forEach((f) => {
                if (f.when?.[0] === key && !visible(f, next)) next[f.key] = '';
            });
            if (s.repeat?.when?.[0] === key && !visible(s.repeat, next)) next[s.repeat.key] = [];
        });
        form.setData('data', next);
    };
    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => {
            if (form.isDirty && !draftProtected.current) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', unload);
        const remove = router.on('before', (event) => {
            if (form.isDirty && event.detail.visit.method === 'get' && !window.confirm('Leave without saving your DP1 changes?'))
                event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', unload);
            remove();
        };
    }, [form.isDirty]);
    const transition = (action: string) =>
        router.post(
            `/dp1/${application.id}/transition`,
            {
                action,
                version: application.version,
                notes,
                submitted_at: submittedAt || null,
                submission_channel: channel || null,
                submission_reference: reference || null,
            },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: () => setShowMissing(true) },
        );
    const save = () => form.patch(`/dp1/${application.id}`, { preserveScroll: true, onError: () => setShowMissing(true) });
    const currentErrors = Object.fromEntries(Object.entries(errors).filter(([path]) => {
        if (!path.startsWith('data.')) return true;
        const key = path.split('.')[1];
        return JSON.stringify(a[key]) === JSON.stringify(application.data[key]);
    }));
    const fieldsErrors = Object.fromEntries(Object.entries({
        ...(showMissing ? Object.fromEntries(Object.entries(missing).map(([k, v]) => [k, v[0]])) : {}),
        ...currentErrors,
        ...form.errors,
    }).filter(([path]) => {
        if (!path.startsWith('data.')) return true;
        const key = path.split('.')[1];
        return JSON.stringify(a[key]) === JSON.stringify(application.data[key]);
    })) as Record<string, string>;
    const checkCompleteness = () => {
        if (form.isDirty) {
            form.patch(`/dp1/${application.id}`, {
                preserveScroll: true,
                onSuccess: () => setShowMissing(true),
                onError: () => setShowMissing(true),
            });
        } else {
            setShowMissing(true);
        }
    };
    const latestIncorporation = attachments.find((f) => f.kind === 'incorporation');
    const currentSigned = attachments.find((f) => f.kind === 'signed' && f.content_revision === application.content_revision);
    return (
        <div className="flex flex-col gap-6">
            <Link className="text-muted-foreground inline-flex items-center gap-2 text-sm" href="/dp1">
                <ArrowLeft className="size-4" />
                All DP1 applications
            </Link>
            <PageHeader
                title={String(application.data.entity_name || application.tenant.name)}
                description={`DP1 #${application.id} · ${application.application_type === 'renewal' ? 'Renewal' : 'New application'} · ${application.tenant.name}`}
                icon={FileCheck2}
            >
                <Badge variant="secondary">{statusLabels[application.status]}</Badge>
            </PageHeader>
            {!!Object.keys(currentErrors).length && (
                <Alert variant="destructive">
                    <AlertTitle>Some information needs attention</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {[...new Set(Object.values(currentErrors))].map((error) => (
                                <li key={error}>{error}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            {form.isDirty && (
                <Alert>
                    <AlertTitle>Unsaved changes</AlertTitle>
                    <AlertDescription>
                        {restoredDraft ? 'Your unsaved answers were restored after refreshing. ' : ''}
                        Answers are kept in this browser tab across refreshes. Save your draft before uploading files, exporting or sending it for review.
                    </AlertDescription>
                </Alert>
            )}
            {application.status === 'submitted' && (
                <Alert>
                    <AlertTitle>External submission recorded</AlertTitle>
                    <AlertDescription>
                        {application.submitted_at?.slice(0, 10)} · {application.submission_channel} · Reference: {application.submission_reference}.
                        This is your submission record, not confirmation of receipt or approval by POTRAZ.
                    </AlertDescription>
                </Alert>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-muted-foreground text-sm">
                    {completeSections} of 7 saved sections complete · Revision {application.content_revision}
                </p>
                <div className="flex flex-wrap gap-2">
                    {(['docx', 'pdf'] as const).map((format) =>
                        form.isDirty ? (
                            <Button disabled key={format} variant="outline">
                                <Download data-icon="inline-start" />
                                {format.toUpperCase()}
                            </Button>
                        ) : (
                            <Button asChild key={format} variant="outline">
                                <a href={`/dp1/${application.id}/export/${format}?version=${application.version}`}>
                                    <Download data-icon="inline-start" />
                                    {format.toUpperCase()}
                                </a>
                            </Button>
                        ),
                    )}
                    {editable && (
                        <Button disabled={disabled || !form.isDirty} onClick={save}>
                            <Save data-icon="inline-start" />
                            {form.processing ? 'Saving…' : 'Save draft'}
                        </Button>
                    )}
                </div>
            </div>
            <Progress value={(completeSections / 7) * 100} aria-label="Saved section completion" />
            <Tabs value={step} onValueChange={setStep} className="grid items-start gap-6 lg:grid-cols-[250px_minmax(0,1fr)]" orientation="vertical">
                <TabsList className="h-auto flex-col items-stretch justify-start gap-1 lg:sticky lg:top-4" aria-label="DP1 sections">
                    {sections.map((s, i) => (
                        <TabsTrigger className="justify-start gap-2 text-left whitespace-normal" key={s.title} value={String(i)}>
                            {sectionMissing(s, i).length === 0 ? (
                                <Check className="size-4 shrink-0" />
                            ) : (
                                <span className="flex size-5 shrink-0 items-center justify-center">{i + 1}</span>
                            )}
                            {s.title}
                        </TabsTrigger>
                    ))}
                </TabsList>
                <div className="min-w-0">
                    {sections.map((section, i) => (
                        <TabsContent key={section.title} value={String(i)} className="mt-0">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {i + 1}. {section.title}
                                    </CardTitle>
                                    <CardDescription>{section.description}</CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-6">
                                    <FieldGroup>
                                        {section.fields
                                            .filter((f) => visible(f, a))
                                            .map((field) => (
                                                <Dp1Field
                                                    key={field.key}
                                                    field={field}
                                                    path={field.key}
                                                    value={a[field.key] as Value}
                                                    disabled={disabled}
                                                    onChange={(v) => setAnswer(field.key, v)}
                                                    error={fieldsErrors[`data.${field.key}`]}
                                                />
                                            ))}
                                    </FieldGroup>
                                    {section.repeat && visible(section.repeat, a) && (
                                        <FieldGroup>
                                            <FieldError>{fieldsErrors[`data.${section.repeat.key}`]}</FieldError>
                                            {((a[section.repeat.key] ?? []) as Row[]).map((row, rowIndex) => (
                                                <FieldSet key={rowIndex} className="rounded-lg border p-4">
                                                    <FieldLegend variant="label">
                                                        {section.repeat!.label} {rowIndex + 1}
                                                    </FieldLegend>
                                                    <FieldGroup>
                                                        {section.repeat!.fields.map((field) => (
                                                            <Dp1Field
                                                                key={field.key}
                                                                field={field}
                                                                path={`${section.repeat!.key}.${rowIndex}.${field.key}`}
                                                                value={row[field.key]}
                                                                disabled={disabled}
                                                                error={fieldsErrors[`data.${section.repeat!.key}.${rowIndex}.${field.key}`]}
                                                                onChange={(v) => {
                                                                    const rows = [...(a[section.repeat!.key] as Row[])];
                                                                    rows[rowIndex] = { ...row, [field.key]: v };
                                                                    setAnswer(section.repeat!.key, rows);
                                                                }}
                                                            />
                                                        ))}
                                                        {editable && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                className="self-start"
                                                                disabled={disabled}
                                                                onClick={() =>
                                                                    setAnswer(
                                                                        section.repeat!.key,
                                                                        (a[section.repeat!.key] as Row[]).filter((_, j) => j !== rowIndex),
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 data-icon="inline-start" />
                                                                Remove {section.repeat!.label.toLowerCase()} {rowIndex + 1}
                                                            </Button>
                                                        )}
                                                    </FieldGroup>
                                                </FieldSet>
                                            ))}
                                            {editable && (
                                                <Button
                                                    variant="outline"
                                                    className="self-start"
                                                    disabled={disabled || (a[section.repeat.key] as Row[]).length >= 100}
                                                    onClick={() =>
                                                        setAnswer(section.repeat!.key, [
                                                            ...(a[section.repeat!.key] as Row[]),
                                                            Object.fromEntries(
                                                                section.repeat!.fields.map((f) => [f.key, f.type === 'multiselect' ? [] : '']),
                                                            ),
                                                        ])
                                                    }
                                                >
                                                    <Plus data-icon="inline-start" />
                                                    Add {section.repeat.label.toLowerCase()}
                                                </Button>
                                            )}
                                        </FieldGroup>
                                    )}
                                    {i === 6 && (
                                        <>
                                            <Separator />
                                            {a.incorporation_applicable === 'Yes' && (
                                                <Upload
                                                    application={application}
                                                    kind="incorporation"
                                                    label="Certificate of incorporation"
                                                    enabled={editable && !form.isDirty && !busy}
                                                    current={latestIncorporation}
                                                    error={fieldsErrors.incorporation_file}
                                                />
                                            )}
                                            <Alert>
                                                <AlertTitle>Review before signing</AlertTitle>
                                                <AlertDescription>
                                                    Internal approval does not apply a signature or send this form to POTRAZ. Download the reviewed
                                                    form, obtain the authorised signature and upload the signed copy.
                                                </AlertDescription>
                                            </Alert>
                                        </>
                                    )}
                                </CardContent>
                                <CardFooter className="flex-wrap justify-between gap-3">
                                    <Button variant="outline" disabled={i === 0} onClick={() => setStep(String(i - 1))}>
                                        <ArrowLeft data-icon="inline-start" />
                                        Previous
                                    </Button>
                                    <p className="text-muted-foreground text-xs">* Required for review; drafts can be incomplete.</p>
                                    {i < 6 ? (
                                        <Button variant="outline" onClick={() => setStep(String(i + 1))}>
                                            Next
                                            <ArrowRight data-icon="inline-end" />
                                        </Button>
                                    ) : (
                                        <Button variant="outline" disabled={form.processing || busy} onClick={checkCompleteness}>
                                            {form.isDirty ? 'Save and check completeness' : 'Check completeness'}
                                        </Button>
                                    )}
                                </CardFooter>
                            </Card>
                        </TabsContent>
                    ))}
                </div>
            </Tabs>
            <Card>
                <CardHeader>
                    <CardTitle>Review and submission</CardTitle>
                    <CardDescription>
                        {editable
                            ? 'Save the answers, then send the application to the internal review queue.'
                            : 'Review the saved answers using the sections above or download an export.'}
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-4">
                    {showMissing && !form.isDirty && Object.keys(missing).length > 0 && (
                        <Alert>
                            <AlertTitle>Saved draft: {Object.keys(missing).length} items to complete</AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc pl-4">
                                    {sections.map(
                                        (s, i) =>
                                            sectionMissing(s, i).length > 0 && (
                                                <li key={s.title}>
                                                    <button className="underline" onClick={() => setStep(String(i))}>
                                                        {s.title}: {sectionMissing(s, i).length} items
                                                    </button>
                                                </li>
                                            ),
                                    )}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}
                    {showMissing && form.isDirty && (
                        <Alert>
                            <AlertTitle>Completeness check needs refreshing</AlertTitle>
                            <AlertDescription>Save and check completeness to validate your current answers.</AlertDescription>
                        </Alert>
                    )}
                    {showMissing && !form.isDirty && Object.keys(missing).length === 0 && (
                        <Alert>
                            <AlertTitle>All required information is complete</AlertTitle>
                            <AlertDescription>Your saved draft is ready to send for internal review.</AlertDescription>
                        </Alert>
                    )}
                    {editable && (
                        <Button className="self-start" disabled={form.isDirty || busy || form.processing} onClick={() => transition('send_review')}>
                            Send for internal review
                        </Button>
                    )}
                    {((canReview && application.status === 'awaiting_review') ||
                        (canManage && ['awaiting_review', 'ready'].includes(application.status))) && (
                        <Field>
                            <FieldLabel htmlFor="review-notes">Review / reopening notes</FieldLabel>
                            <Textarea id="review-notes" value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={4000} />
                            <FieldDescription>Required when returning or reopening an application.</FieldDescription>
                            <FieldError>{errors.notes}</FieldError>
                        </Field>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {canReview && application.status === 'awaiting_review' && (
                            <>
                                <Button disabled={busy} onClick={() => transition('approve')}>
                                    Approve for signing
                                </Button>
                                <Button variant="outline" disabled={busy || !notes.trim()} onClick={() => transition('return')}>
                                    Return for changes
                                </Button>
                            </>
                        )}
                        {canManage && ['awaiting_review', 'ready'].includes(application.status) && (
                            <Button variant="outline" disabled={busy || !notes.trim()} onClick={() => transition('reopen')}>
                                Reopen draft
                            </Button>
                        )}
                    </div>
                    {application.status === 'ready' && (
                        <>
                            <Upload
                                application={application}
                                kind="signed"
                                label="Signed application"
                                enabled={canManage && !busy}
                                current={currentSigned}
                                error={errors.signed_file}
                            />
                            {canManage && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        transition('record_submission');
                                    }}
                                >
                                    <FieldGroup>
                                        <Field>
                                            <FieldLabel htmlFor="submitted-date">Date submitted externally</FieldLabel>
                                            <Input
                                                id="submitted-date"
                                                type="date"
                                                value={submittedAt}
                                                onChange={(e) => setSubmittedAt(e.target.value)}
                                                required
                                            />
                                            <FieldError>{errors.submitted_at}</FieldError>
                                        </Field>
                                        <Field>
                                            <FieldLabel htmlFor="channel">Submission channel</FieldLabel>
                                            <Input
                                                id="channel"
                                                value={channel}
                                                onChange={(e) => setChannel(e.target.value)}
                                                placeholder="For example, email or in person"
                                                maxLength={255}
                                                required
                                            />
                                            <FieldError>{errors.submission_channel}</FieldError>
                                        </Field>
                                        <Field>
                                            <FieldLabel htmlFor="reference">Receipt or correspondence reference</FieldLabel>
                                            <Input
                                                id="reference"
                                                value={reference}
                                                onChange={(e) => setReference(e.target.value)}
                                                maxLength={255}
                                                required
                                            />
                                            <FieldError>{errors.submission_reference}</FieldError>
                                        </Field>
                                        <Button className="self-start" type="submit" disabled={busy || !currentSigned}>
                                            Record external submission
                                        </Button>
                                    </FieldGroup>
                                </form>
                            )}
                        </>
                    )}
                </CardContent>
            </Card>
            <div className="grid items-start gap-6 xl:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Application files</CardTitle>
                        <CardDescription>Private attachments and earlier signed revisions.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {attachments.length ? (
                            attachments.map((file) => (
                                <div key={file.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <a className="text-sm break-all underline" href={`/dp1/${application.id}/attachments/${file.id}`}>
                                            {file.original_name}
                                        </a>
                                        <p className="text-muted-foreground text-xs">
                                            {file.kind === 'signed'
                                                ? `Signed revision ${file.content_revision}${file.content_revision !== application.content_revision ? ' · Superseded' : ''}`
                                                : 'Certificate of incorporation'}
                                        </p>
                                    </div>
                                    <Badge variant="outline">{new Date(file.created_at).toLocaleDateString()}</Badge>
                                </div>
                            ))
                        ) : (
                            <p className="text-muted-foreground text-sm">No attachments yet.</p>
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Activity history</CardTitle>
                        <CardDescription>Changes, review decisions, downloads and submission records.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ol className="flex max-h-96 flex-col gap-4 overflow-y-auto">
                            {events.map((event) => (
                                <li key={event.id}>
                                    <p className="text-sm font-medium">{event.action.replaceAll('_', ' ')}</p>
                                    <p className="text-sm break-words whitespace-pre-wrap">{event.notes}</p>
                                    <p className="text-muted-foreground text-xs">
                                        {event.user?.name ?? 'Former user'} · {new Date(event.created_at).toLocaleString()}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </CardContent>
                </Card>
            </div>
            <p className="text-muted-foreground text-xs">
                Template {application.template_version} ·{' '}
                <a className="underline" href={sourceUrl} target="_blank" rel="noreferrer">
                    POTRAZ DP1 reference form
                </a>
            </p>
        </div>
    );
}

function Upload({
    application,
    kind,
    label,
    enabled,
    current,
    error,
}: {
    application: Application;
    kind: string;
    label: string;
    enabled: boolean;
    current?: Attachment;
    error?: string;
}) {
    const form = useForm({ version: application.version, kind, file: null as File | null });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/dp1/${application.id}/attachments`, { preserveScroll: true });
            }}
        >
            <FieldGroup>
                <Field data-invalid={!!(form.errors.file || error)}>
                    <FieldLabel htmlFor={`upload-${kind}`}>{label}</FieldLabel>
                    {current && (
                        <p className="text-sm">
                            <a className="underline" href={`/dp1/${application.id}/attachments/${current.id}`}>
                                {current.original_name}
                            </a>
                        </p>
                    )}
                    {enabled && (
                        <Input
                            id={`upload-${kind}`}
                            type="file"
                            accept="application/pdf,image/png,image/jpeg"
                            onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                            aria-invalid={!!form.errors.file}
                        />
                    )}
                    <FieldDescription>
                        PDF, PNG or JPEG, up to 10 MB. Uploading a replacement retains the earlier file in the history.
                    </FieldDescription>
                    <FieldError>{form.errors.file || error}</FieldError>
                </Field>
                {enabled && (
                    <Button type="submit" variant="outline" className="self-start" disabled={form.processing || !form.data.file}>
                        {form.processing ? 'Uploading…' : `Upload ${label.toLowerCase()}`}
                    </Button>
                )}
            </FieldGroup>
        </form>
    );
}
