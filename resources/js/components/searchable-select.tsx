import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { Command } from 'cmdk';
import { Check, ChevronDown, Search } from 'lucide-react';
import { useState } from 'react';

export interface SearchableSelectOption {
    value: string;
    label: string;
    /** Secondary text shown under the label; also searchable. */
    description?: string;
}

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
                    className={cn(
                        'flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 py-2 text-left text-sm shadow-xs ring-offset-background focus:outline-hidden focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
                        className,
                    )}
                >
                    <span className={cn('line-clamp-1', !selected && 'text-muted-foreground')}>{selected ? selected.label : placeholder}</span>
                    <ChevronDown className="h-4 w-4 shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-[var(--radix-popover-trigger-width)] min-w-[14rem] p-0">
                <Command
                    className="flex flex-col overflow-hidden"
                    // Match every search word against the visible text only, never the option's id.
                    filter={(_value, search, keywords) => {
                        const haystack = (keywords ?? []).join(' ').toLowerCase();

                        return search
                            .toLowerCase()
                            .split(/\s+/)
                            .filter(Boolean)
                            .every((word) => haystack.includes(word))
                            ? 1
                            : 0;
                    }}
                >
                    <div className="flex items-center gap-2 border-b border-border/60 px-3">
                        <Search className="h-4 w-4 shrink-0 opacity-50" />
                        <Command.Input
                            value={search}
                            onValueChange={setSearch}
                            placeholder={searchPlaceholder}
                            className="flex h-9 w-full bg-transparent py-2 text-sm outline-hidden placeholder:text-muted-foreground"
                        />
                    </div>
                    <Command.List className="max-h-64 overflow-y-auto overscroll-contain p-1">
                        <Command.Empty className="py-6 text-center text-sm text-muted-foreground">{emptyText}</Command.Empty>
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
                                className="relative flex cursor-pointer items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm outline-hidden select-none data-[selected=true]:bg-brand/10 data-[selected=true]:text-foreground"
                            >
                                <div className="min-w-0">
                                    <p className="truncate">{option.label}</p>
                                    {option.description ? <p className="truncate text-xs text-muted-foreground">{option.description}</p> : null}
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
