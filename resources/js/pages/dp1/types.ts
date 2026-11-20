export type Value = string | boolean | string[];
export type Row = Record<string, Value>;
export type Answers = Record<string, Value | Row[]>;
export interface FieldDefinition {
    key: string;
    label: string;
    type: string;
    required: boolean;
    options: string[];
    when?: [string, string];
}
export interface Section {
    title: string;
    description: string;
    fields: FieldDefinition[];
    repeat?: { key: string; label: string; fields: FieldDefinition[]; when?: [string, string] };
}
export interface Application {
    id: number;
    tenant: { id: number; name: string };
    application_type: string;
    status: string;
    data: Answers;
    version: number;
    content_revision: number;
    template_version: string;
    submitted_at: string | null;
    submission_channel: string | null;
    submission_reference: string | null;
}
export interface Attachment {
    id: number;
    kind: string;
    original_name: string;
    content_revision: number;
    created_at: string;
}
export interface Dp1Event {
    id: number;
    action: string;
    notes: string | null;
    user: { name: string } | null;
    created_at: string;
}
export const statusLabels: Record<string, string> = {
    draft: 'Draft',
    changes_requested: 'Changes requested',
    awaiting_review: 'Awaiting review',
    ready: 'Ready for signing',
    submitted: 'Submission recorded',
};
export const visible = (item: { when?: [string, string] }, data: Answers) => !item.when || data[item.when[0]] === item.when[1];
