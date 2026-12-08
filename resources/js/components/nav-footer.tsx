import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { SidebarGroup, SidebarGroupContent, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Eye, ShieldX } from 'lucide-react';

export function NavFooter({
    items,
    className,
    ...props
}: React.ComponentPropsWithoutRef<typeof SidebarGroup> & {
    items: NavItem[];
}) {
    const page = usePage<SharedData>();
    const { auth, impersonation } = page.props;

    return (
        <SidebarGroup {...props} className={`group-data-[collapsible=icon]:p-0 ${className || ''}`}>
            <SidebarGroupContent>
                <SidebarMenu>
                    {items.map((item) => (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton asChild isActive={item.url === page.url} className="cursor-pointer text-foreground/70 hover:text-foreground">
                                <Link href={item.url} prefetch>
                                    {item.icon && <item.icon className="h-5 w-5" />}
                                    <span>{item.title}</span>
                                    {item.badgeCount ? (
                                        <Badge className="ml-auto rounded-full bg-primary text-primary-foreground">{item.badgeCount}</Badge>
                                    ) : null}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    ))}
                </SidebarMenu>

                {impersonation.active ? (
                    <div
                        className="mt-3 flex items-center gap-2 rounded-md border border-[#0D3B73]/20 brand-gradient-br px-2.5 py-2 text-white group-data-[collapsible=icon]:hidden dark:border-white/10"
                        title={`${impersonation.impersonator_name ?? 'A user'} is impersonating ${auth.user?.name ?? 'user'}`}
                    >
                        <Eye className="size-3.5 shrink-0 text-white/80" />
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] leading-4 font-semibold tracking-[0.12em] text-white/70 uppercase">Impersonating</p>
                            <p className="truncate text-xs leading-4 font-medium">{auth.user?.name ?? 'user'}</p>
                        </div>
                        <Button
                            variant="secondary"
                            size="sm"
                            aria-label="Stop impersonation"
                            className="h-7 shrink-0 rounded-md border-0 bg-white px-2 text-xs text-[#0F2E52] hover:bg-cyan-50 hover:text-[#0F2E52] has-[>svg]:px-2 dark:bg-white dark:text-[#0F2E52] dark:hover:bg-cyan-50 dark:hover:text-[#0F2E52]"
                            onClick={() => router.delete(route('impersonation.stop'))}
                        >
                            <ShieldX className="size-3.5" />
                            Stop
                        </Button>
                    </div>
                ) : null}
            </SidebarGroupContent>
        </SidebarGroup>
    );
}
