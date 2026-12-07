import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel, FieldLegend, FieldSet } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Progress } from '@/components/ui/progress';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Check,
    CheckCircle2,
    Download,
    FileText,
    Loader2,
    Paperclip,
    Pencil,
    Plus,
    Save,
    ScanSearch,
    ShieldAlert,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { RiskBadge } from './risk-badge';
import {
    type Answers,
    type Attachment,
    type Dpia,
    type DpiaEvent,
    type FieldDefinition,
    type Risk,
    type ScreeningQuestion,
    type Section,
    type Value,
    editableStatuses,
    levelForScore,
    likelihoodLabels,
    severityLabels,
    statusLabels,
    visible,
} from './types';

interface Props {
    dpia: Dpia;
    sections: Section[];
    screeningQuestions: ScreeningQuestion[];
    risks: Risk[];
    attachments: Attachment[];
    events: DpiaEvent[];
    missing: Record<string, string[]>;
    owners: { id: number; name: string }[];
    abilities: { manage: boolean; review: boolean; delete: boolean; export: boolean };
}

const formatDate = (value: string | null, withTime = false) =>
    value
        ? new Date(value).toLocaleString(undefined, {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
          })
        : '—';

export default function DpiaShow(props: Props) {
    const [tab, setTab] = useState('screening');
    const previousStatus = useRef(props.dpia.status);

    // When screening finishes, move straight on to the first assessment section.
    useEffect(() => {
        if (previousStatus.current === 'screening' && props.dpia.status === 'draft') {
            setTab(props.sections[0]?.key ?? 'screening');
        }
        previousStatus.current = props.dpia.status;
    }, [props.dpia.status, props.sections]);

    // Land on the first section once screening is done.
    useEffect(() => {
        if (props.dpia.status !== 'screening' && props.dpia.status !== 'not_required' && tab === 'screening' && props.dpia.screening_outcome) {
            setTab(props.sections[0]?.key ?? 'screening');
        }
        // Only on first render for this DPIA.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [props.dpia.id]);

    return (
        <PlatformLayout>
            <Head title={`${props.dpia.reference} · DPIA`} />
            <Workspace key={props.dpia.version} {...props} tab={tab} setTab={setTab} />
        </PlatformLayout>
    );
}

function Workspace({
    dpia,
    sections,
    screeningQuestions,
    risks,
    attachments,
    events,
    missing,
    owners,
    abilities,
    tab,
    setTab,
}: Props & { tab: string; setTab: (value: string) => void }) {
    const page = usePage<SharedData>();
    const errors = page.props.errors as Record<string, string>;
    const editable = abilities.manage && editableStatuses.includes(dpia.status);
    const form = useForm({ data: dpia.data, version: dpia.version });
    const answers = form.data.data;
    const [busy, setBusy] = useState(false);
    const [exportingPdf, setExportingPdf] = useState(false);
    const downloadPdf = async () => {
        setExportingPdf(true);
        try {
            const response = await fetch(`/dpias/${dpia.id}/pdf`, { credentials: 'same-origin' });
            if (!response.ok || !(response.headers.get('content-type') ?? '').includes('pdf')) throw new Error();
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = /filename="?([^";]+)"?/i.exec(response.headers.get('content-disposition') ?? '')?.[1] ?? `${dpia.reference}.pdf`;
            link.click();
            URL.revokeObjectURL(url);
            toast.success('PDF exported.');
        } catch {
            toast.error('The PDF could not be created. Please try again.');
        } finally {
            setExportingPdf(false);
        }
    };

    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => {
            if (form.isDirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', unload);
        const remove = router.on('before', (event) => {
            if (form.isDirty && event.detail.visit.method === 'get' && !window.confirm('Leave without saving your DPIA answers?')) {
                event.preventDefault();
            }
        });
        return () => {
            window.removeEventListener('beforeunload', unload);
            remove();
        };
    }, [form.isDirty]);

    const setAnswer = (key: string, value: Value) => {
        const next: Answers = { ...answers, [key]: value };
        // Clear answers whose condition no longer applies, so the record never holds contradictory declarations.
        sections.forEach((section) =>
            section.fields.forEach((field) => {
                if (field.when?.[0] === key && !visible(field, next)) next[field.key] = field.type === 'multiselect' ? [] : '';
            }),
        );
        form.setData('data', next);
    };

    const save = () => form.patch(`/dpias/${dpia.id}`, { preserveScroll: true });

    const sectionMissing = (section: Section) => Object.keys(missing).filter((path) => section.fields.some((field) => path === `data.${field.key}`));
    const completedSections = sections.filter((section) => sectionMissing(section).length === 0).length;
    const risksComplete = risks.length > 0;
    const totalSteps = sections.length + 1;
    const completion = Math.round(((completedSections + (risksComplete ? 1 : 0)) / totalSteps) * 100);
    const inAssessment = !['screening', 'not_required'].includes(dpia.status);
    const lastReturn = events.find((event) => event.action === 'return');

    const transition = (action: string, extra: Record<string, string> = {}) =>
        router.post(
            `/dpias/${dpia.id}/transition`,
            { action, version: dpia.version, ...extra },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    const generalErrors = Object.entries(errors).filter(([key]) => ['version', 'status', 'risks'].includes(key));

    return (
        <div className="flex flex-col gap-6">
            <Link className="text-muted-foreground inline-flex items-center gap-2 text-sm hover:underline" href="/dpias">
                <ArrowLeft className="size-4" />
                All DPIAs
            </Link>

            <PageHeader
                title={dpia.title}
                description={`${dpia.reference} · ${dpia.tenant?.name ?? ''} · Revision ${dpia.revision} · Owner: ${dpia.owner?.name ?? 'not assigned'}`}
                icon={ScanSearch}
                eyebrow="Data Protection Impact Assessment"
            >
                <Badge className="border-white/20 bg-white/10 text-white hover:bg-white/10">{statusLabels[dpia.status] ?? dpia.status}</Badge>
                {dpia.status !== 'not_required' && dpia.residual_risk_level && <RiskBadge level={dpia.residual_risk_level} prefix="Residual" />}
                {abilities.export && dpia.status !== 'screening' && (
                    <Button
                        variant="outline"
                        className="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                        disabled={busy || exportingPdf}
                        onClick={downloadPdf}
                    >
                        {exportingPdf ? <Loader2 className="animate-spin" data-icon="inline-start" /> : <Download data-icon="inline-start" />}
                        {exportingPdf ? 'Exporting…' : 'Export PDF'}
                    </Button>
                )}
            </PageHeader>

            <Stepper status={dpia.status} />

            {generalErrors.length > 0 && (
                <Alert variant="destructive">
                    <AlertTitle>That didn't go through</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {generalErrors.map(([key, message]) => (
                                <li key={key}>{message}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            {dpia.status === 'returned' && lastReturn?.notes && (
                <Alert>
                    <AlertTriangle />
                    <AlertTitle>Returned for changes by {lastReturn.user?.name ?? 'the reviewer'}</AlertTitle>
                    <AlertDescription className="whitespace-pre-wrap">{lastReturn.notes}</AlertDescription>
                </Alert>
            )}
            {dpia.regulator_consultation && (
                <Alert className="border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                    <ShieldAlert />
                    <AlertTitle>High residual risk accepted — consider consulting the regulator</AlertTitle>
                    <AlertDescription className="whitespace-pre-wrap text-inherit">{dpia.accepted_risk_justification}</AlertDescription>
                </Alert>
            )}
            {dpia.review_overdue && (
                <Alert variant="destructive">
                    <AlertTriangle />
                    <AlertTitle>Periodic review overdue</AlertTitle>
                    <AlertDescription>
                        This DPIA was due for review on {formatDate(dpia.next_review_at)}. Reopen it to start a new revision.
                    </AlertDescription>
                </Alert>
            )}
            {form.isDirty && (
                <Alert>
                    <AlertTitle>Unsaved answers</AlertTitle>
                    <AlertDescription>Save your answers before adding risks, uploading files or sending the DPIA for review.</AlertDescription>
                </Alert>
            )}

            {!inAssessment ? (
                <ScreeningCard
                    dpia={dpia}
                    questions={screeningQuestions}
                    canEdit={abilities.manage && dpia.status === 'screening'}
                    canReopen={abilities.manage && dpia.status === 'not_required'}
                    onReopen={(notes) => transition('reopen', { notes })}
                    busy={busy}
                />
            ) : (
                <>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-muted-foreground text-sm">
                            {editable
                                ? `${completedSections} of ${sections.length} sections complete · ${risks.length} ${risks.length === 1 ? 'risk' : 'risks'} recorded`
                                : `Read-only while ${statusLabels[dpia.status]?.toLowerCase()}`}
                        </p>
                        {editable && (
                            <Button disabled={!form.isDirty || form.processing} onClick={save}>
                                <Save data-icon="inline-start" />
                                {form.processing ? 'Saving…' : 'Save answers'}
                            </Button>
                        )}
                    </div>
                    {editable && <Progress value={completion} aria-label="DPIA completion" />}

                    <Tabs
                        value={tab}
                        onValueChange={setTab}
                        orientation="vertical"
                        className="grid items-start gap-6 lg:grid-cols-[260px_minmax(0,1fr)]"
                    >
                        <TabsList className="h-auto flex-col items-stretch justify-start gap-1 lg:sticky lg:top-4" aria-label="DPIA sections">
                            <TabsTrigger value="screening" className="justify-start gap-2 text-left whitespace-normal">
                                <Check className="size-4 shrink-0" />
                                Screening
                            </TabsTrigger>
                            {sections.map((section, index) => (
                                <TabsTrigger key={section.key} value={section.key} className="justify-start gap-2 text-left whitespace-normal">
                                    {sectionMissing(section).length === 0 ? (
                                        <Check className="size-4 shrink-0" />
                                    ) : (
                                        <span className="flex size-4 shrink-0 items-center justify-center text-xs">{index + 1}</span>
                                    )}
                                    {section.title}
                                </TabsTrigger>
                            ))}
                            <TabsTrigger value="risks" className="justify-start gap-2 text-left whitespace-normal">
                                {risksComplete ? <Check className="size-4 shrink-0" /> : <ShieldAlert className="size-4 shrink-0" />}
                                Risk register
                                <Badge variant="outline" className="ml-auto">
                                    {risks.length}
                                </Badge>
                            </TabsTrigger>
                            <TabsTrigger value="review" className="justify-start gap-2 text-left whitespace-normal">
                                <CheckCircle2 className="size-4 shrink-0" />
                                Review and approval
                            </TabsTrigger>
                        </TabsList>

                        <div className="min-w-0">
                            <TabsContent value="screening" className="mt-0">
                                <ScreeningCard
                                    dpia={dpia}
                                    questions={screeningQuestions}
                                    canEdit={editable && !form.isDirty}
                                    canReopen={false}
                                    onReopen={() => undefined}
                                    busy={busy}
                                />
                            </TabsContent>

                            {sections.map((section, index) => (
                                <TabsContent key={section.key} value={section.key} className="mt-0">
                                    <Card className="shadow-none">
                                        <CardHeader>
                                            <CardTitle>
                                                {index + 1}. {section.title}
                                            </CardTitle>
                                            <CardDescription>{section.description}</CardDescription>
                                        </CardHeader>
                                        <CardContent>
                                            <FieldGroup>
                                                {section.fields
                                                    .filter((field) => visible(field, answers))
                                                    .map((field) => (
                                                        <DpiaField
                                                            key={field.key}
                                                            field={field}
                                                            value={answers[field.key]}
                                                            disabled={!editable || form.processing}
                                                            onChange={(value) => setAnswer(field.key, value)}
                                                            error={
                                                                form.errors[`data.${field.key}` as keyof typeof form.errors] ??
                                                                errors[`data.${field.key}`]
                                                            }
                                                        />
                                                    ))}
                                            </FieldGroup>
                                        </CardContent>
                                        <CardFooter className="flex-wrap justify-between gap-3">
                                            <Button variant="outline" onClick={() => setTab(index === 0 ? 'screening' : sections[index - 1].key)}>
                                                <ArrowLeft data-icon="inline-start" />
                                                Previous
                                            </Button>
                                            <p className="text-muted-foreground text-xs">* Required before review. Drafts can be incomplete.</p>
                                            <Button variant="outline" onClick={() => setTab(sections[index + 1]?.key ?? 'risks')}>
                                                Next
                                                <ArrowRight data-icon="inline-end" />
                                            </Button>
                                        </CardFooter>
                                    </Card>
                                </TabsContent>
                            ))}

                            <TabsContent value="risks" className="mt-0">
                                <RiskRegister dpia={dpia} risks={risks} canEdit={editable && !form.isDirty} />
                            </TabsContent>

                            <TabsContent value="review" className="mt-0">
                                <ReviewCard
                                    dpia={dpia}
                                    sections={sections}
                                    missing={missing}
                                    abilities={abilities}
                                    dirty={form.isDirty}
                                    busy={busy}
                                    errors={errors}
                                    onTransition={transition}
                                    onGoTo={setTab}
                                />
                            </TabsContent>
                        </div>
                    </Tabs>
                </>
            )}

            <div className="grid items-start gap-6 xl:grid-cols-3">
                <DetailsCard dpia={dpia} owners={owners} canEdit={abilities.manage && !form.isDirty} canDelete={abilities.delete} />
                <AttachmentsCard dpia={dpia} attachments={attachments} canUpload={editable && !form.isDirty} />
                <Card className="shadow-none">
                    <CardHeader>
                        <CardTitle>Activity history</CardTitle>
                        <CardDescription>Every change, decision and download.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ol className="flex max-h-96 flex-col gap-4 overflow-y-auto">
                            {events.map((event) => (
                                <li key={event.id} className="border-l-2 pl-3">
                                    <p className="text-sm font-medium capitalize">{event.action.replaceAll('_', ' ')}</p>
                                    {event.notes && <p className="text-sm break-words whitespace-pre-wrap">{event.notes}</p>}
                                    <p className="text-muted-foreground text-xs">
                                        {event.user?.name ?? 'System'} · {formatDate(event.created_at, true)}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}

function Stepper({ status }: { status: string }) {
    if (status === 'not_required') {
        return null;
    }
    const steps = ['Screening', 'Assessment and risks', 'DPO review', 'Approved'];
    const current = { screening: 0, draft: 1, returned: 1, in_review: 2, approved: 3 }[status] ?? 0;

    return (
        <ol className="grid gap-2 sm:grid-cols-4" aria-label="DPIA progress">
            {steps.map((step, index) => {
                const done = index < current || status === 'approved';
                const active = index === current && status !== 'approved';
                return (
                    <li
                        key={step}
                        aria-current={active ? 'step' : undefined}
                        className={cn(
                            'flex items-center gap-2 rounded-md border px-3 py-2 text-sm',
                            done &&
                                'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300',
                            active && 'border-[#14417A]/40 bg-[#14417A]/5 font-medium text-[#14417A] dark:text-blue-300',
                            !done && !active && 'text-muted-foreground',
                        )}
                    >
                        <span
                            className={cn(
                                'flex size-5 shrink-0 items-center justify-center rounded-full border text-xs',
                                done && 'border-transparent bg-emerald-600 text-white',
                            )}
                        >
                            {done ? <Check className="size-3" /> : index + 1}
                        </span>
                        {step}
                    </li>
                );
            })}
        </ol>
    );
}

function DpiaField({
    field,
    value,
    onChange,
    error,
    disabled,
}: {
    field: FieldDefinition;
    value: Value | undefined;
    onChange: (value: Value) => void;
    error?: string;
    disabled: boolean;
}) {
    const id = `dpia-${field.key}`;
    const label = `${field.label}${field.required ? ' *' : ''}`;

    if (field.type === 'multiselect') {
        const selected = Array.isArray(value) ? value : [];
        return (
            <FieldSet data-invalid={!!error} disabled={disabled}>
                <FieldLegend variant="label">{label}</FieldLegend>
                {field.help && <FieldDescription>{field.help}</FieldDescription>}
                <div className="grid gap-2 sm:grid-cols-2">
                    {field.options.map((option, index) => (
                        <Field orientation="horizontal" key={option}>
                            <Checkbox
                                id={`${id}-${index}`}
                                checked={selected.includes(option)}
                                disabled={disabled}
                                onCheckedChange={(checked) => onChange(checked ? [...selected, option] : selected.filter((v) => v !== option))}
                            />
                            <FieldLabel htmlFor={`${id}-${index}`} className="font-normal">
                                {option}
                            </FieldLabel>
                        </Field>
                    ))}
                </div>
                <FieldError>{error}</FieldError>
            </FieldSet>
        );
    }

    return (
        <Field data-invalid={!!error} data-disabled={disabled}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            {field.type === 'select' ? (
                <ToggleGroup
                    id={id}
                    type="single"
                    variant="outline"
                    className="flex-wrap justify-start"
                    value={String(value ?? '')}
                    disabled={disabled}
                    onValueChange={(next) => onChange(next)}
                    aria-label={field.label}
                >
                    {field.options.map((option) => (
                        <ToggleGroupItem key={option} value={option} className="px-3">
                            {option}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
            ) : field.type === 'textarea' ? (
                <Textarea
                    id={id}
                    rows={4}
                    maxLength={6000}
                    value={String(value ?? '')}
                    onChange={(e) => onChange(e.target.value)}
                    disabled={disabled}
                    aria-invalid={!!error}
                />
            ) : (
                <Input
                    id={id}
                    maxLength={500}
                    value={String(value ?? '')}
                    onChange={(e) => onChange(e.target.value)}
                    disabled={disabled}
                    aria-invalid={!!error}
                />
            )}
            {field.help && <FieldDescription>{field.help}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

function ScreeningCard({
    dpia,
    questions,
    canEdit,
    canReopen,
    onReopen,
    busy,
}: {
    dpia: Dpia;
    questions: ScreeningQuestion[];
    canEdit: boolean;
    canReopen: boolean;
    onReopen: (notes: string) => void;
    busy: boolean;
}) {
    const form = useForm({
        answers: Object.fromEntries(questions.map((q) => [q.key, dpia.screening?.[q.key] ?? ''])) as Record<string, string>,
        justification: dpia.screening_justification ?? '',
        version: dpia.version,
    });
    const [reopenNotes, setReopenNotes] = useState('');
    const answered = questions.filter((q) => form.data.answers[q.key]).length;
    const triggers = questions.filter((q) => form.data.answers[q.key] === 'yes');
    const allAnswered = answered === questions.length;

    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Screening</CardTitle>
                <CardDescription>
                    Answer each question. If any answer is "Yes", a full DPIA is required. If none apply, record why a DPIA isn't needed.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {dpia.status === 'not_required' && (
                    <Alert>
                        <CheckCircle2 />
                        <AlertTitle>DPIA not required</AlertTitle>
                        <AlertDescription className="whitespace-pre-wrap">{dpia.screening_justification}</AlertDescription>
                    </Alert>
                )}
                <ol className="divide-y rounded-md border">
                    {questions.map((question, index) => (
                        <li key={question.key} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="min-w-0">
                                <p className="text-sm font-medium">
                                    {index + 1}. {question.label}
                                </p>
                                <p className="text-muted-foreground text-xs">{question.help}</p>
                            </div>
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={form.data.answers[question.key]}
                                disabled={!canEdit || form.processing}
                                onValueChange={(value) => value && form.setData('answers', { ...form.data.answers, [question.key]: value })}
                                aria-label={question.label}
                                className="shrink-0"
                            >
                                <ToggleGroupItem value="yes" className="px-4">
                                    Yes
                                </ToggleGroupItem>
                                <ToggleGroupItem value="no" className="px-4">
                                    No
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </li>
                    ))}
                </ol>
                <FieldError>{form.errors.answers}</FieldError>

                {canEdit && allAnswered && (
                    <Alert className={triggers.length ? 'border-amber-300 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200' : ''}>
                        {triggers.length ? <ShieldAlert /> : <CheckCircle2 />}
                        <AlertTitle>{triggers.length ? 'A full DPIA is required' : 'No high-risk indicators found'}</AlertTitle>
                        <AlertDescription className="text-inherit">
                            {triggers.length
                                ? `${triggers.length} ${triggers.length === 1 ? 'indicator applies' : 'indicators apply'}. Continue to complete the assessment.`
                                : 'Explain below why a DPIA is not needed. This keeps an auditable record of the decision.'}
                        </AlertDescription>
                    </Alert>
                )}

                {canEdit && (
                    <Field data-invalid={!!form.errors.justification}>
                        <FieldLabel htmlFor="screening-justification">Screening notes{allAnswered && triggers.length === 0 ? ' *' : ''}</FieldLabel>
                        <Textarea
                            id="screening-justification"
                            rows={3}
                            maxLength={4000}
                            value={form.data.justification}
                            onChange={(e) => form.setData('justification', e.target.value)}
                        />
                        <FieldDescription>Required when no indicators apply. Optional otherwise.</FieldDescription>
                        <FieldError>{form.errors.justification}</FieldError>
                    </Field>
                )}
            </CardContent>
            {(canEdit || canReopen) && (
                <CardFooter className="flex flex-col items-stretch gap-3 sm:flex-row sm:items-end sm:justify-between">
                    {canEdit && (
                        <>
                            <p className="text-muted-foreground text-sm">
                                {answered} of {questions.length} answered
                            </p>
                            <Button
                                disabled={!allAnswered || form.processing}
                                onClick={() => form.post(`/dpias/${dpia.id}/screening`, { preserveScroll: true })}
                            >
                                {triggers.length || !allAnswered ? 'Save screening and continue' : 'Record as not required'}
                            </Button>
                        </>
                    )}
                    {canReopen && (
                        <div className="flex w-full flex-col gap-2 sm:flex-row sm:items-end">
                            <Field className="flex-1">
                                <FieldLabel htmlFor="reopen-screening">Reason for re-screening</FieldLabel>
                                <Input id="reopen-screening" value={reopenNotes} onChange={(e) => setReopenNotes(e.target.value)} maxLength={4000} />
                            </Field>
                            <Button variant="outline" disabled={busy || !reopenNotes.trim()} onClick={() => onReopen(reopenNotes)}>
                                Re-screen
                            </Button>
                        </div>
                    )}
                </CardFooter>
            )}
        </Card>
    );
}

function RiskRegister({ dpia, risks, canEdit }: { dpia: Dpia; risks: Risk[]; canEdit: boolean }) {
    const [editing, setEditing] = useState<Risk | 'new' | null>(null);
    const remove = (risk: Risk) => {
        if (window.confirm(`Remove the risk "${risk.title}"?`)) {
            router.delete(`/dpias/${dpia.id}/risks/${risk.id}`, { data: { version: dpia.version }, preserveScroll: true });
        }
    };

    return (
        <Card className="shadow-none">
            <CardHeader className="flex-row flex-wrap items-start justify-between gap-3">
                <div className="space-y-1.5">
                    <CardTitle>Risk register</CardTitle>
                    <CardDescription>
                        Rate each risk to individuals before and after mitigation. Score = likelihood × severity (1–5 each): 1–4 Low, 5–9 Medium,
                        10–16 High, 20–25 Critical.
                    </CardDescription>
                </div>
                {canEdit && (
                    <Button onClick={() => setEditing('new')}>
                        <Plus data-icon="inline-start" />
                        Add risk
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                {risks.length === 0 ? (
                    <div className="text-muted-foreground rounded-md border border-dashed p-8 text-center text-sm">
                        No risks recorded yet. Add at least one before sending the DPIA for review. Common examples: unauthorised access, excessive
                        collection, inaccurate records, unlawful cross-border transfer.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="min-w-44">Risk</TableHead>
                                    <TableHead>Inherent</TableHead>
                                    <TableHead>Mitigation</TableHead>
                                    <TableHead>Residual</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canEdit && (
                                        <TableHead>
                                            <span className="sr-only">Actions</span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {risks.map((risk) => (
                                    <TableRow key={risk.id} className="align-top">
                                        <TableCell className="whitespace-normal">
                                            <p className="font-medium">{risk.title}</p>
                                            <p className="text-muted-foreground line-clamp-3 text-xs">{risk.impact_on_individuals}</p>
                                        </TableCell>
                                        <TableCell>
                                            <RiskBadge level={risk.inherent_level} />
                                            <p className="text-muted-foreground mt-1 text-xs tabular-nums">
                                                {risk.likelihood} × {risk.severity} = {risk.inherent_score}
                                            </p>
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            <p className="line-clamp-3 text-sm">
                                                {risk.mitigation || <span className="text-muted-foreground">None recorded</span>}
                                            </p>
                                            {risk.owner && <p className="text-muted-foreground text-xs">Owner: {risk.owner}</p>}
                                        </TableCell>
                                        <TableCell>
                                            <RiskBadge level={risk.residual_level} />
                                            <p className="text-muted-foreground mt-1 text-xs tabular-nums">
                                                {risk.residual_score !== null
                                                    ? `${risk.residual_likelihood} × ${risk.residual_severity} = ${risk.residual_score}`
                                                    : 'Not re-rated'}
                                            </p>
                                        </TableCell>
                                        <TableCell className="capitalize">{risk.status}</TableCell>
                                        {canEdit && (
                                            <TableCell>
                                                <div className="flex gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => setEditing(risk)}
                                                        aria-label={`Edit ${risk.title}`}
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => remove(risk)}
                                                        aria-label={`Remove ${risk.title}`}
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContent>
            {editing && <RiskDialog dpia={dpia} risk={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </Card>
    );
}

function RatingSelect({
    id,
    label,
    labels,
    value,
    onChange,
    optional,
    error,
}: {
    id: string;
    label: string;
    labels: string[];
    value: string;
    onChange: (value: string) => void;
    optional?: boolean;
    error?: string;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Select value={value || (optional ? 'none' : '')} onValueChange={(v) => onChange(v === 'none' ? '' : v)}>
                <SelectTrigger id={id} aria-invalid={!!error}>
                    <SelectValue placeholder="Select" />
                </SelectTrigger>
                <SelectContent>
                    <SelectGroup>
                        {optional && <SelectItem value="none">Not re-rated</SelectItem>}
                        {[1, 2, 3, 4, 5].map((n) => (
                            <SelectItem key={n} value={String(n)}>
                                {n} — {labels[n]}
                            </SelectItem>
                        ))}
                    </SelectGroup>
                </SelectContent>
            </Select>
            <FieldError>{error}</FieldError>
        </Field>
    );
}

function RiskDialog({ dpia, risk, onClose }: { dpia: Dpia; risk: Risk | null; onClose: () => void }) {
    const form = useForm({
        title: risk?.title ?? '',
        impact_on_individuals: risk?.impact_on_individuals ?? '',
        likelihood: risk ? String(risk.likelihood) : '',
        severity: risk ? String(risk.severity) : '',
        mitigation: risk?.mitigation ?? '',
        owner: risk?.owner ?? '',
        residual_likelihood: risk?.residual_likelihood ? String(risk.residual_likelihood) : '',
        residual_severity: risk?.residual_severity ? String(risk.residual_severity) : '',
        status: risk?.status ?? 'open',
        version: dpia.version,
    });
    const inherent = Number(form.data.likelihood) * Number(form.data.severity);
    const residual = Number(form.data.residual_likelihood) * Number(form.data.residual_severity);
    const submit = () => {
        form.transform((data) => ({
            ...data,
            residual_likelihood: data.residual_likelihood || null,
            residual_severity: data.residual_severity || null,
        }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (risk) {
            form.patch(`/dpias/${dpia.id}/risks/${risk.id}`, options);
        } else {
            form.post(`/dpias/${dpia.id}/risks`, options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{risk ? 'Edit risk' : 'Add a risk'}</DialogTitle>
                    <DialogDescription>
                        Describe a risk to the people whose data is processed, then rate it before and after mitigation.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <FieldGroup>
                        <Field data-invalid={!!form.errors.title}>
                            <FieldLabel htmlFor="risk-title">Risk *</FieldLabel>
                            <Input
                                id="risk-title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                placeholder="e.g. Unauthorised access to payroll records"
                                maxLength={255}
                            />
                            <FieldError>{form.errors.title}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.impact_on_individuals}>
                            <FieldLabel htmlFor="risk-impact">Impact on individuals *</FieldLabel>
                            <Textarea
                                id="risk-impact"
                                rows={3}
                                value={form.data.impact_on_individuals}
                                onChange={(e) => form.setData('impact_on_individuals', e.target.value)}
                                placeholder="e.g. Identity theft or financial loss for employees"
                            />
                            <FieldError>{form.errors.impact_on_individuals}</FieldError>
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            <RatingSelect
                                id="risk-likelihood"
                                label="Likelihood *"
                                labels={likelihoodLabels}
                                value={form.data.likelihood}
                                onChange={(v) => form.setData('likelihood', v)}
                                error={form.errors.likelihood}
                            />
                            <RatingSelect
                                id="risk-severity"
                                label="Severity *"
                                labels={severityLabels}
                                value={form.data.severity}
                                onChange={(v) => form.setData('severity', v)}
                                error={form.errors.severity}
                            />
                            <div className="pb-2">
                                {inherent > 0 ? <RiskBadge level={levelForScore(inherent)} prefix={`Score ${inherent}`} /> : null}
                            </div>
                        </div>
                        <Field data-invalid={!!form.errors.mitigation}>
                            <FieldLabel htmlFor="risk-mitigation">Mitigation measures</FieldLabel>
                            <Textarea
                                id="risk-mitigation"
                                rows={3}
                                value={form.data.mitigation}
                                onChange={(e) => form.setData('mitigation', e.target.value)}
                                placeholder="e.g. Enforce role-based access, MFA and quarterly access reviews"
                            />
                            <FieldError>{form.errors.mitigation}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.owner}>
                            <FieldLabel htmlFor="risk-owner">Action owner</FieldLabel>
                            <Input id="risk-owner" value={form.data.owner} onChange={(e) => form.setData('owner', e.target.value)} maxLength={255} />
                            <FieldError>{form.errors.owner}</FieldError>
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            <RatingSelect
                                id="risk-residual-likelihood"
                                label="Residual likelihood"
                                labels={likelihoodLabels}
                                value={form.data.residual_likelihood}
                                onChange={(v) => form.setData('residual_likelihood', v)}
                                optional
                                error={form.errors.residual_likelihood}
                            />
                            <RatingSelect
                                id="risk-residual-severity"
                                label="Residual severity"
                                labels={severityLabels}
                                value={form.data.residual_severity}
                                onChange={(v) => form.setData('residual_severity', v)}
                                optional
                                error={form.errors.residual_severity}
                            />
                            <div className="pb-2">
                                {residual > 0 ? <RiskBadge level={levelForScore(residual)} prefix={`Score ${residual}`} /> : null}
                            </div>
                        </div>
                        <Field>
                            <FieldLabel htmlFor="risk-status">Status</FieldLabel>
                            <Select value={form.data.status} onValueChange={(v) => form.setData('status', v as Risk['status'])}>
                                <SelectTrigger id="risk-status">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="open">Open — mitigation in progress</SelectItem>
                                        <SelectItem value="mitigated">Mitigated</SelectItem>
                                        <SelectItem value="accepted">Accepted</SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </Field>
                        {form.errors.version && <FieldError>{form.errors.version}</FieldError>}
                    </FieldGroup>
                    <DialogFooter className="mt-6">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {risk ? 'Save risk' : 'Add risk'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ReviewCard({
    dpia,
    sections,
    missing,
    abilities,
    dirty,
    busy,
    errors,
    onTransition,
    onGoTo,
}: {
    dpia: Dpia;
    sections: Section[];
    missing: Record<string, string[]>;
    abilities: Props['abilities'];
    dirty: boolean;
    busy: boolean;
    errors: Record<string, string>;
    onTransition: (action: string, extra?: Record<string, string>) => void;
    onGoTo: (tab: string) => void;
}) {
    const [notes, setNotes] = useState('');
    const [acceptance, setAcceptance] = useState('');
    const editable = abilities.manage && editableStatuses.includes(dpia.status);
    const needsAcceptance = dpia.residual_risk_level === 'high' || dpia.residual_risk_level === 'critical';
    const missingBySection = sections
        .map((section) => ({
            section,
            count: Object.keys(missing).filter((path) => section.fields.some((field) => path === `data.${field.key}`)).length,
        }))
        .filter((item) => item.count > 0);
    const missingCount = Object.keys(missing).length;
    const canReview = abilities.review && dpia.status === 'in_review';
    const canReopen = abilities.manage && ['in_review', 'approved'].includes(dpia.status);

    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Review and approval</CardTitle>
                <CardDescription>The DPO reviews the completed DPIA. Approval sets the next periodic review for 12 months later.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-5">
                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-muted-foreground">Highest inherent risk</dt>
                        <dd className="mt-1">
                            <RiskBadge level={dpia.inherent_risk_level} />
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Highest residual risk</dt>
                        <dd className="mt-1">
                            <RiskBadge level={dpia.residual_risk_level} />
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Reviewed by</dt>
                        <dd>
                            {dpia.reviewer?.name ?? '—'}
                            {dpia.reviewed_at ? ` · ${formatDate(dpia.reviewed_at, true)}` : ''}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Next review due</dt>
                        <dd className={dpia.review_overdue ? 'font-medium text-red-600' : ''}>{formatDate(dpia.next_review_at)}</dd>
                    </div>
                </dl>

                {editable && missingCount > 0 && (
                    <Alert>
                        <AlertTitle>{missingCount} items to complete before review</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc pl-4">
                                {missingBySection.map(({ section, count }) => (
                                    <li key={section.key}>
                                        <button type="button" className="underline" onClick={() => onGoTo(section.key)}>
                                            {section.title}: {count} {count === 1 ? 'answer' : 'answers'}
                                        </button>
                                    </li>
                                ))}
                                {missing.risks && (
                                    <li>
                                        <button type="button" className="underline" onClick={() => onGoTo('risks')}>
                                            Risk register: add at least one risk
                                        </button>
                                    </li>
                                )}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}
                {editable && missingCount === 0 && (
                    <Alert>
                        <CheckCircle2 />
                        <AlertTitle>Ready for review</AlertTitle>
                        <AlertDescription>All required answers are saved and the risk register has at least one risk.</AlertDescription>
                    </Alert>
                )}
                {editable && (
                    <Button className="self-start" disabled={dirty || busy || missingCount > 0} onClick={() => onTransition('send_review')}>
                        Send to DPO for review
                    </Button>
                )}

                {canReview && needsAcceptance && (
                    <Field data-invalid={!!errors.accepted_risk_justification}>
                        <FieldLabel htmlFor="accept-risk">Residual risk acceptance *</FieldLabel>
                        <Textarea id="accept-risk" rows={3} value={acceptance} onChange={(e) => setAcceptance(e.target.value)} maxLength={4000} />
                        <FieldDescription>
                            The residual risk is still {dpia.residual_risk_level}. Explain why it is acceptable. Approving flags the DPIA for possible
                            regulator consultation.
                        </FieldDescription>
                        <FieldError>{errors.accepted_risk_justification}</FieldError>
                    </Field>
                )}
                {(canReview || canReopen) && (
                    <Field data-invalid={!!errors.notes}>
                        <FieldLabel htmlFor="review-notes">{canReview ? 'Review notes' : 'Reason for reopening'}</FieldLabel>
                        <Textarea id="review-notes" rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={4000} />
                        <FieldDescription>
                            {canReview ? 'Required when returning the DPIA for changes.' : 'Reopening creates a new revision for editing.'}
                        </FieldDescription>
                        <FieldError>{errors.notes}</FieldError>
                    </Field>
                )}
                <div className="flex flex-wrap gap-2">
                    {canReview && (
                        <>
                            <Button
                                disabled={busy || (needsAcceptance && !acceptance.trim())}
                                onClick={() => onTransition('approve', needsAcceptance ? { accepted_risk_justification: acceptance } : {})}
                            >
                                <CheckCircle2 data-icon="inline-start" />
                                Approve DPIA
                            </Button>
                            <Button variant="outline" disabled={busy || !notes.trim()} onClick={() => onTransition('return', { notes })}>
                                Return for changes
                            </Button>
                        </>
                    )}
                    {canReopen && (
                        <Button variant="outline" disabled={busy || !notes.trim()} onClick={() => onTransition('reopen', { notes })}>
                            Reopen as new revision
                        </Button>
                    )}
                </div>
                {dpia.status === 'in_review' && !abilities.review && (
                    <p className="text-muted-foreground text-sm">Waiting for the DPO to review this DPIA.</p>
                )}
            </CardContent>
        </Card>
    );
}

function DetailsCard({
    dpia,
    owners,
    canEdit,
    canDelete,
}: {
    dpia: Dpia;
    owners: { id: number; name: string }[];
    canEdit: boolean;
    canDelete: boolean;
}) {
    const form = useForm({ title: dpia.title, owner_id: dpia.owner_id ? String(dpia.owner_id) : '', version: dpia.version });

    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Details</CardTitle>
                <CardDescription>
                    {dpia.reference} · Template {dpia.template_version}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => ({ ...data, owner_id: data.owner_id ? Number(data.owner_id) : null }));
                        form.patch(`/dpias/${dpia.id}`, { preserveScroll: true });
                    }}
                >
                    <FieldGroup>
                        <Field data-invalid={!!form.errors.title}>
                            <FieldLabel htmlFor="dpia-title">Title</FieldLabel>
                            <Input
                                id="dpia-title"
                                value={form.data.title}
                                disabled={!canEdit}
                                onChange={(e) => form.setData('title', e.target.value)}
                                maxLength={255}
                            />
                            <FieldError>{form.errors.title}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.owner_id}>
                            <FieldLabel htmlFor="dpia-owner">DPIA owner</FieldLabel>
                            <Select
                                value={form.data.owner_id || 'none'}
                                disabled={!canEdit}
                                onValueChange={(v) => form.setData('owner_id', v === 'none' ? '' : v)}
                            >
                                <SelectTrigger id="dpia-owner">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="none">Not assigned</SelectItem>
                                        {owners.map((owner) => (
                                            <SelectItem key={owner.id} value={String(owner.id)}>
                                                {owner.name}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                            <FieldError>{form.errors.owner_id}</FieldError>
                        </Field>
                        {canEdit && (
                            <Button type="submit" variant="outline" className="self-start" disabled={!form.isDirty || form.processing}>
                                Save details
                            </Button>
                        )}
                    </FieldGroup>
                </form>
            </CardContent>
            {canDelete && (
                <CardFooter>
                    <Button
                        variant="ghost"
                        className="text-destructive"
                        onClick={() =>
                            window.confirm('Delete this DPIA? It will be removed from the register.') && router.delete(`/dpias/${dpia.id}`)
                        }
                    >
                        <Trash2 data-icon="inline-start" />
                        Delete DPIA
                    </Button>
                </CardFooter>
            )}
        </Card>
    );
}

function AttachmentsCard({ dpia, attachments, canUpload }: { dpia: Dpia; attachments: Attachment[]; canUpload: boolean }) {
    const form = useForm({ version: dpia.version, file: null as File | null });

    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Supporting files</CardTitle>
                <CardDescription>Data flow maps, vendor contracts, consent wording or other evidence.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {attachments.length ? (
                    <ul className="flex flex-col gap-2">
                        {attachments.map((file) => (
                            <li key={file.id} className="flex items-start gap-2">
                                <FileText className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                <div className="min-w-0">
                                    <a
                                        className="text-sm break-all underline-offset-4 hover:underline"
                                        href={`/dpias/${dpia.id}/attachments/${file.id}`}
                                    >
                                        {file.original_name}
                                    </a>
                                    <p className="text-muted-foreground text-xs">
                                        Revision {file.revision} · {file.uploader?.name ?? 'Former user'} · {formatDate(file.created_at)}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-muted-foreground text-sm">No files attached.</p>
                )}
                {canUpload && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/dpias/${dpia.id}/attachments`, { preserveScroll: true, forceFormData: true });
                        }}
                    >
                        <FieldGroup>
                            <Field data-invalid={!!form.errors.file}>
                                <FieldLabel htmlFor="dpia-file">Add a file</FieldLabel>
                                <Input
                                    id="dpia-file"
                                    type="file"
                                    accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx,.csv"
                                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                                />
                                <FieldDescription>PDF, image, Word, Excel or CSV, up to 10 MB.</FieldDescription>
                                <FieldError>{form.errors.file}</FieldError>
                            </Field>
                            <Button type="submit" variant="outline" className="self-start" disabled={form.processing || !form.data.file}>
                                <Paperclip data-icon="inline-start" />
                                {form.processing ? 'Uploading…' : 'Upload'}
                            </Button>
                        </FieldGroup>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}
