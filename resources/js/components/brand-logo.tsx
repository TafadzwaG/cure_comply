import privacyCureLogoWhite from '@/images/privacycure-logo-white.png';
import privacyCureLogo from '@/images/privacycure-logo.png';
import privacyCureMarkWhite from '@/images/privacycure-mark-white.png';
import privacyCureMark from '@/images/privacycure-mark.png';
import { resolveBranding } from '@/lib/tenant-branding';
import { cn } from '@/lib/utils';
import { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useBranding() {
    const { branding } = usePage<SharedData>().props;

    return resolveBranding(branding);
}

/**
 * The active brand's logo: the workspace / white-label logo when one is uploaded,
 * otherwise PrivacyCure's own.
 *
 * tone: "auto" swaps the default logo for the white one in dark mode, "onDark" always
 * uses the white one (for navy panels), "onLight" always uses the colored one.
 */
export function BrandLogo({ className, tone = 'auto' }: { className?: string; tone?: 'auto' | 'onDark' | 'onLight' }) {
    const branding = useBranding();
    const alt = branding.tenant_name ?? branding.app_name;

    if (branding.logo_url) {
        // Uploaded logos have no white variant: give them a light plate on dark panels.
        return (
            <img
                src={branding.logo_url}
                alt={alt}
                className={cn(
                    'w-auto object-contain',
                    tone === 'onDark' && 'rounded-lg bg-white/95 p-2',
                    tone === 'auto' && 'dark:rounded-md dark:bg-white/95 dark:p-1.5',
                    className,
                )}
            />
        );
    }

    if (tone === 'onDark') {
        return <img src={privacyCureLogoWhite} alt={alt} className={cn('w-auto object-contain', className)} />;
    }

    if (tone === 'onLight') {
        return <img src={privacyCureLogo} alt={alt} className={cn('w-auto object-contain', className)} />;
    }

    return (
        <>
            <img src={privacyCureLogo} alt={alt} className={cn('w-auto object-contain dark:hidden', className)} />
            <img src={privacyCureLogoWhite} alt={alt} className={cn('hidden w-auto object-contain dark:block', className)} />
        </>
    );
}

/**
 * "Powered by PrivacyCure" credit, shown only when a custom (non-PrivacyCure) logo is in use.
 */
export function PoweredBy({
    className,
    tone = 'auto',
    force = false,
}: {
    className?: string;
    tone?: 'auto' | 'onDark' | 'onLight';
    force?: boolean;
}) {
    const branding = useBranding();

    if (!branding.show_powered_by && !force) {
        return null;
    }

    const textClass = tone === 'onDark' ? 'text-white/60' : tone === 'onLight' ? 'text-slate-500' : 'text-muted-foreground';

    return (
        <div className={cn('flex items-center gap-1.5 text-[11px] leading-none', textClass, className)} aria-label="Powered by PrivacyCure">
            <span>Powered by</span>
            {tone === 'onDark' ? (
                <img src={privacyCureMarkWhite} alt="PrivacyCure" className="h-3.5 w-auto" />
            ) : tone === 'onLight' ? (
                <img src={privacyCureMark} alt="PrivacyCure" className="h-3.5 w-auto" />
            ) : (
                <>
                    <img src={privacyCureMark} alt="PrivacyCure" className="h-3.5 w-auto dark:hidden" />
                    <img src={privacyCureMarkWhite} alt="PrivacyCure" className="hidden h-3.5 w-auto dark:block" />
                </>
            )}
        </div>
    );
}
