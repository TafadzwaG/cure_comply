import {
    Award,
    BarChart3,
    Building2,
    ClipboardCheck,
    ClipboardList,
    Download,
    FileCheck2,
    FileSearch,
    FileText,
    FolderOpen,
    GraduationCap,
    Library,
    type LucideIcon,
    ScanSearch,
    ScrollText,
    ShieldAlert,
    ShieldCheck,
    SquareKanban,
    UserCog,
    UserRoundPlus,
    UserRoundSearch,
    Users,
    UsersRound,
    Waypoints,
} from 'lucide-react';

/**
 * App modules, Odoo-style: the launcher shows one tile per module the user can use, and the
 * sidebar shows only the active module's menu. To add a page, add an item to a module below.
 */
export interface ModuleItem {
    title: string;
    url: string;
    icon: LucideIcon;
    /** Extra path prefixes that count as this item (e.g. detail pages under another URL). */
    match?: string[];
    /** Count shown as a pill next to the item, e.g. unfinished assigned courses. */
    badgeCount?: number;
}

export interface AppModule {
    key: string;
    name: string;
    description: string;
    icon: LucideIcon;
    /** Tile colours (Tailwind classes) for the launcher and switcher. */
    tile: string;
    items: ModuleItem[];
    /** Sum of the items' badge counts, shown on the app tile. */
    badgeCount?: number;
}

export interface ModuleCounts {
    openCourseAssignments?: number;
}

type Visible<T> = T & { visible?: boolean };

export function buildModules(permissions: string[], roles: string[], counts: ModuleCounts = {}): AppModule[] {
    const can = (permission: string) => permissions.includes(permission);
    const is = (role: string) => roles.includes(role);
    const isLearner = !is('super_admin') && !is('company_admin') && !is('reviewer');
    const pick = (items: Visible<ModuleItem>[]): ModuleItem[] =>
        items.filter((item) => item.visible !== false).map(({ title, url, icon, match, badgeCount }) => ({ title, url, icon, match, badgeCount }));

    const modules: AppModule[] = [
        {
            key: 'training',
            name: 'Training',
            description: isLearner ? 'Your courses, tests and certificates' : 'Courses, tests and learner progress',
            icon: GraduationCap,
            tile: 'from-violet-500 to-purple-600',
            items: pick(
                isLearner
                    ? [
                          {
                              title: 'My courses',
                              url: '/courses',
                              icon: GraduationCap,
                              visible: can('take tests'),
                              badgeCount: counts.openCourseAssignments,
                          },
                          { title: 'My assignments', url: '/assignments', icon: SquareKanban, visible: can('take tests') },
                          { title: 'My tests', url: '/tests', icon: ClipboardCheck, visible: can('take tests') },
                          { title: 'Certificates', url: '/certificates', icon: Award, visible: can('take tests') },
                      ]
                    : [
                          { title: 'Courses', url: '/courses', icon: GraduationCap, visible: can('manage courses') },
                          {
                              title: 'Course assignments',
                              url: '/assignments',
                              icon: SquareKanban,
                              visible: can('assign training') || can('manage courses'),
                          },
                          { title: 'Tests', url: '/tests', icon: ClipboardList, visible: can('manage tests') || is('company_admin') },
                          {
                              title: 'Test assignments',
                              url: '/tests?tab=assignments',
                              icon: UsersRound,
                              visible: can('manage tests') || is('company_admin'),
                          },
                          { title: 'Test attempts', url: '/test-attempts', icon: ClipboardCheck, visible: can('manage tests') },
                      ],
            ),
        },
        {
            key: 'compliance',
            name: 'Compliance',
            description: 'Frameworks, assessments and evidence',
            icon: ShieldCheck,
            tile: 'from-sky-500 to-blue-600',
            items: pick([
                { title: 'Frameworks', url: '/frameworks', icon: ShieldCheck, visible: can('manage compliance frameworks') },
                {
                    title: isLearner ? 'Assigned submissions' : 'Submissions',
                    url: '/submissions',
                    icon: FileCheck2,
                    visible: can('manage compliance submissions') || can('answer compliance questions') || can('review evidence'),
                },
                { title: 'Evidence', url: '/evidence', icon: FileSearch, visible: can('review evidence') || (can('upload evidence') && !isLearner) },
            ]),
        },
        {
            key: 'privacy',
            name: 'Privacy',
            description: 'Processing register, DPIAs, breaches, requests and POTRAZ',
            icon: ScanSearch,
            tile: 'from-teal-500 to-emerald-600',
            items: pick([
                {
                    title: 'Processing register',
                    url: '/processing-activities',
                    icon: Waypoints,
                    visible: can('manage processing activities') || is('super_admin'),
                },
                { title: 'DPIAs', url: '/dpias', icon: ScanSearch, visible: can('manage dpias') || can('review dpias') || is('super_admin') },
                { title: 'Breaches', url: '/breaches', icon: ShieldAlert, visible: can('manage data breaches') || is('super_admin') },
                {
                    title: 'Subject requests',
                    url: '/subject-requests',
                    icon: UserRoundSearch,
                    visible: can('manage subject requests') || is('super_admin'),
                },
                {
                    title: 'POTRAZ assessments',
                    url: '/potraz-assessments',
                    icon: ClipboardList,
                    visible: can('manage potraz assessments') || is('super_admin'),
                },
                {
                    title: 'DP1 applications',
                    url: '/dp1',
                    icon: FileCheck2,
                    visible: can('manage dp1 applications') || can('review dp1 applications') || is('super_admin'),
                },
            ]),
        },
        {
            key: 'documents',
            name: 'Documents',
            description: 'Policies, acknowledgements and files',
            icon: FolderOpen,
            tile: 'from-amber-400 to-orange-500',
            items: pick([
                {
                    title: 'Policies',
                    url: '/policies',
                    icon: ScrollText,
                    visible: can('view policies') || can('manage policies') || can('assign policies'),
                },
                { title: 'Files', url: '/files', icon: FileText, visible: can('view file library') || can('manage file library') },
                { title: 'Document library', url: '/admin/documents', icon: Library, visible: can('manage documents') },
            ]),
        },
        {
            key: 'people',
            name: 'People',
            description: 'Employees, departments and invitations',
            icon: Users,
            tile: 'from-emerald-500 to-green-600',
            items: pick([
                { title: 'Employees', url: '/employees', icon: Users, visible: can('manage users') },
                { title: 'Departments', url: '/departments', icon: Waypoints, visible: can('manage departments') },
                { title: 'Invitations', url: '/invitations', icon: UserRoundPlus, visible: can('invite employees') },
            ]),
        },
        {
            key: 'reports',
            name: 'Reports',
            description: 'Insights and exported files',
            icon: BarChart3,
            tile: 'from-rose-500 to-pink-600',
            items: pick([
                { title: 'Reports', url: '/reports', icon: BarChart3, visible: can('view reports') && !isLearner },
                { title: 'Exports', url: '/exports', icon: Download, visible: can('export reports') },
            ]),
        },
        {
            key: 'admin',
            name: 'Administration',
            description: 'Tenants, platform users and audit trail',
            icon: Building2,
            tile: 'from-slate-500 to-slate-700',
            items: pick([
                { title: 'Tenants', url: '/tenants', icon: Building2, visible: can('manage tenants') },
                { title: 'Users', url: '/users', icon: UserCog, visible: can('manage tenants') && can('manage users') },
                { title: 'Audit logs', url: '/audit-logs', icon: FileSearch, visible: can('view audit logs') && is('super_admin') },
            ]),
        },
    ];

    return modules
        .filter((module) => module.items.length > 0)
        .map((module) => ({ ...module, badgeCount: module.items.reduce((total, item) => total + (item.badgeCount ?? 0), 0) }));
}

function parse(url: string) {
    const [path, query = ''] = url.split('?');
    return { path: path.replace(/\/+$/, '') || '/', params: new URLSearchParams(query) };
}

/** How well an item matches the current URL: longest path prefix wins; query params must match when the item has them. */
function matchScore(item: ModuleItem, currentUrl: string): number {
    const current = parse(currentUrl);
    let best = 0;
    for (const candidate of [item.url, ...(item.match ?? [])]) {
        const target = parse(candidate);
        const prefixMatch = current.path === target.path || current.path.startsWith(`${target.path}/`);
        if (!prefixMatch) continue;
        let queryMatches = true;
        target.params.forEach((value, key) => {
            if (current.params.get(key) !== value) queryMatches = false;
        });
        if (!queryMatches) continue;
        best = Math.max(best, target.path.length * 10 + [...target.params.keys()].length);
    }
    return best;
}

/** The module and item the current URL belongs to, or nulls for pages outside any module (home, settings). */
export function findActive(modules: AppModule[], currentUrl: string): { module: AppModule | null; item: ModuleItem | null } {
    let bestScore = 0;
    let result: { module: AppModule | null; item: ModuleItem | null } = { module: null, item: null };
    for (const module of modules) {
        for (const item of module.items) {
            const score = matchScore(item, currentUrl);
            if (score > bestScore) {
                bestScore = score;
                result = { module, item };
            }
        }
    }
    return result;
}
