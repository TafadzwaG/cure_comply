import { BrandLogo, PoweredBy, useBranding } from '@/components/brand-logo';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title?: string;
    description?: string;
}

// Used when the installation has no sign-in image of its own.
const defaultBackground = 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=1600&q=80&auto=format&fit=crop';

/**
 * Sign-in, password reset and verification screens: one centred card over the brand's
 * image, washed in the brand colors so the card always reads clearly.
 */
export default function AuthCenteredLayout({ children, title, description }: AuthLayoutProps) {
    const branding = useBranding();
    const whiteLabel = Boolean(branding.is_white_label);
    const background = branding.hero_image_url || defaultBackground;

    return (
        <div className="relative isolate flex min-h-dvh flex-col items-center justify-center px-4 py-10 sm:px-6">
            <div aria-hidden="true" className="absolute inset-0 -z-20 bg-cover bg-center" style={{ backgroundImage: `url('${background}')` }} />
            <div
                aria-hidden="true"
                className="absolute inset-0 -z-10"
                style={{
                    backgroundImage: [
                        // Accent glow from the bottom right, as on the brand's own portal.
                        'radial-gradient(110% 80% at 100% 100%, color-mix(in srgb, var(--brand-accent) 50%, transparent), transparent 60%)',
                        'linear-gradient(170deg, color-mix(in srgb, color-mix(in srgb, var(--brand) 60%, black) 55%, transparent) 0%, color-mix(in srgb, var(--brand) 40%, transparent) 40%, color-mix(in srgb, color-mix(in srgb, var(--brand) 70%, black) 85%, transparent) 100%)',
                    ].join(', '),
                }}
            />

            <main className="w-full max-w-[23.5rem]">
                <div className="bg-card text-card-foreground overflow-hidden rounded-2xl shadow-2xl shadow-black/40">
                    <div aria-hidden="true" className="h-1" style={{ backgroundImage: 'linear-gradient(90deg, var(--brand), var(--brand-accent))' }} />
                    <div
                        className={cn(
                            'flex flex-col gap-5 px-6 py-6 sm:px-7',
                            // Compact form controls on the auth screens.
                            '[&_form]:gap-4 [&_form>.grid]:gap-3.5 [&_input]:h-9 [&_label]:text-[13px] [&_button[type=submit]]:mt-1 [&_button[type=submit]]:h-9',
                            // White-label installs echo their portal: primary submit in the accent color.
                            whiteLabel &&
                                '[&_button[type=submit]]:bg-[linear-gradient(90deg,var(--brand-accent),color-mix(in_srgb,var(--brand-accent)_65%,black))] [&_button[type=submit]]:text-[var(--brand-accent-foreground)] [&_button[type=submit]]:hover:opacity-90',
                        )}
                    >
                        <Link href={route('home')} className="mx-auto inline-flex items-center" aria-label={`${branding.app_name} home`}>
                            <BrandLogo className="h-11 max-w-[13rem]" />
                        </Link>

                        <div className="space-y-1 text-center">
                            <h1 className="text-brand dark:text-foreground text-xl font-semibold tracking-tight">{title}</h1>
                            {description ? <p className="text-muted-foreground text-[13px] text-balance">{description}</p> : null}
                        </div>

                        {children}
                    </div>
                    <div className="border-border/60 bg-muted/40 text-muted-foreground flex items-center justify-center gap-2 border-t px-6 py-2.5 text-xs">
                        <ShieldCheck className="size-3.5" />
                        Secure access to {branding.organisation_name ?? branding.app_name}
                    </div>
                </div>

                <div className="mt-5 flex flex-col items-center gap-3">
                    <PoweredBy tone="onDark" />
                    {whiteLabel ? null : (
                        <nav aria-label="Site links" className="flex justify-center gap-6 text-sm text-white/70">
                            <Link href={route('training.index')} className="transition-colors hover:text-white">
                                Training
                            </Link>
                            <Link href={route('pricing')} className="transition-colors hover:text-white">
                                Pricing
                            </Link>
                            <Link href={route('resources')} className="transition-colors hover:text-white">
                                Resources
                            </Link>
                        </nav>
                    )}
                </div>
            </main>
        </div>
    );
}
