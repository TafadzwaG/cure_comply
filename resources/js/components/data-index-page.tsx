import { DataTablePagination } from '@/components/data-table-pagination';
import { DataTableToolbar } from '@/components/data-table-toolbar';
import { IndexStatCard } from '@/components/index-stat-card';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { IndexAction, IndexStat, Paginated, TableFilterConfig, TableFilterOption, TableFilters } from '@/types';
import { Link } from '@inertiajs/react';

interface Props {
    title: string;
    description: string;
    headerTone?: 'default' | 'soft';
    stats: IndexStat[];
    actions?: IndexAction[];
    filters: TableFilters;
    filterConfigs?: TableFilterConfig[];
    sortOptions?: TableFilterOption[];
    paginated: Paginated<unknown>;
    tableTitle: string;
    tableDescription: string;
    exportable?: boolean;
    tableToolbarAddon?: React.ReactNode;
    /** Page-level tabs shown above the table card, like the profile page tabs. */
    tabs?: React.ReactNode;
    children: React.ReactNode;
}

export function DataIndexPage({
    title,
    description,
    headerTone = 'default',
    stats,
    actions = [],
    filters,
    filterConfigs = [],
    sortOptions,
    paginated,
    tableTitle,
    tableDescription,
    exportable = false,
    tableToolbarAddon,
    tabs,
    children,
}: Props) {
    return (
        <div className="space-y-6">
            <PageHeader title={title} description={description} tone={headerTone}>
                <div className="flex flex-wrap items-center gap-2">
                    {actions.map((action) =>
                        action.href ? (
                            <Button key={action.label} asChild variant={action.variant ?? 'default'}>
                                {action.href.startsWith('#') ? (
                                    <a href={action.href}>
                                        {action.icon ? <action.icon className="size-4" /> : null}
                                        {action.label}
                                    </a>
                                ) : (
                                    <Link href={action.href}>
                                        {action.icon ? <action.icon className="size-4" /> : null}
                                        {action.label}
                                    </Link>
                                )}
                            </Button>
                        ) : (
                            <Button key={action.label} variant={action.variant ?? 'default'} onClick={action.onClick}>
                                {action.icon ? <action.icon className="size-4" /> : null}
                                {action.label}
                            </Button>
                        ),
                    )}
                    
                </div>
            </PageHeader>

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                {stats.map((stat) => (
                    <IndexStatCard key={stat.label} {...stat} />
                ))}
            </div>

            {tabs}

            <Card className="border-border/70 shadow-none">
                <CardHeader className="space-y-1">
                    <CardTitle>{tableTitle}</CardTitle>
                    <CardDescription>{tableDescription}</CardDescription>
                </CardHeader>
                <DataTableToolbar filters={filters} filterConfigs={filterConfigs} sortOptions={sortOptions} exportable={exportable} />
                {tableToolbarAddon ? <div className="px-6 pb-4">{tableToolbarAddon}</div> : null}
                <CardContent className="p-0">{children}</CardContent>
                <DataTablePagination paginated={paginated} filters={filters} />
            </Card>
        </div>
    );
}
