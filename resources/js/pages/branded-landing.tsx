import { BrandLogo, PoweredBy, useBranding } from '@/components/brand-logo';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpenCheck,
    CheckCircle2,
    ClipboardCheck,
    FileSearch,
    FileText,
    Gauge,
    Headset,
    Inbox,
    KeyRound,
    LockKeyhole,
    Mail,
    MapPin,
    Menu,
    MessageCircle,
    Phone,
    ScrollText,
    ShieldAlert,
    ShieldCheck,
    UserRoundCheck,
    UsersRound,
    X,
} from 'lucide-react';
import { useState } from 'react';

/*
 * Landing page for white-label installations: the client's logo, colors, organisation
 * name and image, in place of the PrivacyCure marketing site. Everything comes from
 * platform branding (Settings > Branding or `php artisan branding:preset`).
 */

const defaultHero = 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=1600&q=80&auto=format&fit=crop';

const navItems = [
    { label: 'Overview', href: '#overview' },
    { label: 'What’s inside', href: '#modules' },
    { label: 'How it works', href: '#how-it-works' },
];

const modules = [
    { icon: BookOpenCheck, title: 'Privacy training', text: 'Short courses and tests for every employee, with certificates on completion.' },
    { icon: ClipboardCheck, title: 'Compliance assessments', text: 'Framework questionnaires with evidence attached, scored and reviewed.' },
    { icon: FileSearch, title: 'DPIAs', text: 'Screen new systems and projects, assess the risks and record sign-off.' },
    { icon: ScrollText, title: 'Records of processing', text: 'One register of what personal data is processed, why and on what basis.' },
    { icon: Inbox, title: 'Data subject requests', text: 'Log access and erasure requests and answer them inside the legal deadline.' },
    { icon: ShieldAlert, title: 'Breach register', text: 'Record incidents, assess their impact and track notifications.' },
    { icon: FileText, title: 'Policies & documents', text: 'Publish policies and collect acknowledgements from the people they apply to.' },
    { icon: Gauge, title: 'Reports & evidence', text: 'Dashboards and exports ready for management, auditors and the regulator.' },
];

const audiences = [
    {
        icon: UsersRound,
        title: 'Employees',
        text: 'Complete assigned training, read and acknowledge policies, and know how to raise a privacy concern.',
    },
    {
        icon: UserRoundCheck,
        title: 'Managers & data owners',
        text: 'Run DPIAs and assessments for the systems and processes you are responsible for.',
    },
    {
        icon: ShieldCheck,
        title: 'Privacy office',
        text: 'Keep the registers, follow up deadlines and report on compliance across the business.',
    },
];

const steps = [
    { title: 'Sign in with your work account', text: 'Your administrator sends an invitation. Accept it, set a password and you are in.' },
    { title: 'Complete what is assigned to you', text: 'Training, assessments and policy acknowledgements appear on your dashboard.' },
    { title: 'The privacy office tracks the rest', text: 'Progress, registers and evidence come together for reporting and audits.' },
];

const accentButton =
    'inline-flex h-9 items-center justify-center gap-2 rounded-md px-4 text-[13px] font-semibold shadow-md shadow-black/15 transition-opacity hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70';
const accentButtonStyle: React.CSSProperties = {
    backgroundImage: 'linear-gradient(90deg, var(--brand-accent), color-mix(in srgb, var(--brand-accent) 65%, black))',
    color: 'var(--brand-accent-foreground)',
};

interface ContactPoint {
    name: string;
    address: string | null;
    email: string | null;
    phone: string | null;
}

interface SupportDetails {
    name: string;
    description: string;
    email: string;
    phones: string[];
    whatsapp: string | null;
    address: string | null;
    website: string | null;
}

export default function BrandedLanding({ contacts = [], support }: { contacts?: ContactPoint[]; support?: SupportDetails }) {
    const { auth } = usePage<SharedData>().props;
    const branding = useBranding();
    const [menuOpen, setMenuOpen] = useState(false);
    const organisation = branding.organisation_name ?? branding.app_name;
    const hero = branding.hero_image_url || defaultHero;
    const signedIn = Boolean(auth.user);
    const primaryHref = signedIn ? route('apps') : route('login');
    const primaryLabel = signedIn ? 'Open your workspace' : 'Sign in';

    return (
        <>
            <Head title="Home" />

            <div className="bg-background text-foreground min-h-dvh">
                {/* Header */}
                <header className="border-border/60 bg-background/90 sticky top-0 z-40 border-b backdrop-blur">
                    <div className="mx-auto flex h-14 max-w-6xl items-center gap-4 px-4 sm:px-6 lg:px-8">
                        <Link href={route('home')} aria-label={`${branding.app_name} home`} className="shrink-0">
                            <BrandLogo className="h-9 max-w-[9.5rem]" />
                        </Link>

                        <nav aria-label="Main" className="ml-4 hidden items-center gap-1 md:flex">
                            {navItems.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    className="text-muted-foreground hover:text-brand rounded-md px-2.5 py-1.5 text-[13px] font-medium transition-colors dark:hover:text-white"
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>

                        <div className="ml-auto flex items-center gap-2">
                            <Link
                                href={primaryHref}
                                className={`${accentButton} hidden h-8 px-3.5 shadow-none sm:inline-flex`}
                                style={accentButtonStyle}
                            >
                                {signedIn ? <ArrowRight className="size-3.5" /> : <KeyRound className="size-3.5" />}
                                {primaryLabel}
                            </Link>
                            <button
                                type="button"
                                className="hover:bg-muted rounded-md p-2 md:hidden"
                                aria-label={menuOpen ? 'Close menu' : 'Open menu'}
                                aria-expanded={menuOpen}
                                onClick={() => setMenuOpen((open) => !open)}
                            >
                                {menuOpen ? <X className="size-5" /> : <Menu className="size-5" />}
                            </button>
                        </div>
                    </div>

                    {menuOpen ? (
                        <nav aria-label="Main" className="border-border/60 border-t px-4 py-3 md:hidden">
                            {navItems.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    onClick={() => setMenuOpen(false)}
                                    className="block rounded-md px-3 py-2.5 text-sm font-medium"
                                >
                                    {item.label}
                                </a>
                            ))}
                            <Link href={primaryHref} className={`${accentButton} mt-2 w-full`} style={accentButtonStyle}>
                                {primaryLabel}
                            </Link>
                        </nav>
                    ) : null}
                </header>

                <main>
                    {/* Hero */}
                    <section id="overview" className="relative isolate overflow-hidden text-white">
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 -z-20 bg-cover bg-[center_35%]"
                            style={{ backgroundImage: `url('${hero}')` }}
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 -z-10"
                            style={{
                                backgroundImage: [
                                    'radial-gradient(90% 80% at 100% 100%, color-mix(in srgb, var(--brand-accent) 45%, transparent), transparent 60%)',
                                    'linear-gradient(90deg, color-mix(in srgb, color-mix(in srgb, var(--brand) 55%, black) 94%, transparent) 0%, color-mix(in srgb, var(--brand) 70%, transparent) 50%, color-mix(in srgb, var(--brand) 15%, transparent) 100%)',
                                ].join(', '),
                            }}
                        />
                        <div className="mx-auto flex min-h-[min(72vh,36rem)] max-w-6xl flex-col justify-center px-4 py-16 sm:px-6 lg:px-8">
                            <div className="max-w-xl">
                                <p className="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-2.5 py-1 text-[10px] font-semibold tracking-[0.16em] uppercase backdrop-blur">
                                    <LockKeyhole className="size-3" />
                                    {organisation} · Data protection portal
                                </p>
                                <h1 className="mt-5 text-3xl leading-[1.1] font-semibold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem]">
                                    Protecting the personal data entrusted to us.
                                </h1>
                                <p className="mt-4 max-w-lg text-sm leading-relaxed text-white/80 sm:text-[15px]">
                                    One secure workspace for {organisation} teams to complete privacy training, run assessments and DPIAs, and keep
                                    the records the Cyber and Data Protection Act asks for.
                                </p>
                                <div className="mt-7 flex flex-wrap gap-2.5">
                                    <Link href={primaryHref} className={accentButton} style={accentButtonStyle}>
                                        {primaryLabel}
                                        <ArrowRight className="size-3.5" />
                                    </Link>
                                    <a
                                        href="#modules"
                                        className="inline-flex h-9 items-center justify-center gap-2 rounded-md border border-white/40 bg-white/5 px-4 text-[13px] font-semibold backdrop-blur transition-colors hover:bg-white/15"
                                    >
                                        See what’s inside
                                    </a>
                                </div>
                                <ul className="mt-7 flex flex-wrap gap-2 text-[11px] font-medium">
                                    {['Secure access', 'CDPA aligned', 'Audit-ready records'].map((item) => (
                                        <li
                                            key={item}
                                            className="inline-flex items-center gap-1.5 rounded-md border border-white/20 bg-black/15 px-2.5 py-1 backdrop-blur"
                                        >
                                            <CheckCircle2 className="size-3 text-white/90" />
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                    </section>

                    {/* Audiences */}
                    <section className="border-border/60 border-b">
                        <div className="mx-auto grid max-w-6xl gap-px px-4 sm:px-6 md:grid-cols-3 lg:px-8">
                            {audiences.map(({ icon: Icon, title, text }) => (
                                <div key={title} className="flex gap-3 py-7 md:px-5 md:first:pl-0">
                                    <span className="bg-brand/10 text-brand dark:bg-brand/30 flex size-9 shrink-0 items-center justify-center rounded-lg dark:text-white">
                                        <Icon className="size-4" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold">{title}</h2>
                                        <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">{text}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>

                    {/* Modules */}
                    <section id="modules" className="scroll-mt-16 py-14 sm:py-16">
                        <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                            <div className="max-w-xl">
                                <p className="text-xs font-semibold" style={{ color: 'var(--brand-accent)' }}>
                                    What’s inside
                                </p>
                                <h2 className="text-brand mt-1.5 text-2xl font-semibold tracking-tight sm:text-[1.75rem] dark:text-white">
                                    Everything the privacy programme needs, in one place
                                </h2>
                                <p className="text-muted-foreground mt-3 text-sm leading-relaxed">
                                    No more spreadsheets passed between departments. Each part of the programme has its own space, and they all report
                                    into one view.
                                </p>
                            </div>
                            <div className="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                {modules.map(({ icon: Icon, title, text }) => (
                                    <article
                                        key={title}
                                        className="group border-border/70 bg-card hover:border-brand/40 relative overflow-hidden rounded-lg border p-4 transition-colors"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="absolute inset-x-0 top-0 h-1 origin-left scale-x-0 transition-transform group-hover:scale-x-100"
                                            style={{ backgroundImage: 'linear-gradient(90deg, var(--brand), var(--brand-accent))' }}
                                        />
                                        <Icon className="text-brand size-5 dark:text-white" />
                                        <h3 className="mt-3 text-sm font-semibold">{title}</h3>
                                        <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">{text}</p>
                                    </article>
                                ))}
                            </div>
                        </div>
                    </section>

                    {/* Image split */}
                    <section className="bg-muted/40 dark:bg-muted/20">
                        <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[0.9fr_1.1fr] lg:px-8 lg:py-16">
                            <div className="relative">
                                <img
                                    src={hero}
                                    alt=""
                                    className="aspect-[16/10] w-full rounded-xl object-cover object-[70%_30%] shadow-lg"
                                    loading="lazy"
                                />
                                <div
                                    aria-hidden="true"
                                    className="absolute -bottom-2 -left-2 -z-10 h-full w-full rounded-xl"
                                    style={{ backgroundImage: 'linear-gradient(135deg, var(--brand), var(--brand-accent))' }}
                                />
                            </div>
                            <div>
                                <h2 className="text-brand text-2xl font-semibold tracking-tight sm:text-[1.75rem] dark:text-white">
                                    Privacy is part of how {organisation} works
                                </h2>
                                <p className="text-muted-foreground mt-3 text-sm leading-relaxed">
                                    Employees, growers, customers and suppliers trust us with their information. This portal helps every team handle
                                    it carefully, and shows that we do.
                                </p>
                                <ul className="mt-6 space-y-3">
                                    {[
                                        'Every request and breach logged, with its legal deadline tracked',
                                        'Evidence kept alongside each assessment and DPIA',
                                        'Reports ready for management, auditors and the regulator',
                                    ].map((item) => (
                                        <li key={item} className="flex gap-2.5 text-[13px] leading-relaxed">
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0" style={{ color: 'var(--brand-accent)' }} />
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                    </section>

                    {/* How it works */}
                    <section id="how-it-works" className="scroll-mt-16 py-14 sm:py-16">
                        <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                            <h2 className="text-brand text-2xl font-semibold tracking-tight sm:text-[1.75rem] dark:text-white">How it works</h2>
                            <ol className="mt-8 grid gap-6 md:grid-cols-3">
                                {steps.map((step, index) => (
                                    <li key={step.title} className="border-border/70 border-t-2 pt-4">
                                        <span className="text-xs font-semibold tabular-nums" style={{ color: 'var(--brand-accent)' }}>
                                            {String(index + 1).padStart(2, '0')}
                                        </span>
                                        <h3 className="mt-1.5 text-[15px] font-semibold">{step.title}</h3>
                                        <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">{step.text}</p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    {/* Call to action */}
                    <section className="px-4 pb-14 sm:px-6 lg:px-8">
                        <div
                            className="relative mx-auto max-w-6xl overflow-hidden rounded-xl px-6 py-10 text-center text-white sm:px-12"
                            style={{
                                backgroundImage:
                                    'radial-gradient(80% 120% at 100% 100%, color-mix(in srgb, var(--brand-accent) 55%, transparent), transparent 65%), linear-gradient(120deg, color-mix(in srgb, var(--brand) 70%, black), var(--brand))',
                            }}
                        >
                            <CtaPattern />
                            <div className="relative">
                                <h2 className="text-2xl font-semibold tracking-tight text-balance">
                                    {signedIn ? 'Pick up where you left off' : 'Ready when you are'}
                                </h2>
                                <p className="mx-auto mt-2 max-w-xl text-sm text-white/75">
                                    {signedIn
                                        ? 'Your training, assessments and tasks are waiting in your workspace.'
                                        : 'Sign in with the account your administrator set up for you.'}
                                </p>
                                <Link href={primaryHref} className={`${accentButton} mt-6`} style={accentButtonStyle}>
                                    {primaryLabel}
                                    <ArrowRight className="size-3.5" />
                                </Link>
                            </div>
                        </div>
                    </section>
                </main>

                <LandingFooter organisation={organisation} contacts={contacts} support={support} />
            </div>
        </>
    );
}

/**
 * Decorative vector backdrop for the call-to-action band: flowing contour lines (a nod
 * to rows in a field), accent rings rising from the bottom right and a faded dot grid.
 * Colors come from the brand variables, so it suits any white-label install.
 */
function CtaPattern() {
    const contours = Array.from({ length: 9 }, (_, index) => {
        const y = 30 + index * 26;
        const lift = 28 + index * 4;

        return `M-40 ${y} C 220 ${y - lift}, 420 ${y + lift}, 640 ${y} S 1020 ${y - lift}, 1240 ${y + 10}`;
    });

    return (
        <svg
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 h-full w-full"
            viewBox="0 0 1200 240"
            preserveAspectRatio="xMidYMid slice"
            fill="none"
        >
            <defs>
                <pattern id="cta-dots" width="16" height="16" patternUnits="userSpaceOnUse">
                    <circle cx="2" cy="2" r="1.3" fill="white" />
                </pattern>
                <radialGradient
                    id="cta-dots-fade"
                    cx="0"
                    cy="0"
                    r="1"
                    gradientUnits="userSpaceOnUse"
                    gradientTransform="translate(40 20) scale(320 200)"
                >
                    <stop offset="0" stopColor="white" stopOpacity="0.9" />
                    <stop offset="1" stopColor="white" stopOpacity="0" />
                </radialGradient>
                <mask id="cta-dots-mask">
                    <rect width="1200" height="240" fill="url(#cta-dots-fade)" />
                </mask>
                <linearGradient id="cta-contour" x1="0" y1="0" x2="1200" y2="0" gradientUnits="userSpaceOnUse">
                    <stop offset="0" stopColor="white" stopOpacity="0" />
                    <stop offset="0.35" stopColor="white" stopOpacity="0.16" />
                    <stop offset="0.8" stopColor="white" stopOpacity="0.07" />
                    <stop offset="1" stopColor="white" stopOpacity="0" />
                </linearGradient>
            </defs>

            <rect width="1200" height="240" fill="url(#cta-dots)" mask="url(#cta-dots-mask)" opacity="0.35" />

            <g stroke="url(#cta-contour)" strokeWidth="1.2">
                {contours.map((d) => (
                    <path key={d} d={d} />
                ))}
            </g>

            <g style={{ stroke: 'var(--brand-accent)' }} strokeWidth="1.5">
                {[70, 120, 170, 220, 270, 320].map((r, index) => (
                    <circle key={r} cx="1130" cy="250" r={r} opacity={0.55 - index * 0.08} />
                ))}
            </g>

            <g style={{ fill: 'var(--brand-accent)' }}>
                <circle cx="1060" cy="68" r="3" opacity="0.8" />
                <circle cx="150" cy="196" r="2.5" opacity="0.5" />
                <circle cx="930" cy="190" r="2" opacity="0.6" />
            </g>
        </svg>
    );
}

const telHref = (phone: string) => `tel:${phone.replace(/[^+\d]/g, '')}`;

function ContactRow({ icon: Icon, children }: { icon: typeof MapPin; children: React.ReactNode }) {
    return (
        <li className="flex gap-2.5">
            <Icon className="text-muted-foreground/80 mt-0.5 size-3.5 shrink-0" />
            <span className="min-w-0">{children}</span>
        </li>
    );
}

const linkClass = 'hover:text-brand underline-offset-2 transition-colors hover:underline dark:hover:text-white';

function LandingFooter({ organisation, contacts, support }: { organisation: string; contacts: ContactPoint[]; support?: SupportDetails }) {
    return (
        <footer className="border-border/60 bg-muted/30 dark:bg-muted/10 border-t">
            <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-12 lg:gap-8 lg:px-8">
                <div className="lg:col-span-3">
                    <BrandLogo className="h-9 max-w-[9.5rem]" />
                    <p className="text-muted-foreground mt-4 max-w-xs text-[13px] leading-relaxed">
                        The data protection portal for {organisation}: training, assessments and privacy records in one secure place.
                    </p>
                    <nav aria-label="Footer" className="mt-5 flex flex-wrap gap-x-4 gap-y-2 text-[13px] font-medium">
                        {navItems.map((item) => (
                            <a key={item.href} href={item.href} className={`text-foreground/80 ${linkClass}`}>
                                {item.label}
                            </a>
                        ))}
                        <Link href={route('login')} className={`text-foreground/80 ${linkClass}`}>
                            Sign in
                        </Link>
                    </nav>
                </div>

                {contacts.length > 0 ? (
                    <div className={support ? 'lg:col-span-6' : 'lg:col-span-9'}>
                        <h2 className="text-[11px] font-semibold tracking-[0.16em] uppercase" style={{ color: 'var(--brand-accent)' }}>
                            Contact us
                        </h2>
                        <div className="mt-4 grid gap-6 sm:grid-cols-2">
                            {contacts.map((contact) => (
                                <address key={contact.name} className="border-brand-accent/40 border-l-2 pl-4 not-italic">
                                    <p className="text-brand text-sm font-semibold dark:text-white">{contact.name}</p>
                                    <ul className="text-muted-foreground mt-3 space-y-2 text-[13px]">
                                        {contact.address ? <ContactRow icon={MapPin}>{contact.address}</ContactRow> : null}
                                        {contact.email ? (
                                            <ContactRow icon={Mail}>
                                                <a href={`mailto:${contact.email}`} className={linkClass}>
                                                    {contact.email}
                                                </a>
                                            </ContactRow>
                                        ) : null}
                                        {contact.phone ? (
                                            <ContactRow icon={Phone}>
                                                <a href={telHref(contact.phone)} className={`tabular-nums ${linkClass}`}>
                                                    {contact.phone}
                                                </a>
                                            </ContactRow>
                                        ) : null}
                                    </ul>
                                </address>
                            ))}
                        </div>
                    </div>
                ) : null}

                {support ? (
                    <div className={contacts.length > 0 ? 'lg:col-span-3' : 'lg:col-span-9'}>
                        <div className="border-border/70 bg-card rounded-xl border p-4 shadow-xs">
                            <div className="flex items-start gap-3">
                                <span className="bg-brand/10 text-brand dark:bg-brand/30 flex size-8 shrink-0 items-center justify-center rounded-lg dark:text-white">
                                    <Headset className="size-4" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold">Platform support</h2>
                                    <p className="text-muted-foreground mt-0.5 text-xs leading-relaxed">{support.description}</p>
                                </div>
                            </div>
                            <ul className="text-muted-foreground mt-4 space-y-2 text-[13px]">
                                <ContactRow icon={Mail}>
                                    <a href={`mailto:${support.email}`} className={linkClass}>
                                        {support.email}
                                    </a>
                                </ContactRow>
                                {support.phones.length ? (
                                    <ContactRow icon={Phone}>
                                        <span className="flex flex-col gap-0.5">
                                            {support.phones.map((phone) => (
                                                <a key={phone} href={telHref(phone)} className={`whitespace-nowrap tabular-nums ${linkClass}`}>
                                                    {phone}
                                                </a>
                                            ))}
                                        </span>
                                    </ContactRow>
                                ) : null}
                                {support.whatsapp ? (
                                    <ContactRow icon={MessageCircle}>
                                        <a
                                            href={`https://wa.me/${support.whatsapp.replace(/\D/g, '')}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className={linkClass}
                                        >
                                            WhatsApp <span className="tabular-nums">{support.whatsapp}</span>
                                        </a>
                                    </ContactRow>
                                ) : null}
                                {support.address ? <ContactRow icon={MapPin}>{support.address}</ContactRow> : null}
                            </ul>
                        </div>
                    </div>
                ) : null}
            </div>

            <div className="border-border/60 border-t">
                <div className="text-muted-foreground mx-auto flex max-w-6xl flex-col gap-3 px-4 py-4 text-xs sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <p>
                        &copy; {new Date().getFullYear()} {organisation}. All rights reserved.
                    </p>
                    <PoweredBy />
                </div>
            </div>
        </footer>
    );
}
