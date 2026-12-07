export const requestStatusLabels: Record<string, string> = {
    received: 'Received',
    in_progress: 'In progress',
    completed: 'Completed',
    refused: 'Refused',
    withdrawn: 'Withdrawn',
};

/** Whole days from today until the given date (negative when past). */
export function daysUntil(date: string) {
    const target = new Date(`${date}T23:59:59`);
    return Math.ceil((target.getTime() - Date.now()) / 86_400_000) - 1;
}

export function dueLabel(date: string, open: boolean) {
    if (!open) return null;
    const days = daysUntil(date);
    if (days < 0) return { text: `${Math.abs(days)} day${days === -1 ? '' : 's'} overdue`, tone: 'overdue' as const };
    if (days === 0) return { text: 'Due today', tone: 'soon' as const };
    if (days <= 7) return { text: `Due in ${days} day${days === 1 ? '' : 's'}`, tone: 'soon' as const };
    return { text: `Due in ${days} days`, tone: 'ok' as const };
}

export const dueToneClass = { overdue: 'font-medium text-red-600', soon: 'text-amber-700 dark:text-amber-500', ok: 'text-muted-foreground' };
