/**
 * Building blocks shared by the breach register, data subject requests and processing register pages.
 */
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { router, useForm } from '@inertiajs/react';
import { FileText, type LucideIcon, Paperclip, Search, UploadCloud, X } from 'lucide-react';
import { type ReactNode, useRef, useState } from 'react';

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

export interface Attachment {
    id: number;
    original_name: string;
    size: number;
    created_at: string;
    uploader: { id: number; name: string } | null;
}

export interface RegisterEvent {
    id: number;
    action: string;
    notes: string | null;
    created_at: string;
    user: { id: number; name: string } | null;
}

export interface Person {
    id: number;
    name: string;
}

export const formatDate = (value: string | null | undefined, withTime = false) =>
    value
        ? new Date(value).toLocaleString(undefined, {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
          })
        : '—';

/** ISO timestamp → value for <input type="datetime-local"> in the viewer's timezone. */
export const toLocalInput = (iso: string | null | undefined) => {
    if (!iso) return '';
    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

/** datetime-local value → ISO with offset, so the UTC server stores the moment the user meant. */
export const fromLocalInput = (local: string) => (local ? new Date(local).toISOString() : null);

export const humanise = (value: string) => value.replaceAll('_', ' ');

/** "in 5 hours" / "3 days ago" for deadlines. */
export function relativeTime(iso: string) {
    const diff = new Date(iso).getTime() - Date.now();
    const abs = Math.abs(diff);
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86_400_000],
        ['hour', 3_600_000],
        ['minute', 60_000],
    ];
    const [unit, ms] = units.find(([, size]) => abs >= size) ?? ['minute', 60_000];
    return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(Math.round(diff / ms), unit);
}

export function StatGrid<K extends string>({
    cards,
    stats,
    onPick,
}: {
    cards: readonly { key: K; label: string; detail: string; icon: LucideIcon; filter?: Record<string, string>; tone?: 'warning' }[];
    stats: Record<K, number>;
    onPick: (filter: Record<string, string>) => void;
}) {
    return (
        <div className={`grid gap-4 sm:grid-cols-2 ${cards.length >= 5 ? 'xl:grid-cols-5' : 'xl:grid-cols-4'}`}>
            {cards.map((card) => {
                const value = stats[card.key] ?? 0;
                const warn = card.tone === 'warning' && value > 0;
                return (
                    <Card key={card.key} className={`shadow-none ${warn ? 'border-red-300 dark:border-red-900' : ''}`}>
                        <CardHeader className="gap-1">
                            <div className="flex items-center justify-between gap-2">
                                <CardDescription>{card.label}</CardDescription>
                                <card.icon className={`size-4 ${warn ? 'text-red-600' : 'text-muted-foreground'}`} />
                            </div>
                            <CardTitle className={`text-2xl tabular-nums ${warn ? 'text-red-600' : ''}`}>
                                {card.filter ? (
                                    <button type="button" className="hover:underline" onClick={() => onPick(card.filter!)}>
                                        {value}
                                    </button>
                                ) : (
                                    value
                                )}
                            </CardTitle>
                            <p className="text-muted-foreground text-xs">{card.detail}</p>
                        </CardHeader>
                    </Card>
                );
            })}
        </div>
    );
}

/** Search box, any number of select filters, and the organisation picker for super admins. */
export function RegisterFilters({
    path,
    filters,
    placeholder,
    selects,
    tenants,
    isSuperAdmin,
}: {
    path: string;
    filters: Record<string, string | undefined>;
    placeholder: string;
    selects: { key: string; label: string; allLabel: string; options: Record<string, string> }[];
    tenants: Person[];
    isSuperAdmin: boolean;
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const apply = (overrides: Record<string, string | undefined> = {}) => {
        const next = { ...filters, search, ...overrides };
        router.get(path, Object.fromEntries(Object.entries(next).filter(([, v]) => v && v !== 'all')) as Record<string, string>, {
            preserveState: true,
            preserveScroll: true,
        });
    };
    const allSelects = isSuperAdmin
        ? [
              ...selects,
              {
                  key: 'tenant_id',
                  label: 'Organisation',
                  allLabel: 'All organisations',
                  options: Object.fromEntries(tenants.map((t) => [String(t.id), t.name])),
              },
          ]
        : selects;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                apply();
            }}
        >
            <FieldGroup className="flex-row flex-wrap items-end gap-3">
                <Field className="min-w-[14rem] flex-1">
                    <FieldLabel htmlFor={`${path}-search`}>Search</FieldLabel>
                    <Input id={`${path}-search`} value={search} onChange={(e) => setSearch(e.target.value)} placeholder={placeholder} />
                </Field>
                {allSelects.map((select) => (
                    <Field key={select.key} className="w-full sm:w-52">
                        <FieldLabel htmlFor={`${path}-${select.key}`}>{select.label}</FieldLabel>
                        <Select value={filters[select.key] ? String(filters[select.key]) : 'all'} onValueChange={(v) => apply({ [select.key]: v })}>
                            <SelectTrigger id={`${path}-${select.key}`}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="all">{select.allLabel}</SelectItem>
                                    {Object.entries(select.options).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </Field>
                ))}
                <Button type="submit" variant="outline">
                    <Search data-icon="inline-start" />
                    Search
                </Button>
            </FieldGroup>
        </form>
    );
}

/** Builds the export link from the current filters. */
export const exportHref = (path: string, filters: Record<string, string | undefined>) =>
    `${path}?${new URLSearchParams({ ...(Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) as Record<string, string>), export: 'xlsx' }).toString()}`;

export function RegisterPagination<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) return null;
    return (
        <div className="flex items-center justify-between gap-3">
            <p className="text-muted-foreground text-sm">
                Page {page.current_page} of {page.last_page} · {page.total} results
            </p>
            <div className="flex gap-2">
                <Button variant="outline" disabled={!page.prev_page_url} onClick={() => page.prev_page_url && router.get(page.prev_page_url)}>
                    Previous
                </Button>
                <Button variant="outline" disabled={!page.next_page_url} onClick={() => page.next_page_url && router.get(page.next_page_url)}>
                    Next
                </Button>
            </div>
        </div>
    );
}

export function ActivityCard({ events }: { events: RegisterEvent[] }) {
    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Activity history</CardTitle>
                <CardDescription>Every change, decision and download.</CardDescription>
            </CardHeader>
            <CardContent>
                <ol className="flex max-h-96 flex-col gap-4 overflow-y-auto">
                    {events.map((event) => (
                        <li key={event.id} className="border-l-2 pl-3">
                            <p className="text-sm font-medium capitalize">{humanise(event.action)}</p>
                            {event.notes && <p className="text-sm break-words whitespace-pre-wrap">{event.notes}</p>}
                            <p className="text-muted-foreground text-xs">
                                {event.user?.name ?? 'System'} · {formatDate(event.created_at, true)}
                            </p>
                        </li>
                    ))}
                </ol>
            </CardContent>
        </Card>
    );
}

export function AttachmentsCard({
    baseUrl,
    version,
    attachments,
    canUpload,
    description,
}: {
    baseUrl: string;
    version: number;
    attachments: Attachment[];
    canUpload: boolean;
    description: string;
}) {
    const form = useForm({ version, file: null as File | null });

    return (
        <Card className="shadow-none">
            <CardHeader>
                <CardTitle>Supporting files</CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {attachments.length ? (
                    <ul className="flex flex-col gap-2">
                        {attachments.map((file) => (
                            <li key={file.id} className="flex items-start gap-2">
                                <FileText className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                <div className="min-w-0">
                                    <a className="text-sm break-all underline-offset-4 hover:underline" href={`${baseUrl}/attachments/${file.id}`}>
                                        {file.original_name}
                                    </a>
                                    <p className="text-muted-foreground text-xs">
                                        {file.uploader?.name ?? 'Former user'} · {formatDate(file.created_at)}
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
                            form.transform((data) => ({ ...data, version }));
                            form.post(`${baseUrl}/attachments`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset('file') });
                        }}
                    >
                        <FieldGroup>
                            <Field data-invalid={!!form.errors.file}>
                                <FieldLabel htmlFor="register-file">Add a file</FieldLabel>
                                <FileDropzone
                                    id="register-file"
                                    file={form.data.file}
                                    onChange={(file) => form.setData('file', file)}
                                    disabled={form.processing}
                                />
                                <FieldDescription>PDF, image, Word, Excel, CSV or saved email, up to 10 MB.</FieldDescription>
                                <FieldError>
                                    {form.errors.file ?? form.errors.version ?? (form.errors as Record<string, string | undefined>).status}
                                </FieldError>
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

const ACCEPTED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'eml', 'msg', 'txt'];
const MAX_FILE_BYTES = 10 * 1024 * 1024;

/** Drag a file onto the box or click to browse. Checks type and size before upload. */
function FileDropzone({ id, file, onChange, disabled }: { id: string; file: File | null; onChange: (file: File | null) => void; disabled?: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const [over, setOver] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const take = (picked: File | undefined) => {
        if (!picked) return;
        const extension = picked.name.split('.').pop()?.toLowerCase() ?? '';
        if (!ACCEPTED_EXTENSIONS.includes(extension)) return setProblem('That file type is not allowed.');
        if (picked.size > MAX_FILE_BYTES) return setProblem('That file is larger than 10 MB.');
        setProblem(null);
        onChange(picked);
    };

    return (
        <div className="flex flex-col gap-2">
            <div
                role="button"
                tabIndex={disabled ? -1 : 0}
                aria-disabled={disabled}
                onClick={() => !disabled && input.current?.click()}
                onKeyDown={(e) => {
                    if (!disabled && (e.key === 'Enter' || e.key === ' ')) {
                        e.preventDefault();
                        input.current?.click();
                    }
                }}
                onDragOver={(e) => {
                    e.preventDefault();
                    if (!disabled) setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setOver(false);
                    if (!disabled) take(e.dataTransfer.files?.[0]);
                }}
                className={`flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border border-dashed px-4 py-8 text-center transition-colors ${
                    over ? 'border-primary bg-primary/5' : 'border-input hover:bg-muted/50'
                } ${disabled ? 'pointer-events-none opacity-50' : ''}`}
            >
                <UploadCloud className="text-muted-foreground size-8" />
                <p className="text-sm font-medium">Drag a file here, or click to browse</p>
                <p className="text-muted-foreground text-xs">One file at a time</p>
                <input
                    ref={input}
                    id={id}
                    type="file"
                    className="sr-only"
                    tabIndex={-1}
                    accept={ACCEPTED_EXTENSIONS.map((e) => `.${e}`).join(',')}
                    onClick={(e) => e.stopPropagation()}
                    onChange={(e) => {
                        take(e.target.files?.[0]);
                        e.target.value = '';
                    }}
                />
            </div>
            {file && (
                <div className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                    <FileText className="text-muted-foreground size-4 shrink-0" />
                    <span className="min-w-0 flex-1 truncate">{file.name}</span>
                    <span className="text-muted-foreground shrink-0 text-xs">{(file.size / 1024 / 1024).toFixed(file.size < 1024 * 1024 ? 2 : 1)} MB</span>
                    <Button type="button" variant="ghost" size="icon" className="size-6" aria-label="Remove file" onClick={() => onChange(null)}>
                        <X className="size-4" />
                    </Button>
                </div>
            )}
            {problem && <p className="text-destructive text-sm">{problem}</p>}
        </div>
    );
}

/* ---------- Form fields ---------- */

type Errors = Partial<Record<string, string>>;

export function TextField({
    id,
    label,
    value,
    onChange,
    error,
    disabled,
    type = 'text',
    description,
    placeholder,
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
    type?: string;
    description?: ReactNode;
    placeholder?: string;
    className?: string;
}) {
    return (
        <Field data-invalid={!!error} className={className}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                type={type}
                value={value}
                disabled={disabled}
                placeholder={placeholder}
                onChange={(e) => onChange(e.target.value)}
                aria-invalid={!!error}
            />
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

export function TextAreaField({
    id,
    label,
    value,
    onChange,
    error,
    disabled,
    description,
    rows = 3,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
    description?: ReactNode;
    rows?: number;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Textarea id={id} rows={rows} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} aria-invalid={!!error} />
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

export function SelectField({
    id,
    label,
    value,
    onChange,
    options,
    error,
    disabled,
    placeholder = 'Choose…',
    noneLabel,
    description,
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: Record<string, string>;
    error?: string;
    disabled?: boolean;
    placeholder?: string;
    /** Adds an explicit empty choice with this label. */
    noneLabel?: string;
    description?: ReactNode;
    className?: string;
}) {
    return (
        <Field data-invalid={!!error} className={className}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Select value={value || (noneLabel ? 'none' : '')} disabled={disabled} onValueChange={(v) => onChange(v === 'none' ? '' : v)}>
                <SelectTrigger id={id} aria-invalid={!!error}>
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    <SelectGroup>
                        {noneLabel && <SelectItem value="none">{noneLabel}</SelectItem>}
                        {Object.entries(options).map(([key, text]) => (
                            <SelectItem key={key} value={key}>
                                {text}
                            </SelectItem>
                        ))}
                    </SelectGroup>
                </SelectContent>
            </Select>
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/** Yes / No / Not decided, stored as true / false / null. */
export function DecisionField({
    id,
    label,
    value,
    onChange,
    error,
    disabled,
    description,
}: {
    id: string;
    label: string;
    value: boolean | null;
    onChange: (value: boolean | null) => void;
    error?: string;
    disabled?: boolean;
    description?: ReactNode;
}) {
    return (
        <SelectField
            id={id}
            label={label}
            value={value === null ? 'undecided' : value ? 'yes' : 'no'}
            onChange={(v) => onChange(v === 'yes' ? true : v === 'no' ? false : null)}
            options={{ undecided: 'Not decided yet', yes: 'Yes', no: 'No' }}
            error={error}
            disabled={disabled}
            description={description}
        />
    );
}

/** Multi-choice from a fixed list, plus any custom values already saved. */
export function CheckboxList({
    id,
    label,
    options,
    value,
    onChange,
    error,
    disabled,
    description,
}: {
    id: string;
    label: string;
    options: string[] | Record<string, string>;
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
    disabled?: boolean;
    description?: ReactNode;
}) {
    const entries: [string, string][] = Array.isArray(options) ? options.map((o) => [o, o]) : Object.entries(options);
    const extras = value.filter((v) => !entries.some(([key]) => key === v)).map((v): [string, string] => [v, v]);
    const toggle = (key: string, on: boolean) => onChange(on ? [...value, key] : value.filter((v) => v !== key));

    return (
        <Field data-invalid={!!error}>
            <FieldLabel>{label}</FieldLabel>
            {description && <FieldDescription>{description}</FieldDescription>}
            <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                {[...entries, ...extras].map(([key, text]) => (
                    <label key={key} htmlFor={`${id}-${key}`} className="flex items-start gap-2 text-sm">
                        <Checkbox
                            id={`${id}-${key}`}
                            checked={value.includes(key)}
                            disabled={disabled}
                            onCheckedChange={(on) => toggle(key, on === true)}
                            className="mt-0.5"
                        />
                        <span>{text}</span>
                    </label>
                ))}
            </div>
            <FieldError>{error}</FieldError>
        </Field>
    );
}

export const firstError = (errors: Errors, keys: string[]) => keys.map((k) => errors[k]).find(Boolean);
