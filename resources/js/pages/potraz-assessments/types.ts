export type AnswerKey = 'yes' | 'partial' | 'no' | 'na';
export type Answers = Record<string, { answer: AnswerKey | null; remarks: string }>;
export type Findings = Record<string, { status: string | null; priority: string | null }>;

export interface Item {
    key: string;
    question: string;
    requirement: string;
}

export interface Section {
    key: string;
    letter: string | null;
    title: string;
    items: Item[];
}

export interface LegendBand {
    min: number;
    label: string;
    range: string;
}

export interface SectionScore {
    scored: number;
    max: number;
    percent: number | null;
    answered: number;
    total: number;
    suggestedStatus: string | null;
}

const POINTS: Record<AnswerKey, number | null> = { yes: 2, partial: 1, no: 0, na: null };

/** Mirrors PotrazAssessmentService::suggestStatus. */
export function suggestStatus(percent: number | null, allNotApplicable: boolean): string | null {
    if (percent === null) return allNotApplicable ? 'compliant' : null;
    if (percent >= 90) return 'compliant';
    if (percent >= 50) return 'partial';
    return 'non_compliant';
}

/** Mirrors PotrazAssessmentService::suggestPriority. */
export function suggestPriority(status: string | null): string | null {
    return status === 'non_compliant' ? 'high' : status === 'partial' ? 'medium' : status === 'compliant' ? 'low' : null;
}

/** Mirrors PotrazAssessmentService::score — Yes 2, Partial 1, No 0, N/A excluded from points and maximum. */
export function scoreAssessment(sections: Section[], answers: Answers) {
    let scored = 0;
    let max = 0;
    let answered = 0;
    let total = 0;
    const perSection: Record<string, SectionScore> = {};

    for (const section of sections) {
        let sScored = 0;
        let sMax = 0;
        let sAnswered = 0;
        for (const item of section.items) {
            const answer = answers[item.key]?.answer ?? null;
            if (answer !== null) sAnswered++;
            if (answer !== null && answer !== 'na') {
                sScored += POINTS[answer] ?? 0;
                sMax += 2;
            }
        }
        const percent = sMax > 0 ? Math.round((sScored / sMax) * 1000) / 10 : null;
        perSection[section.key] = {
            scored: sScored,
            max: sMax,
            percent,
            answered: sAnswered,
            total: section.items.length,
            suggestedStatus: suggestStatus(percent, sAnswered === section.items.length && sMax === 0),
        };
        scored += sScored;
        max += sMax;
        answered += sAnswered;
        total += section.items.length;
    }

    return { sections: perSection, scored, max, answered, total, percent: max > 0 ? Math.round((scored / max) * 1000) / 10 : null };
}

export function legendFor(percent: number | null, legend: LegendBand[]): string | null {
    if (percent === null) return null;
    return legend.find((band) => percent >= band.min)?.label ?? legend[legend.length - 1]?.label ?? null;
}

export function scoreTone(percent: number | null): string {
    if (percent === null) return 'text-muted-foreground';
    if (percent >= 90) return 'text-emerald-600 dark:text-emerald-400';
    if (percent >= 70) return 'text-sky-600 dark:text-sky-400';
    if (percent >= 50) return 'text-amber-600 dark:text-amber-400';
    return 'text-red-600 dark:text-red-400';
}

export function barTone(percent: number | null): string {
    if (percent === null) return 'bg-muted-foreground/30';
    if (percent >= 90) return 'bg-emerald-500';
    if (percent >= 70) return 'bg-sky-500';
    if (percent >= 50) return 'bg-amber-500';
    return 'bg-red-500';
}

export const formatPercent = (value: number | null) => (value === null ? '—' : `${Number.isInteger(value) ? value : value.toFixed(1)}%`);
