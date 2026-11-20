<?php

namespace App\Services;

use App\Models\Dpia;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DpiaFormService
{
    /** A field shows when it has no condition, or the controlling answer matches one of the allowed values. */
    public function visible(array $definition, array $data): bool
    {
        if (! isset($definition['when'])) {
            return true;
        }

        [$key, $allowed] = $definition['when'];

        return in_array($data[$key] ?? null, (array) $allowed, true);
    }

    public function fields(): array
    {
        return collect(config('dpia.sections'))->flatMap(fn ($section) => $section['fields'])->all();
    }

    public function defaults(): array
    {
        return $this->normalize([]);
    }

    /** Keep only known keys, and blank answers whose condition no longer applies. */
    public function normalize(array $data): array
    {
        $clean = [];
        foreach ($this->fields() as $field) {
            $empty = $field['type'] === 'multiselect' ? [] : '';
            $clean[$field['key']] = $this->visible($field, $data) ? ($data[$field['key']] ?? $empty) : $empty;
        }

        return $clean;
    }

    public function validator(array $data, bool $complete = false): ValidatorContract
    {
        $rules = [];
        $labels = [];
        foreach ($this->fields() as $field) {
            $path = 'data.'.$field['key'];
            $required = $complete && $field['required'] && $this->visible($field, $data);
            $rules[$path] = $this->rules($field, $required);
            $labels[$path] = $field['label'];
            if ($field['type'] === 'multiselect') {
                $rules[$path.'.*'] = ['string', Rule::in($field['options']), 'distinct'];
            }
        }

        return Validator::make(['data' => $data], $rules, [], $labels);
    }

    /** Everything still needed before the DPIA can go to review, keyed by field path. */
    public function missing(Dpia $dpia): array
    {
        $errors = $this->validator($dpia->data ?? [], true)->errors()->messages();
        if (! $dpia->risks()->exists()) {
            $errors['risks'] = ['Add at least one risk to the risk register.'];
        }

        return $errors;
    }

    public function screeningQuestions(): array
    {
        return config('dpia.screening');
    }

    /** @return array<string, string> answers keyed by screening question, each "yes" or "no" */
    public function normalizeScreening(array $answers): array
    {
        return collect($this->screeningQuestions())
            ->mapWithKeys(fn ($question) => [$question['key'] => ($answers[$question['key']] ?? null) === 'yes' ? 'yes' : 'no'])
            ->all();
    }

    public function screeningTriggers(array $answers): array
    {
        return collect($this->screeningQuestions())
            ->filter(fn ($question) => ($answers[$question['key']] ?? null) === 'yes')
            ->pluck('label')
            ->values()
            ->all();
    }

    private function rules(array $field, bool $required): array
    {
        $base = [$required ? 'required' : 'nullable'];

        return match ($field['type']) {
            'multiselect' => [...$base, 'array', 'max:20'],
            'select' => [...$base, Rule::in([...$field['options'], ''])],
            'textarea' => [...$base, 'string', 'max:6000'],
            default => [...$base, 'string', 'max:500'],
        };
    }
}
