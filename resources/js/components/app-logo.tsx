import { BrandLogo, useBranding } from '@/components/brand-logo';
import { cn } from '@/lib/utils';

export default function AppLogo() {
    const branding = useBranding();
    const hasIcon = Boolean(branding.icon_url);

    return (
        <div className="flex items-center">
            <BrandLogo
                className={cn(
                    'h-14 max-w-[14rem] group-data-[collapsible=icon]:h-8 group-data-[collapsible=icon]:max-w-[2rem]',
                    // With a dedicated icon, the collapsed rail shows that instead of a squashed wordmark.
                    hasIcon && 'group-data-[collapsible=icon]:hidden',
                )}
            />
            {hasIcon ? (
                <img
                    src={branding.icon_url as string}
                    alt={branding.app_name}
                    className="hidden size-8 object-contain group-data-[collapsible=icon]:block"
                />
            ) : null}
        </div>
    );
}
