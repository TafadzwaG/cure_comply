import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldGroup, FieldLabel, FieldLegend, FieldSet } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { type FieldDefinition, type Value } from './types';

export function Dp1Field({
    field,
    path,
    value,
    onChange,
    error,
    disabled,
}: {
    field: FieldDefinition;
    path: string;
    value: Value;
    onChange: (v: Value) => void;
    error?: string;
    disabled: boolean;
}) {
    const id = `dp1-${path}`;
    if (field.type === 'multiselect') {
        const selected = Array.isArray(value) ? value : [];
        return (
            <FieldSet data-invalid={!!error} disabled={disabled}>
                <FieldLegend variant="label">
                    {field.label}
                    {field.required ? ' *' : ''}
                </FieldLegend>
                <FieldGroup>
                    {field.options.map((option, i) => (
                        <Field orientation="horizontal" key={option}>
                            <Checkbox
                                id={`${id}-${i}`}
                                checked={selected.includes(option)}
                                disabled={disabled}
                                aria-invalid={!!error}
                                onCheckedChange={(checked) => onChange(checked ? [...selected, option] : selected.filter((v) => v !== option))}
                            />
                            <FieldLabel htmlFor={`${id}-${i}`}>{option}</FieldLabel>
                        </Field>
                    ))}
                </FieldGroup>
                <FieldError>{error}</FieldError>
            </FieldSet>
        );
    }
    return (
        <Field data-invalid={!!error} data-disabled={disabled}>
            {field.type === 'checkbox' ? (
                <Field orientation="horizontal">
                    <Checkbox
                        id={id}
                        disabled={disabled}
                        checked={value === true}
                        onCheckedChange={(v) => onChange(v === true)}
                        aria-invalid={!!error}
                    />
                    <FieldLabel htmlFor={id}>{field.label}</FieldLabel>
                </Field>
            ) : (
                <>
                    <FieldLabel htmlFor={id}>
                        {field.label}
                        {field.required ? ' *' : ''}
                    </FieldLabel>
                    {field.type === 'select' ? (
                        <Select value={String(value ?? '')} disabled={disabled} onValueChange={onChange}>
                            <SelectTrigger id={id} aria-invalid={!!error} aria-describedby={error ? `${id}-error` : undefined}>
                                <SelectValue placeholder="Select an answer" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {field.options.map((option) => (
                                        <SelectItem value={option} key={option}>
                                            {option}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    ) : field.type === 'textarea' ? (
                        <Textarea
                            id={id}
                            rows={4}
                            maxLength={4000}
                            value={String(value ?? '')}
                            onChange={(e) => onChange(e.target.value)}
                            disabled={disabled}
                            aria-invalid={!!error}
                            aria-describedby={error ? `${id}-error` : undefined}
                        />
                    ) : (
                        <Input
                            id={id}
                            type={field.type === 'email' || field.type === 'url' ? field.type : 'text'}
                            maxLength={500}
                            value={String(value ?? '')}
                            onChange={(e) => onChange(e.target.value)}
                            disabled={disabled}
                            aria-invalid={!!error}
                            aria-describedby={error ? `${id}-error` : undefined}
                        />
                    )}
                </>
            )}
            <FieldError id={`${id}-error`}>{error}</FieldError>
        </Field>
    );
}
