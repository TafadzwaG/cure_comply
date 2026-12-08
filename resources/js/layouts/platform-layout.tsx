import PendingFrameworksDialog from '@/components/pending-frameworks-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import AppTopbarLayout from '@/layouts/app/app-topbar-layout';
import { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Eye, EyeOff, ShieldAlert, ShieldX } from 'lucide-react';
import { PropsWithChildren, useEffect, useState } from 'react';

export default function PlatformLayout({ children, sidebar = true }: PropsWithChildren<{ sidebar?: boolean }>) {
    const { auth, impersonation, flash } = usePage<SharedData>().props;
    const Layout = sidebar ? AppLayout : AppTopbarLayout;

    return (
        <Layout>
            <div className="space-y-4 p-4 md:p-6">
                {impersonation.active ? <ImpersonationBanner userId={auth.user?.id} userName={auth.user?.name} /> : null}

                {children}

                <PendingFrameworksDialog frameworks={flash?.pendingFrameworks} />
            </div>
        </Layout>
    );
}
/**
 * Impersonation notice. It can be collapsed to a small corner pill, never removed entirely,
 * so there is always a visible reminder and a way back. Remembered per impersonated user for
 * this browser tab.
 */
export function ImpersonationBanner({ userId, userName }: { userId?: number; userName?: string }) {
    const storageKey = `impersonation-banner-hidden:${userId ?? 'unknown'}`;
    const [hidden, setHidden] = useState(false);
    const name = userName ?? 'a user';

    useEffect(() => {
        setHidden(window.sessionStorage.getItem(storageKey) === '1');
    }, [storageKey]);

    const setBannerHidden = (next: boolean) => {
        setHidden(next);
        if (next) window.sessionStorage.setItem(storageKey, '1');
        else window.sessionStorage.removeItem(storageKey);
    };

    const stop = () => router.delete(route('impersonation.stop'));

    if (hidden) {
        return (
            <button
                type="button"
                onClick={() => setBannerHidden(false)}
                title="Show the impersonation banner"
                className="fixed right-4 bottom-4 z-40 inline-flex max-w-[calc(100vw-2rem)] items-center gap-2 rounded-full border border-[#0D3B73] bg-[#002753] py-1.5 pr-3 pl-2 text-xs font-medium text-white shadow-lg shadow-[#001833]/25 hover:bg-[#0A3E78]"
            >
                <ShieldAlert className="size-4 shrink-0 text-cyan-200" />
                <span className="truncate">
                    Impersonating <span className="text-cyan-200">{name}</span>
                </span>
            </button>
        );
    }

    return (
        <div
            role="alert"
            className="flex flex-col gap-3 rounded-md border border-[#0D3B73] bg-gradient-to-r from-[#001A3A] via-[#002753] to-[#0A3E78] px-4 py-2.5 text-white sm:flex-row sm:items-center sm:justify-between"
        >
            <div className="flex min-w-0 items-center gap-3">
                <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-white/15 bg-white/10">
                    <ShieldAlert className="size-4 text-white" />
                </div>

                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <p className="truncate text-sm font-semibold">
                            Impersonating <span className="text-cyan-200">{name}</span>
                        </p>
                        <span className="inline-flex items-center gap-1 rounded-full border border-cyan-300/20 bg-cyan-300/10 px-2 py-0.5 text-[10px] font-semibold tracking-[0.16em] text-cyan-100 uppercase">
                            <Eye className="size-3" />
                            Admin session
                        </span>
                    </div>
                    <p className="text-xs leading-4 text-white/70">
                        Actions run as this user and change their account. Stop impersonating to return to admin.
                    </p>
                </div>
            </div>

            <div className="flex shrink-0 items-center gap-2">
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setBannerHidden(true)}
                    className="rounded-md text-white/80 hover:bg-white/10 hover:text-white"
                >
                    <EyeOff className="size-4" />
                    Hide
                </Button>
                <Button size="sm" variant="outline" className="rounded-md border-white/15 bg-white text-[#002753] hover:bg-cyan-50" onClick={stop}>
                    <ShieldX className="size-4" />
                    Stop impersonation
                </Button>
            </div>
        </div>
    );
}
