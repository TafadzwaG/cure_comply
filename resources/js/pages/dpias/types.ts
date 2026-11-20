export type Value = string | boolean | string[];
export type Answers = Record<string, Value>;
export type RiskLevel = 'low' | 'medium' | 'high' | 'critical';

export interface FieldDefinition {
    key: string;
    label: string;
    type: string;
    required: boolean;
    options: string[];
    help?: string | null;
    when?: [string, string | string[]];
}

export interface Section {
    key: string;
    title: string;
    description: string;
    fields: FieldDefinition[];
}

export interface ScreeningQuestion {
    key: string;
    label: string;
    help: string;
}

export interface Risk {
    id: number;
    title: string;
    impact_on_individuals: string;
    likelihood: number;
    severity: number;
    mitigation: string | null;
    owner: string | null;
    residual_likelihood: number | null;
    residual_severity: number | null;
    status: 'open' | 'mitigated' | 'accepted';
    inherent_score: number;
    inherent_level: RiskLevel;
    residual_score: number | null;
    residual_level: RiskLevel;
}

export interface Dpia {
    id: number;
    reference: string;
    title: string;
    status: string;
    owner_id: number | null;
    template_version: string;
    screening: Record<string, 'yes' | 'no'> | null;
    screening_outcome: 'required' | 'not_required' | null;
    screening_justification: string | null;
    data: Answers;
    regulator_consultation: boolean;
    accepted_risk_justification: string | null;
    revision: number;
    version: number;
    inherent_risk_level: RiskLevel | null;
    residual_risk_level: RiskLevel | null;
    tenant: { id: number; name: string } | null;
    owner: { id: number; name: string } | null;
    reviewer: { id: number; name: string } | null;
    reviewed_at: string | null;
    approved_at: string | null;
    next_review_at: string | null;
    review_overdue: boolean;
}

export interface Attachment {
    id: number;
    original_name: string;
    size: number;
    revision: number;
    created_at: string;
    uploader: { name: string } | null;
}

export interface DpiaEvent {
    id: number;
    action: string;
    notes: string | null;
    user: { name: string } | null;
    created_at: string;
}

export const statusLabels: Record<string, string> = {
    screening: 'Screening',
    not_required: 'Not required',
    draft: 'Draft',
    in_review: 'In review',
    returned: 'Returned for changes',
    approved: 'Approved',
};

export const riskLabels: Record<RiskLevel, string> = { low: 'Low', medium: 'Medium', high: 'High', critical: 'Critical' };

export const riskClasses: Record<RiskLevel, string> = {
    low: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300',
    medium: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-300',
    high: 'border-orange-200 bg-orange-50 text-orange-800 dark:border-orange-900/60 dark:bg-orange-950/40 dark:text-orange-300',
    critical: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300',
};

export const likelihoodLabels = ['', 'Rare', 'Unlikely', 'Possible', 'Likely', 'Almost certain'];
export const severityLabels = ['', 'Minimal', 'Minor', 'Significant', 'Serious', 'Severe'];

/** Mirrors App\Enums\DpiaRiskLevel::fromScore. */
export function levelForScore(score: number): RiskLevel {
    if (score >= 17) return 'critical';
    if (score >= 10) return 'high';
    if (score >= 5) return 'medium';
    return 'low';
}

/** Mirrors DpiaFormService::visible: shows when the controlling answer matches one of the allowed values. */
export const visible = (field: { when?: [string, string | string[]] }, data: Answers) => {
    if (!field.when) return true;
    const [key, allowed] = field.when;
    return (Array.isArray(allowed) ? allowed : [allowed]).includes(String(data[key] ?? ''));
};

export const editableStatuses = ['draft', 'returned'];
