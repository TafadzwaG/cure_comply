import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { Command } from 'cmdk';
import { Check, ChevronDown, Search, X } from 'lucide-react';
import { useState } from 'react';

export interface SearchableSelectOption {
    value: string;
    label: string;
    /** Secondary text shown under the label; also searchable. */
    description?: string;
}

// Match every search word against the visible text only, never the option's id.
function matchKeywords(_value: string, search: string, keywords?: string[]): number {
    const haystack = (keywords ?? []).join(' ').toLowerCase();

    return search
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean)
        .every((word) => haystack.includes(word))
        ? 1
        : 0;
}

const triggerClassName =
    'flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 py-2 text-left text-sm shadow-xs ring-offset-background focus:outline-hidden focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50';

const itemClassName =
    'relative flex cursor-pointer items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm outline-hidden select-none data-[selected=true]:bg-brand/10 data-[selected=true]:text-foreground';

interface Props {
    id?: string;
    value: string;
    onValueChange: (value: string) => void;
    options: SearchableSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    disabled?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
}

/**
 * A select with a search box, for option lists too long to scroll through.
 * Styled to match the shadcn Select trigger and content.
 */
export function SearchableSelect({
    id,
    value,
    onValueChange,
    options,
    placeholder = 'Select an option',
    searchPlaceholder = 'Search...',
    emptyText = 'No results found.',
    disabled = false,
    className,
    'aria-invalid': ariaInvalid,
}: Props) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const selected = options.find((option) => option.value === value);

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setSearch('');
            }}
        >
            <PopoverTrigger asChild>
                <button
                    id={id}
                    type="button"
                    role="combobox"
                    aria-expanded={open}
                    aria-invalid={ariaInvalid}
                    disabled={disabled}
                    className={cn(triggerClassName, className)}
                >
                    <span className={cn('line-clamp-1', !selected && 'text-muted-foreground')}>{selected ? selected.label : placeholder}</span>
                    <ChevronDown className="h-4 w-4 shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-[var(--radix-popover-trigger-width)] min-w-[14rem] p-0">
                <Command className="flex flex-col overflow-hidden" filter={matchKeywords}>
                    <div className="border-border/60 flex items-center gap-2 border-b px-3">
                        <Search className="h-4 w-4 shrink-0 opacity-50" />
                        <Command.Input
                            value={search}
                            onValueChange={setSearch}
                            placeholder={searchPlaceholder}
                            className="placeholder:text-muted-foreground flex h-9 w-full bg-transparent py-2 text-sm outline-hidden"
                        />
                    </div>
                    <Command.List className="max-h-64 overflow-y-auto overscroll-contain p-1">
                        <Command.Empty className="text-muted-foreground py-6 text-center text-sm">{emptyText}</Command.Empty>
                        {options.map((option) => (
                            <Command.Item
                                key={option.value}
                                value={option.value}
                                keywords={[option.label, option.description ?? '']}
                                onSelect={() => {
                                    onValueChange(option.value);
                                    setOpen(false);
                                    setSearch('');
                                }}
                                className={itemClassName}
                            >
                                <div className="min-w-0">
                                    <p className="truncate">{option.label}</p>
                                    {option.description ? <p className="text-muted-foreground truncate text-xs">{option.description}</p> : null}
                                </div>
                                {option.value === value ? <Check className="absolute right-2 h-4 w-4" /> : null}
                            </Command.Item>
                        ))}
                    </Command.List>
                </Command>
            </PopoverContent>
        </Popover>
    );
}

interface MultiProps {
    id?: string;
    values: string[];
    onValuesChange: (values: string[]) => void;
    options: SearchableSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    /** Noun for the trigger summary, e.g. "employee" gives "3 employees selected". */
    noun?: string;
    disabled?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
}

/**
 * Pick many options from a searchable list. The list stays open while ticking,
 * offers select-all for the current search, and shows the picks as removable chips.
 */
export function SearchableMultiSelect({
    id,
    values,
    onValuesChange,
    options,
    placeholder = 'Select options',
    searchPlaceholder = 'Search...',
    emptyText = 'No results found.',
    noun = 'item',
    disabled = false,
    className,
    'aria-invalid': ariaInvalid,
}: MultiProps) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const selected = new Set(values);
    const selectedOptions = options.filter((option) => selected.has(option.value));
    const visible = options.filter((option) => matchKeywords(option.value, search, [option.label, option.description ?? '']) === 1);
    const allVisibleSelected = visible.length > 0 && visible.every((option) => selected.has(option.value));
    const chipLimit = 12;

    const toggle = (value: string) => onValuesChange(selected.has(value) ? values.filter((item) => item !== value) : [...values, value]);

    const toggleVisible = () => {
        const visibleValues = new Set(visible.map((option) => option.value));

        onValuesChange(
            allVisibleSelected
                ? values.filter((value) => !visibleValues.has(value))
                : [...values, ...visible.map((option) => option.value).filter((value) => !selected.has(value))],
        );
    };

    return (
        <div className="space-y-2">
            <Popover
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    if (!next) setSearch('');
                }}
            >
                <PopoverTrigger asChild>
                    <button
                        id={id}
                        type="button"
                        role="combobox"
                        aria-expanded={open}
                        aria-invalid={ariaInvalid}
                        disabled={disabled}
                        className={cn(triggerClassName, className)}
                    >
                        <span className={cn('line-clamp-1', values.length === 0 && 'text-muted-foreground')}>
                            {values.length === 0 ? placeholder : `${values.length} ${noun}${values.length === 1 ? '' : 's'} selected`}
                        </span>
                        <ChevronDown className="h-4 w-4 shrink-0 opacity-50" />
                    </button>
                </PopoverTrigger>
                <PopoverContent align="start" className="w-[var(--radix-popover-trigger-width)] min-w-[16rem] p-0">
                    <Command className="flex flex-col overflow-hidden" filter={matchKeywords}>
                        <div className="border-border/60 flex items-center gap-2 border-b px-3">
                            <Search className="h-4 w-4 shrink-0 opacity-50" />
                            <Command.Input
                                value={search}
                                onValueChange={setSearch}
                                placeholder={searchPlaceholder}
                                className="placeholder:text-muted-foreground flex h-9 w-full bg-transparent py-2 text-sm outline-hidden"
                            />
                        </div>
                        <div className="border-border/60 flex items-center justify-between gap-2 border-b px-3 py-1.5 text-xs">
                            <button
                                type="button"
                                onClick={toggleVisible}
                                disabled={visible.length === 0}
                                className="text-brand font-medium hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {allVisibleSelected ? 'Deselect' : 'Select'} {search ? `${visible.length} shown` : `all ${visible.length}`}
                            </button>
                            {values.length > 0 ? (
                                <button type="button" onClick={() => onValuesChange([])} className="text-muted-foreground hover:text-foreground">
                                    Clear ({values.length})
                                </button>
                            ) : null}
                        </div>
                        <Command.List className="max-h-64 overflow-y-auto overscroll-contain p-1">
                            <Command.Empty className="text-muted-foreground py-6 text-center text-sm">{emptyText}</Command.Empty>
                            {options.map((option) => {
                                const checked = selected.has(option.value);

                                return (
                                    <Command.Item
                                        key={option.value}
                                        value={option.value}
                                        keywords={[option.label, option.description ?? '']}
                                        onSelect={() => {
                                            toggle(option.value);
                                            // Ready for the next name straight away.
                                            setSearch('');
                                        }}
                                        className={itemClassName}
                                    >
                                        <span
                                            aria-hidden
                                            className={cn(
                                                'flex h-4 w-4 shrink-0 items-center justify-center rounded-[4px] border',
                                                checked ? 'border-brand bg-brand text-white' : 'border-input',
                                            )}
                                        >
                                            {checked ? <Check className="h-3 w-3" /> : null}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate">{option.label}</p>
                                            {option.description ? (
                                                <p className="text-muted-foreground truncate text-xs">{option.description}</p>
                                            ) : null}
                                        </div>
                                    </Command.Item>
                                );
                            })}
                        </Command.List>
                    </Command>
                </PopoverContent>
            </Popover>

            {selectedOptions.length > 0 ? (
                <div className="flex flex-wrap gap-1.5">
                    {selectedOptions.slice(0, chipLimit).map((option) => (
                        <span
                            key={option.value}
                            className="border-border/60 bg-muted/40 inline-flex max-w-full items-center gap-1 rounded-md border py-0.5 pr-1 pl-2 text-xs"
                        >
                            <span className="truncate">{option.label}</span>
                            <button
                                type="button"
                                onClick={() => toggle(option.value)}
                                disabled={disabled}
                                aria-label={`Remove ${option.label}`}
                                className="text-muted-foreground hover:bg-muted hover:text-foreground rounded-sm p-0.5"
                            >
                                <X className="h-3 w-3" />
                            </button>
                        </span>
                    ))}
                    {selectedOptions.length > chipLimit ? (
                        <span className="text-muted-foreground inline-flex items-center px-1 text-xs">
                            +{selectedOptions.length - chipLimit} more
                        </span>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}
