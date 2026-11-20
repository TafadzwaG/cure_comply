<?php

namespace App\Services;

use App\Models\Dp1Application;
use App\Models\Tenant;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Dp1FormService
{
    public function visible(array $definition, array $data): bool
    {
        return ! isset($definition['when']) || ($data[$definition['when'][0]] ?? null) === $definition['when'][1];
    }

    public function defaults(Tenant $tenant): array
    {
        return $this->normalize([
            'entity_name' => $tenant->name, 'registration_number' => $tenant->registration_number,
            'sector' => $tenant->industry, 'phone' => $tenant->contact_phone, 'email' => $tenant->contact_email,
        ]);
    }

    public function normalize(array $data): array
    {
        $clean = [];
        foreach (config('dp1.sections') as $section) {
            foreach ($section['fields'] as $field) {
                $clean[$field['key']] = $this->visible($field, $data)
                    ? ($data[$field['key']] ?? ($field['type'] === 'checkbox' ? false : '')) : '';
            }
            if ($repeat = $section['repeat'] ?? null) {
                $clean[$repeat['key']] = $this->visible($repeat, $data)
                    ? array_map(function ($row) use ($repeat) {
                        $result = [];
                        foreach ($repeat['fields'] as $field) {
                            $result[$field['key']] = $row[$field['key']] ?? ($field['type'] === 'multiselect' ? [] : '');
                        }

                        return $result;
                    }, $data[$repeat['key']] ?? []) : [];
            }
        }

        return $clean;
    }

    public function validator(array $data, bool $complete = false, string $type = 'new'): \Illuminate\Contracts\Validation\Validator
    {
        $rules = ['data' => ['required', 'array']];
        $labels = [];
        foreach (config('dp1.sections') as $section) {
            foreach ($section['fields'] as $field) {
                $path = 'data.'.$field['key'];
                $rules[$path] = $this->rules($field, $complete && $this->visible($field, $data));
                $labels[$path] = $field['label'];
            }
            if ($repeat = $section['repeat'] ?? null) {
                $required = $complete && $this->visible($repeat, $data);
                $path = 'data.'.$repeat['key'];
                $rules[$path] = [$required ? 'required' : 'nullable', 'array', 'max:100'];
                $labels[$path] = $repeat['label'];
                $rules[$path.'.*'] = ['required', 'array'];
                foreach ($repeat['fields'] as $field) {
                    $rules[$path.'.*.'.$field['key']] = $this->rules($field, $required);
                    $labels[$path.'.*.'.$field['key']] = $field['label'];
                    if ($field['type'] === 'multiselect') {
                        $rules[$path.'.*.'.$field['key'].'.*'] = ['string', Rule::in($field['options']), 'distinct'];
                    }
                }
            }
        }
        if ($complete && $type === 'renewal') {
            $rules['data.license_number'] = ['required', 'string', 'max:500'];
        }

        return Validator::make(['data' => $data], $rules, [], $labels);
    }

    private function rules(array $field, bool $complete): array
    {
        $required = $complete && $field['required'];
        $rules = [$required ? 'required' : 'nullable'];

        return match ($field['type']) {
            'checkbox' => [...$rules, $required ? 'accepted' : 'boolean'],
            'multiselect' => [...$rules, 'array', 'max:20'],
            'select' => [...$rules, Rule::in([...$field['options'], ...($required ? [] : [''])])],
            'email' => [...$rules, 'email', 'max:254'],
            'url' => [...$rules, 'url:http,https', 'max:500'],
            'textarea' => [...$rules, 'string', 'max:4000'],
            default => [...$rules, 'string', 'max:500'],
        };
    }

    public function missing(Dp1Application $application): array
    {
        $errors = $this->validator($application->data, true, $application->application_type)->errors()->messages();
        if (($application->data['incorporation_applicable'] ?? '') === 'Yes'
            && ! $application->attachments()->where('kind', 'incorporation')->exists()) {
            $errors['incorporation_file'] = ['Upload the certificate of incorporation.'];
        }

        return $errors;
    }
}
