import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export function IconChip({ icon, className }: { icon: ReactNode; className?: string }) {
    return <div className={cn('rounded-xl bg-brand/12 p-2 text-brand dark:bg-brand/25 dark:text-white', className)}>{icon}</div>;
}
