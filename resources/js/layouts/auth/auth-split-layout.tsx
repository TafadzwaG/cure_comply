import { BrandLogo, PoweredBy, useBranding } from '@/components/brand-logo';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title?: string;
    description?: string;
}

const backgroundPhoto = 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=1600&q=80&auto=format&fit=crop';

// What a signed-in organisation actually gets, in the words the product uses.
const workAreas = [
    { name: 'Training', detail: 'Courses, tests and certificates for every employee' },
    { name: 'Compliance', detail: 'Frameworks, assessments and the evidence behind them' },
    { name: 'Privacy', detail: 'DPIAs, the POTRAZ checklist and DP1 licensing' },
    { name: 'Documents', detail: 'Policies, acknowledgements and signed-off files' },
] as const;

export default function AuthSplitLayout({ children, title, description }: AuthLayoutProps) {
    const branding = useBranding();
    const homeLabel = `${branding.app_name} home`;

    return (
        <div className="grid min-h-dvh grid-cols-1 lg:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            <aside className="relative isolate hidden flex-col justify-between overflow-hidden bg-[color-mix(in_srgb,var(--brand)_55%,black)] p-12 text-white lg:flex xl:p-16">
                {/* Same office photo as the landing and register pages, under a navy wash so the text stays readable. */}
                <div
                    aria-hidden="true"
                    className="absolute inset-0 -z-10 bg-cover bg-center"
                    style={{ backgroundImage: `url('${backgroundPhoto}')` }}
                />
                {/* The wash follows the brand color, darkened so the white text stays readable. */}
                <div
                    aria-hidden="true"
                    className="absolute inset-0 -z-10"
                    style={{
                        backgroundImage:
                            'linear-gradient(to bottom, color-mix(in srgb, color-mix(in srgb, var(--brand) 55%, black) 80%, transparent), color-mix(in srgb, color-mix(in srgb, var(--brand) 55%, black) 88%, transparent), color-mix(in srgb, color-mix(in srgb, var(--brand) 55%, black) 96%, transparent))',
                    }}
                />
                <Link href={route('home')} className="inline-flex w-fit items-center" aria-label={homeLabel}>
                    <BrandLogo tone="onDark" className={branding.logo_url ? 'h-16 max-w-[18rem] xl:h-20' : 'h-20 xl:h-24'} />
                </Link>

                <div className="max-w-xl">
                    <h2 className="text-4xl leading-[1.12] font-semibold tracking-tight text-balance xl:text-[2.75rem]">
                        Data protection compliance for your whole organisation
                    </h2>
                    <p className="mt-5 max-w-md text-base leading-relaxed text-white/70">
                        Keep training, assessments and records in one place, so the evidence is ready when a regulator or client asks for it.
                    </p>

                    <dl className="mt-12 divide-y divide-white/15 border-y border-white/15">
                        {workAreas.map(({ name, detail }) => (
                            <div key={name} className="grid grid-cols-[8rem_1fr] gap-4 py-4 text-sm">
                                <dt className="font-medium text-white">{name}</dt>
                                <dd className="text-white/65">{detail}</dd>
                            </div>
                        ))}
                    </dl>
                </div>

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <p className="text-sm text-white/55">Built around Zimbabwe&rsquo;s Cyber and Data Protection Act [Chapter 12:07].</p>
                    <PoweredBy tone="onDark" />
                </div>
            </aside>

            <main className="bg-background flex min-h-dvh flex-col px-6 py-8 sm:px-10">
                <div className="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center gap-8 py-10">
                    <div className="space-y-2">
                        <Link href={route('home')} className="inline-flex w-fit items-center" aria-label={homeLabel}>
                            <BrandLogo className="h-14 max-w-[16rem]" />
                        </Link>
                        <PoweredBy className="lg:hidden" />
                    </div>
                    <div className="-mt-2 space-y-2">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        {description ? <p className="text-muted-foreground text-sm text-balance">{description}</p> : null}
                    </div>
                    {children}
                </div>

                <nav aria-label="Site links" className="text-muted-foreground flex justify-center gap-6 text-sm">
                    <Link href={route('training.index')} className="hover:text-foreground transition-colors">
                        Training
                    </Link>
                    <Link href={route('pricing')} className="hover:text-foreground transition-colors">
                        Pricing
                    </Link>
                    <Link href={route('resources')} className="hover:text-foreground transition-colors">
                        Resources
                    </Link>
                </nav>
            </main>
        </div>
    );
}
