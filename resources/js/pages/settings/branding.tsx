import { PoweredBy } from '@/components/brand-logo';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import privacyCureLogo from '@/images/privacycure-logo.png';
import privacyCureMark from '@/images/privacycure-mark.png';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';
import { BreadcrumbItem, SharedData, Tenant, TenantBranding } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Building2, Globe2, ImagePlus, LayoutGrid, RotateCcw, Save, UploadCloud, X } from 'lucide-react';
import { DragEvent, useEffect, useMemo, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Branding', href: '/settings/branding' }];

const HEX_COLOR_PATTERN = /^#?[0-9A-F]{6}$/i;
const PLATFORM_VALUE = 'platform';

const PRESETS: { name: string; primary: string; accent: string }[] = [
    { name: 'PrivacyCure', primary: '#083D77', accent: '#00DAF3' },
    { name: 'Forest', primary: '#14532D', accent: '#84CC16' },
    { name: 'Crimson', primary: '#8B1E2D', accent: '#F59E0B' },
    { name: 'Royal', primary: '#3B2A8C', accent: '#A78BFA' },
    { name: 'Charcoal', primary: '#1F2937', accent: '#F97316' },
    { name: 'Teal', primary: '#0F5F63', accent: '#2DD4BF' },
];

interface TenantOption {
    id: number;
    name: string;
    status: string;
}

interface PlatformSettings {
    app_name: string | null;
    organisation_name: string | null;
    hero_url: string | null;
    primary_color: string | null;
    accent_color: string | null;
    logo_url: string | null;
    icon_url: string | null;
}

interface FactoryDefaults {
    app_name: string;
    primary_color: string;
    accent_color: string;
}

type BrandingForm = {
    scope: 'tenant' | 'platform';
    tenant_id: number | null;
    app_name: string;
    organisation_name: string;
    primary_color: string;
    accent_color: string;
    hero: File | null;
    remove_hero: boolean;
    logo: File | null;
    remove_logo: boolean;
    icon: File | null;
    remove_icon: boolean;
};

function normalizeHex(value: string): string | null {
    const trimmed = value.trim();

    if (!HEX_COLOR_PATTERN.test(trimmed)) {
        return null;
    }

    return (trimmed.startsWith('#') ? trimmed : `#${trimmed}`).toUpperCase();
}

function contrastText(hex: string): string {
    const value = hex.replace('#', '');
    const r = parseInt(value.slice(0, 2), 16);
    const g = parseInt(value.slice(2, 4), 16);
    const b = parseInt(value.slice(4, 6), 16);

    return (r * 299 + g * 587 + b * 114) / 1000 >= 150 ? '#0F172A' : '#FFFFFF';
}

function useObjectUrl(file: File | null): string | null {
    const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);

    useEffect(() => () => {
        if (url) {
            URL.revokeObjectURL(url);
        }
    }, [url]);

    return url;
}

export default function BrandingPage({
    selectedTenant,
    tenantOptions,
    defaults,
    platform,
    factoryDefaults,
}: {
    selectedTenant: Tenant | null;
    tenantOptions: TenantOption[];
    defaults: TenantBranding;
    platform: PlatformSettings | null;
    factoryDefaults: FactoryDefaults;
}) {
    const { auth } = usePage<SharedData>().props;
    const isSuperAdmin = auth.user?.display_role === 'super_admin';
    const isPlatformScope = isSuperAdmin && !selectedTenant;

    // What this scope falls back to when a field is left blank.
    const inherited = isPlatformScope
        ? { primary: factoryDefaults.primary_color, accent: factoryDefaults.accent_color, logo: null as string | null, label: 'PrivacyCure default' }
        : { primary: defaults.primary_color, accent: defaults.accent_color, logo: defaults.logo_url ?? null, label: 'platform default' };

    const initialData = (): BrandingForm => ({
        scope: isPlatformScope ? 'platform' : 'tenant',
        tenant_id: selectedTenant?.id ?? null,
        app_name: isPlatformScope ? (platform?.app_name ?? '') : '',
        organisation_name: isPlatformScope ? (platform?.organisation_name ?? '') : '',
        hero: null,
        remove_hero: false,
        primary_color: (isPlatformScope ? platform?.primary_color : selectedTenant?.primary_color) ?? '',
        accent_color: (isPlatformScope ? platform?.accent_color : selectedTenant?.accent_color) ?? '',
        logo: null,
        remove_logo: false,
        icon: null,
        remove_icon: false,
    });

    const form = useForm<BrandingForm>(initialData());

    useEffect(() => {
        form.setData(initialData());
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedTenant?.id, selectedTenant?.primary_color, selectedTenant?.accent_color, selectedTenant?.logo_url, platform?.primary_color, platform?.accent_color, platform?.logo_url, platform?.icon_url, platform?.app_name, platform?.organisation_name, platform?.hero_url]);

    const logoPreviewFile = useObjectUrl(form.data.logo);
    const iconPreviewFile = useObjectUrl(form.data.icon);

    const ownLogo = isPlatformScope ? (platform?.logo_url ?? null) : (selectedTenant?.logo_url ?? null);
    const effectiveLogo = logoPreviewFile ?? (form.data.remove_logo ? null : ownLogo) ?? inherited.logo;
    const effectiveIcon = iconPreviewFile ?? (form.data.remove_icon ? null : (platform?.icon_url ?? null));
    const primary = normalizeHex(form.data.primary_color) ?? inherited.primary;
    const accent = normalizeHex(form.data.accent_color) ?? inherited.accent;
    const appName = (isPlatformScope ? form.data.app_name.trim() : defaults.app_name) || factoryDefaults.app_name;

    const submit = () => {
        form.post(route('settings.branding.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () =>
                form.setData((data) => ({ ...data, logo: null, icon: null, hero: null, remove_logo: false, remove_icon: false, remove_hero: false })),
        });
    };

    const resetAll = () =>
        form.setData({
            ...form.data,
            app_name: '',
            organisation_name: '',
            hero: null,
            remove_hero: isPlatformScope,
            primary_color: '',
            accent_color: '',
            logo: null,
            remove_logo: true,
            icon: null,
            remove_icon: isPlatformScope,
        });

    const scopeValue = selectedTenant?.id ? String(selectedTenant.id) : PLATFORM_VALUE;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Branding" />

            <SettingsLayout fullWidth>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Branding"
                        description="Set the logo, name and colors people see. When a custom logo is in use, a small “Powered by PrivacyCure” credit is shown alongside it."
                    />

                    {isSuperAdmin ? (
                        <Card className="border-border/70 shadow-none">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base font-medium">
                                    <Building2 className="size-4" />
                                    What are you branding?
                                </CardTitle>
                                <CardDescription>
                                    Platform branding applies to the whole installation, including the sign-in pages. A workspace can override it with its own logo and
                                    colors.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Label htmlFor="branding-scope" className="sr-only">
                                    Branding scope
                                </Label>
                                <Select
                                    value={scopeValue}
                                    onValueChange={(value) =>
                                        router.get(route('settings.branding.edit'), value === PLATFORM_VALUE ? {} : { tenant_id: value }, {
                                            preserveScroll: true,
                                            replace: true,
                                        })
                                    }
                                >
                                    <SelectTrigger id="branding-scope" className="max-w-md">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={PLATFORM_VALUE}>Platform: all workspaces and sign-in pages</SelectItem>
                                        {tenantOptions.map((tenant) => (
                                            <SelectItem key={tenant.id} value={String(tenant.id)}>
                                                Workspace: {tenant.name} ({tenant.status})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </CardContent>
                        </Card>
                    ) : null}

                    <div className="grid gap-6 xl:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)]">
                        <Card className="border-border/70 shadow-none">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base font-medium">
                                    {isPlatformScope ? <Globe2 className="size-4" /> : <Building2 className="size-4" />}
                                    {isPlatformScope ? 'Platform branding' : `${selectedTenant?.name} branding`}
                                </CardTitle>
                                <CardDescription>
                                    {isPlatformScope
                                        ? 'Leave a field blank to keep the PrivacyCure default.'
                                        : 'Leave a field blank to use the platform branding.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-7">
                                {isPlatformScope ? (
                                    <div className="space-y-2">
                                        <Label htmlFor="app_name">Product name</Label>
                                        <Input
                                            id="app_name"
                                            value={form.data.app_name}
                                            onChange={(event) => form.setData('app_name', event.target.value)}
                                            placeholder={factoryDefaults.app_name}
                                            maxLength={80}
                                        />
                                        <p className="text-muted-foreground text-xs">Shown in the browser tab and anywhere the product is named.</p>
                                        <InputError message={form.errors.app_name} />
                                    </div>
                                ) : null}

                                {isPlatformScope ? (
                                    <div className="space-y-2">
                                        <Label htmlFor="organisation_name">Organisation name</Label>
                                        <Input
                                            id="organisation_name"
                                            value={form.data.organisation_name}
                                            onChange={(event) => form.setData('organisation_name', event.target.value)}
                                            placeholder="e.g. Tongaat Hulett"
                                            maxLength={120}
                                        />
                                        <p className="text-muted-foreground text-xs">
                                            Used on the landing and sign-in pages (“Secure access to …”). Setting a logo switches the home page to a branded landing
                                            page.
                                        </p>
                                        <InputError message={form.errors.organisation_name} />
                                    </div>
                                ) : null}

                                <ImageField
                                    id="logo"
                                    label="Logo"
                                    hint="A wide (horizontal) logo works best. PNG, JPG or WEBP, up to 4 MB."
                                    file={form.data.logo}
                                    currentUrl={form.data.remove_logo ? null : ownLogo}
                                    onFile={(file) => form.setData((data) => ({ ...data, logo: file, remove_logo: file ? false : data.remove_logo }))}
                                    onRemove={() => form.setData((data) => ({ ...data, logo: null, remove_logo: true }))}
                                    removeLabel={isPlatformScope ? 'Use the PrivacyCure logo' : 'Use the platform logo'}
                                    error={form.errors.logo}
                                />

                                {isPlatformScope ? (
                                    <ImageField
                                        id="icon"
                                        label="App icon"
                                        hint="A square mark used as the browser tab icon and in the collapsed sidebar. 512×512 PNG recommended."
                                        file={form.data.icon}
                                        currentUrl={form.data.remove_icon ? null : (platform?.icon_url ?? null)}
                                        onFile={(file) => form.setData((data) => ({ ...data, icon: file, remove_icon: file ? false : data.remove_icon }))}
                                        onRemove={() => form.setData((data) => ({ ...data, icon: null, remove_icon: true }))}
                                        removeLabel="Use the PrivacyCure icon"
                                        error={form.errors.icon}
                                        square
                                    />
                                ) : null}

                                {isPlatformScope ? (
                                    <ImageField
                                        id="hero"
                                        label="Sign-in & landing image"
                                        hint="A wide photo behind the sign-in card and the landing page hero. JPG or WEBP, up to 8 MB."
                                        file={form.data.hero}
                                        currentUrl={form.data.remove_hero ? null : (platform?.hero_url ?? null)}
                                        onFile={(file) => form.setData((data) => ({ ...data, hero: file, remove_hero: file ? false : data.remove_hero }))}
                                        onRemove={() => form.setData((data) => ({ ...data, hero: null, remove_hero: true }))}
                                        removeLabel="Use the default image"
                                        error={form.errors.hero}
                                    />
                                ) : null}

                                <div className="space-y-4">
                                    <div>
                                        <Label>Color scheme</Label>
                                        <p className="text-muted-foreground mt-1 text-xs">Pick a preset or set your own colors.</p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {PRESETS.map((preset) => {
                                            const active = preset.primary === primary && preset.accent === accent;

                                            return (
                                                <button
                                                    key={preset.name}
                                                    type="button"
                                                    onClick={() => form.setData((data) => ({ ...data, primary_color: preset.primary, accent_color: preset.accent }))}
                                                    className={cn(
                                                        'border-border/70 hover:bg-muted/60 flex items-center gap-2 rounded-full border py-1 pr-3 pl-1 text-xs font-medium transition-colors',
                                                        active && 'ring-ring ring-2 ring-offset-1',
                                                    )}
                                                    aria-pressed={active}
                                                >
                                                    <span className="flex">
                                                        <span className="size-5 rounded-full border border-white" style={{ backgroundColor: preset.primary }} />
                                                        <span className="-ml-1.5 size-5 rounded-full border border-white" style={{ backgroundColor: preset.accent }} />
                                                    </span>
                                                    {preset.name}
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <ColorField
                                            id="primary_color"
                                            label="Primary color"
                                            hint="Buttons, links, active menu items and page banners."
                                            value={form.data.primary_color}
                                            effective={primary}
                                            inheritedLabel={inherited.label}
                                            onChange={(value) => form.setData('primary_color', value)}
                                            error={form.errors.primary_color}
                                        />
                                        <ColorField
                                            id="accent_color"
                                            label="Accent color"
                                            hint="Highlights, badges and secondary call-outs."
                                            value={form.data.accent_color}
                                            effective={accent}
                                            inheritedLabel={inherited.label}
                                            onChange={(value) => form.setData('accent_color', value)}
                                            error={form.errors.accent_color}
                                        />
                                    </div>
                                </div>

                                <div className="border-border/60 flex flex-wrap items-center gap-3 border-t pt-5">
                                    <Button type="button" onClick={submit} disabled={form.processing}>
                                        <Save className="size-4" />
                                        {form.processing ? 'Saving…' : 'Save branding'}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={resetAll} disabled={form.processing}>
                                        <RotateCcw className="size-4" />
                                        {isPlatformScope ? 'Reset to PrivacyCure' : 'Reset to platform branding'}
                                    </Button>
                                    {form.isDirty ? <span className="text-muted-foreground text-xs">Unsaved changes</span> : null}
                                </div>
                            </CardContent>
                        </Card>

                        <div className="space-y-6">
                            <Card className="border-border/70 shadow-none xl:sticky xl:top-4">
                                <CardHeader>
                                    <CardTitle className="text-base font-medium">Preview</CardTitle>
                                    <CardDescription>How the workspace will look with these settings.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <BrandPreview
                                        appName={appName}
                                        workspaceName={selectedTenant?.name ?? null}
                                        logoUrl={effectiveLogo}
                                        iconUrl={effectiveIcon}
                                        primary={primary}
                                        accent={accent}
                                    />
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}

function ColorField({
    id,
    label,
    hint,
    value,
    effective,
    inheritedLabel,
    onChange,
    error,
}: {
    id: string;
    label: string;
    hint: string;
    value: string;
    effective: string;
    inheritedLabel: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const isInherited = value.trim() === '';

    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex items-center gap-2">
                <input
                    type="color"
                    aria-label={`${label} picker`}
                    value={effective}
                    onChange={(event) => onChange(event.target.value.toUpperCase())}
                    className="border-input h-10 w-12 shrink-0 cursor-pointer rounded-md border bg-transparent p-1"
                />
                <Input
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value.toUpperCase())}
                    placeholder={effective}
                    className="font-mono uppercase"
                    maxLength={7}
                />
                {!isInherited ? (
                    <Button type="button" variant="ghost" size="icon" onClick={() => onChange('')} aria-label={`Clear ${label.toLowerCase()}`}>
                        <X className="size-4" />
                    </Button>
                ) : null}
            </div>
            <p className="text-muted-foreground text-xs">{isInherited ? `Using the ${inheritedLabel}. ${hint}` : hint}</p>
            <InputError message={error} />
        </div>
    );
}

function ImageField({
    id,
    label,
    hint,
    file,
    currentUrl,
    onFile,
    onRemove,
    removeLabel,
    error,
    square = false,
}: {
    id: string;
    label: string;
    hint: string;
    file: File | null;
    currentUrl: string | null;
    onFile: (file: File | null) => void;
    onRemove: () => void;
    removeLabel: string;
    error?: string;
    square?: boolean;
}) {
    const inputRef = useRef<HTMLInputElement | null>(null);
    const [dragging, setDragging] = useState(false);
    const fileUrl = useObjectUrl(file);
    const shown = fileUrl ?? currentUrl;

    const handleDrop = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setDragging(false);
        onFile(event.dataTransfer.files?.[0] ?? null);
    };

    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-stretch">
                <div
                    className={cn(
                        'border-border/70 bg-muted/30 flex shrink-0 items-center justify-center overflow-hidden rounded-lg border p-3',
                        square ? 'size-24' : 'h-24 w-full sm:w-48',
                    )}
                >
                    {shown ? (
                        <img src={shown} alt={`${label} preview`} className="max-h-full max-w-full object-contain" />
                    ) : (
                        <span className="text-muted-foreground text-center text-xs">Default</span>
                    )}
                </div>
                <label
                    htmlFor={id}
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={handleDrop}
                    className={cn(
                        'hover:bg-muted/40 flex min-h-24 flex-1 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed px-4 py-3 text-center transition-colors',
                        dragging && 'border-primary bg-primary/5',
                    )}
                >
                    <UploadCloud className="text-muted-foreground size-5" />
                    <span className="text-sm font-medium">{file ? file.name : 'Drop an image or click to browse'}</span>
                    <span className="text-muted-foreground text-xs">{hint}</span>
                    <input
                        ref={inputRef}
                        id={id}
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        className="sr-only"
                        onChange={(event) => onFile(event.target.files?.[0] ?? null)}
                    />
                </label>
            </div>
            {file || currentUrl ? (
                <div className="flex flex-wrap gap-2">
                    {file ? (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                onFile(null);
                                if (inputRef.current) {
                                    inputRef.current.value = '';
                                }
                            }}
                        >
                            <X className="size-4" />
                            Clear selection
                        </Button>
                    ) : null}
                    {currentUrl && !file ? (
                        <Button type="button" variant="ghost" size="sm" onClick={onRemove}>
                            <ImagePlus className="size-4" />
                            {removeLabel}
                        </Button>
                    ) : null}
                </div>
            ) : null}
            <InputError message={error} />
        </div>
    );
}

function BrandPreview({
    appName,
    workspaceName,
    logoUrl,
    iconUrl,
    primary,
    accent,
}: {
    appName: string;
    workspaceName: string | null;
    logoUrl: string | null;
    iconUrl: string | null;
    primary: string;
    accent: string;
}) {
    const primaryText = contrastText(primary);
    const accentText = contrastText(accent);
    const banner = `linear-gradient(to right, color-mix(in srgb, ${primary} 62%, black), color-mix(in srgb, ${primary} 78%, black), color-mix(in srgb, ${primary} 92%, black))`;
    const soft = `color-mix(in srgb, ${primary} 12%, transparent)`;

    return (
        <div className="border-border/70 overflow-hidden rounded-xl border bg-white text-slate-900 shadow-sm">
            {/* Browser tab */}
            <div className="flex items-center gap-2 border-b border-slate-200 bg-slate-100 px-3 py-2">
                <div className="flex max-w-[14rem] items-center gap-2 rounded-t-md bg-white px-3 py-1 text-[11px] text-slate-600 shadow-sm">
                    {iconUrl ? <img src={iconUrl} alt="" className="size-3.5 object-contain" /> : <img src={privacyCureMark} alt="" className="h-2.5 w-auto" />}
                    <span className="truncate">Dashboard - {appName}</span>
                </div>
            </div>

            <div className="grid grid-cols-[9.5rem_1fr]">
                {/* Sidebar */}
                <div className="flex min-h-72 flex-col border-r border-slate-200 bg-slate-50 p-3">
                    <div className="flex h-10 items-center">
                        <img src={logoUrl ?? privacyCureLogo} alt="" className="max-h-10 max-w-full object-contain" />
                    </div>
                    <div className="mt-4 space-y-1 text-[11px]">
                        <div className="flex items-center gap-2 rounded-md px-2 py-1.5 font-medium" style={{ backgroundColor: soft, color: primary }}>
                            <LayoutGrid className="size-3" />
                            Dashboard
                        </div>
                        {['Training', 'Compliance', 'Privacy'].map((item) => (
                            <div key={item} className="rounded-md px-2 py-1.5 text-slate-600">
                                {item}
                            </div>
                        ))}
                    </div>
                    <div className="mt-auto pt-4">
                        {logoUrl ? (
                            <PoweredBy tone="onLight" force className="justify-center text-[9px] [&_img]:h-2.5" />
                        ) : (
                            <p className="text-center text-[9px] text-slate-400">No custom logo: no credit shown</p>
                        )}
                    </div>
                </div>

                {/* Content */}
                <div className="space-y-3 p-3">
                    <div className="rounded-lg p-3 text-white" style={{ backgroundImage: banner }}>
                        <div className="inline-flex rounded bg-white/10 px-1.5 py-0.5 text-[9px]">{workspaceName ?? 'Workspace'}</div>
                        <div className="mt-1.5 text-sm font-semibold">Compliance overview</div>
                        <div className="text-[10px] text-white/70">Training, assessments and records in one place.</div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <span className="rounded-md px-2.5 py-1.5 text-[11px] font-medium" style={{ backgroundColor: primary, color: primaryText }}>
                            Primary action
                        </span>
                        <span className="rounded-md px-2.5 py-1.5 text-[11px] font-medium" style={{ backgroundColor: accent, color: accentText }}>
                            Highlight
                        </span>
                        <span className="rounded-md border px-2.5 py-1.5 text-[11px] font-medium" style={{ borderColor: primary, color: primary }}>
                            Secondary
                        </span>
                    </div>
                    <div className="grid grid-cols-2 gap-2">
                        {[72, 45].map((value, index) => (
                            <div key={value} className="rounded-lg border border-slate-200 p-2.5">
                                <div className="text-[10px] text-slate-500">{index === 0 ? 'Training complete' : 'Assessments'}</div>
                                <div className="text-base font-semibold">{value}%</div>
                                <div className="mt-1.5 h-1.5 rounded-full bg-slate-100">
                                    <div className="h-1.5 rounded-full" style={{ width: `${value}%`, backgroundColor: index === 0 ? primary : accent }} />
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
