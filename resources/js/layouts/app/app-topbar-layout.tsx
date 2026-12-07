import AppLogo from '@/components/app-logo';
import { PoweredBy } from '@/components/brand-logo';
import { AppShell } from '@/components/app-shell';
import IdleSessionGuard from '@/components/idle-session-guard';
import { SkipToContent } from '@/components/skip-to-content';
import { ThemeSwitcher } from '@/components/theme-switcher';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { BellRing, Settings } from 'lucide-react';

/**
 * Full-width layout with a slim top bar and no sidebar. Used by the app launcher,
 * where the sidebar would only duplicate the tiles on the page.
 */
export default function AppTopbarLayout({ children }: { children: React.ReactNode }) {
    const { auth, notification_unread_count = 0 } = usePage<SharedData>().props;
    const getInitials = useInitials();

    return (
        <AppShell variant="header">
            <IdleSessionGuard />
            <SkipToContent />
            <header role="banner" className="border-border/60 flex h-16 shrink-0 items-center gap-2 border-b px-4 md:px-6">
                <Link href="/apps" prefetch aria-label="All apps">
                    <AppLogo />
                </Link>
                <PoweredBy className="border-border/60 ml-2 hidden border-l pl-4 sm:flex" />
                <div className="ml-auto flex items-center gap-2">
                    <Button asChild variant="ghost" size="icon" className="relative rounded-full" aria-label="Open notifications">
                        <Link href={route('notifications.index')}>
                            <BellRing className="size-4" />
                            {notification_unread_count > 0 ? (
                                <Badge className="border-background bg-primary text-primary-foreground absolute -top-1.5 -right-1.5 min-w-5 rounded-full border px-1.5 text-[10px] font-semibold shadow-none">
                                    {notification_unread_count > 99 ? '99+' : notification_unread_count}
                                </Badge>
                            ) : null}
                        </Link>
                    </Button>
                    <Button asChild variant="ghost" size="icon" className="rounded-full" aria-label="Open settings">
                        <Link href={route('profile.edit')}>
                            <Settings className="size-4" />
                        </Link>
                    </Button>
                    <ThemeSwitcher />
                    {auth.user ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="ghost" className="size-10 rounded-full p-1" aria-label="User menu">
                                    <Avatar className="size-8 overflow-hidden rounded-full">
                                        <AvatarImage src={auth.user.avatar} alt={auth.user.name} />
                                        <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                                            {getInitials(auth.user.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-56" align="end">
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : null}
                </div>
            </header>
            <main id="main-content" className="flex w-full flex-1 flex-col">
                {children}
            </main>
        </AppShell>
    );
}
