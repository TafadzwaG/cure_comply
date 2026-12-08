import { ModuleTile } from '@/components/module-tile';
import { Input } from '@/components/ui/input';
import PlatformLayout from '@/layouts/platform-layout';
import { buildModules } from '@/lib/modules';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { LayoutGrid, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

function greeting() {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 17) return 'Good afternoon';
    return 'Good evening';
}

export default function Apps() {
    const { auth, tenant, branding, open_course_assignments } = usePage<SharedData>().props;
    const roles = auth.user?.roles?.map((role) => role.name) ?? [];
    const modules = useMemo(
        () => buildModules(auth.permissions ?? [], roles, { openCourseAssignments: open_course_assignments }),
        [auth.permissions, roles.join(','), open_course_assignments], // eslint-disable-line react-hooks/exhaustive-deps
    );
    const [query, setQuery] = useState('');

    const term = query.trim().toLowerCase();
    const matches = term
        ? modules.filter(
              (module) =>
                  module.name.toLowerCase().includes(term) ||
                  module.description.toLowerCase().includes(term) ||
                  module.items.some((item) => item.title.toLowerCase().includes(term)),
          )
        : modules;
    // When searching, also offer direct links to matching pages.
    const pageMatches = term
        ? modules.flatMap((module) => module.items.filter((item) => item.title.toLowerCase().includes(term)).map((item) => ({ module, item })))
        : [];

    return (
        <PlatformLayout sidebar={false}>
            <Head title="Apps" />
            <div className="mx-auto flex w-full max-w-4xl flex-col items-center gap-8 px-2 py-6 sm:py-10">
                <div className="space-y-2 text-center">
                    <p className="text-muted-foreground text-sm">{tenant?.name ?? branding?.app_name ?? 'PrivacyCure Compliance'}</p>
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        {greeting()}, {auth.user?.name?.split(' ')[0] ?? 'there'}
                    </h1>
                    <p className="text-muted-foreground text-sm">Choose an app to get started.</p>
                </div>

                <div className="relative w-full max-w-md">
                    <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search apps and pages"
                        className="h-11 rounded-full pl-9"
                        aria-label="Search apps and pages"
                        autoFocus
                    />
                </div>

                <ul className="grid w-full grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-3 md:grid-cols-4" aria-label="Apps">
                    <li>
                        <AppLink href="/dashboard" name="Dashboard" description="Your overview">
                            <span className="flex size-16 from-[#14417A] to-[#0F2E52] items-center justify-center rounded-2xl bg-gradient-to-br text-white shadow-sm [&_svg]:size-8">
                                <LayoutGrid />
                            </span>
                        </AppLink>
                    </li>
                    {matches.map((module) => (
                        <li key={module.key}>
                            <AppLink href={module.items[0].url} name={module.name} description={module.description}>
                                <ModuleTile module={module} size="lg" />
                            </AppLink>
                        </li>
                    ))}
                </ul>

                {term && matches.length === 0 && <p className="text-muted-foreground text-sm">No apps or pages match “{query}”.</p>}

                {pageMatches.length > 0 && (
                    <div className="w-full max-w-md">
                        <p className="text-muted-foreground mb-2 text-xs font-medium tracking-wide uppercase">Pages</p>
                        <ul className="divide-y rounded-xl border">
                            {pageMatches.map(({ module, item }) => (
                                <li key={item.url}>
                                    <Link href={item.url} className="hover:bg-muted/60 flex items-center gap-3 px-4 py-3 text-sm">
                                        <ModuleTile module={module} size="xs" />
                                        <span className="flex-1 font-medium">{item.title}</span>
                                        <span className="text-muted-foreground text-xs">{module.name}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </PlatformLayout>
    );
}

function AppLink({ href, name, description, children }: { href: string; name: string; description: string; children: React.ReactNode }) {
    return (
        <Link
            href={href}
            prefetch
            className="group focus-visible:ring-ring flex flex-col items-center gap-2 rounded-2xl p-2 text-center outline-none focus-visible:ring-2"
        >
            <span className="transition-transform duration-150 group-hover:-translate-y-0.5 group-hover:scale-105 motion-reduce:transition-none">
                {children}
            </span>
            <span className="text-sm font-medium">{name}</span>
            <span className="text-muted-foreground line-clamp-2 max-w-[11rem] text-xs leading-snug">{description}</span>
        </Link>
    );
}
