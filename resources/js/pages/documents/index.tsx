import { DataIndexPage } from '@/components/data-index-page';
import { RowActionsMenu } from '@/components/row-actions-menu';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import PlatformLayout from '@/layouts/platform-layout';
import { IndexStat, Paginated, TableFilterOption, TableFilters } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Download, ExternalLink, FileText, Link2, Pencil, Plus, Star, Trash2, Upload } from 'lucide-react';
import { useEffect, useRef, useState, type DragEvent } from 'react';
import { toast } from 'sonner';

interface DocumentRow {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    category: string;
    category_label: string;
    status: string;
    status_label: string;
    source_type: 'file' | 'link';
    external_url: string | null;
    original_name: string | null;
    file_size: number;
    file_type: string;
    publisher: string | null;
    published_on: string | null;
    is_featured: boolean;
    sort_order: number;
    download_count: number;
    public_url: string | null;
    creator: { id: number; name: string } | null;
    created_at: string | null;
    updated_at: string | null;
    abilities: { canEdit: boolean; canDelete: boolean };
}

interface Props {
    documents: Paginated<DocumentRow>;
    filters: TableFilters;
    stats: Record<string, number>;
    categories: TableFilterOption[];
    statuses: TableFilterOption[];
    publicUrl: string;
    can: { create: boolean };
}

// A type alias (not an interface) so it satisfies Inertia's Record-based FormDataType.
type DocumentFormData = {
    title: string;
    description: string;
    category: string;
    status: string;
    source_type: 'file' | 'link';
    external_url: string;
    publisher: string;
    published_on: string;
    is_featured: boolean;
    sort_order: string;
    file: File | null;
};

function formatSize(bytes: number): string {
    if (!bytes) {
        return '—';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    const value = bytes / 1024 ** index;

    return `${value >= 10 || index === 0 ? Math.round(value) : value.toFixed(1)} ${units[index]}`;
}

export default function DocumentsIndex({ documents, filters, stats, categories, statuses, publicUrl, can }: Props) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<DocumentRow | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<DocumentRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const statItems: IndexStat[] = [
        { label: 'Documents', value: stats.total, detail: 'Everything in the public document library.', icon: FileText },
        { label: 'Published', value: stats.published, detail: 'Live on the public documents page.', icon: Star },
        { label: 'Drafts', value: stats.drafts, detail: 'Staged but not visible publicly.', icon: Pencil },
        { label: 'Downloads', value: stats.downloads, detail: 'Total downloads of hosted files.', icon: Download },
    ];

    const openCreate = () => {
        setEditing(null);
        setDialogOpen(true);
    };

    const openEdit = (row: DocumentRow) => {
        setEditing(row);
        setDialogOpen(true);
    };

    const confirmDelete = () => {
        if (!deleteTarget) {
            return;
        }

        setDeleting(true);
        router.delete(route('documents.destroy', deleteTarget.id), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Document deleted.');
                setDeleteTarget(null);
            },
            onError: () => toast.error('The document could not be deleted.'),
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <PlatformLayout>
            <Head title="Documents" />

            <div className="space-y-6">
                <DataIndexPage
                    title="Documents"
                    description="Manage the public document library shown on the marketing site."
                    stats={statItems}
                    actions={[
                        ...(can.create ? [{ label: 'Add Document', onClick: openCreate, icon: Plus }] : []),
                        { label: 'View public page', href: publicUrl, icon: ExternalLink, variant: 'outline' as const },
                    ]}
                    filters={filters}
                    filterConfigs={[
                        { key: 'status', label: 'Status', options: statuses },
                        { key: 'category', label: 'Category', options: categories },
                        {
                            key: 'source_type',
                            label: 'Source',
                            options: [
                                { label: 'Uploaded file', value: 'file' },
                                { label: 'External link', value: 'link' },
                            ],
                        },
                    ]}
                    sortOptions={[
                        { label: 'Newest', value: 'created_at' },
                        { label: 'Title', value: 'title' },
                        { label: 'Display order', value: 'sort_order' },
                        { label: 'Status', value: 'status' },
                    ]}
                    paginated={documents}
                    tableTitle="Document library"
                    tableDescription="Published documents appear on the public documents page in display order."
                >
                    <Table data-hide-below-lg="5 6" data-hide-below-md="2 4">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Document</TableHead>
                                <TableHead>Category</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Source</TableHead>
                                <TableHead className="text-right">Order</TableHead>
                                <TableHead className="text-right">Downloads</TableHead>
                                <TableHead className="w-12" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {documents.data.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={7} className="py-12 text-center text-sm text-muted-foreground">
                                        No documents yet. Add the first one to populate the public documents page.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                documents.data.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>
                                            <div className="space-y-1">
                                                <div className="flex items-center gap-2 font-medium">
                                                    {row.title}
                                                    {row.is_featured ? (
                                                        <Star className="size-3.5 fill-current text-amber-500" aria-label="Featured" />
                                                    ) : null}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {row.publisher ? `${row.publisher} · ` : ''}
                                                    {row.source_type === 'file'
                                                        ? `${row.file_type} · ${formatSize(row.file_size)}`
                                                        : 'External link'}
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline" className="rounded-full">
                                                {row.category_label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge value={row.status} />
                                        </TableCell>
                                        <TableCell>
                                            <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                                {row.source_type === 'file' ? (
                                                    <FileText className="size-4" />
                                                ) : (
                                                    <Link2 className="size-4" />
                                                )}
                                                {row.source_type === 'file' ? 'Upload' : 'Link'}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{row.sort_order}</TableCell>
                                        <TableCell className="text-right tabular-nums">{row.download_count}</TableCell>
                                        <TableCell>
                                            <RowActionsMenu
                                                actions={[
                                                    ...(row.public_url
                                                        ? [
                                                              {
                                                                  label: row.source_type === 'file' ? 'Download' : 'Open link',
                                                                  href: row.public_url,
                                                                  icon: row.source_type === 'file' ? Download : ExternalLink,
                                                              },
                                                          ]
                                                        : []),
                                                    ...(row.abilities.canEdit
                                                        ? [{ label: 'Edit', onClick: () => openEdit(row), icon: Pencil }]
                                                        : []),
                                                    ...(row.abilities.canDelete
                                                        ? [
                                                              {
                                                                  label: 'Delete',
                                                                  onClick: () => setDeleteTarget(row),
                                                                  icon: Trash2,
                                                                  destructive: true,
                                                              },
                                                          ]
                                                        : []),
                                                ]}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </DataIndexPage>
            </div>

            <DocumentDialog
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                editing={editing}
                categories={categories}
                statuses={statuses}
            />

            <Dialog open={Boolean(deleteTarget)} onOpenChange={(next) => (next ? null : setDeleteTarget(null))}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete document</DialogTitle>
                        <DialogDescription>
                            &ldquo;{deleteTarget?.title}&rdquo; will be removed from the public documents page. Any uploaded file is
                            deleted from storage.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeleteTarget(null)} disabled={deleting}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={confirmDelete} disabled={deleting}>
                            {deleting ? 'Deleting…' : 'Delete document'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </PlatformLayout>
    );
}

function DocumentDialog({
    open,
    onOpenChange,
    editing,
    categories,
    statuses,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    editing: DocumentRow | null;
    categories: TableFilterOption[];
    statuses: TableFilterOption[];
}) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [isDragging, setIsDragging] = useState(false);

    const form = useForm<DocumentFormData>({
        title: '',
        description: '',
        category: categories[0]?.value ?? 'other',
        status: 'draft',
        source_type: 'link',
        external_url: '',
        publisher: '',
        published_on: '',
        is_featured: false,
        sort_order: '0',
        file: null,
    });

    useEffect(() => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.setData({
            title: editing?.title ?? '',
            description: editing?.description ?? '',
            category: editing?.category ?? categories[0]?.value ?? 'other',
            status: editing?.status ?? 'draft',
            source_type: editing?.source_type ?? 'link',
            external_url: editing?.external_url ?? '',
            publisher: editing?.publisher ?? '',
            published_on: editing?.published_on ?? '',
            is_featured: editing?.is_featured ?? false,
            sort_order: String(editing?.sort_order ?? 0),
            file: null,
        });

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }

        setIsDragging(false);
        // form identity is stable across renders; re-running on it would loop.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, editing, categories]);

    const isLink = form.data.source_type === 'link';

    const submit = () => {
        const options = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editing ? 'Document updated.' : 'Document created.');
                onOpenChange(false);
            },
            onError: (errors: Record<string, string>) => {
                toast.error(Object.values(errors).join('\n') || 'The document could not be saved.');
            },
        };

        if (editing) {
            form.post(route('documents.update', editing.id), options);

            return;
        }

        form.post(route('documents.store'), options);
    };

    const applyFile = (file: File | null) => {
        form.setData('file', file);
        setIsDragging(false);
    };

    const handleDrop = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        applyFile(event.dataTransfer.files?.[0] ?? null);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{editing ? 'Edit document' : 'Add document'}</DialogTitle>
                    <DialogDescription>
                        Documents set to published appear on the public documents page, grouped by category.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="document-title">Title</Label>
                        <Input
                            id="document-title"
                            value={form.data.title}
                            onChange={(event) => form.setData('title', event.target.value)}
                            placeholder="e.g. Cyber and Data Protection Act [Chapter 12:07]"
                        />
                        {form.errors.title ? <p className="text-sm text-destructive">{form.errors.title}</p> : null}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="document-description">Description</Label>
                        <Textarea
                            id="document-description"
                            rows={3}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            placeholder="One or two sentences explaining what this document covers."
                        />
                        {form.errors.description ? <p className="text-sm text-destructive">{form.errors.description}</p> : null}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Category</Label>
                            <Select value={form.data.category} onValueChange={(value) => form.setData('category', value)}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a category" />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {form.errors.category ? <p className="text-sm text-destructive">{form.errors.category}</p> : null}
                        </div>

                        <div className="space-y-2">
                            <Label>Status</Label>
                            <Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a status" />
                                </SelectTrigger>
                                <SelectContent>
                                    {statuses.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {form.errors.status ? <p className="text-sm text-destructive">{form.errors.status}</p> : null}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label>Source</Label>
                        <Select
                            value={form.data.source_type}
                            onValueChange={(value) => form.setData('source_type', value as 'file' | 'link')}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="link">External link</SelectItem>
                                <SelectItem value="file">Uploaded file</SelectItem>
                            </SelectContent>
                        </Select>
                        {form.errors.source_type ? <p className="text-sm text-destructive">{form.errors.source_type}</p> : null}
                    </div>

                    {isLink ? (
                        <div className="space-y-2">
                            <Label htmlFor="document-url">Link</Label>
                            <Input
                                id="document-url"
                                type="url"
                                value={form.data.external_url}
                                onChange={(event) => form.setData('external_url', event.target.value)}
                                placeholder="https://example.gov.zw/document.pdf"
                            />
                            {form.errors.external_url ? (
                                <p className="text-sm text-destructive">{form.errors.external_url}</p>
                            ) : null}
                        </div>
                    ) : (
                        <div className="space-y-2">
                            <Label>File</Label>
                            <label
                                onDragOver={(event) => {
                                    event.preventDefault();
                                    setIsDragging(true);
                                }}
                                onDragLeave={() => setIsDragging(false)}
                                onDrop={handleDrop}
                                className={`flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-6 text-center transition-colors ${
                                    isDragging ? 'border-primary bg-primary/5' : 'border-border/70 bg-muted/30'
                                }`}
                            >
                                <Upload className="size-5 text-muted-foreground" />
                                <span className="text-sm font-medium">
                                    {form.data.file?.name ?? 'Drop a file here, or click to browse'}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {form.data.file
                                        ? formatSize(form.data.file.size)
                                        : 'PDF, Word, Excel, or CSV. Up to 20 MB.'}
                                </span>
                                <input
                                    ref={fileInputRef}
                                    type="file"
                                    className="hidden"
                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv"
                                    onChange={(event) => applyFile(event.target.files?.[0] ?? null)}
                                />
                            </label>
                            {editing?.original_name && !form.data.file ? (
                                <p className="text-xs text-muted-foreground">
                                    Currently stored: {editing.original_name}. Choose a file only if you want to replace it.
                                </p>
                            ) : null}
                            {form.errors.file ? <p className="text-sm text-destructive">{form.errors.file}</p> : null}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-2">
                            <Label htmlFor="document-publisher">Publisher</Label>
                            <Input
                                id="document-publisher"
                                value={form.data.publisher}
                                onChange={(event) => form.setData('publisher', event.target.value)}
                                placeholder="e.g. POTRAZ"
                            />
                            {form.errors.publisher ? <p className="text-sm text-destructive">{form.errors.publisher}</p> : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="document-published-on">Published on</Label>
                            <Input
                                id="document-published-on"
                                type="date"
                                value={form.data.published_on}
                                onChange={(event) => form.setData('published_on', event.target.value)}
                            />
                            {form.errors.published_on ? (
                                <p className="text-sm text-destructive">{form.errors.published_on}</p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="document-sort-order">Display order</Label>
                            <Input
                                id="document-sort-order"
                                type="number"
                                min={0}
                                value={form.data.sort_order}
                                onChange={(event) => form.setData('sort_order', event.target.value)}
                            />
                            {form.errors.sort_order ? <p className="text-sm text-destructive">{form.errors.sort_order}</p> : null}
                        </div>
                    </div>

                    <label className="flex items-center gap-3 rounded-lg border border-border/70 bg-muted/30 p-4">
                        <Checkbox
                            checked={form.data.is_featured}
                            onCheckedChange={(checked) => form.setData('is_featured', checked === true)}
                        />
                        <span>
                            <span className="block text-sm font-medium">Feature this document</span>
                            <span className="block text-xs text-muted-foreground">
                                Featured documents are highlighted at the top of the public page.
                            </span>
                        </span>
                    </label>
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={form.processing}>
                        Cancel
                    </Button>
                    <Button onClick={submit} disabled={form.processing}>
                        {form.processing ? 'Saving…' : editing ? 'Save changes' : 'Create document'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
