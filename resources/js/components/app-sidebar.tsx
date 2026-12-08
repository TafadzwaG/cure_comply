import { ModuleTile } from '@/components/module-tile';
import { NavFooter } from '@/components/nav-footer';
import { NavUser } from '@/components/nav-user';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { type AppModule, buildModules, findActive } from '@/lib/modules';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell, ChevronsUpDown, CircleHelp, Grid3x3, LayoutGrid, UserRound } from 'lucide-react';
import { useMemo } from 'react';
import AppLogo from './app-logo';
import { PoweredBy } from './brand-logo';

export function AppSidebar() {
    const page = usePage<SharedData>();
    const { auth, notification_unread_count, open_course_assignments } = page.props;
    const roles = auth.user?.roles?.map((role) => role.name) ?? [];
    const modules = useMemo(
        () => buildModules(auth.permissions ?? [], roles, { openCourseAssignments: open_course_assignments }),
        [auth.permissions, roles.join(','), open_course_assignments], // eslint-disable-line react-hooks/exhaustive-deps
    );
    const active = findActive(modules, page.url);
    const path = page.url.split('?')[0];

    const accountItems: NavItem[] = [
        { title: 'Notifications', url: '/notifications', icon: Bell, badgeCount: notification_unread_count },
        { title: 'Profile', url: '/settings/profile', icon: UserRound },
        { title: 'Help / Support', url: '/help', icon: CircleHelp },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="!h-16 px-3">
                            <Link href="/apps" prefetch aria-label="All apps">
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <ModuleSwitcher modules={modules} current={active.module} />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup className="px-2 py-0">
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild isActive={path === '/dashboard'} tooltip="Dashboard">
                                <Link href="/dashboard" prefetch>
                                    <LayoutGrid />
                                    <span>Dashboard</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild isActive={path === '/apps'} tooltip="All apps">
                                <Link href="/apps" prefetch>
                                    <Grid3x3 />
                                    <span>All apps</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroup>

                {active.module ? (
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>{active.module.name}</SidebarGroupLabel>
                        <SidebarMenu>
                            {active.module.items.map((item) => (
                                <SidebarMenuItem key={item.url}>
                                    <SidebarMenuButton asChild isActive={active.item?.url === item.url} tooltip={item.title}>
                                        <Link href={item.url} prefetch>
                                            <item.icon />
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                    {item.badgeCount ? (
                                        <SidebarMenuBadge className="right-2 rounded-full bg-primary px-1.5 text-primary-foreground peer-hover/menu-button:text-primary-foreground peer-data-[active=true]/menu-button:text-primary-foreground">
                                            {item.badgeCount > 99 ? '99+' : item.badgeCount}
                                        </SidebarMenuBadge>
                                    ) : null}
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                ) : (
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>Apps</SidebarGroupLabel>
                        <SidebarMenu>
                            {modules.map((module) => (
                                <SidebarMenuItem key={module.key}>
                                    <SidebarMenuButton asChild tooltip={module.name}>
                                        <Link href={module.items[0].url} prefetch>
                                            <module.icon />
                                            <span>{module.name}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={accountItems} className="mt-auto" />
                <NavUser />
                <PoweredBy className="justify-center pt-1 pb-0.5 group-data-[collapsible=icon]:hidden" />
            </SidebarFooter>
        </Sidebar>
    );
}

function ModuleSwitcher({ modules, current }: { modules: AppModule[]; current: AppModule | null }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <SidebarMenuButton
                    size="lg"
                    className="data-[state=open]:bg-sidebar-accent border-sidebar-border/70 border"
                    tooltip={current ? `Switch app (${current.name})` : 'Switch app'}
                >
                    {current ? (
                        <ModuleTile module={current} size="sm" />
                    ) : (
                        <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-lg">
                            <Grid3x3 className="size-4" />
                        </span>
                    )}
                    <span className="grid flex-1 text-left leading-tight">
                        <span className="truncate text-sm font-semibold">{current?.name ?? 'All apps'}</span>
                        <span className="text-muted-foreground truncate text-xs">{current ? current.description : 'Choose an app'}</span>
                    </span>
                    <ChevronsUpDown className="ml-auto size-4 opacity-60" />
                </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-64" align="start" side="bottom" sideOffset={6}>
                <DropdownMenuLabel className="text-muted-foreground text-xs font-medium">Switch app</DropdownMenuLabel>
                {modules.map((module) => (
                    <DropdownMenuItem key={module.key} asChild className="gap-3 py-2">
                        <Link href={module.items[0].url}>
                            <ModuleTile module={module} size="xs" />
                            <span className="flex-1">{module.name}</span>
                            {current?.key === module.key && <span className="bg-primary size-1.5 rounded-full" aria-label="Current app" />}
                        </Link>
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild className="gap-3 py-2">
                    <Link href="/apps">
                        <Grid3x3 className="size-4" />
                        All apps
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
