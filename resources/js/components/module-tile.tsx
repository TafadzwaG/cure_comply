import { type AppModule } from '@/lib/modules';
import { cn } from '@/lib/utils';

const sizes = {
    xs: 'size-6 rounded-md [&_svg]:size-3.5',
    sm: 'size-8 rounded-lg [&_svg]:size-4',
    lg: 'size-16 rounded-2xl [&_svg]:size-8 shadow-sm',
};

/** The coloured app icon used in the launcher, switcher and sidebar (Odoo-style). */
export function ModuleTile({ module, size = 'sm', className }: { module: AppModule; size?: keyof typeof sizes; className?: string }) {
    // Only the large launcher tile carries the count; small tiles are too tight for it.
    const count = size === 'lg' ? (module.badgeCount ?? 0) : 0;

    return (
        <span
            className={cn('relative flex shrink-0 items-center justify-center bg-gradient-to-br text-white', module.tile, sizes[size], className)}
            aria-hidden="true"
        >
            <module.icon />
            {count > 0 ? (
                <span className="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] leading-none font-semibold text-white tabular-nums ring-2 ring-background">
                    {count > 99 ? '99+' : count}
                </span>
            ) : null}
        </span>
    );
}
