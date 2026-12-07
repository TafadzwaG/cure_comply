import { PageHeader } from '@/components/page-header';
import {
    ActivityCard,
    type Attachment,
    AttachmentsCard,
    CheckboxList,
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { FieldGroup, FieldLegend, FieldSet } from '@/components/ui/field';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArrowLeft, CalendarCheck, CalendarClock, ListChecks, RotateCcw, Trash2, Waypoints } from 'lucide-react';
import { activityStatusLabels } from './types';

interface Activity {
    id: number;
    reference: string;
    name: string;
    status: string;
    owner_id: number | null;
    department_id: number | null;
    dpia_id: number | null;
    purpose: string | null;
    lawful_bases: string[] | null;
    lawful_basis_notes: string | null;
    subject_categories: string[] | null;
    data_categories: string[] | null;
    special_categories: string[] | null;
    sources: string | null;
    systems: string | null;
    recipients: string | null;
    processors: string | null;
    cross_border_transfer: boolean;
    transfer_countries: string | null;
    transfer_safeguards: string | null;
    retention_period: string | null;
    disposal_method: string | null;
    security_measures: string | null;
    version: number;
    tenant: Person | null;
    owner: Person | null;
    dpia: { id: number; reference: string; title: string; status: string } | null;
    last_reviewed_at: string | null;
    next_review_at: string | null;
    review_overdue: boolean;
    editable: boolean;
}

interface Props {
    activity: Activity;
    missing: Record<string, string>;
    options: { lawful_bases: Record<string, string>; subject_categories: string[]; data_categories: string[]; special_categories: string[] };
    departments: Person[];
    dpias: { id: number; reference: string; title: string }[];
    attachments: Attachment[];
    events: RegisterEvent[];
    owners: Person[];
    abilities: { manage: boolean; delete: boolean };
}

export default function ProcessingShow({ activity: a, missing, options, departments, dpias, attachments, events, owners, abilities }: Props) {
    const { errors: pageErrors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const canEdit = abilities.manage && a.editable;
    const url = `/processing-activities/${a.id}`;
    const form = useForm({
        name: a.name,
        owner_id: a.owner_id ? String(a.owner_id) : '',
        department_id: a.department_id ? String(a.department_id) : '',
        dpia_id: a.dpia_id ? String(a.dpia_id) : '',
        purpose: a.purpose ?? '',
        lawful_bases: a.lawful_bases ?? [],
        lawful_basis_notes: a.lawful_basis_notes ?? '',
        subject_categories: a.subject_categories ?? [],
        data_categories: a.data_categories ?? [],
        special_categories: a.special_categories ?? [],
        sources: a.sources ?? '',
        systems: a.systems ?? '',
        recipients: a.recipients ?? '',
        processors: a.processors ?? '',
        cross_border_transfer: a.cross_border_transfer,
        transfer_countries: a.transfer_countries ?? '',
        transfer_safeguards: a.transfer_safeguards ?? '',
        retention_period: a.retention_period ?? '',
        disposal_method: a.disposal_method ?? '',
        security_measures: a.security_measures ?? '',
    });
    // Field errors come back either from saving (form) or from "Add to ROPA" (page props).
    const e = { ...pageErrors, ...form.errors } as Record<string, string | undefined>;
    const save = () => {
        form.transform((d) => ({
            ...d,
            version: a.version,
            owner_id: d.owner_id ? Number(d.owner_id) : null,
            department_id: d.department_id ? Number(d.department_id) : null,
            dpia_id: d.dpia_id ? Number(d.dpia_id) : null,
            lawful_bases: d.lawful_bases,
        }));
        form.patch(url, { preserveScroll: true });
    };
    const missingList = Object.values(missing);
    const toOptions = (list: Person[]) => Object.fromEntries(list.map((item) => [String(item.id), item.name]));

    return (
        <PlatformLayout>
            <Head title={`${a.reference} · ${a.name}`} />
            <div className="flex flex-col gap-6">
                <Link href="/processing-activities" className="text-muted-foreground inline-flex w-fit items-center gap-1 text-sm hover:underline">
                    <ArrowLeft className="size-4" /> Processing register
                </Link>
                <PageHeader
                    title={a.name}
                    description={`${a.reference}${a.tenant ? ` · ${a.tenant.name}` : ''}`}
                    icon={Waypoints}
                    eyebrow="Processing activity"
                >
                    <Badge className="border-white/30 bg-white/15 text-white">{activityStatusLabels[a.status]}</Badge>
                </PageHeader>

                {a.status === 'draft' && missingList.length > 0 && (
                    <Alert>
                        <ListChecks />
                        <AlertTitle>To add this activity to the ROPA</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc pl-4">
                                {missingList.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}
                {a.review_overdue && (
                    <Alert variant="destructive">
                        <CalendarClock />
                        <AlertTitle>Review overdue since {formatDate(a.next_review_at)}</AlertTitle>
                        <AlertDescription>Check every section is still accurate, save any changes, then record the review.</AlertDescription>
                    </Alert>
                )}
                {(pageErrors?.status || pageErrors?.version) && (
                    <Alert variant="destructive">
                        <AlertTitle>That action could not be completed</AlertTitle>
                        <AlertDescription>{pageErrors.status ?? pageErrors.version}</AlertDescription>
                    </Alert>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-3">
                    <Card className="shadow-none xl:col-span-2">
                        <CardHeader>
                            <CardTitle>Activity details</CardTitle>
                            <CardDescription>
                                {canEdit
                                    ? 'Answer each section in plain language. Auditors read this.'
                                    : 'This activity is retired. Move it back to draft to edit it.'}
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
                                        <FieldLegend>Purpose and lawful basis</FieldLegend>
                                        <FieldGroup>
                                            <TextField
                                                id="pa-name"
                                                label="Activity name"
                                                value={form.data.name}
                                                onChange={(v) => form.setData('name', v)}
                                                error={e.name}
                                                disabled={!canEdit}
                                            />
                                            <TextAreaField
                                                id="pa-purpose"
                                                label="Purpose"
                                                rows={3}
                                                value={form.data.purpose}
                                                onChange={(v) => form.setData('purpose', v)}
                                                error={e.purpose}
                                                disabled={!canEdit}
                                                description="Why the organisation needs this data."
                                            />
                                            <CheckboxList
                                                id="pa-basis"
                                                label="Lawful bases"
                                                description="Tick every basis the activity relies on."
                                                options={options.lawful_bases}
                                                value={form.data.lawful_bases}
                                                onChange={(v) => form.setData('lawful_bases', v)}
                                                error={e.lawful_bases}
                                                disabled={!canEdit}
                                            />
                                            <TextAreaField
                                                id="pa-basis-notes"
                                                label="Notes on the lawful basis (optional)"
                                                rows={2}
                                                value={form.data.lawful_basis_notes}
                                                onChange={(v) => form.setData('lawful_basis_notes', v)}
                                                error={e.lawful_basis_notes}
                                                disabled={!canEdit}
                                                description="For example the law that requires it, or where consent is collected."
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Whose data and what data</FieldLegend>
                                        <FieldGroup>
                                            <CheckboxList
                                                id="pa-subjects"
                                                label="Data subjects"
                                                options={options.subject_categories}
                                                value={form.data.subject_categories}
                                                onChange={(v) => form.setData('subject_categories', v)}
                                                error={e.subject_categories}
                                                disabled={!canEdit}
                                            />
                                            <CheckboxList
                                                id="pa-data"
                                                label="Personal data"
                                                options={options.data_categories}
                                                value={form.data.data_categories}
                                                onChange={(v) => form.setData('data_categories', v)}
                                                error={e.data_categories}
                                                disabled={!canEdit}
                                            />
                                            <CheckboxList
                                                id="pa-special"
                                                label="Sensitive data (if any)"
                                                options={options.special_categories}
                                                value={form.data.special_categories}
                                                onChange={(v) => form.setData('special_categories', v)}
                                                error={e.special_categories}
                                                disabled={!canEdit}
                                                description="Processing sensitive data usually calls for a DPIA."
                                            />
                                            <TextAreaField
                                                id="pa-sources"
                                                label="Where the data comes from (optional)"
                                                rows={2}
                                                value={form.data.sources}
                                                onChange={(v) => form.setData('sources', v)}
                                                error={e.sources}
                                                disabled={!canEdit}
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Systems and sharing</FieldLegend>
                                        <FieldGroup>
                                            <TextAreaField
                                                id="pa-systems"
                                                label="Systems and storage"
                                                rows={2}
                                                value={form.data.systems}
                                                onChange={(v) => form.setData('systems', v)}
                                                error={e.systems}
                                                disabled={!canEdit}
                                                description="Where it is kept, e.g. Sage payroll, shared drive, paper files in HR."
                                            />
                                            <TextAreaField
                                                id="pa-recipients"
                                                label="Who it is shared with"
                                                rows={2}
                                                value={form.data.recipients}
                                                onChange={(v) => form.setData('recipients', v)}
                                                error={e.recipients}
                                                disabled={!canEdit}
                                                description="Internal teams and outside organisations, e.g. ZIMRA, NSSA, medical aid."
                                            />
                                            <TextAreaField
                                                id="pa-processors"
                                                label="Processors and vendors"
                                                rows={2}
                                                value={form.data.processors}
                                                onChange={(v) => form.setData('processors', v)}
                                                error={e.processors}
                                                disabled={!canEdit}
                                                description="Companies that handle the data for you, and whether a data processing agreement is in place."
                                            />
                                            <label htmlFor="pa-transfer" className="flex items-start gap-2 text-sm">
                                                <Checkbox
                                                    id="pa-transfer"
                                                    checked={form.data.cross_border_transfer}
                                                    disabled={!canEdit}
                                                    onCheckedChange={(on) => form.setData('cross_border_transfer', on === true)}
                                                    className="mt-0.5"
                                                />
                                                <span>The data is sent to or stored in another country (including cloud services hosted abroad)</span>
                                            </label>
                                            {form.data.cross_border_transfer && (
                                                <>
                                                    <TextField
                                                        id="pa-countries"
                                                        label="Countries"
                                                        value={form.data.transfer_countries}
                                                        onChange={(v) => form.setData('transfer_countries', v)}
                                                        error={e.transfer_countries}
                                                        disabled={!canEdit}
                                                        placeholder="e.g. South Africa, Ireland"
                                                    />
                                                    <TextAreaField
                                                        id="pa-safeguards"
                                                        label="Safeguards for the transfer"
                                                        rows={2}
                                                        value={form.data.transfer_safeguards}
                                                        onChange={(v) => form.setData('transfer_safeguards', v)}
                                                        error={e.transfer_safeguards}
                                                        disabled={!canEdit}
                                                        description="How the data stays protected, e.g. contract clauses, the recipient country's law, or POTRAZ authorisation."
                                                    />
                                                </>
                                            )}
                                        </FieldGroup>
                                    </FieldSet>

                                    <FieldSet>
                                        <FieldLegend>Retention and security</FieldLegend>
                                        <FieldGroup>
                                            <TextField
                                                id="pa-retention"
                                                label="How long it is kept"
                                                value={form.data.retention_period}
                                                onChange={(v) => form.setData('retention_period', v)}
                                                error={e.retention_period}
                                                disabled={!canEdit}
                                                placeholder="e.g. 7 years after employment ends"
                                            />
                                            <TextAreaField
                                                id="pa-disposal"
                                                label="How it is disposed of (optional)"
                                                rows={2}
                                                value={form.data.disposal_method}
                                                onChange={(v) => form.setData('disposal_method', v)}
                                                error={e.disposal_method}
                                                disabled={!canEdit}
                                            />
                                            <TextAreaField
                                                id="pa-security"
                                                label="Security measures (optional)"
                                                rows={3}
                                                value={form.data.security_measures}
                                                onChange={(v) => form.setData('security_measures', v)}
                                                error={e.security_measures}
                                                disabled={!canEdit}
                                            />
                                        </FieldGroup>
                                    </FieldSet>

                                    {e.version && <p className="text-destructive text-sm">{e.version}</p>}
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
                                    {a.status === 'draft' && 'Draft. Not yet on the register.'}
                                    {a.status === 'active' &&
                                        `On the register. Last reviewed ${formatDate(a.last_reviewed_at)}, next review ${formatDate(a.next_review_at)}.`}
                                    {a.status === 'retired' && 'Retired. Kept for the record but no longer active.'}
                                </CardDescription>
                            </CardHeader>
                            {abilities.manage && (
                                <CardContent className="flex flex-col items-stretch gap-2">
                                    {form.isDirty && <p className="text-muted-foreground text-sm">Save your changes before changing the status.</p>}
                                    {!form.isDirty && a.status === 'draft' && (
                                        <TransitionButton
                                            url={url}
                                            version={a.version}
                                            action="activate"
                                            label="Add to ROPA"
                                            size="lg"
                                            confirm
                                            title="Add this activity to the ROPA?"
                                            description="It becomes part of your official Record of Processing Activities. The required details are checked first, the review date is set 12 months from today, and the owner is reminded when a review falls due."
                                            hint="Puts this activity on the live register once all required details are filled in. Next review is set 12 months out."
                                            variant="default"
                                            icon={<ListChecks data-icon="inline-start" />}
                                        />
                                    )}
                                    {!form.isDirty && a.status === 'active' && (
                                        <TransitionButton
                                            url={url}
                                            version={a.version}
                                            action="review"
                                            label="Record review"
                                            size="lg"
                                            confirm
                                            title="Record a review?"
                                            description="Confirm you have checked this activity and its details are still accurate. Today becomes the last reviewed date and the next review is set 12 months out."
                                            hint="Confirms the activity is still accurate and resets the next review date."
                                            variant="default"
                                            icon={<CalendarCheck data-icon="inline-start" />}
                                        />
                                    )}
                                    {!form.isDirty && a.status !== 'retired' && (
                                        <TransitionButton
                                            url={url}
                                            version={a.version}
                                            action="retire"
                                            label="Retire from ROPA"
                                            size="lg"
                                            hint="Use when this processing has stopped. It stays on file for the record but is no longer active."
                                            icon={<Archive data-icon="inline-start" />}
                                            notesLabel="Why is this activity stopping?"
                                            description="Retired activities stay on file for the record."
                                        />
                                    )}
                                    {a.status === 'retired' && (
                                        <TransitionButton
                                            url={url}
                                            version={a.version}
                                            action="reinstate"
                                            label="Move back to draft"
                                            size="lg"
                                            confirm
                                            title="Move this activity back to draft?"
                                            description="It leaves the retired list and becomes a draft again. It is not on the register until you add it back."
                                            hint="Reopens a retired activity as a draft so it can be edited and added back."
                                            icon={<RotateCcw data-icon="inline-start" />}
                                        />
                                    )}
                                </CardContent>
                            )}
                            {abilities.delete && (
                                <CardFooter>
                                    <DeleteDraftButton url={url} />
                                </CardFooter>
                            )}
                        </Card>

                        <Card className="shadow-none">
                            <CardHeader>
                                <CardTitle>Ownership and links</CardTitle>
                                <CardDescription>The owner is reminded when a review falls due.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <FieldGroup>
                                    <SelectField
                                        id="pa-owner"
                                        label="Business owner"
                                        value={form.data.owner_id}
                                        onChange={(v) => form.setData('owner_id', v)}
                                        options={toOptions(owners)}
                                        noneLabel="Not assigned"
                                        error={e.owner_id}
                                        disabled={!canEdit}
                                    />
                                    <SelectField
                                        id="pa-department"
                                        label="Department"
                                        value={form.data.department_id}
                                        onChange={(v) => form.setData('department_id', v)}
                                        options={toOptions(departments)}
                                        noneLabel="None"
                                        error={e.department_id}
                                        disabled={!canEdit}
                                    />
                                    <SelectField
                                        id="pa-dpia"
                                        label="Related DPIA"
                                        value={form.data.dpia_id}
                                        onChange={(v) => form.setData('dpia_id', v)}
                                        options={Object.fromEntries(dpias.map((d) => [String(d.id), `${d.reference} · ${d.title}`]))}
                                        noneLabel="None"
                                        error={e.dpia_id}
                                        disabled={!canEdit}
                                        description={
                                            a.dpia ? (
                                                <Link href={`/dpias/${a.dpia.id}`} className="underline underline-offset-4">
                                                    Open {a.dpia.reference}
                                                </Link>
                                            ) : undefined
                                        }
                                    />
                                    {canEdit && form.isDirty && (
                                        <Button variant="outline" className="self-start" onClick={save} disabled={form.processing}>
                                            Save changes
                                        </Button>
                                    )}
                                </FieldGroup>
                            </CardContent>
                        </Card>

                        <AttachmentsCard
                            baseUrl={url}
                            version={a.version}
                            attachments={attachments}
                            canUpload={canEdit && !form.isDirty}
                            description="Data flow diagrams, processing agreements, retention schedules."
                        />
                        <ActivityCard events={events} />
                    </div>
                </div>
            </div>
        </PlatformLayout>
    );
}

function DeleteDraftButton({ url }: { url: string }) {
    return (
        <Dialog>
            <TooltipProvider delayDuration={150}>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <DialogTrigger asChild>
                            <Button variant="ghost" size="lg" className="text-destructive h-12 w-full px-6 text-base [&_svg]:size-5">
                                <Trash2 data-icon="inline-start" />
                                Delete draft
                            </Button>
                        </DialogTrigger>
                    </TooltipTrigger>
                    <TooltipContent side="right" className="max-w-xs">
                        Permanently removes this draft. Only drafts can be deleted; anything that has been on the register can only be retired.
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete this draft?</DialogTitle>
                    <DialogDescription>It has never been on the register. Deleting it removes it for good and cannot be undone.</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="destructive" onClick={() => router.delete(url)}>
                        <Trash2 data-icon="inline-start" />
                        Delete draft
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
