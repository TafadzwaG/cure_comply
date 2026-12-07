import MarketingShell from '@/components/marketing-shell';
import { router } from '@inertiajs/react';
import { ArrowUpRight, Download, FileText, Link2, Search, Sparkles, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface PublicDocument {
    id: number;
    slug: string;
    title: string;
    description: string | null;
    category: string;
    category_label: string;
    source_type: 'file' | 'link';
    file_type: string;
    file_size: number;
    publisher: string | null;
    published_on: string | null;
    is_featured: boolean;
    url: string | null;
}

interface CategoryFacet {
    label: string;
    value: string;
    description: string;
    count: number;
}

interface Props {
    documents: PublicDocument[];
    featured: PublicDocument[];
    categories: CategoryFacet[];
    filters: { search: string | null; category: string | null };
    totalCount: number;
}

function formatSize(bytes: number): string {
    if (!bytes) {
        return '';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    const value = bytes / 1024 ** index;

    return `${value >= 10 || index === 0 ? Math.round(value) : value.toFixed(1)} ${units[index]}`;
}

function formatDate(value: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? ''
        : date.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

export default function DocumentsPage({ documents, featured, categories, filters, totalCount }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    // Keep the input in sync when the server sends a different filter state back.
    useEffect(() => {
        setSearch(filters.search ?? '');
    }, [filters.search]);

    const activeCategory = filters.category ?? null;

    const applyFilters = (next: { search?: string | null; category?: string | null }) => {
        const params: Record<string, string> = {};
        const nextSearch = next.search !== undefined ? next.search : filters.search;
        const nextCategory = next.category !== undefined ? next.category : filters.category;

        if (nextSearch) {
            params.search = nextSearch;
        }

        if (nextCategory) {
            params.category = nextCategory;
        }

        router.get(route('documents.public'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const grouped = useMemo(() => {
        const buckets = new Map<string, { label: string; items: PublicDocument[] }>();

        documents.forEach((item) => {
            const bucket = buckets.get(item.category) ?? { label: item.category_label, items: [] };
            bucket.items.push(item);
            buckets.set(item.category, bucket);
        });

        return [...buckets.entries()].map(([value, bucket]) => ({ value, ...bucket }));
    }, [documents]);

    const hasFilters = Boolean(filters.search || filters.category);

    return (
        <MarketingShell
            current="documents"
            title="Documents | Privacy Cure Compliance"
            description="Official Zimbabwe Acts, forms, and guidelines your organisation needs to stay CDPA-ready."
        >
            <section className="border-b border-[#c3c6d1]/20 bg-[radial-gradient(circle_at_top_left,_rgba(0,218,243,0.16),_transparent_28%),linear-gradient(180deg,#ffffff_0%,#f2f4f6_100%)] px-6 py-20 dark:border-white/10 dark:bg-[radial-gradient(circle_at_top_left,_rgba(0,218,243,0.16),_transparent_28%),linear-gradient(180deg,#0b2241_0%,#081a33_100%)] lg:px-16 lg:py-28">
                <div className="mx-auto grid w-full max-w-[1440px] gap-10 lg:grid-cols-[1.1fr_0.9fr]">
                    <div>
                        <div className="inline-flex items-center gap-2 rounded-full border border-brand-accent/25 bg-brand-accent/10 px-3 py-1 text-[10px] font-semibold uppercase tracking-[0.22em] text-brand dark:border-brand-accent/25 dark:bg-brand-accent/10 dark:text-brand-accent">
                            <Sparkles className="size-3.5" />
                            Knowledge hub
                        </div>
                        <h1 className="mt-6 max-w-4xl text-4xl font-semibold tracking-[-0.04em] text-[#002753] dark:text-white md:text-6xl">
                            Essential documents for cyber and data protection in Zimbabwe.
                        </h1>
                        <p className="mt-6 max-w-2xl text-base leading-8 text-[#434750] dark:text-white/70 md:text-lg">
                            Official Acts, forms, and guidelines your organisation needs to stay CDPA-ready.
                        </p>
                    </div>

                    <div className="rounded-2xl border border-[#c3c6d1]/25 bg-white p-8 shadow-[0_24px_60px_-36px_rgba(0,39,83,0.3)] dark:border-white/10 dark:bg-white/5">
                        <div className="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#00b9ce] dark:text-[#9cf0ff]">
                            Why this matters
                        </div>
                        <p className="mt-6 text-sm leading-7 text-[#434750] dark:text-white/70">
                            Data protection ensures the security and privacy of sensitive information. It involves safeguarding data from
                            unauthorised access, breaches, and misuse, while ensuring compliance with regulations like Zimbabwe&rsquo;s Cyber
                            and Data Protection Act [Chapter 12:07]. Proper data protection strategies mitigate risk and protect business
                            reputation.
                        </p>
                        <div className="mt-6 border-t border-[#c3c6d1]/25 pt-6 text-sm text-[#434750] dark:border-white/10 dark:text-white/65">
                            <span className="text-2xl font-semibold text-[#002753] dark:text-white">{totalCount}</span>{' '}
                            {totalCount === 1 ? 'document' : 'documents'} published in the library.
                        </div>
                    </div>
                </div>
            </section>

            {featured.length > 0 && !hasFilters ? (
                <section className="px-6 py-16 lg:px-16 lg:py-20">
                    <div className="mx-auto w-full max-w-[1440px]">
                        <div className="mb-10">
                            <p className="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#00b9ce] dark:text-[#9cf0ff]">
                                Start here
                            </p>
                            <h2 className="mt-3 text-3xl font-semibold tracking-[-0.03em] text-[#002753] dark:text-white md:text-5xl">
                                The source material every controller needs.
                            </h2>
                        </div>

                        <div className="grid gap-6 xl:grid-cols-3">
                            {featured.map((item) => (
                                <DocumentCard key={item.id} item={item} featured />
                            ))}
                        </div>
                    </div>
                </section>
            ) : null}

            <section className="border-y border-[#c3c6d1]/20 bg-[#f2f4f6] px-6 py-16 dark:border-white/10 dark:bg-[#0b2241] lg:px-16 lg:py-24">
                <div className="mx-auto w-full max-w-[1440px]">
                    <div className="mb-10 flex flex-wrap items-end justify-between gap-6">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#00b9ce] dark:text-[#9cf0ff]">
                                Document library
                            </p>
                            <h2 className="mt-3 text-3xl font-semibold tracking-[-0.03em] text-[#002753] dark:text-white md:text-5xl">
                                Browse the full library.
                            </h2>
                        </div>

                        <form
                            className="flex w-full max-w-md items-center gap-2 rounded-xl border border-[#c3c6d1]/40 bg-white px-4 py-3 dark:border-white/15 dark:bg-white/5"
                            onSubmit={(event) => {
                                event.preventDefault();
                                applyFilters({ search });
                            }}
                        >
                            <Search className="size-4 shrink-0 text-[#00b9ce]" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search documents"
                                aria-label="Search documents"
                                className="w-full bg-transparent text-sm text-[#002753] outline-none placeholder:text-[#8a8f9a] dark:text-white dark:placeholder:text-white/40"
                            />
                            {search ? (
                                <button
                                    type="button"
                                    aria-label="Clear search"
                                    onClick={() => {
                                        setSearch('');
                                        applyFilters({ search: null });
                                    }}
                                    className="text-[#8a8f9a] transition-colors hover:text-[#002753] dark:hover:text-white"
                                >
                                    <X className="size-4" />
                                </button>
                            ) : null}
                        </form>
                    </div>

                    {categories.length > 0 ? (
                        <div className="mb-10 flex flex-wrap gap-2">
                            <CategoryChip
                                label={`All (${totalCount})`}
                                isActive={!activeCategory}
                                onClick={() => applyFilters({ category: null })}
                            />
                            {categories.map((category) => (
                                <CategoryChip
                                    key={category.value}
                                    label={`${category.label} (${category.count})`}
                                    title={category.description}
                                    isActive={activeCategory === category.value}
                                    onClick={() =>
                                        applyFilters({ category: activeCategory === category.value ? null : category.value })
                                    }
                                />
                            ))}
                        </div>
                    ) : null}

                    {grouped.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-[#c3c6d1]/50 bg-white p-12 text-center dark:border-white/15 dark:bg-white/5">
                            <FileText className="mx-auto size-8 text-[#00b9ce]" />
                            <h3 className="mt-4 text-xl font-semibold text-[#002753] dark:text-white">
                                {hasFilters ? 'No documents match your filters.' : 'No documents published yet.'}
                            </h3>
                            <p className="mt-2 text-sm leading-7 text-[#434750] dark:text-white/65">
                                {hasFilters
                                    ? 'Try a different search term or clear the category filter.'
                                    : 'Documents added in the admin panel will appear here once published.'}
                            </p>
                            {hasFilters ? (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSearch('');
                                        router.get(route('documents.public'), {}, { preserveScroll: true, replace: true });
                                    }}
                                    className="mt-6 inline-flex items-center gap-2 rounded-md bg-[#002753] px-4 py-2 text-sm font-semibold text-white dark:bg-white/10"
                                >
                                    Clear filters
                                </button>
                            ) : null}
                        </div>
                    ) : (
                        <div className="space-y-14">
                            {grouped.map((group) => (
                                <div key={group.value}>
                                    <h3 className="text-[10px] font-semibold uppercase tracking-[0.22em] text-[#00b9ce] dark:text-[#9cf0ff]">
                                        {group.label}
                                    </h3>
                                    <div className="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                                        {group.items.map((item) => (
                                            <DocumentCard key={item.id} item={item} />
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </section>
        </MarketingShell>
    );
}

function CategoryChip({
    label,
    title,
    isActive,
    onClick,
}: {
    label: string;
    title?: string;
    isActive: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            title={title}
            aria-pressed={isActive}
            className={`rounded-md border px-4 py-2 text-xs font-semibold uppercase tracking-[0.16em] transition-colors ${
                isActive
                    ? 'border-[#002753] bg-[#002753] text-white dark:border-white/30 dark:bg-white/15 dark:text-white'
                    : 'border-[#c3c6d1]/40 bg-white text-[#434750] hover:border-[#002753]/40 dark:border-white/15 dark:bg-white/5 dark:text-white/70 dark:hover:border-white/30'
            }`}
        >
            {label}
        </button>
    );
}

function DocumentCard({ item, featured = false }: { item: PublicDocument; featured?: boolean }) {
    const isLink = item.source_type === 'link';
    const Icon = isLink ? Link2 : FileText;
    const meta = [item.publisher, formatDate(item.published_on), isLink ? null : formatSize(item.file_size)].filter(
        Boolean,
    );

    return (
        <a
            href={item.url ?? '#'}
            target={isLink ? '_blank' : undefined}
            rel={isLink ? 'noreferrer' : undefined}
            className={`group flex h-full flex-col rounded-2xl border border-[#c3c6d1]/25 bg-white p-8 transition-transform hover:-translate-y-1 dark:border-white/10 dark:bg-white/5 ${
                featured ? 'shadow-[0_24px_60px_-36px_rgba(0,39,83,0.28)]' : ''
            }`}
        >
            <div className="flex items-start justify-between gap-4">
                <div className="inline-flex rounded-2xl bg-[#002753] p-3 text-white dark:bg-white/10">
                    <Icon className="size-5" />
                </div>
                <span className="rounded-md border border-[#c3c6d1]/40 px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-[#434750] dark:border-white/15 dark:text-white/60">
                    {item.file_type}
                </span>
            </div>

            <div className="mt-6 text-[10px] font-semibold uppercase tracking-[0.22em] text-[#00b9ce] dark:text-[#9cf0ff]">
                {item.category_label}
            </div>

            <h3 className="mt-3 text-xl font-semibold tracking-tight text-[#002753] dark:text-white">{item.title}</h3>

            {item.description ? (
                <p className="mt-4 text-sm leading-7 text-[#434750] dark:text-white/65">{item.description}</p>
            ) : null}

            {meta.length > 0 ? (
                <p className="mt-4 text-xs text-[#8a8f9a] dark:text-white/45">{meta.join(' · ')}</p>
            ) : null}

            <div className="mt-6 inline-flex items-center gap-2 pt-2 text-sm font-semibold text-[#002753] dark:text-white">
                {isLink ? 'Open resource' : 'Download'}
                {isLink ? (
                    <ArrowUpRight className="size-4 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5" />
                ) : (
                    <Download className="size-4 transition-transform group-hover:translate-y-0.5" />
                )}
            </div>
        </a>
    );
}
