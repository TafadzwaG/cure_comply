<?php

namespace App\Services;

use App\Enums\DpiaRiskLevel;
use App\Models\Dpia;
use App\Models\DpiaRisk;
use Illuminate\Validation\Rule;

class DpiaRiskService
{
    /** Store the overall inherent and residual level as the highest across the DPIA's risks. */
    public function refreshLevels(Dpia $dpia): void
    {
        $risks = $dpia->risks()->get();

        $dpia->inherent_risk_level = DpiaRiskLevel::highest($risks->map(fn (DpiaRisk $risk) => DpiaRiskLevel::from($risk->inherent_level)));
        $dpia->residual_risk_level = DpiaRiskLevel::highest($risks->map(fn (DpiaRisk $risk) => DpiaRiskLevel::from($risk->residual_level)));
    }

    public function needsAcceptance(Dpia $dpia): bool
    {
        return (bool) $dpia->residual_risk_level?->requiresAcceptance();
    }

    public static function rules(): array
    {
        $rating = ['required', 'integer', 'between:1,5'];
        $optionalRating = ['nullable', 'integer', 'between:1,5'];

        return [
            'title' => ['required', 'string', 'max:255'],
            'impact_on_individuals' => ['required', 'string', 'max:4000'],
            'likelihood' => $rating,
            'severity' => $rating,
            'mitigation' => ['nullable', 'string', 'max:4000'],
            'owner' => ['nullable', 'string', 'max:255'],
            'residual_likelihood' => [...$optionalRating, 'required_with:residual_severity'],
            'residual_severity' => [...$optionalRating, 'required_with:residual_likelihood'],
            'status' => ['required', Rule::in(['open', 'mitigated', 'accepted'])],
        ];
    }
}
