import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { router, useForm } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';

/** A status action. With a `notes` prompt it opens a dialog first; without one it posts straight away. */
export function TransitionButton({
    url,
    version,
    action,
    label,
    title,
    description,
    notesLabel,
    notesKey = 'notes',
    extra,
    variant = 'outline',
    icon,
    hint,
    confirm = false,
    size,
}: {
    url: string;
    version: number;
    action: string;
    label: string;
    title?: string;
    description?: ReactNode;
    notesLabel?: string;
    notesKey?: string;
    extra?: Record<string, unknown>;
    variant?: 'default' | 'outline' | 'destructive' | 'highlight' | 'secondary';
    icon?: ReactNode;
    /** Short explanation shown in a popover when hovering the button. */
    hint?: ReactNode;
    /** Open a confirmation modal (with `description`) before posting, even without a notes prompt. */
    confirm?: boolean;
    size?: 'default' | 'sm' | 'lg';
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<Record<string, string | number>>({ [notesKey]: '' });

    const buttonClass = size === 'lg' ? 'h-12 px-6 text-base [&_svg]:size-5' : undefined;
    const withHint = (button: ReactNode) =>
        hint ? (
            <TooltipProvider delayDuration={150}>
                <Tooltip>
                    <TooltipTrigger asChild>{button}</TooltipTrigger>
                    <TooltipContent side="right" className="max-w-xs">
                        {hint}
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>
        ) : (
            button
        );

    if (!notesLabel && !confirm) {
        return withHint(
            <Button
                variant={variant}
                className={buttonClass}
                onClick={() => router.post(`${url}/transition`, { action, version, ...extra }, { preserveScroll: true })}
            >
                {icon}
                {label}
            </Button>,
        );
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {withHint(
                    <Button variant={variant} className={buttonClass}>
                        {icon}
                        {label}
                    </Button>,
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title ?? label}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => ({ ...data, ...extra, action, version }));
                        form.post(`${url}/transition`, { preserveScroll: true, onSuccess: () => setOpen(false) });
                    }}
                >
                    <FieldGroup>
                        {notesLabel && (
                            <Field data-invalid={!!form.errors[notesKey]}>
                                <FieldLabel htmlFor={`transition-${action}`}>{notesLabel}</FieldLabel>
                                <Textarea
                                    id={`transition-${action}`}
                                    rows={4}
                                    value={String(form.data[notesKey] ?? '')}
                                    onChange={(e) => form.setData(notesKey, e.target.value)}
                                />
                                <FieldError>{form.errors[notesKey]}</FieldError>
                            </Field>
                        )}
                        {Object.entries(form.errors)
                            .filter(([key]) => key !== notesKey)
                            .map(([key, message]) => (
                                <p key={key} className="text-destructive text-sm">
                                    {message}
                                </p>
                            ))}
                        <Button
                            type="submit"
                            variant={variant === 'outline' ? 'default' : variant}
                            disabled={form.processing || (!!notesLabel && !String(form.data[notesKey] ?? '').trim())}
                        >
                            {label}
                        </Button>
                    </FieldGroup>
                </form>
            </DialogContent>
        </Dialog>
    );
}
