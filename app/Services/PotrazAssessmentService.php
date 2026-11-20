<?php

namespace App\Services;

use App\Models\PotrazAssessment;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PotrazAssessmentService
{
    public const STATUSES = ['compliant' => 'Compliant', 'partial' => 'Partial', 'non_compliant' => 'Non-Compliant'];

    public const PRIORITIES = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    public function sections(): array
    {
        return config('potraz_assessment.sections');
    }

    public function itemKeys(): array
    {
        return collect($this->sections())->flatMap(fn ($section) => array_column($section['items'], 'key'))->all();
    }

    public function emptyAnswers(): array
    {
        return collect($this->itemKeys())->mapWithKeys(fn ($key) => [$key => ['answer' => null, 'remarks' => '']])->all();
    }

    public function emptyFindings(): array
    {
        return collect($this->sections())->mapWithKeys(fn ($section) => [$section['key'] => ['status' => null, 'priority' => null]])->all();
    }

    /** Keep only known items and allowed values. */
    public function normalizeAnswers(array $answers): array
    {
        $allowed = array_keys(config('potraz_assessment.answers'));

        return collect($this->itemKeys())->mapWithKeys(function ($key) use ($answers, $allowed) {
            $answer = $answers[$key]['answer'] ?? null;

            return [$key => [
                'answer' => in_array($answer, $allowed, true) ? $answer : null,
                'remarks' => trim((string) ($answers[$key]['remarks'] ?? '')),
            ]];
        })->all();
    }

    public function normalizeFindings(array $findings): array
    {
        return collect($this->sections())->mapWithKeys(function ($section) use ($findings) {
            $status = $findings[$section['key']]['status'] ?? null;
            $priority = $findings[$section['key']]['priority'] ?? null;

            return [$section['key'] => [
                'status' => array_key_exists((string) $status, self::STATUSES) ? $status : null,
                'priority' => array_key_exists((string) $priority, self::PRIORITIES) ? $priority : null,
            ]];
        })->all();
    }

    /**
     * Points per section and overall. Maximum = 2 x applicable items (N/A excluded), so the
     * figures always reconcile. Unanswered items count as not yet scored.
     */
    public function score(array $answers): array
    {
        $points = config('potraz_assessment.answers');
        $sections = [];
        $totalScored = 0;
        $totalMax = 0;

        foreach ($this->sections() as $index => $section) {
            $scored = 0;
            $max = 0;
            $answered = 0;
            $items = [];
            foreach ($section['items'] as $itemIndex => $item) {
                $answer = $answers[$item['key']]['answer'] ?? null;
                $value = $answer !== null ? $points[$answer]['points'] : null;
                if ($answer !== null) {
                    $answered++;
                }
                if ($answer !== null && $answer !== 'na') {
                    $scored += $value;
                    $max += 2;
                }
                $items[$item['key']] = [
                    'number' => ($index + 1).'.'.($itemIndex + 1),
                    'answer' => $answer,
                    'points' => $value,
                ];
            }

            $percent = $max > 0 ? round($scored / $max * 100, 1) : null;
            $sections[$section['key']] = [
                'number' => $index + 1,
                'title' => $section['title'],
                'scored' => $scored,
                'max' => $max,
                'percent' => $percent,
                'answered' => $answered,
                'total' => count($section['items']),
                'suggested_status' => $this->suggestStatus($percent, $answered === count($section['items']) && $max === 0),
                'items' => $items,
            ];
            $totalScored += $scored;
            $totalMax += $max;
        }

        $overall = $totalMax > 0 ? round($totalScored / $totalMax * 100, 1) : null;

        return [
            'sections' => $sections,
            'scored' => $totalScored,
            'max' => $totalMax,
            'percent' => $overall,
            'legend' => $overall !== null ? $this->legendFor($overall) : null,
            'answered' => array_sum(array_column($sections, 'answered')),
            'total' => count($this->itemKeys()),
        ];
    }

    /** Assessor-entered findings win; otherwise derive status from the section score. */
    public function resolvedFindings(PotrazAssessment $assessment, ?array $score = null): array
    {
        $score ??= $this->score($assessment->answers ?? []);
        $findings = $assessment->findings ?? [];

        return collect($this->sections())->mapWithKeys(function ($section) use ($findings, $score) {
            $status = $findings[$section['key']]['status'] ?? $score['sections'][$section['key']]['suggested_status'];
            $priority = $findings[$section['key']]['priority'] ?? $this->suggestPriority($status);

            return [$section['key'] => ['status' => $status, 'priority' => $priority]];
        })->all();
    }

    public function suggestStatus(?float $percent, bool $allNotApplicable = false): ?string
    {
        if ($percent === null) {
            return $allNotApplicable ? 'compliant' : null;
        }

        return match (true) {
            $percent >= 90 => 'compliant',
            $percent >= 50 => 'partial',
            default => 'non_compliant',
        };
    }

    public function suggestPriority(?string $status): ?string
    {
        return match ($status) {
            'non_compliant' => 'high',
            'partial' => 'medium',
            'compliant' => 'low',
            default => null,
        };
    }

    public function legendFor(float $percent): string
    {
        $legend = config('potraz_assessment.legend');
        foreach ($legend as $band) {
            if ($percent >= $band['min']) {
                return $band['label'];
            }
        }

        return $legend[array_key_last($legend)]['label'];
    }

    /** Everything needed before the assessment can be marked complete, keyed by field. */
    public function missing(PotrazAssessment $assessment): array
    {
        $data = [
            'controller_name' => $assessment->controller_name,
            'sector' => $assessment->sector,
            'assessment_date' => $assessment->assessment_date?->toDateString(),
            'assessment_type' => $assessment->assessment_type,
            'method' => $assessment->method,
            'assessors' => $assessment->assessors,
            'signatory_name' => $assessment->signatory_name,
            'signed_on' => $assessment->signed_on?->toDateString(),
        ];
        $errors = Validator::make($data, [
            'controller_name' => ['required'],
            'sector' => ['required'],
            'assessment_date' => ['required'],
            'assessment_type' => ['required', Rule::in(array_keys(PotrazAssessment::TYPES))],
            'method' => ['required', Rule::in(array_keys(PotrazAssessment::METHODS))],
            'assessors' => ['required'],
            'signatory_name' => ['required'],
            'signed_on' => ['required'],
        ], [], [
            'controller_name' => 'name of data controller',
            'assessment_date' => 'date of assessment',
            'assessment_type' => 'type of assessment',
            'assessors' => 'assessor(s)',
            'signatory_name' => 'assessor name for signature',
            'signed_on' => 'signature date',
        ])->errors()->messages();

        $unanswered = collect($assessment->answers ?? [])->filter(fn ($entry) => ($entry['answer'] ?? null) === null)->count();
        $unanswered += count(array_diff($this->itemKeys(), array_keys($assessment->answers ?? [])));
        if ($unanswered > 0) {
            $errors['answers'] = ["Answer every requirement ({$unanswered} remaining). Use N/A where a requirement does not apply."];
        }

        return $errors;
    }
}
