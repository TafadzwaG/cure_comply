import { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { LucideIcon, ArrowRight, LayoutTemplate, Sparkles } from 'lucide-react';

interface PageHeaderProps {
    title: string;
    description: string;
    icon?: LucideIcon;
    eyebrow?: string;
    tone?: 'default' | 'soft';
    action?: {
        label: string;
        onClick?: () => void;
        href?: string;
        icon?: LucideIcon;
    };
    children?: ReactNode;
}

export function PageHeader({
    title,
    description,
    icon: Icon = LayoutTemplate,
    eyebrow = 'Workspace',
    tone = 'default',
    action,
    children,
}: PageHeaderProps) {
    const ActionIcon = action?.icon ?? ArrowRight;

    return (
        <div className="rounded-md border border-border/60 shadow-none">
            <div className={`rounded-md px-5 py-4 text-white ${tone === 'soft' ? 'brand-gradient-soft' : 'brand-gradient'}`}>
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex min-w-0 max-w-3xl items-center gap-3">
                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-white/15 bg-white/10">
                            <Icon className="h-4 w-4 text-white" />
                        </div>

                        <div className="min-w-0 space-y-0.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                                <Badge className="rounded-md border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-medium text-white hover:bg-white/10">
                                    <Sparkles className="mr-1 h-3 w-3" />
                                    {eyebrow}
                                </Badge>
                            </div>
                            <p className="text-sm leading-5 text-white/80">{description}</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {children}

                        {action?.label ? (
                            action.href ? (
                                <Button
                                    asChild
                                    className="rounded-md bg-white text-[#0F2E52] hover:bg-white/90"
                                >
                                    <a href={action.href}>
                                        {action.label}
                                        <ActionIcon className="ml-2 h-4 w-4" />
                                    </a>
                                </Button>
                            ) : (
                                <Button
                                    onClick={action.onClick}
                                    className="rounded-md bg-white text-[#0F2E52] hover:bg-white/90"
                                >
                                    {action.label}
                                    <ActionIcon className="ml-2 h-4 w-4" />
                                </Button>
                            )
                        ) : null}
                    </div>
                </div>
            </div>
        </div>
    );
}
