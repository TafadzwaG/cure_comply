import { type AppModule } from '@/lib/modules';
import { cn } from '@/lib/utils';

const sizes = {
    xs: 'size-6 rounded-md [&_svg]:size-3.5',
    sm: 'size-8 rounded-lg [&_svg]:size-4',
    lg: 'size-16 rounded-2xl [&_svg]:size-8 shadow-sm',
};

/** The coloured app icon used in the launcher, switcher and sidebar (Odoo-style). */
export function ModuleTile({ module, size = 'sm', className }: { module: AppModule; size?: keyof typeof sizes; className?: string }) {
    return (
        <span
            className={cn('flex shrink-0 items-center justify-center bg-gradient-to-br text-white', module.tile, sizes[size], className)}
            aria-hidden="true"
        >
            <module.icon />
        </span>
    );
}
