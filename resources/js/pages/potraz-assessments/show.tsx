import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ClipboardCheck, Download, LockOpen, Save, Trash2 } from 'lucide-react';
import { useEffect, useMemo } from 'react';
import {
    type AnswerKey,
    type Answers,
    type Findings,
    type LegendBand,
    type Section,
    barTone,
    formatPercent,
    legendFor,
    scoreAssessment,
    scoreTone,
    suggestPriority,
} from './types';

interface Assessment {
    id: number;
    reference: string;
    controller_name: string;
    sector: string | null;
    assessment_date: string | null;
    assessment_type: string | null;
    method: string | null;
    assessors: string | null;
    answers: Answers;
    findings: Findings;
    signatory_name: string | null;
    signed_on: string | null;
    status: 'draft' | 'completed';
    overall_score: number | null;
    version: number;
    completed_at: string | null;
    completer: { name: string } | null;
    tenant: { id: number; name: string } | null;
}

interface Props {
    assessment: Assessment;
    sections: Section[];
    answerOptions: Record<AnswerKey, { label: string; points: number | null }>;
    legend: LegendBand[];
    types: Record<string, string>;
    methods: Record<string, string>;
    statuses: Record<string, string>;
    priorities: Record<string, string>;
    missing: Record<string, string[]>;
    abilities: { update: boolean; delete: boolean };
}

export default function PotrazAssessmentShow(props: Props) {
    return (
        <PlatformLayout>
            <Head title={`${props.assessment.reference} · POTRAZ assessment`} />
            <Editor key={props.assessment.version} {...props} />
        </PlatformLayout>
    );
}

function Editor({ assessment, sections, answerOptions, legend, types, methods, statuses, priorities, missing, abilities }: Props) {
    const errors = usePage<SharedData>().props.errors as Record<string, string>;
    const editable = abilities.update && assessment.status === 'draft';
    const form = useForm({
        controller_name: assessment.controller_name,
        sector: assessment.sector ?? '',
        assessment_date: assessment.assessment_date ?? '',
        assessment_type: assessment.assessment_type ?? '',
        method: assessment.method ?? '',
        assessors: assessment.assessors ?? '',
        signatory_name: assessment.signatory_name ?? '',
        signed_on: assessment.signed_on ?? '',
        answers: assessment.answers,
        findings: assessment.findings,
        version: assessment.version,
    });
    const score = useMemo(() => scoreAssessment(sections, form.data.answers), [sections, form.data.answers]);
    const disabled = !editable || form.processing;

    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => {
            if (form.isDirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', unload);
        const remove = router.on('before', (event) => {
            if (form.isDirty && event.detail.visit.method === 'get' && !event.detail.visit.url.pathname.endsWith('/pdf')) {
                if (!window.confirm('Leave without saving your assessment?')) event.preventDefault();
            }
        });
        return () => {
            window.removeEventListener('beforeunload', unload);
            remove();
        };
    }, [form.isDirty]);

    // Functional updates so quick successive changes never overwrite each other.
    const setAnswer = (key: string, patch: Partial<Answers[string]>) =>
        form.setData((data) => ({ ...data, answers: { ...data.answers, [key]: { ...data.answers[key], ...patch } } }));
    const setFinding = (key: string, patch: Partial<Findings[string]>) =>
        form.setData((data) => ({ ...data, findings: { ...data.findings, [key]: { ...data.findings[key], ...patch } } }));

    const save = () => form.put(`/potraz-assessments/${assessment.id}`, { preserveScroll: true });
    const transition = (action: 'complete' | 'reopen') =>
        router.post(`/potraz-assessments/${assessment.id}/${action}`, { version: assessment.version }, { preserveScroll: true });

    const missingList = Object.values(missing).flat();
    const transitionErrors = Object.entries(errors).filter(([key]) => !key.startsWith('answers.') && !key.startsWith('findings.'));

    return (
        <div className="flex flex-col gap-6">
            <Link className="text-muted-foreground inline-flex items-center gap-2 text-sm hover:underline" href="/potraz-assessments">
                <ArrowLeft className="size-4" />
                All POTRAZ assessments
            </Link>

            <PageHeader
                title={assessment.controller_name}
                description={`${assessment.reference} · Data Protection Compliance Assessment Checklist (POTRAZ Annexure A)`}
                icon={ClipboardCheck}
                eyebrow="POTRAZ assessment"
            >
                <Badge className="border-white/20 bg-white/10 text-white hover:bg-white/10">
                    {assessment.status === 'completed' ? 'Completed' : 'Draft'}
                </Badge>
                {form.isDirty ? (
                    <Button variant="outline" disabled className="border-white/30 bg-white/10 text-white">
                        <Download data-icon="inline-start" />
                        Save to download
                    </Button>
                ) : (
                    <Button asChild variant="outline" className="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white">
                        <a href={`/potraz-assessments/${assessment.id}/pdf`}>
                            <Download data-icon="inline-start" />
                            Download PDF
                        </a>
                    </Button>
                )}
            </PageHeader>

            {transitionErrors.length > 0 && (
                <Alert variant="destructive">
                    <AlertTitle>Not quite ready</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {transitionErrors.map(([key, message]) => (
                                <li key={key}>{message}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            {assessment.status === 'completed' && (
                <Alert>
                    <CheckCircle2 />
                    <AlertTitle>Completed{assessment.completer ? ` by ${assessment.completer.name}` : ''}</AlertTitle>
                    <AlertDescription>This assessment is locked. Download the PDF for signature, or reopen it to make changes.</AlertDescription>
                </Alert>
            )}

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="flex min-w-0 flex-col gap-6">
                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle>Assessment details</CardTitle>
                            <CardDescription>These appear at the top of the checklist.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <FieldGroup className="grid gap-4 md:grid-cols-2">
                                <TextField
                                    label="Name of Data Controller"
                                    id="controller"
                                    value={form.data.controller_name}
                                    error={form.errors.controller_name}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('controller_name', v)}
                                />
                                <TextField
                                    label="Sector"
                                    id="sector"
                                    value={form.data.sector}
                                    error={form.errors.sector}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('sector', v)}
                                />
                                <TextField
                                    label="Date of Assessment"
                                    id="date"
                                    type="date"
                                    value={form.data.assessment_date}
                                    error={form.errors.assessment_date}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('assessment_date', v)}
                                />
                                <TextField
                                    label="Assessor(s)"
                                    id="assessors"
                                    value={form.data.assessors}
                                    error={form.errors.assessors}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('assessors', v)}
                                />
                                <ChoiceField
                                    label="Type of Assessment"
                                    options={types}
                                    value={form.data.assessment_type}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('assessment_type', v)}
                                />
                                <ChoiceField
                                    label="Method"
                                    options={methods}
                                    value={form.data.method}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('method', v)}
                                />
                            </FieldGroup>
                        </CardContent>
                    </Card>

                    {sections.map((section, sectionIndex) => {
                        const sectionScore = score.sections[section.key];
                        return (
                            <Card key={section.key} className="shadow-none" id={`section-${section.key}`}>
                                <CardHeader className="flex-row flex-wrap items-start justify-between gap-3">
                                    <div className="space-y-1">
                                        <CardTitle className="text-[#243e91] dark:text-blue-300">
                                            {section.letter ? `${section.letter} ` : ''}
                                            {section.title}
                                        </CardTitle>
                                        <CardDescription>
                                            {sectionScore.answered} of {sectionScore.total} answered · {sectionScore.scored} of {sectionScore.max}{' '}
                                            points
                                        </CardDescription>
                                    </div>
                                    <span className={cn('text-lg font-semibold tabular-nums', scoreTone(sectionScore.percent))}>
                                        {formatPercent(sectionScore.percent)}
                                    </span>
                                </CardHeader>
                                <CardContent className="flex flex-col divide-y">
                                    {section.items.map((item, itemIndex) => {
                                        const entry = form.data.answers[item.key] ?? { answer: null, remarks: '' };
                                        const number = `${sectionIndex + 1}.${itemIndex + 1}`;
                                        return (
                                            <div key={item.key} className="grid gap-3 py-4 first:pt-0 last:pb-0 lg:grid-cols-[minmax(0,1fr)_auto]">
                                                <div className="min-w-0 space-y-2">
                                                    <p className="text-sm font-medium">
                                                        <span className="text-muted-foreground mr-2 tabular-nums">{number}</span>
                                                        {item.question}
                                                    </p>
                                                    <Textarea
                                                        rows={2}
                                                        maxLength={2000}
                                                        value={entry.remarks}
                                                        disabled={disabled}
                                                        placeholder="Evidence / remarks"
                                                        aria-label={`Evidence or remarks for ${number}`}
                                                        onChange={(e) => setAnswer(item.key, { remarks: e.target.value })}
                                                    />
                                                </div>
                                                <ToggleGroup
                                                    type="single"
                                                    variant="outline"
                                                    className="self-start"
                                                    value={entry.answer ?? ''}
                                                    disabled={disabled}
                                                    onValueChange={(v) => setAnswer(item.key, { answer: (v || null) as AnswerKey | null })}
                                                    aria-label={`Answer for ${number}`}
                                                >
                                                    {(Object.keys(answerOptions) as AnswerKey[]).map((key) => (
                                                        <ToggleGroupItem key={key} value={key} className="px-3">
                                                            {answerOptions[key].label}
                                                        </ToggleGroupItem>
                                                    ))}
                                                </ToggleGroup>
                                            </div>
                                        );
                                    })}
                                </CardContent>
                            </Card>
                        );
                    })}

                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle className="text-[#243e91] dark:text-blue-300">H. Findings Summary</CardTitle>
                            <CardDescription>
                                Status and priority default from each section's score. Override them where your judgement differs.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col divide-y">
                            {sections.map((section) => {
                                const suggested = score.sections[section.key].suggestedStatus;
                                const finding = form.data.findings[section.key] ?? { status: null, priority: null };
                                const effectiveStatus = finding.status ?? suggested;
                                return (
                                    <div
                                        key={section.key}
                                        className="grid gap-3 py-3 first:pt-0 last:pb-0 md:grid-cols-[minmax(0,1fr)_11rem_9rem] md:items-center"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">{section.title}</p>
                                            <p className={cn('text-xs tabular-nums', scoreTone(score.sections[section.key].percent))}>
                                                {formatPercent(score.sections[section.key].percent)}
                                            </p>
                                        </div>
                                        <AutoSelect
                                            label="Status"
                                            options={statuses}
                                            value={finding.status}
                                            suggested={suggested}
                                            disabled={disabled}
                                            onChange={(v) => setFinding(section.key, { status: v })}
                                        />
                                        <AutoSelect
                                            label="Priority"
                                            options={priorities}
                                            value={finding.priority}
                                            suggested={suggestPriority(effectiveStatus)}
                                            disabled={disabled}
                                            onChange={(v) => setFinding(section.key, { priority: v })}
                                        />
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>

                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle>Sign-off</CardTitle>
                            <CardDescription>
                                Printed as "Assessor(s) Name &amp; Signature" and "Date". Sign the downloaded PDF by hand.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <FieldGroup className="grid gap-4 md:grid-cols-2">
                                <TextField
                                    label="Assessor name"
                                    id="signatory"
                                    value={form.data.signatory_name}
                                    error={form.errors.signatory_name}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('signatory_name', v)}
                                />
                                <TextField
                                    label="Date"
                                    id="signed-on"
                                    type="date"
                                    value={form.data.signed_on}
                                    error={form.errors.signed_on}
                                    disabled={disabled}
                                    onChange={(v) => form.setData('signed_on', v)}
                                />
                            </FieldGroup>
                        </CardContent>
                    </Card>
                </div>

                <aside className="flex flex-col gap-4 xl:sticky xl:top-4">
                    <Card className="shadow-none">
                        <CardHeader className="gap-1">
                            <CardDescription>Overall compliance</CardDescription>
                            <CardTitle className={cn('text-4xl tabular-nums', scoreTone(score.percent))}>{formatPercent(score.percent)}</CardTitle>
                            <p className="text-sm">{legendFor(score.percent, legend) ?? 'Answer requirements to see a score'}</p>
                            <p className="text-muted-foreground text-xs">
                                {score.scored} of {score.max} points · {score.answered} of {score.total} answered
                            </p>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3">
                            {sections.map((section) => {
                                const s = score.sections[section.key];
                                return (
                                    <a key={section.key} href={`#section-${section.key}`} className="group block">
                                        <div className="flex items-center justify-between gap-2 text-xs">
                                            <span className="truncate group-hover:underline">{section.title}</span>
                                            <span className="text-muted-foreground tabular-nums">
                                                {s.scored}/{s.max}
                                            </span>
                                        </div>
                                        <div className="bg-muted mt-1 h-1.5 overflow-hidden rounded-full">
                                            <div className={cn('h-full rounded-full', barTone(s.percent))} style={{ width: `${s.percent ?? 0}%` }} />
                                        </div>
                                    </a>
                                );
                            })}
                        </CardContent>
                    </Card>

                    <Card className="shadow-none">
                        <CardContent className="flex flex-col gap-3 pt-6">
                            {editable && (
                                <Button disabled={!form.isDirty || form.processing} onClick={save}>
                                    <Save data-icon="inline-start" />
                                    {form.processing ? 'Saving…' : 'Save'}
                                </Button>
                            )}
                            {editable && (
                                <Button variant="outline" disabled={form.isDirty || form.processing} onClick={() => transition('complete')}>
                                    <CheckCircle2 data-icon="inline-start" />
                                    Mark as completed
                                </Button>
                            )}
                            {abilities.update && assessment.status === 'completed' && (
                                <Button variant="outline" onClick={() => transition('reopen')}>
                                    <LockOpen data-icon="inline-start" />
                                    Reopen for editing
                                </Button>
                            )}
                            {editable && !form.isDirty && missingList.length > 0 && (
                                <p className="text-muted-foreground text-xs">Before completing: {missingList.join(' ')}</p>
                            )}
                            {form.isDirty && <p className="text-muted-foreground text-xs">You have unsaved changes.</p>}
                            {abilities.delete && (
                                <Button
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() =>
                                        window.confirm('Delete this draft assessment?') && router.delete(`/potraz-assessments/${assessment.id}`)
                                    }
                                >
                                    <Trash2 data-icon="inline-start" />
                                    Delete draft
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </div>
    );
}

function TextField({
    label,
    id,
    value,
    onChange,
    error,
    disabled,
    type = 'text',
}: {
    label: string;
    id: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled: boolean;
    type?: string;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={`potraz-${id}`}>{label}</FieldLabel>
            <Input id={`potraz-${id}`} type={type} value={value} maxLength={255} disabled={disabled} onChange={(e) => onChange(e.target.value)} />
            <FieldError>{error}</FieldError>
        </Field>
    );
}

function ChoiceField({
    label,
    options,
    value,
    onChange,
    disabled,
}: {
    label: string;
    options: Record<string, string>;
    value: string;
    onChange: (value: string) => void;
    disabled: boolean;
}) {
    return (
        <Field>
            <FieldLabel>{label}</FieldLabel>
            <ToggleGroup
                type="single"
                variant="outline"
                className="justify-start"
                value={value}
                disabled={disabled}
                onValueChange={(v) => onChange(v)}
                aria-label={label}
            >
                {Object.entries(options).map(([key, optionLabel]) => (
                    <ToggleGroupItem key={key} value={key} className="px-3">
                        {optionLabel}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
        </Field>
    );
}

function AutoSelect({
    label,
    options,
    value,
    suggested,
    onChange,
    disabled,
}: {
    label: string;
    options: Record<string, string>;
    value: string | null;
    suggested: string | null;
    onChange: (value: string | null) => void;
    disabled: boolean;
}) {
    return (
        <Select value={value ?? 'auto'} disabled={disabled} onValueChange={(v) => onChange(v === 'auto' ? null : v)}>
            <SelectTrigger aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectGroup>
                    <SelectItem value="auto">Auto{suggested ? `: ${options[suggested]}` : ''}</SelectItem>
                    {Object.entries(options).map(([key, optionLabel]) => (
                        <SelectItem key={key} value={key}>
                            {optionLabel}
                        </SelectItem>
                    ))}
                </SelectGroup>
            </SelectContent>
        </Select>
    );
}
